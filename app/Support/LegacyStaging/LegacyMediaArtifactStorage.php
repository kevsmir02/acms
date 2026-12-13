<?php

namespace App\Support\LegacyStaging;

use App\Enums\LegacyMediaCategory;
use App\Enums\LegacyMediaDisposition;
use App\Models\LegacyMediaArtifact;
use Carbon\CarbonImmutable;
use finfo;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class LegacyMediaArtifactStorage
{
    public const string RECOVERED_PREFIX = 'recovered/';

    public const string RESTRICTED_PREFIX = 'restricted/';

    /** @var array<string, list<string>> */
    public const array ALLOWED_MIME_EXTENSIONS = [
        'image/jpeg' => ['jpg', 'jpeg'],
        'image/png' => ['png'],
        'image/webp' => ['webp'],
        'image/gif' => ['gif'],
        'application/pdf' => ['pdf'],
    ];

    /** @var array<string, string> */
    public const array CANONICAL_EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
        'application/pdf' => 'pdf',
    ];

    public function diskName(): string
    {
        $disk = config('acms.legacy_media.disk', 'legacy_media');

        return is_string($disk) && $disk !== '' ? $disk : 'legacy_media';
    }

    public function maxSizeBytes(): int
    {
        $configured = (int) config('acms.legacy_media.max_size_bytes', 10 * 1024 * 1024);

        return $configured > 0 ? $configured : 10 * 1024 * 1024;
    }

    public function isManagedStorageKey(string $storageKey): bool
    {
        if (
            ! str_starts_with($storageKey, self::RECOVERED_PREFIX)
            && ! str_starts_with($storageKey, self::RESTRICTED_PREFIX)
        ) {
            return false;
        }

        if (str_contains($storageKey, '..') || str_contains($storageKey, '\\')) {
            return false;
        }

        $baseName = basename($storageKey);

        return $baseName !== '' && ! str_starts_with($baseName, '.');
    }

    public function inspectSourceFile(
        string $absolutePath,
        LegacyMediaCategory $category,
        string $originalBasename,
        ?string $expectedSha256,
    ): InspectedLegacyMediaFile {
        if (! file_exists($absolutePath) || ! is_file($absolutePath) || ! is_readable($absolutePath)) {
            return new InspectedLegacyMediaFile(
                status: 'absent',
                reasonCode: 'source_original_absent',
                reasonSummary: 'Declared source media original is absent from the authorized synthetic media directory.',
            );
        }

        $sizeBytes = filesize($absolutePath);

        if ($sizeBytes === false || $sizeBytes <= 0) {
            return new InspectedLegacyMediaFile(
                status: 'corrupt',
                reasonCode: 'empty_payload',
                reasonSummary: 'Source media payload is empty (0 bytes) and was rejected.',
            );
        }

        if ($sizeBytes > $this->maxSizeBytes()) {
            return new InspectedLegacyMediaFile(
                status: 'corrupt',
                reasonCode: 'oversized_payload',
                reasonSummary: 'Source media payload exceeds the configured maximum size limit and was rejected.',
            );
        }

        $actualSha256 = hash_file('sha256', $absolutePath);

        if (! is_string($actualSha256) || strlen($actualSha256) !== 64) {
            return new InspectedLegacyMediaFile(
                status: 'corrupt',
                reasonCode: 'digest_computation_failed',
                reasonSummary: 'Unable to compute SHA-256 digest for source media payload.',
            );
        }

        $actualSha256 = strtolower($actualSha256);

        if ($expectedSha256 !== null && ! hash_equals(strtolower($expectedSha256), $actualSha256)) {
            return new InspectedLegacyMediaFile(
                status: 'corrupt',
                reasonCode: 'sha256_mismatch',
                reasonSummary: 'Source media SHA-256 digest does not match the manifest expected digest.',
                actualSha256: $actualSha256,
            );
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $detectedMime = $finfo->file($absolutePath);

        if (! is_string($detectedMime) || ! in_array($detectedMime, $category->allowedMimeTypes(), true)) {
            return new InspectedLegacyMediaFile(
                status: 'corrupt',
                reasonCode: 'unsupported_or_invalid_mime',
                reasonSummary: sprintf(
                    'Detected payload MIME type "%s" is not valid for legacy %s recovery.',
                    is_string($detectedMime) ? $detectedMime : 'unknown',
                    $category->value,
                ),
                actualSha256: $actualSha256,
            );
        }

        if (! $this->verifyFileTrueContent($absolutePath, $detectedMime)) {
            return new InspectedLegacyMediaFile(
                status: 'corrupt',
                reasonCode: 'invalid_binary_signature',
                reasonSummary: sprintf(
                    'Payload bytes failed binary signature verification for detected type %s.',
                    $detectedMime,
                ),
                actualSha256: $actualSha256,
            );
        }

        $extension = strtolower(trim(pathinfo($originalBasename, PATHINFO_EXTENSION)));
        $allowedExtensions = self::ALLOWED_MIME_EXTENSIONS[$detectedMime] ?? [];

        if ($extension !== '' && ! in_array($extension, $allowedExtensions, true)) {
            return new InspectedLegacyMediaFile(
                status: 'corrupt',
                reasonCode: 'extension_mime_mismatch',
                reasonSummary: sprintf(
                    'Filename extension ".%s" does not match verified binary type %s.',
                    $extension,
                    $detectedMime,
                ),
                actualSha256: $actualSha256,
            );
        }

        return new InspectedLegacyMediaFile(
            status: 'valid',
            reasonCode: null,
            reasonSummary: 'Source payload verified for integrity, MIME type, and binary signature.',
            mimeType: $detectedMime,
            canonicalExtension: self::CANONICAL_EXTENSIONS[$detectedMime],
            sizeBytes: $sizeBytes,
            actualSha256: $actualSha256,
        );
    }

    public function storeVerified(
        string $sourceAbsolutePath,
        InspectedLegacyMediaFile $inspected,
        LegacyMediaCategory $category,
        bool $isRestricted,
    ): StoredLegacyMediaFile {
        if (
            ! $inspected->isValid()
            || $inspected->mimeType === null
            || $inspected->canonicalExtension === null
            || $inspected->sizeBytes === null
            || $inspected->actualSha256 === null
        ) {
            throw new RuntimeException('Cannot store unverified legacy media payload.');
        }

        $diskName = $this->diskName();
        $disk = Storage::disk($diskName);
        $prefix = $isRestricted ? self::RESTRICTED_PREFIX : self::RECOVERED_PREFIX;
        $storageKey = sprintf(
            '%s%s/%s.%s',
            $prefix,
            $category->value,
            Str::uuid()->toString(),
            $inspected->canonicalExtension,
        );

        $stream = fopen($sourceAbsolutePath, 'rb');

        if ($stream === false) {
            throw new RuntimeException('Unable to open verified source media file for private archiving.');
        }

        try {
            $written = $disk->put($storageKey, $stream, [
                'visibility' => 'private',
            ]);
        } finally {
            fclose($stream);
        }

        if ($written === false) {
            $this->deleteKeyQuietly($diskName, $storageKey);

            throw new RuntimeException('Unable to write verified legacy media file to private storage.');
        }

        if (! $this->verifyStoredStream($disk, $storageKey, $inspected->mimeType, $inspected->sizeBytes, $inspected->actualSha256)) {
            $this->deleteKeyQuietly($diskName, $storageKey);

            throw new RuntimeException('Archived legacy media file failed read-back integrity verification.');
        }

        return new StoredLegacyMediaFile(
            disk: $diskName,
            storageKey: $storageKey,
            mimeType: $inspected->mimeType,
            sizeBytes: $inspected->sizeBytes,
            sha256: $inspected->actualSha256,
            verifiedAtUtc: CarbonImmutable::now('UTC'),
        );
    }

    public function deleteKeyQuietly(string $diskName, string $storageKey): void
    {
        try {
            Storage::disk($diskName)->delete($storageKey);
        } catch (Throwable) {
            Log::error('Failed to clean up private legacy media artifact.');
        }
    }

    public function verifyStoredIntegrity(LegacyMediaArtifact $artifact): bool
    {
        if (
            $artifact->storage_disk === null
            || $artifact->storage_key === null
            || $artifact->detected_mime_type === null
            || $artifact->size_bytes === null
            || $artifact->size_bytes <= 0
            || $artifact->actual_sha256 === null
            || ! $this->isManagedStorageKey($artifact->storage_key)
        ) {
            return false;
        }

        try {
            $disk = Storage::disk($artifact->storage_disk);

            return $this->verifyStoredStream(
                $disk,
                $artifact->storage_key,
                $artifact->detected_mime_type,
                $artifact->size_bytes,
                $artifact->actual_sha256,
            );
        } catch (Throwable) {
            return false;
        }
    }

    public function streamResponse(LegacyMediaArtifact $artifact, bool $download = false): StreamedResponse
    {
        if (
            $artifact->disposition !== LegacyMediaDisposition::Recovered
            || $artifact->is_restricted
            || $artifact->owner_member_id === null
            || ! $artifact->ownerMember()->exists()
        ) {
            abort(403);
        }

        if (
            trim($artifact->legacy_source_dataset) === ''
            || trim($artifact->source_relative_path) === ''
            || trim($artifact->source_version) === ''
            || $artifact->content_version < 1
            || $artifact->storage_disk === null
            || $artifact->storage_key === null
            || $artifact->detected_mime_type === null
            || $artifact->size_bytes === null
            || $artifact->actual_sha256 === null
            || ! str_starts_with($artifact->storage_key, self::RECOVERED_PREFIX)
            || ! $this->isManagedStorageKey($artifact->storage_key)
        ) {
            abort(404);
        }

        if (! $this->verifyStoredIntegrity($artifact)) {
            Log::warning('Verified private legacy media artifact is missing or failed integrity verification during retrieval.', [
                'artifact_id' => $artifact->id,
                'dataset' => $artifact->legacy_source_dataset,
            ]);

            abort(404);
        }

        $disk = Storage::disk($artifact->storage_disk);
        $stream = $disk->readStream($artifact->storage_key);

        if ($stream === null) {
            abort(404);
        }

        $downloadName = $this->buildDownloadFilename($artifact);
        $dispositionMode = $download ? 'attachment' : 'inline';

        $headers = [
            'Content-Type' => $artifact->detected_mime_type,
            'Content-Disposition' => sprintf('%s; filename="%s"', $dispositionMode, $downloadName),
            'Content-Length' => (string) $artifact->size_bytes,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
            'X-ACMS-Media-SHA256' => $artifact->actual_sha256,
            'X-ACMS-Media-Version' => sprintf('v%d', $artifact->content_version),
            'X-ACMS-Media-Source-Version' => $artifact->source_version,
            'X-ACMS-Media-Read-Only' => $artifact->is_historical_read_only ? 'true' : 'false',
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

    private function verifyFileTrueContent(string $realPath, string $detectedMime): bool
    {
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
            if (! str_starts_with($header, '%PDF-')) {
                return false;
            }

            $raw = file_get_contents($realPath);

            return is_string($raw) && str_contains($raw, '%%EOF');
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
            'image/gif' => (str_starts_with($header, 'GIF87a') || str_starts_with($header, 'GIF89a'))
                && $imageInfo[2] === IMAGETYPE_GIF,
            default => false,
        };
    }

    private function verifyStoredStream(
        Filesystem $disk,
        string $storageKey,
        string $expectedMime,
        int $expectedSizeBytes,
        string $expectedSha256,
    ): bool {
        if (! $disk->exists($storageKey)) {
            return false;
        }

        $stream = $disk->readStream($storageKey);

        if ($stream === null) {
            return false;
        }

        try {
            $hashContext = hash_init('sha256');
            $storedSize = 0;
            $prefix = '';

            while (! feof($stream)) {
                $chunk = fread($stream, 8192);

                if ($chunk === false) {
                    return false;
                }

                if ($chunk !== '') {
                    if (strlen($prefix) < 16) {
                        $prefix .= substr($chunk, 0, 16 - strlen($prefix));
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

        if ($storedSize !== $expectedSizeBytes || ! hash_equals(strtolower($expectedSha256), $storedSha256)) {
            return false;
        }

        return match ($expectedMime) {
            'application/pdf' => str_starts_with($prefix, '%PDF-'),
            'image/jpeg' => str_starts_with($prefix, "\xFF\xD8\xFF"),
            'image/png' => str_starts_with($prefix, "\x89PNG\r\n\x1A\n"),
            'image/webp' => str_starts_with($prefix, 'RIFF') && strlen($prefix) >= 12 && substr($prefix, 8, 4) === 'WEBP',
            'image/gif' => str_starts_with($prefix, 'GIF87a') || str_starts_with($prefix, 'GIF89a'),
            default => false,
        };
    }

    private function buildDownloadFilename(LegacyMediaArtifact $artifact): string
    {
        $extension = self::CANONICAL_EXTENSIONS[$artifact->detected_mime_type ?? ''] ?? 'bin';
        $stem = pathinfo($artifact->original_basename, PATHINFO_FILENAME);
        $cleanedStem = preg_replace('/[^A-Za-z0-9._-]/', '-', $stem);
        $trimmedStem = trim(is_string($cleanedStem) ? $cleanedStem : '', '.-');

        if ($trimmedStem === '') {
            $trimmedStem = sprintf('legacy-%s-%d', $artifact->media_category->value, $artifact->id);
        }

        return substr(sprintf('%s-v%d.%s', $trimmedStem, $artifact->content_version, $extension), 0, 200);
    }
}
