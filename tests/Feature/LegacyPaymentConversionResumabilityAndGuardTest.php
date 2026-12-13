<?php

namespace Tests\Feature;

use App\Console\Commands\ConvertLegacyPaymentsCommand;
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
use App\Models\PaymentAllocation;
use App\Models\PaymentReviewAttempt;
use App\Models\PaymentSubmission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PDO;
use Tests\TestCase;

class LegacyPaymentConversionResumabilityAndGuardTest extends TestCase
{
    use RefreshDatabase;

    public function test_interrupt_then_resume_completes_without_duplication_across_multi_year_transfer_and_replays_idempotently(): void
    {
        $operator = User::factory()->create(['email' => 'operator.h4.resume@synthetic.acms.test']);
        $operator->grantPermission(Permission::ViewMigrationReconciliation);
        $operator->grantPermission(Permission::RecordMigrationDispositions);

        $manifest = [
            'dataset_id' => 'synthetic-h4-resume-v1',
            'source_label' => 'Synthetic H4 Resume Fixture',
            'is_synthetic' => true,
            'collections' => [
                'member_category' => [
                    ['id' => 1, 'name' => 'Regular Member', 'status' => 'ACTIVE'],
                ],
                'users' => [
                    [
                        'id' => 501,
                        'username' => 'syn_resume_501',
                        'first_name' => 'Sample',
                        'middle_name' => 'R',
                        'last_name' => 'Resumable',
                        'pma_number' => 'SYN-PMA-0501',
                        'prc_number' => 'SYN-PRC-0501',
                        'member_category_id' => 1,
                        'category_name' => 'Regular Member',
                        'date_of_birth' => '1983-01-11',
                        'status' => 'ACTIVE',
                    ],
                ],
                'payments' => [
                    ['id' => 4001, 'title' => 'FY 2024-2025 Regular Dues', 'amount' => '2200.00', 'status' => 'ACTIVE', 'is_bundled' => true],
                    ['id' => 4002, 'title' => 'FY 2025-2026 Regular Dues', 'amount' => '2500.00', 'status' => 'ACTIVE', 'is_bundled' => true],
                ],
                'payments_archive_2024' => [],
                'user_payments' => [
                    [
                        'id' => 8101,
                        'user_id' => 501,
                        'payment_id' => 4001,
                        'amount_due' => '2200.00',
                        'amount_paid' => '2200.00',
                        'status' => 'PAID',
                        'transfer_group_ref' => 'SYN-RESUME-XFER-1',
                        'transfer_date' => '2025-07-05',
                        'approved_at' => '2025-07-06 09:00:00',
                        'proof_file' => 'synthetic/proofs/resume-multi.png',
                        'proof_binary_present' => true,
                    ],
                    [
                        'id' => 8102,
                        'user_id' => 501,
                        'payment_id' => 4002,
                        'amount_due' => '2500.00',
                        'amount_paid' => '2500.00',
                        'status' => 'PAID',
                        'transfer_group_ref' => 'SYN-RESUME-XFER-1',
                        'transfer_date' => '2025-07-05',
                        'approved_at' => '2025-07-06 09:00:00',
                        'proof_file' => 'synthetic/proofs/resume-multi.png',
                        'proof_binary_present' => true,
                    ],
                ],
                'user_payments_archive_2024' => [],
                'balance' => [
                    [
                        'id' => 7501,
                        'label' => 'FY 2023-2024 Arrears',
                        'period_start' => '2023-06-01',
                        'period_end' => '2024-05-31',
                        'amount' => '1500.00',
                        'status' => 'ACTIVE',
                        'fiscal_boundary_ambiguous' => false,
                    ],
                ],
                'user_balance' => [
                    [
                        'id' => 9501,
                        'user_id' => 501,
                        'balance_id' => 7501,
                        'covered_period' => '2023-06-01..2024-05-31',
                        'period_start' => '2023-06-01',
                        'period_end' => '2024-05-31',
                        'amount' => '1500.00',
                        'status' => 'PAID',
                        'transfer_group_ref' => 'SYN-RESUME-XFER-1',
                        'transfer_date' => '2025-07-05',
                        'approved_at' => '2025-07-06 09:00:00',
                        'proof_file' => 'synthetic/proofs/resume-multi.png',
                        'proof_binary_present' => true,
                    ],
                ],
            ],
        ];

        $tempRoot = sys_get_temp_dir().'/acms-h4-resume-'.uniqid('', true);
        mkdir($tempRoot, 0755, true);
        $manifestPath = $tempRoot.'/manifest.json';
        file_put_contents($manifestPath, json_encode($manifest, JSON_THROW_ON_ERROR));

        $originalRoot = config('acms.legacy_staging.approved_synthetic_root');
        config()->set('acms.legacy_staging.approved_synthetic_root', $tempRoot);

        try {
            $this->artisan('acms:stage-legacy-dataset', [
                'manifest' => $manifestPath,
                '--dataset' => 'synthetic-h4-resume-v1',
                '--synthetic' => true,
            ])->assertSuccessful();

            $batch = LegacyImportBatch::query()->where('dataset_id', 'synthetic-h4-resume-v1')->sole();

            $this->artisan('acms:convert-legacy-members', [
                '--batch' => (string) $batch->id,
                '--synthetic' => true,
                '--operator' => $operator->email,
                '--authorization-ref' => 'SYN-H2-RESUME',
            ])->assertSuccessful();

            $this->artisan('acms:convert-legacy-obligations', [
                '--batch' => (string) $batch->id,
                '--synthetic' => true,
                '--operator' => $operator->email,
                '--authorization-ref' => 'SYN-H3-RESUME',
            ])->assertSuccessful();

            $interruptExit = Artisan::call('acms:convert-legacy-payments', [
                '--batch' => (string) $batch->id,
                '--synthetic' => true,
                '--operator' => $operator->email,
                '--authorization-ref' => 'SYN-H4-INT-01',
                '--max-units' => '1',
            ]);
            $this->assertSame(ConvertLegacyPaymentsCommand::EXIT_INTERRUPTED, $interruptExit, Artisan::output());

            $interruptedRun = LegacyConversionRun::query()
                ->where('batch_id', $batch->id)
                ->where('conversion_scope', LegacyConversionScope::Payments)
                ->sole();

            $this->assertSame(LegacyConversionRunStatus::Interrupted, $interruptedRun->status);
            $this->assertNotNull($interruptedRun->interrupted_at);
            $this->assertSame(1, $interruptedRun->converted_units_count);
            $this->assertSame(1, ConfirmedPayment::query()->count());
            $this->assertSame(3, PaymentAllocation::query()->count());

            $resumeExit = Artisan::call('acms:convert-legacy-payments', [
                '--resume-run' => (string) $interruptedRun->id,
                '--synthetic' => true,
                '--operator' => $operator->email,
                '--authorization-ref' => 'SYN-H4-INT-01',
            ]);
            $this->assertSame(0, $resumeExit, Artisan::output());

            $completedRun = $interruptedRun->fresh();
            $this->assertNotNull($completedRun);
            $this->assertSame(LegacyConversionRunStatus::Completed, $completedRun->status);
            $this->assertSame(1, $completedRun->resumed_count);
            $this->assertSame(1, $completedRun->converted_units_count);
            $this->assertSame(2, $completedRun->reused_units_count);
            $this->assertSame(0, $completedRun->held_units_count);
            $this->assertSame(0, $completedRun->failed_units_count);

            $this->assertSame(1, ConfirmedPayment::query()->count());
            $this->assertSame(3, PaymentAllocation::query()->count());
            $this->assertSame(1, PaymentSubmission::query()->count());
            $this->assertSame(1, PaymentReviewAttempt::query()->count());

            $replayExit = Artisan::call('acms:convert-legacy-payments', [
                '--batch' => (string) $batch->id,
                '--synthetic' => true,
                '--operator' => $operator->email,
                '--authorization-ref' => 'SYN-H4-REPLAY-01',
            ]);
            $this->assertSame(0, $replayExit, Artisan::output());

            $replayRun = LegacyConversionRun::query()
                ->where('batch_id', $batch->id)
                ->where('conversion_scope', LegacyConversionScope::Payments)
                ->orderByDesc('id')
                ->firstOrFail();

            $this->assertSame(0, $replayRun->converted_units_count);
            $this->assertSame(3, $replayRun->reused_units_count);
            $this->assertSame(1, ConfirmedPayment::query()->count());
            $this->assertSame(3, PaymentAllocation::query()->count());
        } finally {
            config()->set('acms.legacy_staging.approved_synthetic_root', $originalRoot);
            @unlink($manifestPath);
            @rmdir($tempRoot);
        }
    }

    public function test_rejects_changed_inputs_and_changed_dispositions_without_overwriting_committed_payments(): void
    {
        $operator = User::factory()->create(['email' => 'operator.h4.drift@synthetic.acms.test']);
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
            '--authorization-ref' => 'SYN-H3-DRIFT-01',
        ])->assertSuccessful();

        $this->artisan('acms:convert-legacy-payments', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => $operator->email,
            '--authorization-ref' => 'SYN-H4-DRIFT-INT',
            '--max-units' => '2',
        ])->assertExitCode(ConvertLegacyPaymentsCommand::EXIT_INTERRUPTED);

        $interruptedRun = LegacyConversionRun::query()
            ->where('conversion_scope', LegacyConversionScope::Payments)
            ->sole();

        LegacyReconciliationDiscrepancy::query()
            ->where('batch_id', $batch->id)
            ->where('discrepancy_code', LegacyDiscrepancyCode::MissingProofBinary->value)
            ->firstOrFail()
            ->update([
                'classification' => LegacyDiscrepancyClassification::SourceGap->value,
                'disposition_status' => LegacyDiscrepancyDispositionStatus::AcceptedSourceGap->value,
            ]);

        $resumeAfterDispExit = Artisan::call('acms:convert-legacy-payments', [
            '--resume-run' => (string) $interruptedRun->id,
            '--synthetic' => true,
            '--operator' => $operator->email,
            '--authorization-ref' => 'SYN-H4-DRIFT-INT',
        ]);
        $this->assertSame(1, $resumeAfterDispExit);
        $this->assertStringContainsString('dispositions changed since interruption', Artisan::output());
        $this->assertSame(LegacyConversionRunStatus::Failed, $interruptedRun->fresh()?->status);

        $this->artisan('acms:convert-legacy-payments', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => $operator->email,
            '--authorization-ref' => 'SYN-H4-DRIFT-FRESH',
        ])->assertSuccessful();

        $payment5001 = ConfirmedPayment::query()
            ->where('legacy_source_collection', LegacySourceCollection::UserPayments->value)
            ->where('legacy_source_record_ref', '5001')
            ->sole();
        $this->assertSame('2500.00', $payment5001->confirmed_amount->toDecimalString());

        $staged5001 = LegacyStagedRecord::query()
            ->where('batch_id', $batch->id)
            ->where('legacy_source_collection', LegacySourceCollection::UserPayments->value)
            ->where('legacy_source_record_ref', '5001')
            ->sole();
        $mutatedPayload = $staged5001->raw_payload;
        $mutatedPayload['approved_at'] = '2025-07-19 09:00:00';
        $staged5001->update(['raw_payload' => $mutatedPayload]);

        $driftExit = Artisan::call('acms:convert-legacy-payments', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => $operator->email,
            '--authorization-ref' => 'SYN-H4-DRIFT-REJECT',
        ]);
        $this->assertSame(1, $driftExit);
        $this->assertStringContainsString('changed since previous payment conversion run', Artisan::output());
        $this->assertSame(
            '2025-07-11T01:00:00+00:00',
            $payment5001->fresh()?->approved_at?->utc()->toIso8601String(),
        );
    }

    public function test_refuses_unauthorized_non_synthetic_mismatched_scope_and_concurrent_runs_with_zero_mutations(): void
    {
        $authorizedOperator = User::factory()->create(['email' => 'operator.h4.auth@synthetic.acms.test']);
        $authorizedOperator->grantPermission(Permission::ViewMigrationReconciliation);
        $authorizedOperator->grantPermission(Permission::RecordMigrationDispositions);

        $viewerOnly = User::factory()->create(['email' => 'viewer.h4@synthetic.acms.test']);
        $viewerOnly->grantPermission(Permission::ViewMigrationReconciliation);

        $this->artisan('acms:stage-legacy-dataset', ['--synthetic' => true])
            ->assertSuccessful();
        $batch = LegacyImportBatch::query()->sole();

        $this->assertSame(1, Artisan::call('acms:convert-legacy-payments', [
            '--batch' => (string) $batch->id,
            '--operator' => $authorizedOperator->email,
            '--authorization-ref' => 'SYN-NO-FLAG',
        ]));

        $this->assertSame(1, Artisan::call('acms:convert-legacy-payments', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => $viewerOnly->email,
            '--authorization-ref' => 'SYN-UNAUTH',
        ]));

        $this->assertSame(1, Artisan::call('acms:convert-legacy-payments', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => $authorizedOperator->email,
            '--authorization-ref' => '   ',
        ]));

        $this->assertSame(1, Artisan::call('acms:convert-legacy-payments', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => $authorizedOperator->email,
            '--authorization-ref' => 'SYN-BAD-SHA',
            '--expected-sha256' => str_repeat('0', 64),
        ]));

        $nonSyntheticBatch = LegacyImportBatch::factory()->create([
            'dataset_id' => 'non-synthetic-h4-blocked',
            'is_synthetic' => false,
        ]);

        $this->assertSame(1, Artisan::call('acms:convert-legacy-payments', [
            '--batch' => (string) $nonSyntheticBatch->id,
            '--synthetic' => true,
            '--operator' => $authorizedOperator->email,
            '--authorization-ref' => 'SYN-NON-SYNTH',
        ]));

        $obligationsRun = LegacyConversionRun::factory()->create([
            'batch_id' => $batch->id,
            'conversion_scope' => LegacyConversionScope::Obligations,
            'mapping_version' => 'obligations-v1',
            'source_dataset_id' => $batch->dataset_id,
            'source_sha256' => $batch->source_sha256,
            'status' => LegacyConversionRunStatus::Interrupted,
            'interrupted_at' => now()->utc(),
            'completed_at' => null,
        ]);

        $this->assertSame(1, Artisan::call('acms:convert-legacy-payments', [
            '--resume-run' => (string) $obligationsRun->id,
            '--synthetic' => true,
            '--operator' => $authorizedOperator->email,
            '--authorization-ref' => 'SYN-WRONG-SCOPE',
        ]));
        $this->assertStringContainsString('belongs to scope "obligations"', Artisan::output());

        $this->assertSame(0, PaymentSubmission::query()->count());
        $this->assertSame(0, ConfirmedPayment::query()->count());

        $activePaymentsRun = LegacyConversionRun::factory()->create([
            'batch_id' => $batch->id,
            'conversion_scope' => LegacyConversionScope::Payments,
            'mapping_version' => 'payments-v1',
            'source_dataset_id' => $batch->dataset_id,
            'source_sha256' => $batch->source_sha256,
            'status' => LegacyConversionRunStatus::Running,
            'completed_at' => null,
        ]);

        $this->assertSame(1, Artisan::call('acms:convert-legacy-payments', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => $authorizedOperator->email,
            '--authorization-ref' => 'SYN-CONCURRENT',
        ]));
        $this->assertStringContainsString('already active', Artisan::output());
        $this->assertSame(0, ConfirmedPayment::query()->count());

        $activePaymentsRun->update([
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

            $lockKey = sprintf('acms:legacy_conversion:%d:%s', $batch->id, LegacyConversionScope::Payments->value);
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
