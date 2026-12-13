<?php

namespace App\Console\Commands;

use App\Models\CogsCertificate;
use App\Support\Certificates\CogsCertificateArtifactStorage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ReconcileCogsCertificateArtifactsCommand extends Command
{
    protected $signature = 'acms:cogs-reconcile-artifacts
        {--dry-run : Report counts without deleting abandoned or orphaned private PDF files}
        {--min-age-minutes=15 : Minimum file age in minutes before cleanup}';

    protected $description = 'Reconcile private COGS certificate PDF artifacts and clean up abandoned or orphaned uncommitted files.';

    public function handle(CogsCertificateArtifactStorage $artifactStorage): int
    {
        if (! $artifactStorage->tryAcquireExclusiveLifecycleLock()) {
            $this->error('COGS certificate artifact reconciliation skipped: active issuance or reconciliation holds the artifact lifecycle lock.');

            return self::FAILURE;
        }

        try {
            $dryRun = (bool) $this->option('dry-run');
            $minAgeMinutes = max(0, (int) $this->option('min-age-minutes'));
            $cutoffTimestamp = now()->subMinutes($minAgeMinutes)->getTimestamp();

            $diskName = $artifactStorage->diskName();
            $disk = Storage::disk($diskName);

            /** @var array<string, true> $committedKeys */
            $committedKeys = [];
            $missingCommittedCount = 0;

            CogsCertificate::query()
                ->select(['id', 'artifact_disk', 'artifact_storage_key'])
                ->chunkById(200, function ($certificates) use ($diskName, $disk, &$committedKeys, &$missingCommittedCount): void {
                    foreach ($certificates as $certificate) {
                        $key = $certificate->artifact_storage_key;
                        $certDisk = $certificate->artifact_disk;

                        if ($certDisk === $diskName) {
                            $committedKeys[$key] = true;

                            if (! $disk->exists($key)) {
                                $missingCommittedCount++;
                            }

                            continue;
                        }

                        if (! Storage::disk($certDisk)->exists($key)) {
                            $missingCommittedCount++;
                        }
                    }
                });

            $abandonedStagingCount = 0;
            $orphanedArtifactCount = 0;
            $deletedCount = 0;
            $failedDeleteCount = 0;
            $skippedRecentCount = 0;

            foreach ($disk->allFiles() as $fileKey) {
                if (! $artifactStorage->isManagedArtifactKey($fileKey)) {
                    continue;
                }

                if (isset($committedKeys[$fileKey])) {
                    continue;
                }

                $isStaging = str_starts_with($fileKey, CogsCertificateArtifactStorage::STAGING_PREFIX);

                if ($minAgeMinutes > 0 && $disk->lastModified($fileKey) > $cutoffTimestamp) {
                    $skippedRecentCount++;

                    continue;
                }

                if (
                    ! $isStaging
                    && CogsCertificate::query()->where('artifact_storage_key', $fileKey)->exists()
                ) {
                    continue;
                }

                if ($isStaging) {
                    $abandonedStagingCount++;
                } else {
                    $orphanedArtifactCount++;
                }

                if ($dryRun) {
                    continue;
                }

                try {
                    $deleted = $disk->delete($fileKey);

                    if ($deleted === false && $disk->exists($fileKey)) {
                        $failedDeleteCount++;
                        Log::error('Failed to delete unreferenced COGS certificate artifact during reconciliation.');
                    } else {
                        $deletedCount++;
                    }
                } catch (Throwable) {
                    $failedDeleteCount++;
                    Log::error('Failed to delete unreferenced COGS certificate artifact during reconciliation.');
                }
            }

            $this->line(sprintf(
                'COGS certificate artifact reconciliation summary: committed=%d, missing_committed=%d, abandoned_staging=%d, orphaned_unreferenced=%d, deleted=%d, failed_deletes=%d, skipped_recent=%d, dry_run=%s',
                count($committedKeys),
                $missingCommittedCount,
                $abandonedStagingCount,
                $orphanedArtifactCount,
                $deletedCount,
                $failedDeleteCount,
                $skippedRecentCount,
                $dryRun ? 'true' : 'false',
            ));

            return ($missingCommittedCount > 0 || $failedDeleteCount > 0) ? self::FAILURE : self::SUCCESS;
        } finally {
            $artifactStorage->releaseExclusiveLifecycleLock();
        }
    }
}
