<?php

namespace App\Support\Certificates;

use App\Models\CogsCertificate;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class CogsCertificateArtifactStorage
{
    public const string STAGING_PREFIX = 'staging/';

    public const string COMMITTED_PREFIX = 'committed/';

    public const string ARTIFACT_LIFECYCLE_LOCK_KEY = 'cogs_certificate_artifact_lifecycle';

    public function diskName(): string
    {
        $disk = config('acms.cogs_certificates.disk', 'cogs_certificates');

        return is_string($disk) && $disk !== '' ? $disk : 'cogs_certificates';
    }

    public function maxSizeBytes(): int
    {
        $configured = (int) config('acms.cogs_certificates.max_size_bytes', 5 * 1024 * 1024);

        return $configured > 0 ? $configured : 5 * 1024 * 1024;
    }

    public function isManagedArtifactKey(string $storageKey): bool
    {
        if (
            ! str_starts_with($storageKey, self::STAGING_PREFIX)
            && ! str_starts_with($storageKey, self::COMMITTED_PREFIX)
        ) {
            return false;
        }

        $baseName = basename($storageKey);

        return $baseName !== '' && ! str_starts_with($baseName, '.');
    }

    public function acquireSharedLifecycleLock(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('SELECT pg_advisory_lock_shared(hashtextextended(?, 0))', [
            self::ARTIFACT_LIFECYCLE_LOCK_KEY,
        ]);
    }

    public function releaseSharedLifecycleLock(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        try {
            DB::statement('SELECT pg_advisory_unlock_shared(hashtextextended(?, 0))', [
                self::ARTIFACT_LIFECYCLE_LOCK_KEY,
            ]);
        } catch (Throwable) {
            Log::warning('Unable to release shared COGS certificate artifact lifecycle lock.');
        }
    }

    public function tryAcquireExclusiveLifecycleLock(): bool
    {
        if (DB::getDriverName() !== 'pgsql') {
            return true;
        }

        $row = DB::selectOne('SELECT pg_try_advisory_lock(hashtextextended(?, 0)) AS acquired', [
            self::ARTIFACT_LIFECYCLE_LOCK_KEY,
        ]);

        return is_object($row) && property_exists($row, 'acquired') && (bool) $row->acquired;
    }

    public function releaseExclusiveLifecycleLock(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        try {
            DB::statement('SELECT pg_advisory_unlock(hashtextextended(?, 0))', [
                self::ARTIFACT_LIFECYCLE_LOCK_KEY,
            ]);
        } catch (Throwable) {
            Log::warning('Unable to release exclusive COGS certificate artifact lifecycle lock.');
        }
    }

    public function stagePdf(string $pdfBytes, string $filename): StoredCogsCertificateArtifact
    {
        $sizeBytes = strlen($pdfBytes);

        if ($sizeBytes <= 0 || $sizeBytes > $this->maxSizeBytes()) {
            throw new CogsCertificateStorageException('Generated COGS PDF size is outside allowed bounds.');
        }

        if (! str_starts_with($pdfBytes, '%PDF-') || ! str_contains($pdfBytes, '%%EOF')) {
            throw new CogsCertificateStorageException('Generated COGS artifact is not a valid PDF document.');
        }

        $expectedSha256 = strtolower(hash('sha256', $pdfBytes));
        $diskName = $this->diskName();
        $disk = Storage::disk($diskName);
        $storageKey = sprintf('%s%s.pdf', self::STAGING_PREFIX, Str::uuid()->toString());

        try {
            $written = $disk->put($storageKey, $pdfBytes, [
                'visibility' => 'private',
            ]);
        } catch (Throwable) {
            $this->deleteKeyQuietly($diskName, $storageKey);

            throw new CogsCertificateStorageException('Unable to write COGS certificate PDF to private storage.');
        }

        if ($written === false) {
            $this->deleteKeyQuietly($diskName, $storageKey);

            throw new CogsCertificateStorageException('Unable to write COGS certificate PDF to private storage.');
        }

        try {
            $this->verifyStoredPdf($disk, $storageKey, $sizeBytes, $expectedSha256);
        } catch (Throwable) {
            $this->deleteKeyQuietly($diskName, $storageKey);

            throw new CogsCertificateStorageException('Stored COGS certificate PDF failed integrity verification.');
        }

        return new StoredCogsCertificateArtifact(
            disk: $diskName,
            storageKey: $storageKey,
            filename: $this->sanitizeFilename($filename),
            mimeType: 'application/pdf',
            sizeBytes: $sizeBytes,
            sha256: $expectedSha256,
            verifiedAtUtc: CarbonImmutable::now('UTC'),
        );
    }

    public function committedStorageKey(StoredCogsCertificateArtifact $staged): string
    {
        return self::COMMITTED_PREFIX.basename($staged->storageKey);
    }

    public function commitStaged(
        StoredCogsCertificateArtifact $staged,
        string $committedKey,
    ): StoredCogsCertificateArtifact {
        $disk = Storage::disk($staged->disk);

        try {
            $moved = $disk->move($staged->storageKey, $committedKey);

            if ($moved === false) {
                throw new CogsCertificateStorageException('Unable to finalize COGS certificate PDF in private storage.');
            }

            if ($disk->setVisibility($committedKey, 'private') === false) {
                throw new CogsCertificateStorageException('Unable to set private visibility on finalized COGS certificate PDF.');
            }

            $this->verifyStoredPdf($disk, $committedKey, $staged->sizeBytes, $staged->sha256);
        } catch (Throwable) {
            $this->deleteKeyQuietly($staged->disk, $staged->storageKey);
            $this->deleteKeyQuietly($staged->disk, $committedKey);

            throw new CogsCertificateStorageException('Unable to finalize COGS certificate PDF in private storage.');
        }

        return new StoredCogsCertificateArtifact(
            disk: $staged->disk,
            storageKey: $committedKey,
            filename: $staged->filename,
            mimeType: $staged->mimeType,
            sizeBytes: $staged->sizeBytes,
            sha256: $staged->sha256,
            verifiedAtUtc: CarbonImmutable::now('UTC'),
        );
    }

    public function existsForCertificate(CogsCertificate $certificate): bool
    {
        try {
            $disk = Storage::disk($certificate->artifact_disk);

            if (! $disk->exists($certificate->artifact_storage_key)) {
                return false;
            }

            $this->verifyStoredPdf(
                $disk,
                $certificate->artifact_storage_key,
                $certificate->artifact_size_bytes,
                $certificate->artifact_sha256,
            );

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    public function deleteQuietly(StoredCogsCertificateArtifact $stored): bool
    {
        return $this->deleteKeyQuietly($stored->disk, $stored->storageKey);
    }

    public function deleteKeyQuietly(string $disk, string $storageKey): bool
    {
        try {
            $diskInstance = Storage::disk($disk);
            $deleted = $diskInstance->delete($storageKey);

            if ($deleted === false && $diskInstance->exists($storageKey)) {
                Log::error('Failed to clean up private COGS certificate artifact.');

                return false;
            }

            return true;
        } catch (Throwable) {
            Log::error('Failed to clean up private COGS certificate artifact.');

            return false;
        }
    }

    public function streamResponse(CogsCertificate $certificate): StreamedResponse
    {
        $disk = Storage::disk($certificate->artifact_disk);

        if (! $disk->exists($certificate->artifact_storage_key)) {
            abort(404);
        }

        $stream = $disk->readStream($certificate->artifact_storage_key);

        if ($stream === null) {
            abort(404);
        }

        $downloadFilename = $this->sanitizeFilename($certificate->artifact_filename);

        $headers = [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => sprintf('attachment; filename="%s"', $downloadFilename),
            'Content-Length' => (string) $certificate->artifact_size_bytes,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
            'X-ACMS-Artifact-SHA256' => $certificate->artifact_sha256,
            'X-ACMS-Certificate-Version' => (string) $certificate->version_number,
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

    private function verifyStoredPdf(
        Filesystem $disk,
        string $storageKey,
        int $expectedSizeBytes,
        string $expectedSha256,
    ): void {
        if (! $disk->exists($storageKey)) {
            throw new CogsCertificateStorageException('Stored COGS certificate PDF does not exist.');
        }

        $verificationStream = $disk->readStream($storageKey);

        if ($verificationStream === null) {
            throw new CogsCertificateStorageException('Unable to read back stored COGS certificate PDF for verification.');
        }

        try {
            $hashContext = hash_init('sha256');
            $storedSize = 0;
            $prefix = '';

            while (! feof($verificationStream)) {
                $chunk = fread($verificationStream, 8192);

                if ($chunk === false) {
                    throw new CogsCertificateStorageException('Failed reading stored COGS certificate PDF.');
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
            if (is_resource($verificationStream)) {
                fclose($verificationStream);
            }
        }

        if (
            ! str_starts_with($prefix, '%PDF-')
            || $storedSize !== $expectedSizeBytes
            || ! hash_equals(strtolower($expectedSha256), $storedSha256)
        ) {
            throw new CogsCertificateStorageException('Stored COGS certificate PDF failed integrity verification.');
        }
    }

    private function sanitizeFilename(string $filename): string
    {
        $base = basename($filename);
        $cleaned = preg_replace('/[^A-Za-z0-9._-]/', '-', $base);
        $trimmed = trim(is_string($cleaned) ? $cleaned : '', '.-');

        if ($trimmed === '') {
            return 'acms-cogs-synthetic-specimen.pdf';
        }

        if (! str_ends_with(strtolower($trimmed), '.pdf')) {
            $trimmed .= '.pdf';
        }

        return substr($trimmed, 0, 200);
    }
}
