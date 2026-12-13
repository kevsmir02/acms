<?php

namespace Tests\Feature;

use App\Enums\FeeScheduleComponentType;
use App\Enums\FeeScheduleKind;
use App\Enums\LegacyConversionRunStatus;
use App\Enums\LegacyConversionScope;
use App\Enums\LegacyConversionState;
use App\Enums\LegacyConversionUnitStatus;
use App\Enums\LegacyDiscrepancyClassification;
use App\Enums\LegacyDiscrepancyCode;
use App\Enums\LegacyDiscrepancyDispositionStatus;
use App\Enums\LegacySourceCollection;
use App\Enums\ObligationKind;
use App\Enums\ObligationProvenanceSource;
use App\Enums\ObligationStatus;
use App\Enums\Permission;
use App\Models\ConfirmedPayment;
use App\Models\FeeSchedule;
use App\Models\FeeScheduleComponent;
use App\Models\FiscalYear;
use App\Models\LegacyConversionRun;
use App\Models\LegacyConversionUnit;
use App\Models\LegacyImportBatch;
use App\Models\LegacyReconciliationDiscrepancy;
use App\Models\LegacyStagedRecord;
use App\Models\Member;
use App\Models\MembershipClassification;
use App\Models\Obligation;
use App\Models\PaymentAllocation;
use App\Models\PaymentSubmission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class LegacyObligationConversionCliTest extends TestCase
{
    use RefreshDatabase;

    public function test_converts_approved_obligations_and_paper_balances_from_synthetic_fixture_preserves_bundled_totals_holds_unresolved_exceptions_and_creates_no_settlement(): void
    {
        $operator = User::factory()->create(['email' => 'operator.h3@synthetic.acms.test']);
        $operator->grantPermission(Permission::ViewMigrationReconciliation);
        $operator->grantPermission(Permission::RecordMigrationDispositions);

        $fy2025 = FiscalYear::factory()->forStartYear(2025)->create([
            'label' => 'FY 2025-2026',
        ]);
        $regularClassification = MembershipClassification::activeDefault();

        $liveSchedule = FeeSchedule::factory()->create([
            'name' => 'Live FY 2025-2026 Regular Annual Dues (Repriced)',
            'kind' => FeeScheduleKind::AnnualDues,
            'fiscal_year_id' => $fy2025->id,
            'membership_classification_id' => $regularClassification->id,
            'nominal_total' => '2900.00',
        ]);
        FeeScheduleComponent::factory()->create([
            'fee_schedule_id' => $liveSchedule->id,
            'component_type' => FeeScheduleComponentType::PmaDues,
            'label' => 'PMA Dues',
            'amount' => '1800.00',
            'sort_order' => 0,
        ]);
        FeeScheduleComponent::factory()->create([
            'fee_schedule_id' => $liveSchedule->id,
            'component_type' => FeeScheduleComponentType::AcmsDues,
            'label' => 'ACMS Dues',
            'amount' => '700.00',
            'sort_order' => 1,
        ]);
        FeeScheduleComponent::factory()->create([
            'fee_schedule_id' => $liveSchedule->id,
            'component_type' => FeeScheduleComponentType::MutualAidDues,
            'label' => 'Mutual Aid Dues',
            'amount' => '400.00',
            'sort_order' => 2,
        ]);

        $this->artisan('acms:stage-legacy-dataset', ['--synthetic' => true])
            ->assertSuccessful();

        $batch = LegacyImportBatch::query()->sole();

        $this->artisan('acms:convert-legacy-members', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => $operator->email,
            '--authorization-ref' => 'SYN-H2-PRE-H3-01',
        ])->assertSuccessful();

        $exitCode = Artisan::call('acms:convert-legacy-obligations', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => $operator->email,
            '--authorization-ref' => 'SYN-H3-AUTH-2026-01',
            '--mapping-version' => 'obligations-v1',
            '--expected-sha256' => $batch->source_sha256,
        ]);
        $cliOutput = Artisan::output();

        $this->assertSame(0, $exitCode, $cliOutput);

        $run = LegacyConversionRun::query()
            ->where('conversion_scope', LegacyConversionScope::Obligations)
            ->sole();

        $this->assertSame($batch->id, $run->batch_id);
        $this->assertSame(LegacyConversionScope::Obligations, $run->conversion_scope);
        $this->assertSame('obligations-v1', $run->mapping_version);
        $this->assertTrue($run->is_synthetic);
        $this->assertSame('SYN-H3-AUTH-2026-01', $run->authorization_reference);
        $this->assertSame($operator->id, $run->initiated_by_user_id);
        $this->assertSame(LegacyConversionRunStatus::Completed, $run->status);
        $this->assertSame(13, $run->total_units_count);
        $this->assertSame(4, $run->converted_units_count);
        $this->assertSame(0, $run->reused_units_count);
        $this->assertSame(9, $run->held_units_count);
        $this->assertSame(0, $run->excluded_units_count);
        $this->assertSame(0, $run->failed_units_count);

        $this->assertSame(4, Obligation::query()->count());
        $this->assertSame(0, PaymentSubmission::query()->count());
        $this->assertSame(0, ConfirmedPayment::query()->count());
        $this->assertSame(0, PaymentAllocation::query()->count());

        $alpha = Member::query()
            ->where('legacy_source_dataset', $batch->dataset_id)
            ->where('legacy_source_record_ref', '101')
            ->sole();
        $zeta = Member::query()
            ->where('legacy_source_dataset', $batch->dataset_id)
            ->where('legacy_source_record_ref', '106')
            ->sole();
        $eta = Member::query()
            ->where('legacy_source_dataset', $batch->dataset_id)
            ->where('legacy_source_record_ref', '107')
            ->sole();

        $current5001 = Obligation::query()
            ->where('legacy_source_dataset', $batch->dataset_id)
            ->where('legacy_source_collection', LegacySourceCollection::UserPayments->value)
            ->where('legacy_source_record_ref', '5001')
            ->sole();

        $this->assertSame($alpha->id, $current5001->member_id);
        $this->assertSame(ObligationKind::HistoricalBalance, $current5001->obligation_kind);
        $this->assertSame(ObligationStatus::Active, $current5001->status);
        $this->assertSame(ObligationProvenanceSource::LegacyCurrent, $current5001->provenance_source);
        $this->assertSame($fy2025->id, $current5001->fiscal_year_id);
        $this->assertNull($current5001->fee_schedule_id);
        $this->assertNotNull($current5001->balance_definition_id);
        $this->assertSame('2500.00', $current5001->original_amount_owed->toDecimalString());
        $this->assertSame('2500.00', $current5001->amount_owed->toDecimalString());
        $this->assertNull($current5001->assigned_at);
        $this->assertTrue($current5001->assigned_date_unknown);
        $this->assertCount(3, $current5001->component_breakdown ?? []);
        $this->assertSame('1500.00', $current5001->component_breakdown[0]['amount'] ?? null);
        $this->assertSame('700.00', $current5001->component_breakdown[1]['amount'] ?? null);
        $this->assertSame('300.00', $current5001->component_breakdown[2]['amount'] ?? null);

        $current5002 = Obligation::query()
            ->where('legacy_source_dataset', $batch->dataset_id)
            ->where('legacy_source_collection', LegacySourceCollection::UserPayments->value)
            ->where('legacy_source_record_ref', '5002')
            ->sole();

        $this->assertSame($alpha->id, $current5002->member_id);
        $this->assertSame(ObligationProvenanceSource::LegacyCurrent, $current5002->provenance_source);
        $this->assertSame('2200.00', $current5002->original_amount_owed->toDecimalString());
        $this->assertSame('2200.00', $current5002->amount_owed->toDecimalString());
        $this->assertNull($current5002->original_component_breakdown);
        $this->assertNull($current5002->component_breakdown);
        $this->assertNull($current5002->assigned_at);
        $this->assertTrue($current5002->assigned_date_unknown);

        $current5003 = Obligation::query()
            ->where('legacy_source_dataset', $batch->dataset_id)
            ->where('legacy_source_collection', LegacySourceCollection::UserPayments->value)
            ->where('legacy_source_record_ref', '5003')
            ->sole();

        $this->assertSame($zeta->id, $current5003->member_id);
        $this->assertSame('2500.00', $current5003->amount_owed->toDecimalString());
        $this->assertNull($current5003->assigned_at);
        $this->assertTrue($current5003->assigned_date_unknown);

        $paper8001 = Obligation::query()
            ->where('legacy_source_dataset', $batch->dataset_id)
            ->where('legacy_source_collection', LegacySourceCollection::UserBalance->value)
            ->where('legacy_source_record_ref', '8001')
            ->sole();

        $this->assertSame($eta->id, $paper8001->member_id);
        $this->assertSame(ObligationProvenanceSource::PaperRecord, $paper8001->provenance_source);
        $this->assertSame('1500.00', $paper8001->original_amount_owed->toDecimalString());
        $this->assertSame('1500.00', $paper8001->amount_owed->toDecimalString());
        $this->assertSame('2023-06-01..2024-05-31', $paper8001->covered_period_label);
        $this->assertNull($paper8001->component_breakdown);
        $this->assertNull($paper8001->assigned_at);
        $this->assertTrue($paper8001->assigned_date_unknown);

        $heldKeys = LegacyConversionUnit::query()
            ->where('conversion_run_id', $run->id)
            ->where('status', LegacyConversionUnitStatus::Held)
            ->orderBy('unit_key')
            ->pluck('unit_key')
            ->all();

        $this->assertSame([
            'user_balance::8002',
            'user_balance::8003',
            'user_balance::8004',
            'user_payments::5004',
            'user_payments::5005',
            'user_payments::5006',
            'user_payments_archive_2024::5001',
            'user_payments_archive_2024::5002',
            'user_payments_archive_2024::5007',
        ], $heldKeys);

        $staged5001 = LegacyStagedRecord::query()
            ->where('batch_id', $batch->id)
            ->where('legacy_source_collection', LegacySourceCollection::UserPayments)
            ->where('legacy_source_record_ref', '5001')
            ->sole();
        $this->assertSame(LegacyConversionState::Converted, $staged5001->conversion_state);
        $this->assertSame('obligation', $staged5001->converted_target_type);
        $this->assertSame($current5001->id, $staged5001->converted_target_id);
        $this->assertSame(7, $batch->fresh()?->converted_record_count);

        LegacyReconciliationDiscrepancy::query()
            ->where('batch_id', $batch->id)
            ->where('legacy_source_collection', LegacySourceCollection::UserPaymentsArchive2024)
            ->where('legacy_source_record_ref', '5001')
            ->where('discrepancy_code', LegacyDiscrepancyCode::NegativeOrZeroArchiveAmount)
            ->update([
                'classification' => LegacyDiscrepancyClassification::SourceGap,
                'disposition_status' => LegacyDiscrepancyDispositionStatus::AcceptedSourceGap,
            ]);

        $secondExitCode = Artisan::call('acms:convert-legacy-obligations', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => $operator->email,
            '--authorization-ref' => 'SYN-H3-AUTH-2026-02',
        ]);
        $this->assertSame(0, $secondExitCode, Artisan::output());

        $secondRun = LegacyConversionRun::query()
            ->where('conversion_scope', LegacyConversionScope::Obligations)
            ->orderByDesc('id')
            ->firstOrFail();

        $this->assertSame(1, $secondRun->converted_units_count);
        $this->assertSame(4, $secondRun->reused_units_count);
        $this->assertSame(8, $secondRun->held_units_count);
        $this->assertSame(5, Obligation::query()->count());
        $this->assertSame(0, ConfirmedPayment::query()->count());

        $archive5001 = Obligation::query()
            ->where('legacy_source_dataset', $batch->dataset_id)
            ->where('legacy_source_collection', LegacySourceCollection::UserPaymentsArchive2024->value)
            ->where('legacy_source_record_ref', '5001')
            ->sole();

        $this->assertNotSame($current5001->id, $archive5001->id);
        $this->assertSame($alpha->id, $archive5001->member_id);
        $this->assertSame(ObligationProvenanceSource::LegacyArchive, $archive5001->provenance_source);
        $this->assertSame('2000.00', $archive5001->original_amount_owed->toDecimalString());
        $this->assertSame('2000.00', $archive5001->amount_owed->toDecimalString());
        $this->assertNull($archive5001->fiscal_year_id);
        $this->assertNull($archive5001->component_breakdown);
        $this->assertNull($archive5001->assigned_at);
        $this->assertTrue($archive5001->assigned_date_unknown);
        $this->assertStringContainsString('-250.50', (string) $archive5001->provenance_notes);
    }

    public function test_handles_overlapping_ids_dated_and_undated_paper_balances_absent_year_signed_negative_entries_approved_exemptions_and_explicit_exclusions(): void
    {
        $operator = User::factory()->create(['email' => 'operator.h3.edge@synthetic.acms.test']);
        $operator->grantPermission(Permission::ViewMigrationReconciliation);
        $operator->grantPermission(Permission::RecordMigrationDispositions);

        $tempRoot = sys_get_temp_dir().'/acms-h3-edges-'.uniqid('', true);
        mkdir($tempRoot, 0755, true);
        $manifestPath = $tempRoot.'/synthetic-h3-edges.json';

        file_put_contents($manifestPath, json_encode([
            'dataset_id' => 'synthetic-h3-edges-v1',
            'source_label' => 'Synthetic H3 Edge Coverage Fixture',
            'is_synthetic' => true,
            'collections' => [
                'member_category' => [
                    ['id' => 1, 'name' => 'Regular Member', 'status' => 'ACTIVE'],
                    ['id' => 2, 'name' => 'Emeritus Member', 'status' => 'ACTIVE'],
                ],
                'users' => [
                    [
                        'id' => 301,
                        'username' => 'syn_edge_301',
                        'first_name' => 'Sample',
                        'middle_name' => 'H',
                        'last_name' => 'EdgeMember',
                        'pma_number' => 'SYN-PMA-0301',
                        'prc_number' => 'SYN-PRC-0301',
                        'member_category_id' => 1,
                        'category_name' => 'Regular Member',
                        'date_of_birth' => '1980-01-10',
                        'status' => 'ACTIVE',
                    ],
                ],
                'payments' => [
                    [
                        'id' => 2001,
                        'title' => 'FY 2025-2026 Regular Dues',
                        'amount' => '2500.00',
                        'status' => 'ACTIVE',
                        'is_bundled' => true,
                        'components' => null,
                    ],
                    [
                        'id' => 2002,
                        'title' => 'FY 2026-2027 Emeritus Exempt Dues',
                        'amount' => '0.00',
                        'status' => 'ACTIVE',
                        'is_bundled' => false,
                        'components' => [],
                    ],
                    [
                        'id' => 2003,
                        'title' => 'FY 2024-2025 Unapproved Zero Entry',
                        'amount' => '0.00',
                        'status' => 'ACTIVE',
                        'is_bundled' => false,
                        'components' => [],
                    ],
                ],
                'payments_archive_2024' => [
                    [
                        'id' => 2001,
                        'title' => 'Archive Unspecified Year Bundle',
                        'amount' => '2000.00',
                        'status' => 'ARCHIVED',
                        'is_bundled' => true,
                        'components' => [],
                    ],
                    [
                        'id' => 2004,
                        'title' => 'Archived Credit Reversal',
                        'amount' => '-350.00',
                        'status' => 'ARCHIVED',
                        'is_bundled' => false,
                        'components' => [],
                    ],
                    [
                        'id' => 2005,
                        'title' => 'Archived Excluded Bundle',
                        'amount' => '900.00',
                        'status' => 'ARCHIVED',
                        'is_bundled' => true,
                        'components' => [],
                    ],
                ],
                'user_payments' => [
                    [
                        'id' => 6001,
                        'user_id' => 301,
                        'payment_id' => 2001,
                        'amount_due' => '2500.00',
                        'amount_paid' => '2500.00',
                        'status' => 'PAID',
                        'assigned_at' => '2025-07-15 10:00:00',
                    ],
                    [
                        'id' => 6003,
                        'user_id' => 301,
                        'payment_id' => 2002,
                        'amount_due' => '0.00',
                        'amount_paid' => '0.00',
                        'status' => 'EXEMPT',
                        'assigned_at' => '2025-07-16 09:00:00',
                        'is_exempt' => true,
                        'exemption_rule_label' => 'Emeritus Full Exemption',
                        'exemption_notes' => 'Approved under Board Resolution 2025-04.',
                        'exempt_components' => ['pma_dues', 'acms_dues', 'mutual_aid_dues'],
                    ],
                    [
                        'id' => 6004,
                        'user_id' => 301,
                        'payment_id' => 2003,
                        'amount_due' => '0.00',
                        'amount_paid' => '0.00',
                        'status' => 'PENDING',
                    ],
                ],
                'user_payments_archive_2024' => [
                    [
                        'id' => 6001,
                        'user_id' => 301,
                        'payment_id' => 2001,
                        'amount_due' => '2000.00',
                        'amount_paid' => '0.00',
                        'status' => 'UNPAID',
                    ],
                    [
                        'id' => 6002,
                        'user_id' => 301,
                        'payment_id' => 2004,
                        'amount_due' => '-350.00',
                        'amount_paid' => '-350.00',
                        'status' => 'ARCHIVED',
                    ],
                    [
                        'id' => 6005,
                        'user_id' => 301,
                        'payment_id' => 2005,
                        'amount_due' => '900.00',
                        'amount_paid' => '0.00',
                        'status' => 'ARCHIVED',
                    ],
                ],
                'balance' => [
                    [
                        'id' => 7101,
                        'label' => 'Pre-2024 Paper Ledger Arrears',
                        'period_start' => '2023-06-01',
                        'period_end' => '2024-05-31',
                        'amount' => '1200.50',
                        'status' => 'ACTIVE',
                        'fiscal_boundary_ambiguous' => false,
                    ],
                    [
                        'id' => 7102,
                        'label' => 'Legacy Undated Paper Arrears',
                        'amount' => '850.25',
                        'status' => 'ACTIVE',
                        'fiscal_boundary_ambiguous' => false,
                    ],
                ],
                'user_balance' => [
                    [
                        'id' => 9001,
                        'user_id' => 301,
                        'balance_id' => 7101,
                        'covered_period' => '2023-06-01..2024-05-31',
                        'period_start' => '2023-06-01',
                        'period_end' => '2024-05-31',
                        'amount' => '1200.50',
                        'status' => 'UNPAID',
                        'assigned_at' => '2025-07-20 14:30:00',
                    ],
                    [
                        'id' => 9002,
                        'user_id' => 301,
                        'balance_id' => 7102,
                        'amount' => '850.25',
                        'status' => 'UNPAID',
                        'assigned_date_unknown' => true,
                    ],
                ],
            ],
        ], JSON_THROW_ON_ERROR));

        $originalRoot = config('acms.legacy_staging.approved_synthetic_root');
        config()->set('acms.legacy_staging.approved_synthetic_root', $tempRoot);

        try {
            $this->artisan('acms:stage-legacy-dataset', [
                'manifest' => $manifestPath,
                '--dataset' => 'synthetic-h3-edges-v1',
                '--synthetic' => true,
            ])->assertSuccessful();

            $batch = LegacyImportBatch::query()
                ->where('dataset_id', 'synthetic-h3-edges-v1')
                ->sole();

            $this->artisan('acms:convert-legacy-members', [
                '--batch' => (string) $batch->id,
                '--synthetic' => true,
                '--operator' => $operator->email,
                '--authorization-ref' => 'SYN-H2-EDGE-01',
            ])->assertSuccessful();

            LegacyReconciliationDiscrepancy::query()
                ->where('batch_id', $batch->id)
                ->where('legacy_source_collection', LegacySourceCollection::UserPaymentsArchive2024)
                ->where('legacy_source_record_ref', '6005')
                ->update([
                    'classification' => LegacyDiscrepancyClassification::SourceGap,
                    'disposition_status' => LegacyDiscrepancyDispositionStatus::ExplicitlyExcluded,
                ]);

            LegacyReconciliationDiscrepancy::query()
                ->where('batch_id', $batch->id)
                ->where('legacy_source_collection', LegacySourceCollection::UserBalance)
                ->where('legacy_source_record_ref', '9002')
                ->where('discrepancy_code', LegacyDiscrepancyCode::BalancePeriodBoundaryConflict)
                ->update([
                    'classification' => LegacyDiscrepancyClassification::SourceGap,
                    'disposition_status' => LegacyDiscrepancyDispositionStatus::AcceptedSourceGap,
                ]);

            LegacyReconciliationDiscrepancy::query()
                ->where('batch_id', $batch->id)
                ->where('legacy_source_collection', LegacySourceCollection::Balance)
                ->where('legacy_source_record_ref', '7102')
                ->where('discrepancy_code', LegacyDiscrepancyCode::BalancePeriodBoundaryConflict)
                ->update([
                    'classification' => LegacyDiscrepancyClassification::SourceGap,
                    'disposition_status' => LegacyDiscrepancyDispositionStatus::AcceptedSourceGap,
                ]);

            LegacyReconciliationDiscrepancy::query()
                ->where('batch_id', $batch->id)
                ->where('legacy_source_collection', LegacySourceCollection::UserPaymentsArchive2024)
                ->where('legacy_source_record_ref', '6001')
                ->where('discrepancy_code', LegacyDiscrepancyCode::NegativeOrZeroArchiveAmount)
                ->update([
                    'classification' => LegacyDiscrepancyClassification::SourceGap,
                    'disposition_status' => LegacyDiscrepancyDispositionStatus::AcceptedSourceGap,
                ]);

            $firstExitCode = Artisan::call('acms:convert-legacy-obligations', [
                '--batch' => (string) $batch->id,
                '--synthetic' => true,
                '--operator' => $operator->email,
                '--authorization-ref' => 'SYN-H3-EDGE-01',
            ]);
            $this->assertSame(0, $firstExitCode, Artisan::output());

            $run1 = LegacyConversionRun::query()
                ->where('batch_id', $batch->id)
                ->where('conversion_scope', LegacyConversionScope::Obligations)
                ->sole();

            $this->assertSame(5, $run1->converted_units_count);
            $this->assertSame(2, $run1->held_units_count);
            $this->assertSame(1, $run1->excluded_units_count);

            $held1 = LegacyConversionUnit::query()
                ->where('conversion_run_id', $run1->id)
                ->where('status', LegacyConversionUnitStatus::Held)
                ->orderBy('unit_key')
                ->pluck('hold_or_failure_code', 'unit_key')
                ->all();

            $this->assertSame([
                'user_payments::6004' => 'unresolved_zero_amount_exception',
                'user_payments_archive_2024::6002' => 'unresolved_signed_exception',
            ], $held1);

            $current6001 = Obligation::query()
                ->where('legacy_source_dataset', $batch->dataset_id)
                ->where('legacy_source_collection', LegacySourceCollection::UserPayments->value)
                ->where('legacy_source_record_ref', '6001')
                ->sole();
            $archive6001 = Obligation::query()
                ->where('legacy_source_dataset', $batch->dataset_id)
                ->where('legacy_source_collection', LegacySourceCollection::UserPaymentsArchive2024->value)
                ->where('legacy_source_record_ref', '6001')
                ->sole();

            $this->assertNotSame($current6001->id, $archive6001->id);
            $this->assertSame(ObligationProvenanceSource::LegacyCurrent, $current6001->provenance_source);
            $this->assertSame('2500.00', $current6001->amount_owed->toDecimalString());
            $this->assertSame('2025-07-15T02:00:00+00:00', $current6001->assigned_at?->utc()->toIso8601String());
            $this->assertFalse($current6001->assigned_date_unknown);

            $this->assertSame(ObligationProvenanceSource::LegacyArchive, $archive6001->provenance_source);
            $this->assertSame('2000.00', $archive6001->amount_owed->toDecimalString());
            $this->assertNull($archive6001->fiscal_year_id);
            $this->assertNull($archive6001->assigned_at);
            $this->assertTrue($archive6001->assigned_date_unknown);

            $exempt6003 = Obligation::query()
                ->where('legacy_source_dataset', $batch->dataset_id)
                ->where('legacy_source_collection', LegacySourceCollection::UserPayments->value)
                ->where('legacy_source_record_ref', '6003')
                ->sole();
            $this->assertSame('0.00', $exempt6003->original_amount_owed->toDecimalString());
            $this->assertSame('0.00', $exempt6003->amount_owed->toDecimalString());
            $this->assertSame('Emeritus Full Exemption', $exempt6003->exemption_basis['ruleLabel'] ?? null);
            $this->assertSame(
                ['pma_dues', 'acms_dues', 'mutual_aid_dues'],
                $exempt6003->exemption_basis['exemptComponents'] ?? null,
            );

            $datedPaper9001 = Obligation::query()
                ->where('legacy_source_dataset', $batch->dataset_id)
                ->where('legacy_source_collection', LegacySourceCollection::UserBalance->value)
                ->where('legacy_source_record_ref', '9001')
                ->sole();
            $this->assertSame(ObligationProvenanceSource::PaperRecord, $datedPaper9001->provenance_source);
            $this->assertSame('1200.50', $datedPaper9001->amount_owed->toDecimalString());
            $this->assertSame('2025-07-20T06:30:00+00:00', $datedPaper9001->assigned_at?->utc()->toIso8601String());
            $this->assertFalse($datedPaper9001->assigned_date_unknown);

            $undatedPaper9002 = Obligation::query()
                ->where('legacy_source_dataset', $batch->dataset_id)
                ->where('legacy_source_collection', LegacySourceCollection::UserBalance->value)
                ->where('legacy_source_record_ref', '9002')
                ->sole();
            $this->assertSame(ObligationProvenanceSource::PaperRecord, $undatedPaper9002->provenance_source);
            $this->assertSame('850.25', $undatedPaper9002->amount_owed->toDecimalString());
            $this->assertNull($undatedPaper9002->fiscal_year_id);
            $this->assertNull($undatedPaper9002->assigned_at);
            $this->assertTrue($undatedPaper9002->assigned_date_unknown);

            LegacyReconciliationDiscrepancy::query()
                ->where('batch_id', $batch->id)
                ->whereIn('legacy_source_collection', [
                    LegacySourceCollection::UserPaymentsArchive2024->value,
                    LegacySourceCollection::PaymentsArchive2024->value,
                ])
                ->where('discrepancy_code', LegacyDiscrepancyCode::NegativeOrZeroArchiveAmount)
                ->update([
                    'classification' => LegacyDiscrepancyClassification::SourceGap,
                    'disposition_status' => LegacyDiscrepancyDispositionStatus::AcceptedSourceGap,
                ]);

            $secondExitCode = Artisan::call('acms:convert-legacy-obligations', [
                '--batch' => (string) $batch->id,
                '--synthetic' => true,
                '--operator' => $operator->email,
                '--authorization-ref' => 'SYN-H3-EDGE-02',
            ]);
            $this->assertSame(0, $secondExitCode, Artisan::output());

            $signed6002 = Obligation::query()
                ->where('legacy_source_dataset', $batch->dataset_id)
                ->where('legacy_source_collection', LegacySourceCollection::UserPaymentsArchive2024->value)
                ->where('legacy_source_record_ref', '6002')
                ->sole();
            $this->assertSame(ObligationProvenanceSource::LegacyArchive, $signed6002->provenance_source);
            $this->assertSame('-350.00', $signed6002->original_amount_owed->toDecimalString());
            $this->assertSame('-350.00', $signed6002->amount_owed->toDecimalString());
            $this->assertNull($signed6002->assigned_at);
            $this->assertTrue($signed6002->assigned_date_unknown);

            $this->assertFalse(
                Obligation::query()
                    ->where('legacy_source_dataset', $batch->dataset_id)
                    ->where('legacy_source_collection', LegacySourceCollection::UserPaymentsArchive2024->value)
                    ->where('legacy_source_record_ref', '6005')
                    ->exists(),
            );
            $this->assertSame(0, ConfirmedPayment::query()->count());
        } finally {
            config()->set('acms.legacy_staging.approved_synthetic_root', $originalRoot);
            @unlink($manifestPath);
            @rmdir($tempRoot);
        }
    }
}
