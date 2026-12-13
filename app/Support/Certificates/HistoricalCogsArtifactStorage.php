<?php

namespace App\Support\Certificates;

use App\Enums\HistoricalCogsEvidenceClassification;
use App\Models\HistoricalCogsRecord;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class HistoricalCogsArtifactStorage
{
    public const string PRESERVED_PREFIX = 'preserved/';

    public function diskName(): string
    {
        $disk = config('acms.historical_cogs.disk', 'historical_cogs_artifacts');

        return is_string($disk) && $disk !== '' ? $disk : 'historical_cogs_artifacts';
    }

    public function maxSizeBytes(): int
    {
        $configured = (int) config('acms.historical_cogs.max_size_bytes', 10 * 1024 * 1024);

        return $configured > 0 ? $configured : 10 * 1024 * 1024;
    }

    public function preserveOriginalPdf(
        string $pdfBytes,
        string $originalFilename,
        string $expectedSha256,
    ): StoredHistoricalCogsArtifact {
        $sizeBytes = strlen($pdfBytes);

        if ($sizeBytes <= 0 || $sizeBytes > $this->maxSizeBytes()) {
            throw new HistoricalCogsStorageException('Historical COGS PDF size is outside allowed bounds.');
        }

        if (! str_starts_with($pdfBytes, '%PDF-') || ! str_contains($pdfBytes, '%%EOF')) {
            throw new HistoricalCogsStorageException('Historical COGS artifact is not a valid PDF document.');
        }

        $actualSha256 = strtolower(hash('sha256', $pdfBytes));
        $normalizedExpected = strtolower(trim($expectedSha256));

        if (! hash_equals($normalizedExpected, $actualSha256)) {
            throw new HistoricalCogsStorageException('Historical COGS source PDF failed SHA-256 checksum verification.');
        }

        $diskName = $this->diskName();
        $disk = Storage::disk($diskName);
        $storageKey = sprintf('%s%s.pdf', self::PRESERVED_PREFIX, Str::uuid()->toString());

        try {
            $written = $disk->put($storageKey, $pdfBytes, [
                'visibility' => 'private',
            ]);
        } catch (Throwable) {
            $this->deleteKeyQuietly($diskName, $storageKey);

            throw new HistoricalCogsStorageException('Unable to write historical COGS original PDF to private storage.');
        }

        if ($written === false) {
            $this->deleteKeyQuietly($diskName, $storageKey);

            throw new HistoricalCogsStorageException('Unable to write historical COGS original PDF to private storage.');
        }

        try {
            $this->verifyStoredPdf($disk, $storageKey, $sizeBytes, $actualSha256);
        } catch (Throwable) {
            $this->deleteKeyQuietly($diskName, $storageKey);

            throw new HistoricalCogsStorageException('Stored historical COGS original PDF failed integrity verification.');
        }

        return new StoredHistoricalCogsArtifact(
            disk: $diskName,
            storageKey: $storageKey,
            originalFilename: $this->sanitizeFilename($originalFilename),
            mimeType: 'application/pdf',
            sizeBytes: $sizeBytes,
            sha256: $actualSha256,
            verifiedAtUtc: CarbonImmutable::now('UTC'),
        );
    }

    public function verifyAvailabilityForRecord(HistoricalCogsRecord $record): string
    {
        if (
            $record->evidence_classification !== HistoricalCogsEvidenceClassification::IssuedOriginal
            || $record->artifact_disk === null
            || $record->artifact_storage_key === null
            || $record->artifact_size_bytes === null
            || $record->artifact_sha256 === null
        ) {
            return 'not_applicable';
        }

        try {
            $disk = Storage::disk($record->artifact_disk);

            if (! $disk->exists($record->artifact_storage_key)) {
                return 'missing_on_storage';
            }

            $this->verifyStoredPdf(
                $disk,
                $record->artifact_storage_key,
                $record->artifact_size_bytes,
                $record->artifact_sha256,
            );

            return 'verified';
        } catch (Throwable) {
            return 'integrity_mismatch';
        }
    }

    public function streamVerifiedOriginal(HistoricalCogsRecord $record): Response
    {
        if (
            ! $record->isIssuedOriginal()
            || $record->artifact_disk === null
            || $record->artifact_storage_key === null
            || $record->artifact_original_filename === null
            || $record->artifact_size_bytes === null
            || $record->artifact_sha256 === null
        ) {
            return $this->safeErrorResponse(404, 'No preserved original PDF artifact is available for this historical record.');
        }

        $disk = Storage::disk($record->artifact_disk);

        if (! $disk->exists($record->artifact_storage_key)) {
            return $this->safeErrorResponse(404, 'Preserved historical certificate artifact is currently unavailable in private storage.');
        }

        try {
            $this->verifyStoredPdf(
                $disk,
                $record->artifact_storage_key,
                $record->artifact_size_bytes,
                $record->artifact_sha256,
            );
        } catch (Throwable) {
            return $this->safeErrorResponse(409, 'Preserved historical certificate artifact failed integrity verification.');
        }

        $stream = $disk->readStream($record->artifact_storage_key);

        if ($stream === null) {
            return $this->safeErrorResponse(404, 'Preserved historical certificate artifact is currently unavailable in private storage.');
        }

        $downloadFilename = $this->sanitizeFilename($record->artifact_original_filename);

        $headers = [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => sprintf('attachment; filename="%s"', $downloadFilename),
            'Content-Length' => (string) $record->artifact_size_bytes,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
            'X-ACMS-Artifact-SHA256' => $record->artifact_sha256,
            'X-ACMS-Evidence-Classification' => $record->evidence_classification->value,
        ];

        return response()->stream(static function () use ($stream): void {
            try {
                fpassthru($stream);
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }
        }, 200, $headers);
    }

    private function safeErrorResponse(int $status, string $message): Response
    {
        return response($message, $status, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function deleteKeyQuietly(string $disk, string $storageKey): bool
    {
        try {
            $diskInstance = Storage::disk($disk);
            $deleted = $diskInstance->delete($storageKey);

            if ($deleted === false && $diskInstance->exists($storageKey)) {
                Log::error('Failed to clean up private historical COGS artifact.');

                return false;
            }

            return true;
        } catch (Throwable) {
            Log::error('Failed to clean up private historical COGS artifact.');

            return false;
        }
    }

    private function verifyStoredPdf(
        Filesystem $disk,
        string $storageKey,
        int $expectedSizeBytes,
        string $expectedSha256,
    ): void {
        if (! $disk->exists($storageKey)) {
            throw new HistoricalCogsStorageException('Stored historical COGS PDF does not exist.');
        }

        $stream = $disk->readStream($storageKey);

        if ($stream === null) {
            throw new HistoricalCogsStorageException('Unable to read stored historical COGS PDF.');
        }

        try {
            $hashContext = hash_init('sha256');
            $storedSize = 0;
            $prefix = '';

            while (! feof($stream)) {
                $chunk = fread($stream, 8192);

                if ($chunk === false) {
                    throw new HistoricalCogsStorageException('Failed reading stored historical COGS PDF.');
                }

                if ($chunk !== '') {
                    if (strlen($prefix) < 8) {
                        $prefix .= substr($chunk, 0, 8 - strlen($prefix));
                    }

                    $storedSize += strlen($chunk);
                    hash_update($hashContext, $chunk);
                }
            }

            $storedSha256 = strtolower(hash_final($hashContext));
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        if (
            ! str_starts_with($prefix, '%PDF-')
            || $storedSize !== $expectedSizeBytes
            || ! hash_equals(strtolower($expectedSha256), $storedSha256)
        ) {
            throw new HistoricalCogsStorageException('Stored historical COGS PDF failed integrity verification.');
        }
    }

    private function sanitizeFilename(string $filename): string
    {
        $base = basename($filename);
        $cleaned = preg_replace('/[^A-Za-z0-9._-]/', '-', $base);
        $trimmed = trim(is_string($cleaned) ? $cleaned : '', '.-');

        if ($trimmed === '') {
            return 'acms-historical-cogs-original.pdf';
        }

        if (! str_ends_with(strtolower($trimmed), '.pdf')) {
            $trimmed .= '.pdf';
        }

        return substr($trimmed, 0, 200);
    }
}
