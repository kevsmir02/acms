<?php

namespace App\Support\LegacyStaging;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class LegacyElectionArchiveStorage
{
    public const string SEALED_PREFIX = 'sealed/';

    public function diskName(): string
    {
        $disk = config('acms.legacy_election_archives.disk', 'legacy_election_archives');

        return is_string($disk) && $disk !== '' ? $disk : 'legacy_election_archives';
    }

    /**
     * @param  array<string, mixed>  $sealedPayload
     * @return array{disk: string, storage_key: string, sha256: string, size_bytes: int}
     */
    public function storeSealedBallotEvidence(
        string $datasetId,
        string $stableElectionKey,
        string $legacyBallotId,
        array $sealedPayload,
    ): array {
        $encoded = json_encode($sealedPayload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $sha256 = hash('sha256', $encoded);
        $sizeBytes = strlen($encoded);

        $datasetSlug = $this->sanitizeSegment($datasetId);
        $electionSlug = $this->sanitizeSegment($stableElectionKey);
        $ballotHash = substr(hash('sha256', $stableElectionKey.'|'.$legacyBallotId), 0, 16);
        $storageKey = sprintf(
            '%s%s/%s/ballot-%s-%s.json',
            self::SEALED_PREFIX,
            $datasetSlug,
            $electionSlug,
            $ballotHash,
            substr($sha256, 0, 16),
        );

        $diskName = $this->diskName();
        $disk = $this->disk($diskName);

        try {
            $written = $disk->put($storageKey, $encoded);
        } catch (Throwable $exception) {
            throw new RuntimeException('Unable to write sealed ballot evidence to restricted storage.', 0, $exception);
        }

        if ($written === false || ! $disk->exists($storageKey)) {
            throw new RuntimeException('Sealed ballot evidence storage verification failed.');
        }

        return [
            'disk' => $diskName,
            'storage_key' => $storageKey,
            'sha256' => $sha256,
            'size_bytes' => $sizeBytes,
        ];
    }

    public function verifySealedBallotEvidence(string $diskName, string $storageKey, string $expectedSha256): bool
    {
        if (! $this->isManagedStorageKey($storageKey)) {
            return false;
        }

        $disk = $this->disk($diskName);

        if (! $disk->exists($storageKey)) {
            return false;
        }

        $bytes = $disk->get($storageKey);

        return is_string($bytes) && hash('sha256', $bytes) === strtolower($expectedSha256);
    }

    /**
     * @param  list<array{disk: string, storage_key: string}>  $storedFiles
     */
    public function cleanupStoredFiles(array $storedFiles): void
    {
        foreach ($storedFiles as $file) {
            if (! $this->isManagedStorageKey($file['storage_key'])) {
                continue;
            }

            try {
                $disk = $this->disk($file['disk']);

                if ($disk->exists($file['storage_key'])) {
                    $disk->delete($file['storage_key']);
                }
            } catch (Throwable) {
            }
        }
    }

    public function isManagedStorageKey(string $storageKey): bool
    {
        if (! str_starts_with($storageKey, self::SEALED_PREFIX)) {
            return false;
        }

        if (str_contains($storageKey, '..') || str_contains($storageKey, '\\')) {
            return false;
        }

        $baseName = basename($storageKey);

        return $baseName !== '' && ! str_starts_with($baseName, '.');
    }

    private function disk(string $diskName): Filesystem
    {
        return Storage::disk($diskName);
    }

    private function sanitizeSegment(string $raw): string
    {
        $cleaned = preg_replace('/[^a-zA-Z0-9._-]+/', '-', trim($raw));
        $normalized = is_string($cleaned) ? trim($cleaned, '-.') : '';

        return $normalized !== '' ? strtolower($normalized) : 'archive';
    }
}
