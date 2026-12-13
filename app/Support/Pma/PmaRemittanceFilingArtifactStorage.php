<?php

namespace App\Support\Pma;

use App\Enums\PmaFilingEvidenceMode;
use App\Models\PmaRemittanceFiling;
use finfo;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class PmaRemittanceFilingArtifactStorage
{
    public const string STAGING_PREFIX = 'staging/';

    public const string COMMITTED_PREFIX = 'committed/';

    public const string ARTIFACT_LIFECYCLE_LOCK_KEY = 'pma_remittance_filing_artifact_lifecycle';

    /** @var array<string, list<string>> */
    public const array ALLOWED_MIME_EXTENSIONS = [
        'application/pdf' => ['pdf'],
        'image/jpeg' => ['jpg', 'jpeg'],
        'image/png' => ['png'],
        'image/webp' => ['webp'],
        'text/csv' => ['csv'],
    ];

    /** @var array<string, string> */
    public const array CANONICAL_EXTENSIONS = [
        'application/pdf' => 'pdf',
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'text/csv' => 'csv',
    ];

    public function diskName(): string
    {
        $disk = config('acms.pma_remittance_filings.disk', 'pma_remittance_filings');

        return is_string($disk) && $disk !== '' ? $disk : 'pma_remittance_filings';
    }

    public function maxSizeBytes(): int
    {
        $configured = (int) config('acms.pma_remittance_filings.max_size_bytes', 15 * 1024 * 1024);

        return $configured > 0 ? $configured : 15 * 1024 * 1024;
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
            Log::warning('Unable to release shared PMA remittance filing artifact lifecycle lock.');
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
            Log::warning('Unable to release exclusive PMA remittance filing artifact lifecycle lock.');
        }
    }

    public function validate(UploadedFile $file, string $errorField = 'artifact_file'): ValidatedPmaFilingArtifact
    {
        if (! $file->isValid()) {
            throw ValidationException::withMessages([
                $errorField => 'The filing artifact failed to upload cleanly.',
            ]);
        }

        $realPath = $file->getRealPath();

        if (! is_string($realPath) || $realPath === '' || ! is_readable($realPath)) {
            throw ValidationException::withMessages([
                $errorField => 'The uploaded filing artifact could not be inspected.',
            ]);
        }

        $sizeBytes = filesize($realPath);

        if ($sizeBytes === false || $sizeBytes <= 0) {
            throw ValidationException::withMessages([
                $errorField => 'The uploaded filing artifact cannot be empty.',
            ]);
        }

        $maxSizeBytes = $this->maxSizeBytes();

        if ($sizeBytes > $maxSizeBytes) {
            throw ValidationException::withMessages([
                $errorField => sprintf(
                    'The filing artifact must not exceed %s.',
                    $this->formatByteLimit($maxSizeBytes),
                ),
            ]);
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $detectedMime = $finfo->file($realPath);
        $clientExtension = strtolower(trim($file->getClientOriginalExtension()));

        if ($detectedMime === 'text/plain' && $clientExtension === 'csv') {
            $detectedMime = 'text/csv';
        }

        if (! is_string($detectedMime) || ! isset(self::CANONICAL_EXTENSIONS[$detectedMime])) {
            throw ValidationException::withMessages([
                $errorField => 'Upload a valid PDF, JPEG, PNG, WebP, or CSV filing artifact.',
            ]);
        }

        $allowedExtensions = self::ALLOWED_MIME_EXTENSIONS[$detectedMime];

        if ($clientExtension !== '' && ! in_array($clientExtension, $allowedExtensions, true)) {
            throw ValidationException::withMessages([
                $errorField => 'The uploaded file extension does not match its detected file type.',
            ]);
        }

        if (! $this->verifyTrueContent($realPath, $detectedMime)) {
            throw ValidationException::withMessages([
                $errorField => 'The uploaded file content does not match a valid PDF, JPEG, PNG, WebP, or CSV file.',
            ]);
        }

        $sha256 = hash_file('sha256', $realPath);

        if (! is_string($sha256) || strlen($sha256) !== 64) {
            throw new RuntimeException('Unable to compute SHA-256 digest for PMA remittance filing artifact.');
        }

        $canonicalExtension = self::CANONICAL_EXTENSIONS[$detectedMime];

        return new ValidatedPmaFilingArtifact(
            sourcePath: $realPath,
            originalFilename: $this->sanitizeOriginalFilename($file->getClientOriginalName(), $canonicalExtension),
            mimeType: $detectedMime,
            canonicalExtension: $canonicalExtension,
            sizeBytes: $sizeBytes,
            sha256: strtolower($sha256),
        );
    }

    public function store(ValidatedPmaFilingArtifact $artifact): StoredPmaFilingArtifact
    {
        $staged = $this->stage($artifact);

        return $this->commitStaged($staged, $this->committedStorageKey($staged));
    }

    public function stage(ValidatedPmaFilingArtifact $artifact): StoredPmaFilingArtifact
    {
        $diskName = $this->diskName();
        $disk = Storage::disk($diskName);
        $storageKey = sprintf('%s%s.%s', self::STAGING_PREFIX, Str::uuid()->toString(), $artifact->canonicalExtension);

        $stream = fopen($artifact->sourcePath, 'rb');

        if ($stream === false) {
            throw new RuntimeException('Unable to read validated PMA remittance filing artifact.');
        }

        try {
            $written = $disk->put($storageKey, $stream, [
                'visibility' => 'private',
            ]);
        } catch (Throwable) {
            $this->deleteKeyQuietly($diskName, $storageKey);

            throw new RuntimeException('Unable to write PMA remittance filing artifact to private storage.');
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        if ($written === false) {
            $this->deleteKeyQuietly($diskName, $storageKey);

            throw new RuntimeException('Unable to write PMA remittance filing artifact to private storage.');
        }

        $staged = new StoredPmaFilingArtifact(
            disk: $diskName,
            storageKey: $storageKey,
            originalFilename: $artifact->originalFilename,
            mimeType: $artifact->mimeType,
            sizeBytes: $artifact->sizeBytes,
            sha256: $artifact->sha256,
        );

        try {
            $this->verifyStoredArtifact($disk, $storageKey, $artifact->sizeBytes, $artifact->sha256);
        } catch (Throwable) {
            $this->deleteQuietly($staged);

            throw new RuntimeException('Stored PMA remittance filing artifact failed integrity verification.');
        }

        return $staged;
    }

    public function committedStorageKey(StoredPmaFilingArtifact $staged): string
    {
        return self::COMMITTED_PREFIX.basename($staged->storageKey);
    }

    public function commitStaged(StoredPmaFilingArtifact $staged, string $committedKey): StoredPmaFilingArtifact
    {
        $disk = Storage::disk($staged->disk);

        try {
            $moved = $disk->move($staged->storageKey, $committedKey);

            if ($moved === false) {
                throw new RuntimeException('Unable to finalize PMA remittance filing artifact in private storage.');
            }

            if ($disk->setVisibility($committedKey, 'private') === false) {
                throw new RuntimeException('Unable to set private visibility on finalized PMA remittance filing artifact.');
            }

            $this->verifyStoredArtifact($disk, $committedKey, $staged->sizeBytes, $staged->sha256);
        } catch (Throwable) {
            $this->deleteKeyQuietly($staged->disk, $staged->storageKey);
            $this->deleteKeyQuietly($staged->disk, $committedKey);

            throw new RuntimeException('Unable to finalize PMA remittance filing artifact in private storage.');
        }

        return new StoredPmaFilingArtifact(
            disk: $staged->disk,
            storageKey: $committedKey,
            originalFilename: $staged->originalFilename,
            mimeType: $staged->mimeType,
            sizeBytes: $staged->sizeBytes,
            sha256: $staged->sha256,
        );
    }

    public function deleteQuietly(StoredPmaFilingArtifact $stored): bool
    {
        return $this->deleteKeyQuietly($stored->disk, $stored->storageKey);
    }

    public function deleteKeyQuietly(string $disk, string $storageKey): bool
    {
        try {
            $diskInstance = Storage::disk($disk);
            $deleted = $diskInstance->delete($storageKey);

            if ($deleted === false && $diskInstance->exists($storageKey)) {
                Log::error('Failed to clean up private PMA remittance filing artifact.');

                return false;
            }

            return true;
        } catch (Throwable) {
            Log::error('Failed to clean up private PMA remittance filing artifact.');

            return false;
        }
    }

    public function streamResponse(PmaRemittanceFiling $filing): StreamedResponse
    {
        if (
            $filing->evidence_mode !== PmaFilingEvidenceMode::PrivateArtifact
            || $filing->artifact_disk === null
            || $filing->artifact_storage_key === null
            || $filing->artifact_mime_type === null
        ) {
            abort(404);
        }

        $disk = Storage::disk($filing->artifact_disk);

        if (! $disk->exists($filing->artifact_storage_key)) {
            abort(404);
        }

        if ($filing->artifact_size_bytes !== null && $filing->artifact_sha256 !== null) {
            try {
                $this->verifyStoredArtifact(
                    $disk,
                    $filing->artifact_storage_key,
                    $filing->artifact_size_bytes,
                    $filing->artifact_sha256,
                );
            } catch (Throwable) {
                Log::error('Private PMA remittance filing artifact failed integrity verification on retrieval.');
                abort(409, 'Preserved PMA remittance filing artifact failed integrity verification.');
            }
        }

        $stream = $disk->readStream($filing->artifact_storage_key);

        if ($stream === null) {
            abort(404);
        }

        $extension = self::CANONICAL_EXTENSIONS[$filing->artifact_mime_type] ?? 'bin';
        $headers = [
            'Content-Type' => $filing->artifact_mime_type,
            'Content-Disposition' => sprintf(
                'attachment; filename="pma-remittance-filing-%d.%s"',
                $filing->id,
                $extension,
            ),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ];

        if ($filing->artifact_size_bytes !== null && $filing->artifact_size_bytes > 0) {
            $headers['Content-Length'] = (string) $filing->artifact_size_bytes;
        }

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

    private function verifyStoredArtifact(
        Filesystem $disk,
        string $storageKey,
        int $expectedSizeBytes,
        string $expectedSha256,
    ): void {
        $verificationStream = $disk->readStream($storageKey);

        if ($verificationStream === null) {
            throw new RuntimeException('Unable to read back stored PMA remittance filing artifact for verification.');
        }

        try {
            $hashContext = hash_init('sha256');
            $storedSize = 0;

            while (! feof($verificationStream)) {
                $chunk = fread($verificationStream, 8192);

                if ($chunk === false) {
                    throw new RuntimeException('Failed reading stored PMA remittance filing artifact.');
                }

                if ($chunk !== '') {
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

        if ($storedSize !== $expectedSizeBytes || ! hash_equals($expectedSha256, $storedSha256)) {
            throw new RuntimeException('Stored PMA remittance filing artifact failed integrity verification.');
        }
    }

    private function verifyTrueContent(string $realPath, string $detectedMime): bool
    {
        if ($detectedMime === 'text/csv') {
            $content = file_get_contents($realPath);

            if (! is_string($content) || trim($content) === '' || str_contains($content, "\0")) {
                return false;
            }

            return mb_check_encoding($content, 'UTF-8');
        }

        $handle = fopen($realPath, 'rb');

        if ($handle === false) {
            return false;
        }

        try {
            $header = fread($handle, 16);
        } finally {
            fclose($handle);
        }

        if (! is_string($header) || $header === '') {
            return false;
        }

        if ($detectedMime === 'application/pdf') {
            return str_starts_with($header, '%PDF-');
        }

        $imageInfo = @getimagesize($realPath);

        if ($imageInfo === false) {
            return false;
        }

        return match ($detectedMime) {
            'image/jpeg' => str_starts_with($header, "\xFF\xD8\xFF") && $imageInfo[2] === IMAGETYPE_JPEG,
            'image/png' => str_starts_with($header, "\x89PNG\r\n\x1A\n") && $imageInfo[2] === IMAGETYPE_PNG,
            'image/webp' => str_starts_with($header, 'RIFF')
                && strlen($header) >= 12
                && substr($header, 8, 4) === 'WEBP'
                && $imageInfo[2] === IMAGETYPE_WEBP,
            default => false,
        };
    }

    private function sanitizeOriginalFilename(string $originalName, string $canonicalExtension): string
    {
        $base = basename($originalName);
        $cleaned = preg_replace('/[\x00-\x1F\x7F]/u', '', $base);
        $trimmed = trim(is_string($cleaned) ? $cleaned : '');

        if ($trimmed === '') {
            return 'filing.'.$canonicalExtension;
        }

        return mb_substr($trimmed, 0, 255);
    }

    private function formatByteLimit(int $bytes): string
    {
        if ($bytes >= 1024 * 1024 && $bytes % (1024 * 1024) === 0) {
            return sprintf('%d MB', intdiv($bytes, 1024 * 1024));
        }

        if ($bytes >= 1024) {
            return sprintf('%d KB', intdiv($bytes, 1024));
        }

        return sprintf('%d bytes', $bytes);
    }
}
