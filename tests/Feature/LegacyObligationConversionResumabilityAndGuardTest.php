<?php

namespace Tests\Feature;

use App\Console\Commands\ConvertLegacyObligationsCommand;
use App\Enums\LegacyConversionRunStatus;
use App\Enums\LegacyConversionScope;
use App\Enums\LegacyDiscrepancyClassification;
use App\Enums\LegacyDiscrepancyCode;
use App\Enums\LegacyDiscrepancyDispositionStatus;
use App\Enums\LegacySourceCollection;
use App\Enums\Permission;
use App\Models\ConfirmedPayment;
use App\Models\LegacyConversionRun;
use App\Models\LegacyImportBatch;
use App\Models\LegacyReconciliationDiscrepancy;
use App\Models\LegacyStagedRecord;
use App\Models\Obligation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PDO;
use Tests\TestCase;

class LegacyObligationConversionResumabilityAndGuardTest extends TestCase
{
    use RefreshDatabase;

    public function test_exact_replay_is_idempotent_and_interrupt_then_resume_completes_without_duplication(): void
    {
        $operator = User::factory()->create(['email' => 'operator.h3.resume@synthetic.acms.test']);
        $operator->grantPermission(Permission::ViewMigrationReconciliation);
        $operator->grantPermission(Permission::RecordMigrationDispositions);

        $this->artisan('acms:stage-legacy-dataset', ['--synthetic' => true])
            ->assertSuccessful();
        $batch = LegacyImportBatch::query()->sole();

        $this->artisan('acms:convert-legacy-members', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => $operator->email,
            '--authorization-ref' => 'SYN-H2-RESUME-01',
        ])->assertSuccessful();

        $interruptExitCode = Artisan::call('acms:convert-legacy-obligations', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => $operator->email,
            '--authorization-ref' => 'SYN-H3-INT-01',
            '--max-units' => '5',
        ]);
        $this->assertSame(ConvertLegacyObligationsCommand::EXIT_INTERRUPTED, $interruptExitCode, Artisan::output());

        $interruptedRun = LegacyConversionRun::query()
            ->where('conversion_scope', LegacyConversionScope::Obligations)
            ->sole();
        $this->assertSame(LegacyConversionRunStatus::Interrupted, $interruptedRun->status);
        $this->assertNotNull($interruptedRun->interrupted_at);
        $this->assertSame(0, $interruptedRun->resumed_count);
        $this->assertSame(
            5,
            $interruptedRun->converted_units_count
                + $interruptedRun->reused_units_count
                + $interruptedRun->held_units_count
                + $interruptedRun->excluded_units_count,
        );

        $resumeExitCode = Artisan::call('acms:convert-legacy-obligations', [
            '--resume-run' => (string) $interruptedRun->id,
            '--synthetic' => true,
            '--operator' => $operator->email,
            '--authorization-ref' => 'SYN-H3-INT-01',
        ]);
        $this->assertSame(0, $resumeExitCode, Artisan::output());

        $completedRun = $interruptedRun->fresh();
        $this->assertNotNull($completedRun);
        $this->assertSame(LegacyConversionRunStatus::Completed, $completedRun->status);
        $this->assertSame(1, $completedRun->resumed_count);
        $this->assertSame(4, $completedRun->converted_units_count);
        $this->assertSame(0, $completedRun->reused_units_count);
        $this->assertSame(9, $completedRun->held_units_count);
        $this->assertSame(4, Obligation::query()->count());

        $originalObligationSnapshot = Obligation::query()
            ->orderBy('id')
            ->get(['id', 'legacy_source_collection', 'legacy_source_record_ref', 'amount_owed'])
            ->map(static fn (Obligation $item): array => [
                'id' => $item->id,
                'collection' => $item->legacy_source_collection,
                'ref' => $item->legacy_source_record_ref,
                'amount' => $item->amount_owed->toDecimalString(),
            ])
            ->all();

        $replayExitCode = Artisan::call('acms:convert-legacy-obligations', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => $operator->email,
            '--authorization-ref' => 'SYN-H3-REPLAY-01',
        ]);
        $this->assertSame(0, $replayExitCode, Artisan::output());

        $replayRun = LegacyConversionRun::query()
            ->where('conversion_scope', LegacyConversionScope::Obligations)
            ->orderByDesc('id')
            ->firstOrFail();

        $this->assertSame(LegacyConversionRunStatus::Completed, $replayRun->status);
        $this->assertSame(0, $replayRun->converted_units_count);
        $this->assertSame(4, $replayRun->reused_units_count);
        $this->assertSame(9, $replayRun->held_units_count);
        $this->assertSame(4, Obligation::query()->count());
        $this->assertSame(0, ConfirmedPayment::query()->count());

        $replayedSnapshot = Obligation::query()
            ->orderBy('id')
            ->get(['id', 'legacy_source_collection', 'legacy_source_record_ref', 'amount_owed'])
            ->map(static fn (Obligation $item): array => [
                'id' => $item->id,
                'collection' => $item->legacy_source_collection,
                'ref' => $item->legacy_source_record_ref,
                'amount' => $item->amount_owed->toDecimalString(),
            ])
            ->all();

        $this->assertSame($originalObligationSnapshot, $replayedSnapshot);
    }

    public function test_rejects_changed_child_or_parent_inputs_and_changed_dispositions_without_overwriting_committed_obligations(): void
    {
        $operator = User::factory()->create(['email' => 'operator.h3.drift@synthetic.acms.test']);
        $operator->grantPermission(Permission::ViewMigrationReconciliation);
        $operator->grantPermission(Permission::RecordMigrationDispositions);

        $this->artisan('acms:stage-legacy-dataset', ['--synthetic' => true])
            ->assertSuccessful();
        $batch = LegacyImportBatch::query()->sole();

        $this->artisan('acms:convert-legacy-members', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => $operator->email,
            '--authorization-ref' => 'SYN-H2-DRIFT-01',
        ])->assertSuccessful();

        $this->artisan('acms:convert-legacy-obligations', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => $operator->email,
            '--authorization-ref' => 'SYN-H3-DRIFT-INT',
            '--max-units' => '2',
        ])->assertExitCode(ConvertLegacyObligationsCommand::EXIT_INTERRUPTED);

        $interruptedRun = LegacyConversionRun::query()
            ->where('conversion_scope', LegacyConversionScope::Obligations)
            ->sole();

        LegacyReconciliationDiscrepancy::query()
            ->where('batch_id', $batch->id)
            ->where('legacy_source_collection', LegacySourceCollection::UserPaymentsArchive2024)
            ->where('legacy_source_record_ref', '5001')
            ->where('discrepancy_code', LegacyDiscrepancyCode::NegativeOrZeroArchiveAmount)
            ->update([
                'classification' => LegacyDiscrepancyClassification::SourceGap,
                'disposition_status' => LegacyDiscrepancyDispositionStatus::AcceptedSourceGap,
            ]);

        $driftResumeCode = Artisan::call('acms:convert-legacy-obligations', [
            '--resume-run' => (string) $interruptedRun->id,
            '--synthetic' => true,
            '--operator' => $operator->email,
            '--authorization-ref' => 'SYN-H3-DRIFT-INT',
        ]);
        $this->assertSame(1, $driftResumeCode);
        $this->assertStringContainsString('dispositions changed', strtolower(Artisan::output()));
        $this->assertSame(LegacyConversionRunStatus::Failed, $interruptedRun->fresh()?->status);

        $freshCompleteCode = Artisan::call('acms:convert-legacy-obligations', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => $operator->email,
            '--authorization-ref' => 'SYN-H3-DRIFT-FRESH',
        ]);
        $this->assertSame(0, $freshCompleteCode, Artisan::output());

        $committed5001 = Obligation::query()
            ->where('legacy_source_dataset', $batch->dataset_id)
            ->where('legacy_source_collection', LegacySourceCollection::UserPayments->value)
            ->where('legacy_source_record_ref', '5001')
            ->sole();
        $this->assertSame('2500.00', $committed5001->amount_owed->toDecimalString());

        $parentPayment1001 = LegacyStagedRecord::query()
            ->where('batch_id', $batch->id)
            ->where('legacy_source_collection', LegacySourceCollection::Payments)
            ->where('legacy_source_record_ref', '1001')
            ->sole();
        $mutatedParentPayload = $parentPayment1001->raw_payload;
        $mutatedParentPayload['title'] = 'Mutated FY 2025-2026 Annual Dues';
        $parentPayment1001->update(['raw_payload' => $mutatedParentPayload]);

        $parentDriftExitCode = Artisan::call('acms:convert-legacy-obligations', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => $operator->email,
            '--authorization-ref' => 'SYN-H3-PARENT-DRIFT',
        ]);
        $this->assertSame(1, $parentDriftExitCode);
        $this->assertStringContainsString('changed since previous conversion', strtolower(Artisan::output()));
        $this->assertSame('2500.00', $committed5001->fresh()?->amount_owed->toDecimalString());

        $staged5001 = LegacyStagedRecord::query()
            ->where('batch_id', $batch->id)
            ->where('legacy_source_collection', LegacySourceCollection::UserPayments)
            ->where('legacy_source_record_ref', '5001')
            ->sole();
        $mutatedChildPayload = $staged5001->raw_payload;
        $mutatedChildPayload['amount_due'] = '3100.00';
        $staged5001->update(['raw_payload' => $mutatedChildPayload]);

        $childDriftExitCode = Artisan::call('acms:convert-legacy-obligations', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => $operator->email,
            '--authorization-ref' => 'SYN-H3-CHILD-DRIFT',
        ]);
        $this->assertSame(1, $childDriftExitCode);
        $this->assertStringContainsString('changed since previous conversion', strtolower(Artisan::output()));
        $this->assertSame('2500.00', $committed5001->fresh()?->amount_owed->toDecimalString());
    }

    public function test_denies_unauthorized_non_synthetic_wrong_scope_and_concurrent_obligation_runs_with_zero_unintended_effects(): void
    {
        $viewerOnly = User::factory()->create(['email' => 'viewer.only.h3@synthetic.acms.test']);
        $viewerOnly->grantPermission(Permission::ViewMigrationReconciliation);

        $authorizedOperator = User::factory()->create(['email' => 'operator.guard.h3@synthetic.acms.test']);
        $authorizedOperator->grantPermission(Permission::ViewMigrationReconciliation);
        $authorizedOperator->grantPermission(Permission::RecordMigrationDispositions);

        $this->artisan('acms:stage-legacy-dataset', ['--synthetic' => true])
            ->assertSuccessful();
        $batch = LegacyImportBatch::query()->sole();

        $this->assertSame(1, Artisan::call('acms:convert-legacy-obligations', [
            '--batch' => (string) $batch->id,
            '--operator' => $authorizedOperator->email,
            '--authorization-ref' => 'SYN-NO-FLAG',
        ]));

        $this->assertSame(1, Artisan::call('acms:convert-legacy-obligations', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => $viewerOnly->email,
            '--authorization-ref' => 'SYN-UNAUTH',
        ]));

        $this->assertSame(1, Artisan::call('acms:convert-legacy-obligations', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => $authorizedOperator->email,
            '--authorization-ref' => '   ',
        ]));

        $this->assertSame(1, Artisan::call('acms:convert-legacy-obligations', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => $authorizedOperator->email,
            '--authorization-ref' => 'SYN-BAD-SHA',
            '--expected-sha256' => str_repeat('0', 64),
        ]));

        $nonSyntheticBatch = LegacyImportBatch::factory()->create([
            'dataset_id' => 'non-synthetic-h3-blocked',
            'is_synthetic' => false,
        ]);

        $this->assertSame(1, Artisan::call('acms:convert-legacy-obligations', [
            '--batch' => (string) $nonSyntheticBatch->id,
            '--synthetic' => true,
            '--operator' => $authorizedOperator->email,
            '--authorization-ref' => 'SYN-NON-SYNTH',
        ]));

        $memberRun = LegacyConversionRun::factory()->create([
            'batch_id' => $batch->id,
            'conversion_scope' => LegacyConversionScope::Members,
            'mapping_version' => 'members-v1',
            'source_dataset_id' => $batch->dataset_id,
            'source_sha256' => $batch->source_sha256,
            'status' => LegacyConversionRunStatus::Interrupted,
            'interrupted_at' => now()->utc(),
            'completed_at' => null,
        ]);

        $this->assertSame(1, Artisan::call('acms:convert-legacy-obligations', [
            '--resume-run' => (string) $memberRun->id,
            '--synthetic' => true,
            '--operator' => $authorizedOperator->email,
            '--authorization-ref' => 'SYN-WRONG-SCOPE',
        ]));
        $this->assertStringContainsString('belongs to scope "members"', Artisan::output());

        $this->assertSame(0, Obligation::query()->count());

        $activeObligationsRun = LegacyConversionRun::factory()->create([
            'batch_id' => $batch->id,
            'conversion_scope' => LegacyConversionScope::Obligations,
            'mapping_version' => 'obligations-v1',
            'source_dataset_id' => $batch->dataset_id,
            'source_sha256' => $batch->source_sha256,
            'status' => LegacyConversionRunStatus::Running,
            'completed_at' => null,
        ]);

        $this->assertSame(1, Artisan::call('acms:convert-legacy-obligations', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => $authorizedOperator->email,
            '--authorization-ref' => 'SYN-CONCURRENT',
        ]));
        $this->assertStringContainsString('already active', Artisan::output());
        $this->assertSame(0, Obligation::query()->count());

        $activeObligationsRun->update([
            'status' => LegacyConversionRunStatus::Completed,
            'completed_at' => now()->utc(),
        ]);

        $config = config('database.connections.pgsql');
        $this->assertIsArray($config);
        $dsn = sprintf(
            'pgsql:host=%s;port=%s;dbname=%s',
            (string) $config['host'],
            (string) $config['port'],
            (string) $config['database'],
        );

        $pdoA = new PDO($dsn, (string) $config['username'], (string) $config['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
        $pdoB = new PDO($dsn, (string) $config['username'], (string) $config['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);

        try {
            $pdoA->beginTransaction();
            $pdoB->beginTransaction();

            $lockKey = sprintf('acms:legacy_conversion:%d:%s', $batch->id, LegacyConversionScope::Obligations->value);
            $stmtA = $pdoA->prepare('SELECT pg_try_advisory_xact_lock(hashtext(?)) AS acquired');
            $stmtA->execute([$lockKey]);
            $acquiredA = (bool) $stmtA->fetchColumn();

            $stmtB = $pdoB->prepare('SELECT pg_try_advisory_xact_lock(hashtext(?)) AS acquired');
            $stmtB->execute([$lockKey]);
            $acquiredB = (bool) $stmtB->fetchColumn();

            $this->assertTrue($acquiredA);
            $this->assertFalse($acquiredB);

            $pdoA->rollBack();
            $pdoB->rollBack();
        } finally {
            if ($pdoA->inTransaction()) {
                $pdoA->rollBack();
            }

            if ($pdoB->inTransaction()) {
                $pdoB->rollBack();
            }

            DB::connection('pgsql')->reconnect();
        }
    }
}
