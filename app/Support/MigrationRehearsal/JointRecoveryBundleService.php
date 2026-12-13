<?php

namespace App\Support\MigrationRehearsal;

use App\Enums\LegacyMediaDisposition;
use App\Models\ConfirmedPayment;
use App\Models\HistoricalCogsRecord;
use App\Models\LegacyElectionArchive;
use App\Models\LegacyElectionArchiveBallotEvidence;
use App\Models\LegacyMediaArtifact;
use App\Models\Member;
use App\Models\MigrationRecoveryRehearsal;
use App\Models\MigrationRehearsalRun;
use App\Models\MigrationSourceFreeze;
use App\Models\Obligation;
use App\Models\PaymentAllocation;
use App\Models\PaymentSubmission;
use App\Models\User;
use App\Support\Money\MoneyTotal;
use App\Support\SyntheticFixtures\SyntheticFixtureSeeder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class JointRecoveryBundleService
{
    /** @var list<string> */
    private const array EXCLUDED_TABLES = [
        'migrations',
        'sessions',
        'cache',
        'cache_locks',
        'jobs',
        'job_batches',
        'failed_jobs',
        'migration_recovery_rehearsals',
    ];

    /** @var array<string, list<string>> */
    private const array CYCLE_BREAKER_NULLABLE_COLUMNS = [
        'users' => ['member_id'],
        'legacy_identity_candidates' => ['active_decision_id', 'pending_review_decision_id'],
    ];

    /**
     * @return array{
     *     bundleDisk: string,
     *     bundleDirectory: string,
     *     bundleManifestSha256: string,
     *     databaseSnapshotSha256: string,
     *     privateObjectsCount: int,
     *     privateObjectsTotalBytes: int,
     *     captureDurationMs: int,
     *     preBackupVerification: array<string, mixed>,
     * }
     */
    public function captureBundle(
        string $connectionName,
        string $recoveryKey,
        string $datasetId,
        ?int $rehearsalRunId,
    ): array {
        $startedNs = hrtime(true);
        $bundleDisk = $this->bundleDiskName();
        $bundleDirectory = 'bundles/'.$recoveryKey;
        $bundleStorage = Storage::disk($bundleDisk);

        $snapshotPayload = $this->captureDatabaseSnapshot($connectionName);
        $databaseJson = json_encode($snapshotPayload, JSON_THROW_ON_ERROR);
        $databaseSha256 = strtolower(hash('sha256', $databaseJson));
        $databaseSnapshotRelativePath = $bundleDirectory.'/database-snapshot.json';

        $bundleStorage->put($databaseSnapshotRelativePath, $databaseJson);

        $privateDisks = $this->privateObjectDiskNames();
        $privateObjects = [];
        $totalBytes = 0;

        foreach ($privateDisks as $diskName) {
            $sourceDisk = Storage::disk($diskName);
            $files = $sourceDisk->allFiles();
            sort($files);

            foreach ($files as $relativePath) {
                $bytes = $sourceDisk->get($relativePath);

                if (! is_string($bytes)) {
                    throw new MigrationRehearsalGuardException(
                        sprintf('Joint recovery capture failed: unable to read object "%s" on disk "%s".', $relativePath, $diskName),
                    );
                }

                $sha256 = strtolower(hash('sha256', $bytes));
                $sizeBytes = strlen($bytes);
                $bundleObjectPath = $bundleDirectory.'/objects/'.$diskName.'/'.$relativePath;

                $bundleStorage->put($bundleObjectPath, $bytes);

                $privateObjects[] = [
                    'disk' => $diskName,
                    'path' => $relativePath,
                    'bundlePath' => $bundleObjectPath,
                    'sizeBytes' => $sizeBytes,
                    'sha256' => $sha256,
                ];
                $totalBytes += $sizeBytes;
            }
        }

        $preBackupVerification = $this->captureVerificationSnapshot($connectionName);

        $manifestPayload = [
            'formatVersion' => 'acms-joint-recovery-v1',
            'recoveryKey' => $recoveryKey,
            'datasetId' => $datasetId,
            'rehearsalRunId' => $rehearsalRunId,
            'capturedAt' => CarbonImmutable::now('UTC')->toIso8601String(),
            'databaseSnapshotFile' => 'database-snapshot.json',
            'databaseSnapshotSha256' => $databaseSha256,
            'tableOrder' => $snapshotPayload['tableOrder'],
            'tableRowCounts' => $snapshotPayload['tableRowCounts'],
            'privateObjectDisks' => $privateDisks,
            'privateObjects' => $privateObjects,
            'preBackupVerification' => $preBackupVerification,
        ];

        $manifestJson = json_encode($manifestPayload, JSON_THROW_ON_ERROR);
        $manifestSha256 = strtolower(hash('sha256', $manifestJson));
        $bundleStorage->put($bundleDirectory.'/bundle-manifest.json', $manifestJson);

        $captureDurationMs = max(0, (int) round((hrtime(true) - $startedNs) / 1_000_000));

        return [
            'bundleDisk' => $bundleDisk,
            'bundleDirectory' => $bundleDirectory,
            'bundleManifestSha256' => $manifestSha256,
            'databaseSnapshotSha256' => $databaseSha256,
            'privateObjectsCount' => count($privateObjects),
            'privateObjectsTotalBytes' => $totalBytes,
            'captureDurationMs' => $captureDurationMs,
            'preBackupVerification' => $preBackupVerification,
        ];
    }

    /**
     * @return array{
     *     restoreDurationMs: int,
     *     withinProposedRto: bool,
     *     countsMatch100Percent: bool,
     *     signedTotalsMatch100Percent: bool,
     *     artifactHashesMatch100Percent: bool,
     *     ownershipAndDenialsVerified: bool,
     *     postRestoreVerification: array<string, mixed>,
     * }
     */
    public function restoreAndVerify(
        string $connectionName,
        MigrationRecoveryRehearsal $recoveryRehearsal,
    ): array {
        $startedNs = hrtime(true);
        $bundleStorage = Storage::disk($recoveryRehearsal->bundle_disk);
        $manifestPath = $recoveryRehearsal->bundle_directory.'/bundle-manifest.json';

        if (! $bundleStorage->exists($manifestPath)) {
            throw new MigrationRehearsalGuardException(
                sprintf('Joint recovery restore refused: bundle manifest "%s" is missing.', $manifestPath),
            );
        }

        $manifestRaw = $bundleStorage->get($manifestPath);

        if (! is_string($manifestRaw)) {
            throw new MigrationRehearsalGuardException('Joint recovery restore refused: unable to read bundle manifest.');
        }

        $actualManifestSha = strtolower(hash('sha256', $manifestRaw));

        if (! hash_equals(strtolower($recoveryRehearsal->bundle_manifest_sha256), $actualManifestSha)) {
            throw new MigrationRehearsalGuardException(
                'Joint recovery restore refused: bundle manifest SHA-256 verification failed before any state mutation.',
            );
        }

        /** @var array<string, mixed> $manifest */
        $manifest = json_decode($manifestRaw, true, 512, JSON_THROW_ON_ERROR);
        $dbSnapshotPath = $recoveryRehearsal->bundle_directory.'/database-snapshot.json';

        if (! $bundleStorage->exists($dbSnapshotPath)) {
            throw new MigrationRehearsalGuardException('Joint recovery restore refused: database snapshot file is missing.');
        }

        $dbSnapshotRaw = $bundleStorage->get($dbSnapshotPath);

        if (! is_string($dbSnapshotRaw)) {
            throw new MigrationRehearsalGuardException('Joint recovery restore refused: unable to read database snapshot.');
        }

        $actualDbSha = strtolower(hash('sha256', $dbSnapshotRaw));
        $expectedDbSha = is_string($manifest['databaseSnapshotSha256'] ?? null)
            ? strtolower($manifest['databaseSnapshotSha256'])
            : strtolower($recoveryRehearsal->database_snapshot_sha256);

        if (! hash_equals($expectedDbSha, $actualDbSha) || ! hash_equals(strtolower($recoveryRehearsal->database_snapshot_sha256), $actualDbSha)) {
            throw new MigrationRehearsalGuardException(
                'Joint recovery restore refused: database snapshot SHA-256 verification failed before any state mutation.',
            );
        }

        /** @var list<array{disk: string, path: string, bundlePath: string, sizeBytes: int, sha256: string}> $privateObjects */
        $privateObjects = is_array($manifest['privateObjects'] ?? null) ? $manifest['privateObjects'] : [];

        /** @var array<string, string> $verifiedObjectBytes */
        $verifiedObjectBytes = [];

        foreach ($privateObjects as $object) {
            $bundlePath = $object['bundlePath'];

            if (! $bundleStorage->exists($bundlePath)) {
                throw new MigrationRehearsalGuardException(
                    sprintf('Joint recovery restore refused: bundled private object "%s" is missing.', $bundlePath),
                );
            }

            $bytes = $bundleStorage->get($bundlePath);

            if (! is_string($bytes)) {
                throw new MigrationRehearsalGuardException(
                    sprintf('Joint recovery restore refused: unable to read bundled private object "%s".', $bundlePath),
                );
            }

            $actualObjectSha = strtolower(hash('sha256', $bytes));

            if (! hash_equals(strtolower($object['sha256']), $actualObjectSha)) {
                throw new MigrationRehearsalGuardException(
                    sprintf('Joint recovery restore refused: private object "%s" failed SHA-256 verification before any state mutation.', $bundlePath),
                );
            }

            $verifiedObjectBytes[$bundlePath] = $bytes;
        }

        /** @var array{tableOrder: list<string>, tables: array<string, list<array<string, mixed>>>} $dbSnapshot */
        $dbSnapshot = json_decode($dbSnapshotRaw, true, 512, JSON_THROW_ON_ERROR);

        $this->restoreDatabaseSnapshot($connectionName, $dbSnapshot);

        /** @var list<string> $privateDisks */
        $privateDisks = is_array($manifest['privateObjectDisks'] ?? null)
            ? $manifest['privateObjectDisks']
            : $this->privateObjectDiskNames();

        foreach ($privateDisks as $diskName) {
            $targetDisk = Storage::disk($diskName);
            $existingFiles = $targetDisk->allFiles();

            if ($existingFiles !== []) {
                $targetDisk->delete($existingFiles);
            }
        }

        foreach ($privateObjects as $object) {
            $targetDisk = Storage::disk($object['disk']);
            $bytes = $verifiedObjectBytes[$object['bundlePath']];
            $targetDisk->put($object['path'], $bytes);

            $reRead = $targetDisk->get($object['path']);

            if (! is_string($reRead) || ! hash_equals(strtolower($object['sha256']), strtolower(hash('sha256', $reRead)))) {
                throw new MigrationRehearsalGuardException(
                    sprintf('Joint recovery verification failed: restored file "%s" on disk "%s" did not match SHA-256.', $object['path'], $object['disk']),
                );
            }
        }

        $restoreDurationMs = max(0, (int) round((hrtime(true) - $startedNs) / 1_000_000));
        $postRestoreVerification = $this->captureVerificationSnapshot($connectionName);

        /** @var array<string, mixed> $preBackupVerification */
        $preBackupVerification = is_array($manifest['preBackupVerification'] ?? null)
            ? $manifest['preBackupVerification']
            : $recoveryRehearsal->pre_backup_verification;

        $countsMatch = ($preBackupVerification['tableCounts'] ?? null) === ($postRestoreVerification['tableCounts'] ?? null);
        $signedTotalsMatch = ($preBackupVerification['signedMonetaryTotals'] ?? null) === ($postRestoreVerification['signedMonetaryTotals'] ?? null);
        $artifactHashesMatch = ($preBackupVerification['artifactChecksums'] ?? null) === ($postRestoreVerification['artifactChecksums'] ?? null)
            && ($postRestoreVerification['allArtifactsVerifiedOnDisk'] ?? false) === true;

        $ownershipChecks = $postRestoreVerification['ownershipAndDenials'] ?? [];
        $ownershipAndDenialsVerified = is_array($ownershipChecks)
            && $ownershipChecks !== []
            && count(array_filter($ownershipChecks, static fn (mixed $check): bool => is_array($check) && ($check['passed'] ?? false) === true)) === count($ownershipChecks);

        $withinProposedRto = ($restoreDurationMs / 1000.0) <= (float) $recoveryRehearsal->proposed_rto_limit_seconds;

        return [
            'restoreDurationMs' => $restoreDurationMs,
            'withinProposedRto' => $withinProposedRto,
            'countsMatch100Percent' => $countsMatch,
            'signedTotalsMatch100Percent' => $signedTotalsMatch,
            'artifactHashesMatch100Percent' => $artifactHashesMatch,
            'ownershipAndDenialsVerified' => $ownershipAndDenialsVerified,
            'postRestoreVerification' => $postRestoreVerification,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function captureVerificationSnapshot(string $connectionName): array
    {
        $tableCounts = [
            'members' => Member::on($connectionName)->count(),
            'obligations' => Obligation::on($connectionName)->count(),
            'payment_submissions' => PaymentSubmission::on($connectionName)->count(),
            'confirmed_payments' => ConfirmedPayment::on($connectionName)->count(),
            'payment_allocations' => PaymentAllocation::on($connectionName)->count(),
            'legacy_media_artifacts' => LegacyMediaArtifact::on($connectionName)->count(),
            'historical_cogs_records' => HistoricalCogsRecord::on($connectionName)->count(),
            'legacy_election_archives' => LegacyElectionArchive::on($connectionName)->count(),
            'legacy_election_archive_ballot_evidences' => LegacyElectionArchiveBallotEvidence::on($connectionName)->count(),
            'migration_rehearsal_runs' => MigrationRehearsalRun::on($connectionName)->count(),
            'migration_source_freezes' => MigrationSourceFreeze::on($connectionName)->count(),
        ];

        $obligationsTotal = MoneyTotal::sum(
            Obligation::on($connectionName)->get(['amount_owed'])->map(static fn (Obligation $o) => $o->amount_owed),
        );
        $confirmedPaymentsTotal = MoneyTotal::sum(
            ConfirmedPayment::on($connectionName)->get(['confirmed_amount'])->map(static fn (ConfirmedPayment $p) => $p->confirmed_amount),
        );
        $allocationsTotal = MoneyTotal::sum(
            PaymentAllocation::on($connectionName)->get(['allocated_amount'])->map(static fn (PaymentAllocation $a) => $a->allocated_amount),
        );

        $signedMonetaryTotals = [
            'obligationsTotalDecimal' => $obligationsTotal->toDecimalString(),
            'confirmedPaymentsTotalDecimal' => $confirmedPaymentsTotal->toDecimalString(),
            'paymentAllocationsTotalDecimal' => $allocationsTotal->toDecimalString(),
        ];

        $artifactChecksums = [];
        $allArtifactsVerifiedOnDisk = true;

        $mediaArtifacts = LegacyMediaArtifact::on($connectionName)
            ->whereNotNull('storage_disk')
            ->whereNotNull('storage_key')
            ->orderBy('id')
            ->get();

        foreach ($mediaArtifacts as $artifact) {
            $disk = (string) $artifact->storage_disk;
            $key = (string) $artifact->storage_key;
            $expectedSha = strtolower((string) $artifact->actual_sha256);
            $verified = $this->verifyDiskObjectSha($disk, $key, $expectedSha);

            if (! $verified) {
                $allArtifactsVerifiedOnDisk = false;
            }

            $artifactChecksums[$disk.'::'.$key] = [
                'sha256' => $expectedSha,
                'ownerMemberId' => $artifact->owner_member_id,
                'isRestricted' => $artifact->is_restricted,
                'verifiedOnDisk' => $verified,
            ];
        }

        $cogsRecords = HistoricalCogsRecord::on($connectionName)
            ->whereNotNull('artifact_disk')
            ->whereNotNull('artifact_storage_key')
            ->orderBy('id')
            ->get();

        foreach ($cogsRecords as $record) {
            $disk = (string) $record->artifact_disk;
            $key = (string) $record->artifact_storage_key;
            $expectedSha = strtolower((string) $record->artifact_sha256);
            $verified = $this->verifyDiskObjectSha($disk, $key, $expectedSha);

            if (! $verified) {
                $allArtifactsVerifiedOnDisk = false;
            }

            $artifactChecksums[$disk.'::'.$key] = [
                'sha256' => $expectedSha,
                'ownerMemberId' => $record->member_id,
                'isRestricted' => true,
                'verifiedOnDisk' => $verified,
            ];
        }

        $ballots = LegacyElectionArchiveBallotEvidence::on($connectionName)
            ->orderBy('id')
            ->get();

        foreach ($ballots as $ballot) {
            $disk = $ballot->sealed_evidence_disk;
            $key = $ballot->sealed_evidence_storage_key;
            $expectedSha = strtolower($ballot->sealed_evidence_sha256);
            $verified = $this->verifyDiskObjectSha($disk, $key, $expectedSha);

            if (! $verified) {
                $allArtifactsVerifiedOnDisk = false;
            }

            $artifactChecksums[$disk.'::'.$key] = [
                'sha256' => $expectedSha,
                'ownerMemberId' => null,
                'isRestricted' => true,
                'verifiedOnDisk' => $verified,
            ];
        }

        ksort($artifactChecksums);

        $ownershipAndDenials = $this->evaluateOwnershipAndDenials($connectionName);

        return [
            'tableCounts' => $tableCounts,
            'signedMonetaryTotals' => $signedMonetaryTotals,
            'artifactChecksums' => $artifactChecksums,
            'allArtifactsVerifiedOnDisk' => $allArtifactsVerifiedOnDisk,
            'ownershipAndDenials' => $ownershipAndDenials,
        ];
    }

    /**
     * @return array{
     *     tableOrder: list<string>,
     *     tableRowCounts: array<string, int>,
     *     tables: array<string, list<array<string, mixed>>>,
     * }
     */
    private function captureDatabaseSnapshot(string $connectionName): array
    {
        $db = DB::connection($connectionName);
        $tableOrder = $this->resolveTopologicalTableOrder($connectionName);

        $readSnapshot = function () use ($db, $tableOrder): array {
            /** @var array<string, list<array<string, mixed>>> $tables */
            $tables = [];
            /** @var array<string, int> $tableRowCounts */
            $tableRowCounts = [];

            foreach ($tableOrder as $tableName) {
                $columns = $db->select(
                    "SELECT column_name FROM information_schema.columns WHERE table_schema = 'public' AND table_name = ? AND is_generated = 'NEVER' ORDER BY ordinal_position",
                    [$tableName],
                );
                $columnNames = [];

                foreach ($columns as $col) {
                    $colArray = (array) $col;
                    $columnNames[] = (string) ($colArray['column_name'] ?? '');
                }

                $hasId = in_array('id', $columnNames, true);
                $quotedCols = implode(', ', array_map(static fn (string $c): string => '"'.$c.'"', $columnNames));
                $orderBy = $hasId ? ' ORDER BY "id" ASC' : '';
                $rows = $db->select(sprintf('SELECT %s FROM "public"."%s"%s', $quotedCols, $tableName, $orderBy));

                /** @var list<array<string, mixed>> $normalizedRows */
                $normalizedRows = array_values(array_map(
                    static fn (object $row): array => (array) $row,
                    $rows,
                ));

                $tables[$tableName] = $normalizedRows;
                $tableRowCounts[$tableName] = count($normalizedRows);
            }

            return [
                'tableOrder' => $tableOrder,
                'tableRowCounts' => $tableRowCounts,
                'tables' => $tables,
            ];
        };

        if ($db->transactionLevel() === 0) {
            return $db->transaction(function () use ($db, $readSnapshot): array {
                $db->statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ READ ONLY');

                return $readSnapshot();
            });
        }

        return $readSnapshot();
    }

    /**
     * @param  array{tableOrder: list<string>, tables: array<string, list<array<string, mixed>>>}  $dbSnapshot
     */
    private function restoreDatabaseSnapshot(string $connectionName, array $dbSnapshot): void
    {
        $db = DB::connection($connectionName);
        $tableOrder = $dbSnapshot['tableOrder'];
        $tables = $dbSnapshot['tables'];

        $db->transaction(function () use ($db, $tableOrder, $tables): void {
            $savedRecoveryRows = array_map(
                static fn (object $row): array => (array) $row,
                $db->select('SELECT * FROM "public"."migration_recovery_rehearsals" ORDER BY "id" ASC'),
            );

            $truncateTargets = array_merge($tableOrder, ['migration_recovery_rehearsals']);
            $quotedTables = implode(', ', array_map(static fn (string $t): string => '"public"."'.$t.'"', $truncateTargets));
            $db->statement('TRUNCATE TABLE '.$quotedTables.' RESTART IDENTITY');

            /** @var list<array{table: string, id: mixed, updates: array<string, mixed>}> $deferredUpdates */
            $deferredUpdates = [];

            foreach ($tableOrder as $tableName) {
                $rows = $tables[$tableName] ?? [];

                if ($rows === []) {
                    continue;
                }

                $cycleColumns = self::CYCLE_BREAKER_NULLABLE_COLUMNS[$tableName] ?? [];

                if ($cycleColumns !== []) {
                    $preparedRows = [];

                    foreach ($rows as $row) {
                        $updates = [];

                        foreach ($cycleColumns as $col) {
                            if (array_key_exists($col, $row) && $row[$col] !== null) {
                                $updates[$col] = $row[$col];
                                $row[$col] = null;
                            }
                        }

                        if ($updates !== [] && array_key_exists('id', $row)) {
                            $deferredUpdates[] = [
                                'table' => $tableName,
                                'id' => $row['id'],
                                'updates' => $updates,
                            ];
                        }

                        $preparedRows[] = $row;
                    }

                    $rows = $preparedRows;
                }

                foreach (array_chunk($rows, 200) as $chunk) {
                    $db->table($tableName)->insert($chunk);
                }
            }

            foreach ($deferredUpdates as $deferred) {
                $db->table($deferred['table'])
                    ->where('id', $deferred['id'])
                    ->update($deferred['updates']);
            }

            foreach ($savedRecoveryRows as $recoveryRow) {
                $rehearsalId = $recoveryRow['rehearsal_run_id'] ?? null;

                if ($rehearsalId !== null && ! $db->table('migration_rehearsal_runs')->where('id', $rehearsalId)->exists()) {
                    $recoveryRow['rehearsal_run_id'] = null;
                }

                $initiatorId = $recoveryRow['initiated_by_user_id'] ?? null;

                if ($initiatorId !== null && ! $db->table('users')->where('id', $initiatorId)->exists()) {
                    $recoveryRow['initiated_by_user_id'] = null;
                }

                $db->table('migration_recovery_rehearsals')->insert($recoveryRow);
            }

            foreach ($truncateTargets as $tableName) {
                $seqRow = $db->selectOne(
                    "SELECT pg_get_serial_sequence('public.' || quote_ident(?), 'id') AS seq_name",
                    [$tableName],
                );

                if (is_object($seqRow) && isset($seqRow->seq_name) && is_string($seqRow->seq_name) && $seqRow->seq_name !== '') {
                    $maxRow = $db->selectOne(sprintf('SELECT MAX("id") AS max_id FROM "public"."%s"', $tableName));
                    $maxId = is_object($maxRow) && isset($maxRow->max_id) ? $maxRow->max_id : null;

                    if (is_numeric($maxId) && (int) $maxId > 0) {
                        $db->selectOne('SELECT setval(?, ?, true)', [$seqRow->seq_name, (int) $maxId]);
                    } else {
                        $db->selectOne('SELECT setval(?, 1, false)', [$seqRow->seq_name]);
                    }
                }
            }
        });
    }

    /**
     * @return list<string>
     */
    private function resolveTopologicalTableOrder(string $connectionName): array
    {
        $db = DB::connection($connectionName);
        $tableRows = $db->select("SELECT tablename FROM pg_tables WHERE schemaname = 'public' ORDER BY tablename");

        $tables = [];

        foreach ($tableRows as $row) {
            $name = (string) $row->tablename;

            if (! in_array($name, self::EXCLUDED_TABLES, true)) {
                $tables[] = $name;
            }
        }

        $tableSet = array_fill_keys($tables, true);

        /** @var array<string, list<string>> $dependents */
        $dependents = [];
        /** @var array<string, int> $inDegree */
        $inDegree = [];

        foreach ($tables as $table) {
            $dependents[$table] = [];
            $inDegree[$table] = 0;
        }

        $fkRows = $db->select(<<<'SQL'
            SELECT
                child_cls.relname AS child_table,
                a.attname AS column_name,
                parent_cls.relname AS parent_table
            FROM pg_constraint con
            JOIN pg_class child_cls ON child_cls.oid = con.conrelid
            JOIN pg_namespace child_ns ON child_ns.oid = child_cls.relnamespace
            JOIN pg_class parent_cls ON parent_cls.oid = con.confrelid
            JOIN pg_namespace parent_ns ON parent_ns.oid = parent_cls.relnamespace
            JOIN pg_attribute a ON a.attrelid = con.conrelid AND a.attnum = ANY(con.conkey)
            WHERE con.contype = 'f'
              AND child_ns.nspname = 'public'
              AND parent_ns.nspname = 'public'
        SQL);

        $seenEdges = [];

        foreach ($fkRows as $edge) {
            $child = (string) $edge->child_table;
            $column = (string) $edge->column_name;
            $parent = (string) $edge->parent_table;

            if ($child === $parent || ! isset($tableSet[$child]) || ! isset($tableSet[$parent])) {
                continue;
            }

            if (in_array($column, self::CYCLE_BREAKER_NULLABLE_COLUMNS[$child] ?? [], true)) {
                continue;
            }

            $edgeKey = $parent.'->'.$child;

            if (isset($seenEdges[$edgeKey])) {
                continue;
            }

            $seenEdges[$edgeKey] = true;
            $dependents[$parent][] = $child;
            $inDegree[$child]++;
        }

        $queue = [];

        foreach ($tables as $table) {
            if ($inDegree[$table] === 0) {
                $queue[] = $table;
            }
        }

        sort($queue);
        $ordered = [];

        while ($queue !== []) {
            $current = array_shift($queue);
            $ordered[] = $current;

            foreach ($dependents[$current] as $dependent) {
                $inDegree[$dependent]--;

                if ($inDegree[$dependent] === 0) {
                    $queue[] = $dependent;
                    sort($queue);
                }
            }
        }

        if (count($ordered) < count($tables)) {
            foreach ($tables as $table) {
                if (! in_array($table, $ordered, true)) {
                    $ordered[] = $table;
                }
            }
        }

        return $ordered;
    }

    /**
     * @return list<array{checkKey: string, label: string, expectedAllowed: bool, actualAllowed: bool, passed: bool}>
     */
    private function evaluateOwnershipAndDenials(string $connectionName): array
    {
        $checks = [];

        $reconciliationViewer = User::on($connectionName)
            ->whereRaw('LOWER(email) = ?', [strtolower(SyntheticFixtureSeeder::STAFF_RECONCILIATION_VIEWER_EMAIL)])
            ->first();
        $rosterStaff = User::on($connectionName)
            ->whereRaw('LOWER(email) = ?', [strtolower(SyntheticFixtureSeeder::STAFF_OPERATOR_EMAIL)])
            ->first();
        $cogsViewer = User::on($connectionName)
            ->whereRaw('LOWER(email) = ?', [strtolower(SyntheticFixtureSeeder::STAFF_COGS_ISSUER_EMAIL)])
            ->first();
        $memberUser = User::on($connectionName)
            ->whereRaw('LOWER(email) = ?', [strtolower(SyntheticFixtureSeeder::PRIMARY_MEMBER_EMAIL)])
            ->first();
        $electionCustodian = User::on($connectionName)
            ->whereRaw('LOWER(email) = ?', [strtolower(SyntheticFixtureSeeder::STAFF_ELECTION_ARCHIVE_CUSTODIAN_EMAIL)])
            ->first();

        $recoveredMedia = LegacyMediaArtifact::on($connectionName)
            ->where('disposition', LegacyMediaDisposition::Recovered->value)
            ->whereNotNull('owner_member_id')
            ->first();
        $restrictedMedia = LegacyMediaArtifact::on($connectionName)
            ->where('is_restricted', true)
            ->first();
        $cogsOriginal = HistoricalCogsRecord::on($connectionName)
            ->whereNotNull('artifact_storage_key')
            ->first();
        $electionArchive = LegacyElectionArchive::on($connectionName)->first();

        if ($recoveredMedia instanceof LegacyMediaArtifact && $reconciliationViewer instanceof User) {
            $allowed = Gate::forUser($reconciliationViewer)->allows('retrieve', $recoveredMedia);
            $checks[] = [
                'checkKey' => 'authorized_recovered_media_read',
                'label' => 'Authorized reconciliation viewer reads recovered media',
                'expectedAllowed' => true,
                'actualAllowed' => $allowed,
                'passed' => $allowed,
            ];
        }

        if ($recoveredMedia instanceof LegacyMediaArtifact && $rosterStaff instanceof User) {
            $allowed = Gate::forUser($rosterStaff)->allows('retrieve', $recoveredMedia);
            $checks[] = [
                'checkKey' => 'unauthorized_roster_staff_media_denied',
                'label' => 'Unauthorized roster staff denied recovered media',
                'expectedAllowed' => false,
                'actualAllowed' => $allowed,
                'passed' => ! $allowed,
            ];
        }

        if ($restrictedMedia instanceof LegacyMediaArtifact && $reconciliationViewer instanceof User) {
            $allowed = Gate::forUser($reconciliationViewer)->allows('retrieve', $restrictedMedia);
            $checks[] = [
                'checkKey' => 'restricted_media_denied_after_restore',
                'label' => 'Restricted legacy media remains denied after restore',
                'expectedAllowed' => false,
                'actualAllowed' => $allowed,
                'passed' => ! $allowed,
            ];
        }

        if ($cogsOriginal instanceof HistoricalCogsRecord && $cogsViewer instanceof User) {
            $allowed = Gate::forUser($cogsViewer)->allows('download', $cogsOriginal);
            $checks[] = [
                'checkKey' => 'authorized_historical_cogs_read',
                'label' => 'Authorized COGS staff reads preserved historical COGS PDF',
                'expectedAllowed' => true,
                'actualAllowed' => $allowed,
                'passed' => $allowed,
            ];
        }

        if ($cogsOriginal instanceof HistoricalCogsRecord && $memberUser instanceof User) {
            $allowed = Gate::forUser($memberUser)->allows('download', $cogsOriginal);
            $checks[] = [
                'checkKey' => 'member_historical_cogs_denied_gate_06',
                'label' => 'Member download of historical COGS remains held under GATE-06',
                'expectedAllowed' => false,
                'actualAllowed' => $allowed,
                'passed' => ! $allowed,
            ];
        }

        if ($electionArchive instanceof LegacyElectionArchive && $electionCustodian instanceof User) {
            $allowed = Gate::forUser($electionCustodian)->allows('view', $electionArchive);
            $checks[] = [
                'checkKey' => 'authorized_election_archive_custodian_read',
                'label' => 'Authorized election archive custodian views preserved archive',
                'expectedAllowed' => true,
                'actualAllowed' => $allowed,
                'passed' => $allowed,
            ];

            $ballotsAllowed = Gate::forUser($electionCustodian)->allows('discloseNamedBallots', $electionArchive);
            $checks[] = [
                'checkKey' => 'named_ballot_disclosure_remains_denied',
                'label' => 'Named election ballot disclosure remains denied after restore',
                'expectedAllowed' => false,
                'actualAllowed' => $ballotsAllowed,
                'passed' => ! $ballotsAllowed,
            ];
        }

        if ($electionArchive instanceof LegacyElectionArchive && $reconciliationViewer instanceof User) {
            $allowed = Gate::forUser($reconciliationViewer)->allows('view', $electionArchive);
            $checks[] = [
                'checkKey' => 'non_custodian_election_archive_denied',
                'label' => 'Reconciliation viewer without ballot custody denied election archive',
                'expectedAllowed' => false,
                'actualAllowed' => $allowed,
                'passed' => ! $allowed,
            ];
        }

        return $checks;
    }

    private function verifyDiskObjectSha(string $disk, string $key, string $expectedSha256): bool
    {
        $filesystem = Storage::disk($disk);

        if (! $filesystem->exists($key)) {
            return false;
        }

        $bytes = $filesystem->get($key);

        if (! is_string($bytes)) {
            return false;
        }

        return hash_equals(strtolower($expectedSha256), strtolower(hash('sha256', $bytes)));
    }

    private function bundleDiskName(): string
    {
        $disk = config('acms.migration_rehearsal.bundles_disk', 'rehearsal_recovery_bundles');

        return is_string($disk) && trim($disk) !== '' ? trim($disk) : 'rehearsal_recovery_bundles';
    }

    /** @return list<string> */
    private function privateObjectDiskNames(): array
    {
        $configured = config('acms.migration_rehearsal.private_object_disks', []);

        return array_values(array_filter(
            is_array($configured) ? $configured : [],
            static fn (mixed $disk): bool => is_string($disk) && trim($disk) !== '',
        ));
    }
}
