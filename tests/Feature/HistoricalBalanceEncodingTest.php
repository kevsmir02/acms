<?php

namespace Tests\Feature;

use App\Actions\Finance\EncodeHistoricalBalance;
use App\Enums\ObligationKind;
use App\Enums\ObligationProvenanceSource;
use App\Enums\ObligationStatus;
use App\Enums\Permission;
use App\Models\BalanceDefinition;
use App\Models\Member;
use App\Models\Obligation;
use App\Models\User;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class HistoricalBalanceEncodingTest extends TestCase
{
    use RefreshDatabase;

    public function test_historical_balance_route_denies_guests_members_outsiders_and_unauthorized_staff(): void
    {
        $member = Member::factory()->create();
        $balanceDefinition = BalanceDefinition::factory()->create();

        $payload = [
            'member_id' => (string) $member->id,
            'balance_definition_id' => (string) $balanceDefinition->id,
            'amount_owed' => '1500.75',
            'covered_period_label' => 'Pre-2024 Paper Arrears (2022-2023)',
            'provenance_source' => 'paper_record',
            'provenance_notes' => 'Ledger page 42.',
            'assigned_at' => '2026-06-15T08:30:00Z',
            'assigned_date_unknown' => false,
        ];

        $this->post('/staff/finance/balances', $payload)->assertRedirect('/login');

        $memberUser = User::factory()->forMember($member)->create();
        $outsider = User::factory()->create(['member_id' => null]);
        $scheduleOnlyStaff = User::factory()->create(['member_id' => null]);
        $scheduleOnlyStaff->grantPermission(Permission::ManageFinanceSchedules);
        $scheduleOnlyStaff->grantPermission(Permission::BrowseRoster);

        foreach ([$memberUser, $outsider, $scheduleOnlyStaff] as $unauthorized) {
            $this->actingAs($unauthorized)
                ->post('/staff/finance/balances', $payload)
                ->assertForbidden();
        }

        $this->assertSame(0, Obligation::query()->count());
    }

    public function test_authorized_staff_encodes_historical_balance_with_explicit_assigned_at_or_unknown_date_and_nullable_breakdown(): void
    {
        $member = Member::factory()->create([
            'first_name' => 'Elena',
            'last_name' => 'Santos',
        ]);
        $balanceDefinition = BalanceDefinition::factory()->create([
            'title' => 'Pre-2024 Dues Arrears',
            'is_active' => true,
        ]);

        $operator = User::factory()->create(['member_id' => null]);
        $operator->grantPermission(Permission::ManageFinanceAssessments);
        $operator->grantPermission(Permission::ManageFinanceSchedules);

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/balances', [
                'member_id' => (string) $member->id,
                'balance_definition_id' => (string) $balanceDefinition->id,
                'amount_owed' => '1845.35',
                'covered_period_label' => '  Pre-2024 Paper Ledger (2021-2023)  ',
                'provenance_source' => 'paper_record',
                'provenance_notes' => '  Transcribed from 2023 treasurer ledger p. 19.  ',
                'assigned_at' => '2026-06-15T10:15:00+08:00',
                'assigned_date_unknown' => false,
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHas('status', 'Historical balance has been recorded.');

        $explicitDateObligation = Obligation::query()
            ->where('member_id', $member->id)
            ->where('assigned_date_unknown', false)
            ->firstOrFail();

        $this->assertSame(ObligationKind::HistoricalBalance, $explicitDateObligation->obligation_kind);
        $this->assertSame(ObligationStatus::Active, $explicitDateObligation->status);
        $this->assertSame($balanceDefinition->id, $explicitDateObligation->balance_definition_id);
        $this->assertNull($explicitDateObligation->fee_schedule_id);
        $this->assertNull($explicitDateObligation->fiscal_year_id);
        $this->assertSame('1845.35', $explicitDateObligation->original_amount_owed->toDecimalString());
        $this->assertSame('1845.35', $explicitDateObligation->amount_owed->toDecimalString());
        $this->assertNull($explicitDateObligation->original_component_breakdown);
        $this->assertNull($explicitDateObligation->component_breakdown);
        $this->assertSame('Pre-2024 Paper Ledger (2021-2023)', $explicitDateObligation->covered_period_label);
        $this->assertSame(ObligationProvenanceSource::PaperRecord, $explicitDateObligation->provenance_source);
        $this->assertSame('Transcribed from 2023 treasurer ledger p. 19.', $explicitDateObligation->provenance_notes);
        $this->assertSame('2026-06-15T02:15:00+00:00', $explicitDateObligation->assigned_at?->utc()->toIso8601String());
        $this->assertFalse($explicitDateObligation->assigned_date_unknown);

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/balances', [
                'member_id' => (string) $member->id,
                'balance_definition_id' => (string) $balanceDefinition->id,
                'amount_owed' => '750.00',
                'covered_period_label' => 'Legacy Archive Pre-2021',
                'provenance_source' => 'legacy_archive',
                'provenance_notes' => 'Original assignment date missing in archive.',
                'assigned_at' => null,
                'assigned_date_unknown' => true,
                'legacy_source_dataset' => 'synthetic-legacy-2026-12',
                'legacy_source_collection' => 'legacy_balances',
                'legacy_source_record_ref' => 'syn-bal-1001',
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasNoErrors();

        $unknownDateObligation = Obligation::query()
            ->where('member_id', $member->id)
            ->where('assigned_date_unknown', true)
            ->firstOrFail();

        $this->assertNull($unknownDateObligation->assigned_at);
        $this->assertTrue($unknownDateObligation->assigned_date_unknown);
        $this->assertSame('750.00', $unknownDateObligation->amount_owed->toDecimalString());
        $this->assertSame(ObligationProvenanceSource::LegacyArchive, $unknownDateObligation->provenance_source);
        $this->assertSame('syn-bal-1001', $unknownDateObligation->legacy_source_record_ref);

        $this->actingAs($operator)
            ->post("/staff/finance/balance-definitions/{$balanceDefinition->id}/deactivate")
            ->assertRedirect('/staff/finance/balance-definitions');

        $explicitDateObligation->refresh();
        $this->assertSame('1845.35', $explicitDateObligation->amount_owed->toDecimalString());

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/balances', [
                'member_id' => (string) $member->id,
                'balance_definition_id' => (string) $balanceDefinition->id,
                'amount_owed' => '100.00',
                'covered_period_label' => 'After Deactivation',
                'provenance_source' => 'paper_record',
                'assigned_at' => '2026-06-20T00:00:00Z',
                'assigned_date_unknown' => false,
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasErrors('balance_definition_id');

        $this->assertSame(2, Obligation::query()->count());
    }

    public function test_historical_balance_validation_rejects_ambiguous_dates_bad_amounts_and_partial_legacy_triples(): void
    {
        $member = Member::factory()->create();
        $balanceDefinition = BalanceDefinition::factory()->create(['is_active' => true]);

        $operator = User::factory()->create(['member_id' => null]);
        $operator->grantPermission(Permission::ManageFinanceAssessments);

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/balances', [
                'member_id' => (string) $member->id,
                'balance_definition_id' => (string) $balanceDefinition->id,
                'amount_owed' => '500.00',
                'covered_period_label' => 'Pre-2024',
                'provenance_source' => 'paper_record',
                'assigned_at' => '2026-06-15T00:00:00Z',
                'assigned_date_unknown' => true,
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasErrors('assigned_at');

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/balances', [
                'member_id' => (string) $member->id,
                'balance_definition_id' => (string) $balanceDefinition->id,
                'amount_owed' => '500.00',
                'covered_period_label' => 'Pre-2024',
                'provenance_source' => 'paper_record',
                'assigned_at' => null,
                'assigned_date_unknown' => false,
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasErrors('assigned_at');

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/balances', [
                'member_id' => (string) $member->id,
                'balance_definition_id' => (string) $balanceDefinition->id,
                'amount_owed' => '0.00',
                'covered_period_label' => 'Pre-2024',
                'provenance_source' => 'paper_record',
                'assigned_at' => '2026-06-15T00:00:00Z',
                'assigned_date_unknown' => false,
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasErrors('amount_owed');

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/balances', [
                'member_id' => (string) $member->id,
                'balance_definition_id' => (string) $balanceDefinition->id,
                'amount_owed' => '100.005',
                'covered_period_label' => 'Pre-2024',
                'provenance_source' => 'paper_record',
                'assigned_at' => '2026-06-15T00:00:00Z',
                'assigned_date_unknown' => false,
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasErrors('amount_owed');

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/balances', [
                'member_id' => (string) $member->id,
                'balance_definition_id' => (string) $balanceDefinition->id,
                'amount_owed' => '250.00',
                'covered_period_label' => 'Pre-2024',
                'provenance_source' => 'legacy_current',
                'assigned_at' => '2026-06-15T00:00:00Z',
                'assigned_date_unknown' => false,
                'legacy_source_dataset' => 'only-one-field',
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasErrors('legacy_source_dataset');

        $this->assertSame(0, Obligation::query()->count());
    }

    public function test_historical_balance_rejects_blank_assigned_at_and_parses_naive_asia_manila_timestamps_to_utc(): void
    {
        $member = Member::factory()->create();
        $balanceDefinition = BalanceDefinition::factory()->create(['is_active' => true]);

        $operator = User::factory()->create(['member_id' => null]);
        $operator->grantPermission(Permission::ManageFinanceAssessments);

        foreach (['', '   '] as $blankTimestamp) {
            $this->actingAs($operator)
                ->from('/staff/finance/assessments')
                ->post('/staff/finance/balances', [
                    'member_id' => (string) $member->id,
                    'balance_definition_id' => (string) $balanceDefinition->id,
                    'amount_owed' => '425.50',
                    'covered_period_label' => '2022 Arrears',
                    'provenance_source' => 'paper_record',
                    'assigned_at' => $blankTimestamp,
                    'assigned_date_unknown' => false,
                ])
                ->assertRedirect('/staff/finance/assessments')
                ->assertSessionHasErrors('assigned_at');
        }

        $this->assertSame(0, Obligation::query()->count());

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/balances', [
                'member_id' => (string) $member->id,
                'balance_definition_id' => (string) $balanceDefinition->id,
                'amount_owed' => '980.25',
                'covered_period_label' => '2022 Paper Ledger',
                'provenance_source' => 'paper_record',
                'provenance_notes' => 'Entered from May 2022 ledger.',
                'assigned_at' => '2022-05-15T09:30',
                'assigned_date_unknown' => false,
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasNoErrors();

        $manilaObligation = Obligation::query()
            ->where('member_id', $member->id)
            ->where('assigned_date_unknown', false)
            ->firstOrFail();

        $this->assertSame('980.25', $manilaObligation->amount_owed->toDecimalString());
        $this->assertSame('980.25', $manilaObligation->original_amount_owed->toDecimalString());
        $this->assertFalse($manilaObligation->assigned_date_unknown);
        $this->assertSame('2022-05-15T01:30:00+00:00', $manilaObligation->assigned_at?->utc()->toIso8601String());
        $this->assertNotNull($manilaObligation->created_at);
        $this->assertNotSame(
            $manilaObligation->assigned_at?->utc()->toIso8601String(),
            $manilaObligation->created_at?->utc()->toIso8601String(),
        );
        $this->assertTrue(
            $manilaObligation->created_at->greaterThan(CarbonImmutable::parse('2025-01-01T00:00:00Z')),
        );

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/balances', [
                'member_id' => (string) $member->id,
                'balance_definition_id' => (string) $balanceDefinition->id,
                'amount_owed' => '310.00',
                'covered_period_label' => 'Undated Archive Ledger',
                'provenance_source' => 'legacy_archive',
                'assigned_at' => '',
                'assigned_date_unknown' => true,
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasNoErrors();

        $unknownObligation = Obligation::query()
            ->where('member_id', $member->id)
            ->where('assigned_date_unknown', true)
            ->firstOrFail();

        $this->assertNull($unknownObligation->assigned_at);
        $this->assertTrue($unknownObligation->assigned_date_unknown);
        $this->assertSame('310.00', $unknownObligation->amount_owed->toDecimalString());
        $this->assertNotNull($unknownObligation->created_at);
    }

    public function test_encode_historical_balance_action_enforces_provenance_validation_and_preserves_existing_records(): void
    {
        $member = Member::factory()->create();
        $balanceDefinition = BalanceDefinition::factory()->create(['is_active' => true]);

        $operator = User::factory()->create(['member_id' => null]);
        $operator->grantPermission(Permission::ManageFinanceAssessments);

        $action = app(EncodeHistoricalBalance::class);

        try {
            $action->execute($operator, [
                'member_id' => $member->id,
                'balance_definition_id' => $balanceDefinition->id,
                'amount_owed' => Money::fromDecimalString('650.00'),
                'covered_period_label' => 'Direct Action Missing Timestamp',
                'provenance_source' => ObligationProvenanceSource::PaperRecord,
                'provenance_notes' => null,
                'assigned_at' => null,
                'assigned_date_unknown' => false,
                'legacy_source_dataset' => null,
                'legacy_source_collection' => null,
                'legacy_source_record_ref' => null,
            ]);
            $this->fail('Expected ValidationException when assigned_at is null and assigned_date_unknown is false.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('assigned_at', $exception->errors());
        }

        try {
            $action->execute($operator, [
                'member_id' => $member->id,
                'balance_definition_id' => $balanceDefinition->id,
                'amount_owed' => Money::fromDecimalString('650.00'),
                'covered_period_label' => 'Direct Action Conflicting Timestamp',
                'provenance_source' => ObligationProvenanceSource::LegacyArchive,
                'provenance_notes' => null,
                'assigned_at' => CarbonImmutable::parse('2021-04-01T02:00:00Z'),
                'assigned_date_unknown' => true,
                'legacy_source_dataset' => null,
                'legacy_source_collection' => null,
                'legacy_source_record_ref' => null,
            ]);
            $this->fail('Expected ValidationException when assigned_at is non-null and assigned_date_unknown is true.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('assigned_at', $exception->errors());
        }

        $this->assertSame(0, Obligation::query()->count());

        $existingDated = $action->execute($operator, [
            'member_id' => $member->id,
            'balance_definition_id' => $balanceDefinition->id,
            'amount_owed' => Money::fromDecimalString('1100.25'),
            'covered_period_label' => 'Pre-Existing Dated Arrears',
            'provenance_source' => ObligationProvenanceSource::PaperRecord,
            'provenance_notes' => 'Original ledger entry 1.',
            'assigned_at' => CarbonImmutable::parse('2020-07-10T04:00:00Z'),
            'assigned_date_unknown' => false,
            'legacy_source_dataset' => null,
            'legacy_source_collection' => null,
            'legacy_source_record_ref' => null,
        ]);

        $existingUnknown = $action->execute($operator, [
            'member_id' => $member->id,
            'balance_definition_id' => $balanceDefinition->id,
            'amount_owed' => Money::fromDecimalString('875.50'),
            'covered_period_label' => 'Pre-Existing Unknown Date Arrears',
            'provenance_source' => ObligationProvenanceSource::LegacyArchive,
            'provenance_notes' => 'Original ledger entry 2.',
            'assigned_at' => null,
            'assigned_date_unknown' => true,
            'legacy_source_dataset' => null,
            'legacy_source_collection' => null,
            'legacy_source_record_ref' => null,
        ]);

        $datedOriginalUpdatedAt = $existingDated->updated_at?->utc()->toIso8601String();
        $unknownOriginalUpdatedAt = $existingUnknown->updated_at?->utc()->toIso8601String();

        $this->travel(5)->minutes();

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/balances', [
                'member_id' => (string) $member->id,
                'balance_definition_id' => (string) $balanceDefinition->id,
                'amount_owed' => '250.00',
                'covered_period_label' => 'Rejected Blank Timestamp',
                'provenance_source' => 'paper_record',
                'assigned_at' => '',
                'assigned_date_unknown' => false,
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasErrors('assigned_at');

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post('/staff/finance/balances', [
                'member_id' => (string) $member->id,
                'balance_definition_id' => (string) $balanceDefinition->id,
                'amount_owed' => '320.00',
                'covered_period_label' => 'New Valid Encoding',
                'provenance_source' => 'paper_record',
                'assigned_at' => '2023-08-20T14:45',
                'assigned_date_unknown' => false,
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasNoErrors();

        $existingDated->refresh();
        $existingUnknown->refresh();

        $this->assertSame('2020-07-10T04:00:00+00:00', $existingDated->assigned_at?->utc()->toIso8601String());
        $this->assertFalse($existingDated->assigned_date_unknown);
        $this->assertSame('1100.25', $existingDated->amount_owed->toDecimalString());
        $this->assertSame('1100.25', $existingDated->original_amount_owed->toDecimalString());
        $this->assertSame($datedOriginalUpdatedAt, $existingDated->updated_at?->utc()->toIso8601String());

        $this->assertNull($existingUnknown->assigned_at);
        $this->assertTrue($existingUnknown->assigned_date_unknown);
        $this->assertSame('875.50', $existingUnknown->amount_owed->toDecimalString());
        $this->assertSame('875.50', $existingUnknown->original_amount_owed->toDecimalString());
        $this->assertSame($unknownOriginalUpdatedAt, $existingUnknown->updated_at?->utc()->toIso8601String());
    }
}
