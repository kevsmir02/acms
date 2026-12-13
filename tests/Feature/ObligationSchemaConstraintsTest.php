<?php

namespace Tests\Feature;

use App\Enums\FeeScheduleKind;
use App\Enums\ObligationKind;
use App\Enums\ObligationProvenanceSource;
use App\Enums\ObligationStatus;
use App\Models\BalanceDefinition;
use App\Models\FeeSchedule;
use App\Models\FiscalYear;
use App\Models\Member;
use App\Models\Obligation;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ObligationSchemaConstraintsTest extends TestCase
{
    use RefreshDatabase;

    public function test_postgresql_schema_uses_numeric_12_2_and_zero_prefilled_paid_column(): void
    {
        $obligationColumns = DB::select(<<<'SQL'
            SELECT column_name, data_type, numeric_precision, numeric_scale
            FROM information_schema.columns
            WHERE table_schema = 'public'
              AND table_name = 'obligations'
              AND column_name IN ('original_amount_owed', 'amount_owed', 'amount_paid')
        SQL);

        $byName = collect($obligationColumns)->keyBy('column_name');

        $this->assertArrayHasKey('original_amount_owed', $byName->all());
        $this->assertSame('numeric', $byName['original_amount_owed']->data_type);
        $this->assertSame(12, (int) $byName['original_amount_owed']->numeric_precision);
        $this->assertSame(2, (int) $byName['original_amount_owed']->numeric_scale);

        $this->assertArrayHasKey('amount_owed', $byName->all());
        $this->assertSame('numeric', $byName['amount_owed']->data_type);
        $this->assertSame(12, (int) $byName['amount_owed']->numeric_precision);
        $this->assertSame(2, (int) $byName['amount_owed']->numeric_scale);

        $this->assertArrayNotHasKey('amount_paid', $byName->all());

        $eventColumns = DB::select(<<<'SQL'
            SELECT column_name, data_type, numeric_precision, numeric_scale
            FROM information_schema.columns
            WHERE table_schema = 'public'
              AND table_name = 'obligation_events'
              AND column_name IN ('before_amount_owed', 'after_amount_owed')
        SQL);

        $eventsByName = collect($eventColumns)->keyBy('column_name');

        foreach (['before_amount_owed', 'after_amount_owed'] as $column) {
            $this->assertArrayHasKey($column, $eventsByName->all());
            $this->assertSame('numeric', $eventsByName[$column]->data_type);
            $this->assertSame(12, (int) $eventsByName[$column]->numeric_precision);
            $this->assertSame(2, (int) $eventsByName[$column]->numeric_scale);
        }
    }

    public function test_database_enforces_nullable_safe_uniqueness_for_fiscal_year_and_non_fiscal_year_schedules(): void
    {
        $member = Member::factory()->create();
        $fiscalYear = FiscalYear::factory()->forStartYear(2025)->create();

        $fySchedule = FeeSchedule::factory()->create([
            'name' => 'FY Annual Dues',
            'kind' => FeeScheduleKind::AnnualDues,
            'fiscal_year_id' => $fiscalYear->id,
            'nominal_total' => '2900.00',
        ]);

        $nonFySchedule = FeeSchedule::factory()->create([
            'name' => 'Non-FY Special Assessment',
            'kind' => FeeScheduleKind::SpecialAssessment,
            'fiscal_year_id' => null,
            'nominal_total' => '500.00',
        ]);

        $firstFy = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fiscalYear->id,
            'fee_schedule_id' => $fySchedule->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'status' => ObligationStatus::Active,
        ]);

        $this->assertInsertFailsWithSqlState([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues->value,
            'fiscal_year_id' => $fiscalYear->id,
            'fee_schedule_id' => $fySchedule->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'status' => ObligationStatus::Active->value,
            'needs_review' => false,
            'assigned_at' => now()->utc(),
            'assigned_date_unknown' => false,
        ], '23505');

        $firstFy->update([
            'status' => ObligationStatus::Voided,
            'voided_at' => now()->utc(),
        ]);

        $replacementFy = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fiscalYear->id,
            'fee_schedule_id' => $fySchedule->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'status' => ObligationStatus::Active,
        ]);
        $this->assertNotSame($firstFy->id, $replacementFy->id);

        $firstNonFy = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::SpecialAssessment,
            'fiscal_year_id' => null,
            'fee_schedule_id' => $nonFySchedule->id,
            'original_amount_owed' => '500.00',
            'amount_owed' => '500.00',
            'status' => ObligationStatus::Active,
        ]);

        $this->assertInsertFailsWithSqlState([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::SpecialAssessment->value,
            'fiscal_year_id' => null,
            'fee_schedule_id' => $nonFySchedule->id,
            'original_amount_owed' => '500.00',
            'amount_owed' => '500.00',
            'status' => ObligationStatus::Active->value,
            'needs_review' => false,
            'assigned_at' => now()->utc(),
            'assigned_date_unknown' => false,
        ], '23505');

        $firstNonFy->update([
            'status' => ObligationStatus::Voided,
            'voided_at' => now()->utc(),
        ]);

        $replacementNonFy = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::SpecialAssessment,
            'fiscal_year_id' => null,
            'fee_schedule_id' => $nonFySchedule->id,
            'original_amount_owed' => '500.00',
            'amount_owed' => '500.00',
            'status' => ObligationStatus::Active,
        ]);
        $this->assertNotSame($firstNonFy->id, $replacementNonFy->id);
    }

    public function test_database_enforces_assigned_date_unknown_mutual_exclusivity_legacy_triple_and_check_constraints(): void
    {
        $member = Member::factory()->create();
        $balanceDefinition = BalanceDefinition::factory()->create();

        $unknownDateObligation = Obligation::factory()->historicalBalance($balanceDefinition)->create([
            'member_id' => $member->id,
            'assigned_at' => null,
            'assigned_date_unknown' => true,
            'legacy_source_dataset' => 'synthetic-legacy-2026-12',
            'legacy_source_collection' => 'legacy_balances',
            'legacy_source_record_ref' => 'bal-001',
        ]);

        $this->assertNull($unknownDateObligation->assigned_at);
        $this->assertTrue($unknownDateObligation->assigned_date_unknown);

        $invalidCases = [
            [
                'data' => [
                    'member_id' => $member->id,
                    'obligation_kind' => ObligationKind::HistoricalBalance->value,
                    'balance_definition_id' => $balanceDefinition->id,
                    'original_amount_owed' => '100.00',
                    'amount_owed' => '100.00',
                    'status' => ObligationStatus::Active->value,
                    'needs_review' => false,
                    'assigned_at' => now()->utc(),
                    'assigned_date_unknown' => true,
                    'covered_period_label' => 'Pre-2024',
                    'provenance_source' => ObligationProvenanceSource::PaperRecord->value,
                ],
                'code' => '23514',
            ],
            [
                'data' => [
                    'member_id' => $member->id,
                    'obligation_kind' => ObligationKind::HistoricalBalance->value,
                    'balance_definition_id' => $balanceDefinition->id,
                    'original_amount_owed' => '100.00',
                    'amount_owed' => '100.00',
                    'status' => ObligationStatus::Active->value,
                    'needs_review' => false,
                    'assigned_at' => null,
                    'assigned_date_unknown' => false,
                    'covered_period_label' => 'Pre-2024',
                    'provenance_source' => ObligationProvenanceSource::PaperRecord->value,
                ],
                'code' => '23514',
            ],
            [
                'data' => [
                    'member_id' => $member->id,
                    'obligation_kind' => ObligationKind::HistoricalBalance->value,
                    'balance_definition_id' => $balanceDefinition->id,
                    'original_amount_owed' => '100.00',
                    'amount_owed' => '100.00',
                    'status' => ObligationStatus::Active->value,
                    'needs_review' => false,
                    'assigned_at' => now()->utc(),
                    'assigned_date_unknown' => false,
                    'covered_period_label' => 'Pre-2024',
                    'provenance_source' => ObligationProvenanceSource::LegacyArchive->value,
                    'legacy_source_dataset' => 'only-dataset',
                    'legacy_source_collection' => null,
                    'legacy_source_record_ref' => null,
                ],
                'code' => '23514',
            ],
            [
                'data' => [
                    'member_id' => $member->id,
                    'obligation_kind' => ObligationKind::HistoricalBalance->value,
                    'balance_definition_id' => $balanceDefinition->id,
                    'original_amount_owed' => '100.00',
                    'amount_owed' => '100.00',
                    'status' => ObligationStatus::Active->value,
                    'needs_review' => false,
                    'assigned_at' => now()->utc(),
                    'assigned_date_unknown' => false,
                    'covered_period_label' => 'Pre-2024',
                    'provenance_source' => ObligationProvenanceSource::LegacyArchive->value,
                    'legacy_source_dataset' => 'synthetic-legacy-2026-12',
                    'legacy_source_collection' => 'legacy_balances',
                    'legacy_source_record_ref' => 'bal-001',
                ],
                'code' => '23505',
            ],
            [
                'data' => [
                    'member_id' => $member->id,
                    'obligation_kind' => ObligationKind::HistoricalBalance->value,
                    'balance_definition_id' => $balanceDefinition->id,
                    'original_amount_owed' => '100.00',
                    'amount_owed' => '-1.00',
                    'status' => ObligationStatus::Active->value,
                    'needs_review' => false,
                    'assigned_at' => now()->utc(),
                    'assigned_date_unknown' => false,
                    'covered_period_label' => 'Pre-2024',
                    'provenance_source' => ObligationProvenanceSource::PaperRecord->value,
                ],
                'code' => '23514',
            ],
            [
                'data' => [
                    'member_id' => $member->id,
                    'obligation_kind' => ObligationKind::HistoricalBalance->value,
                    'balance_definition_id' => $balanceDefinition->id,
                    'original_amount_owed' => '100.00',
                    'amount_owed' => '100.00',
                    'status' => ObligationStatus::Active->value,
                    'needs_review' => false,
                    'assigned_at' => now()->utc(),
                    'assigned_date_unknown' => false,
                    'covered_period_label' => 'Pre-2024',
                    'provenance_source' => null,
                ],
                'code' => '23514',
            ],
            [
                'data' => [
                    'member_id' => $member->id,
                    'obligation_kind' => ObligationKind::HistoricalBalance->value,
                    'balance_definition_id' => $balanceDefinition->id,
                    'original_amount_owed' => '100.00',
                    'amount_owed' => '100.00',
                    'status' => ObligationStatus::Active->value,
                    'needs_review' => true,
                    'review_flagged_at' => null,
                    'assigned_at' => now()->utc(),
                    'assigned_date_unknown' => false,
                    'covered_period_label' => 'Pre-2024',
                    'provenance_source' => ObligationProvenanceSource::PaperRecord->value,
                ],
                'code' => '23514',
            ],
        ];

        foreach ($invalidCases as $case) {
            $this->assertInsertFailsWithSqlState($case['data'], $case['code']);
        }
    }

    public function test_database_allows_signed_negative_historical_balances_only_with_full_legacy_provenance_and_immutable_original_amount(): void
    {
        $member = Member::factory()->create();
        $balanceDefinition = BalanceDefinition::factory()->create();

        $signedLegacyBalance = Obligation::factory()->historicalBalance($balanceDefinition)->create([
            'member_id' => $member->id,
            'original_amount_owed' => '-350.00',
            'amount_owed' => '-350.00',
            'assigned_at' => null,
            'assigned_date_unknown' => true,
            'covered_period_label' => 'Archived 2024 Credit Reversal',
            'provenance_source' => ObligationProvenanceSource::LegacyArchive,
            'legacy_source_dataset' => 'synthetic-legacy-signed',
            'legacy_source_collection' => 'user_payments_archive_2024',
            'legacy_source_record_ref' => '5901',
        ]);

        $this->assertSame('-350.00', $signedLegacyBalance->original_amount_owed->toDecimalString());
        $this->assertSame('-350.00', $signedLegacyBalance->amount_owed->toDecimalString());

        $this->assertInsertFailsWithSqlState([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::HistoricalBalance->value,
            'balance_definition_id' => $balanceDefinition->id,
            'original_amount_owed' => '-350.00',
            'amount_owed' => '-350.00',
            'status' => ObligationStatus::Active->value,
            'needs_review' => false,
            'assigned_at' => null,
            'assigned_date_unknown' => true,
            'covered_period_label' => 'Manual Negative Rejected',
            'provenance_source' => ObligationProvenanceSource::PaperRecord->value,
        ], '23514');

        $this->assertInsertFailsWithSqlState([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::HistoricalBalance->value,
            'balance_definition_id' => $balanceDefinition->id,
            'original_amount_owed' => '-350.00',
            'amount_owed' => '-200.00',
            'status' => ObligationStatus::Active->value,
            'needs_review' => false,
            'assigned_at' => null,
            'assigned_date_unknown' => true,
            'covered_period_label' => 'Mismatched Signed Rejected',
            'provenance_source' => ObligationProvenanceSource::LegacyArchive->value,
            'legacy_source_dataset' => 'synthetic-legacy-signed',
            'legacy_source_collection' => 'user_payments_archive_2024',
            'legacy_source_record_ref' => '5902',
        ], '23514');

        $this->assertInsertFailsWithSqlState([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues->value,
            'original_amount_owed' => '-350.00',
            'amount_owed' => '-350.00',
            'status' => ObligationStatus::Active->value,
            'needs_review' => false,
            'assigned_at' => now()->utc(),
            'assigned_date_unknown' => false,
            'legacy_source_dataset' => 'synthetic-legacy-signed',
            'legacy_source_collection' => 'user_payments',
            'legacy_source_record_ref' => '5903',
        ], '23514');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertInsertFailsWithSqlState(array $data, string $expectedSqlState): void
    {
        try {
            DB::transaction(static function () use ($data): void {
                DB::table('obligations')->insert(array_merge($data, [
                    'created_at' => now()->utc(),
                    'updated_at' => now()->utc(),
                ]));
            });

            $this->fail(sprintf('Expected SQLSTATE %s for invalid obligation insert.', $expectedSqlState));
        } catch (QueryException $exception) {
            $this->assertSame($expectedSqlState, $exception->getCode());
        }
    }
}
