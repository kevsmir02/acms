<?php

namespace App\Console\Commands;

use App\Enums\PmaFilingEvidenceMode;
use App\Models\PmaRemittanceFiling;
use App\Support\Pma\PmaRemittanceFilingArtifactStorage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ReconcilePmaFilingArtifactsCommand extends Command
{
    protected $signature = 'acms:pma-reconcile-artifacts
        {--dry-run : Report counts without deleting abandoned or orphaned private files}
        {--min-age-minutes=15 : Minimum file age in minutes before cleanup}';

    protected $description = 'Reconcile private PMA remittance filing artifacts and clean up abandoned interrupted uploads without logging sensitive filing details.';

    public function handle(PmaRemittanceFilingArtifactStorage $artifactStorage): int
    {
        if (! $artifactStorage->tryAcquireExclusiveLifecycleLock()) {
            $this->error('PMA filing artifact reconciliation skipped: active upload or reconciliation holds the artifact lifecycle lock.');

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

            PmaRemittanceFiling::query()
                ->where('evidence_mode', PmaFilingEvidenceMode::PrivateArtifact)
                ->whereNotNull('artifact_storage_key')
                ->select(['id', 'artifact_disk', 'artifact_storage_key'])
                ->chunkById(200, function ($filings) use ($diskName, $disk, &$committedKeys, &$missingCommittedCount): void {
                    foreach ($filings as $filing) {
                        $key = $filing->artifact_storage_key;

                        if (! is_string($key) || $key === '') {
                            continue;
                        }

                        $filingDisk = $filing->artifact_disk;

                        if ($filingDisk === $diskName) {
                            $committedKeys[$key] = true;

                            if (! $disk->exists($key)) {
                                $missingCommittedCount++;
                            }

                            continue;
                        }

                        if (! is_string($filingDisk) || $filingDisk === '' || ! Storage::disk($filingDisk)->exists($key)) {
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

                $isStaging = str_starts_with($fileKey, PmaRemittanceFilingArtifactStorage::STAGING_PREFIX);

                if ($minAgeMinutes > 0 && $disk->lastModified($fileKey) > $cutoffTimestamp) {
                    $skippedRecentCount++;

                    continue;
                }

                if (
                    ! $isStaging
                    && PmaRemittanceFiling::query()->where('artifact_storage_key', $fileKey)->exists()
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
                        Log::error('Failed to delete unreferenced PMA remittance filing artifact during reconciliation.');
                    } else {
                        $deletedCount++;
                    }
                } catch (Throwable) {
                    $failedDeleteCount++;
                    Log::error('Failed to delete unreferenced PMA remittance filing artifact during reconciliation.');
                }
            }

            $this->line(sprintf(
                'PMA filing artifact reconciliation summary: committed=%d, missing_committed=%d, abandoned_staging=%d, orphaned_unreferenced=%d, deleted=%d, failed_deletes=%d, skipped_recent=%d, dry_run=%s',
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
