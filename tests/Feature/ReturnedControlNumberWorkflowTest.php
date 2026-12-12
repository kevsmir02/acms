<?php

namespace Tests\Feature;

use App\Enums\FeeScheduleComponentType;
use App\Enums\ObligationKind;
use App\Enums\ObligationStatus;
use App\Enums\Permission;
use App\Enums\PmaNoRemittanceReason;
use App\Enums\PmaReturnedControlLinkageMode;
use App\Enums\ReturnedControlHoldReason;
use App\Enums\ReturnedControlStagingStatus;
use App\Models\CogsControlNumberRequest;
use App\Models\CogsControlNumberRequestLink;
use App\Models\FiscalYear;
use App\Models\Member;
use App\Models\MembershipClassification;
use App\Models\Obligation;
use App\Models\PmaRemittanceFiling;
use App\Models\ReturnedControlNumber;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ReturnedControlNumberWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function createAuthorizedActor(): User
    {
        $actor = User::factory()->create(['member_id' => null]);
        $actor->grantPermission(Permission::ViewReturnedControlNumbers);
        $actor->grantPermission(Permission::RecordReturnedControlNumbers);
        $actor->grantPermission(Permission::ViewPmaRemittanceFilings);

        return $actor;
    }

    public function test_records_individual_returned_control_linked_to_canonical_request_link_with_separate_dates_and_encoding_timestamp(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-07-20T09:15:00Z'));

        try {
            $actor = $this->createAuthorizedActor();
            $member = Member::factory()->create([
                'first_name' => 'Marco',
                'middle_name' => 'Dizon',
                'last_name' => 'Reyes',
                'pma_number' => 'PMA-SYN-3001',
                'prc_number' => '0093001',
                'licence_expiry_date' => '2028-05-01',
            ]);
            $fiscalYear = FiscalYear::factory()->create([
                'label' => 'FY 2025-2026',
                'starts_on' => '2025-06-01',
                'ends_on' => '2026-05-31',
            ]);
            $filing = PmaRemittanceFiling::factory()->create([
                'report_reference' => 'PMA-REM-2026-07-001',
                'recorded_by_user_id' => $actor->id,
            ]);
            $cogsRequest = CogsControlNumberRequest::factory()->create([
                'request_reference' => 'COGS-REQ-2026-07-001',
                'request_reference_normalized' => 'cogs-req-2026-07-001',
                'created_by_user_id' => $actor->id,
            ]);
            $requestLink = CogsControlNumberRequestLink::factory()->create([
                'pma_remittance_filing_id' => $filing->id,
                'cogs_control_number_request_id' => $cogsRequest->id,
                'linked_by_user_id' => $actor->id,
            ]);

            Obligation::factory()->create([
                'member_id' => $member->id,
                'obligation_kind' => ObligationKind::AnnualDues,
                'fiscal_year_id' => $fiscalYear->id,
                'status' => ObligationStatus::Active,
                'amount_owed' => '2900.00',
                'original_amount_owed' => '2900.00',
            ]);

            $response = $this->actingAs($actor)
                ->post('/staff/pma/returned-controls', [
                    'control_number_literal' => '  PMA-CN-2026-00412  ',
                    'return_source' => 'PMA National COGS Control Return Email Batch #14',
                    'return_source_reference' => 'https://external.invalid/pma-return-batch-14',
                    'member_id' => (string) $member->id,
                    'reported_member_name' => 'Marco Dizon Reyes',
                    'reported_pma_number' => 'PMA-SYN-3001',
                    'fiscal_year_id' => (string) $fiscalYear->id,
                    'external_return_date' => '2026-07-12',
                    'external_return_date_unknown' => '0',
                    'external_issuance_date' => '2026-07-10',
                    'external_issuance_date_unknown' => '0',
                    'remittance_linkage_mode' => PmaReturnedControlLinkageMode::EvidencedRemittance->value,
                    'cogs_control_number_request_link_id' => (string) $requestLink->id,
                    'provenance_notes' => 'Returned in July PMA National batch awaiting pre-assignment check.',
                    'idempotency_key' => 'rcn-happy-001',
                ]);

            $record = ReturnedControlNumber::query()->firstOrFail();

            $response->assertRedirect("/staff/pma/returned-controls/{$record->id}");
            $response->assertSessionHas(
                'status',
                'Returned PMA control number recorded and staged for pre-assignment review (not assigned or issued).',
            );

            $this->assertSame('PMA-CN-2026-00412', $record->control_number_literal);
            $this->assertSame('pma-cn-2026-00412', $record->control_number_normalized);
            $this->assertFalse($record->is_compound_reference);
            $this->assertSame($member->id, $record->member_id);
            $this->assertSame($fiscalYear->id, $record->fiscal_year_id);
            $this->assertSame($filing->id, $record->pma_remittance_filing_id);
            $this->assertSame($cogsRequest->id, $record->cogs_control_number_request_id);
            $this->assertSame($requestLink->id, $record->cogs_control_number_request_link_id);
            $this->assertSame('2026-07-12', $record->external_return_date?->toDateString());
            $this->assertFalse($record->external_return_date_unknown);
            $this->assertSame('2026-07-10', $record->external_issuance_date?->toDateString());
            $this->assertFalse($record->external_issuance_date_unknown);
            $this->assertSame('2026-07-20T09:15:00+00:00', $record->encoded_at->utc()->toIso8601String());
            $this->assertSame(ReturnedControlStagingStatus::StagedForReview, $record->staging_status);
            $this->assertSame([], $record->hold_reasons);

            $this->actingAs($actor)
                ->get("/staff/pma/returned-controls/{$record->id}")
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->component('staff/pma/returned-controls/show')
                    ->where('returnedControl.controlNumberLiteral', 'PMA-CN-2026-00412')
                    ->where('returnedControl.stagingStatus', 'staged_for_review')
                    ->where('returnedControl.externalReturnDate', '2026-07-12')
                    ->where('returnedControl.externalIssuanceDate', '2026-07-10')
                    ->where('returnedControl.encodedAt', '2026-07-20T09:15:00+00:00')
                    ->where('returnedControl.filing.reportReference', 'PMA-REM-2026-07-001')
                    ->where('returnedControl.cogsRequest.requestReference', 'COGS-REQ-2026-07-001')
                    ->where('returnedControl.operationalContext.activeObligationsCount', 1)
                    ->where('returnedControl.operationalContext.unsettledObligationsCount', 1)
                );
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_supports_explicitly_evidenced_no_remittance_case_for_exempt_member_without_creating_fake_filing(): void
    {
        $actor = $this->createAuthorizedActor();
        $lifeClassification = MembershipClassification::query()->create([
            'name' => 'Life Member - Exempt Test',
            'description' => 'Synthetic exempt Life Member classification.',
            'is_active' => true,
            'is_default' => false,
        ]);
        $exemptMember = Member::factory()->create([
            'first_name' => 'Elena',
            'middle_name' => 'Cruz',
            'last_name' => 'Santos',
            'pma_number' => 'PMA-SYN-LIFE-01',
            'membership_classification_id' => $lifeClassification->id,
            'membership_classification' => $lifeClassification->name,
        ]);
        $fiscalYear = FiscalYear::factory()->create([
            'label' => 'FY 2025-2026',
            'starts_on' => '2025-06-01',
            'ends_on' => '2026-05-31',
        ]);
        Obligation::factory()->create([
            'member_id' => $exemptMember->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fiscalYear->id,
            'status' => ObligationStatus::Active,
            'amount_owed' => '0.00',
            'original_amount_owed' => '0.00',
            'component_breakdown' => [
                [
                    'componentType' => FeeScheduleComponentType::PmaDues->value,
                    'label' => 'PMA Dues',
                    'amount' => '0.00',
                    'isExempt' => true,
                    'sortOrder' => 0,
                ],
            ],
            'original_component_breakdown' => [
                [
                    'componentType' => FeeScheduleComponentType::PmaDues->value,
                    'label' => 'PMA Dues',
                    'amount' => '0.00',
                    'isExempt' => true,
                    'sortOrder' => 0,
                ],
            ],
        ]);

        $this->assertSame(0, PmaRemittanceFiling::query()->count());

        $this->actingAs($actor)
            ->post('/staff/pma/returned-controls', [
                'control_number_literal' => 'PMA-CN-2026-EXEMPT-01',
                'return_source' => 'PMA National Life Member COGS Return Email #03',
                'member_id' => (string) $exemptMember->id,
                'fiscal_year_id' => (string) $fiscalYear->id,
                'external_return_date' => '2026-07-14',
                'external_return_date_unknown' => '0',
                'external_issuance_date_unknown' => '1',
                'remittance_linkage_mode' => PmaReturnedControlLinkageMode::EvidencedNoRemittance->value,
                'no_remittance_reason' => PmaNoRemittanceReason::ExemptMembershipClassification->value,
                'no_remittance_evidence_source' => 'ACMS Secretariat Life Member Exemption Register #2026-04',
                'no_remittance_evidence_basis' => 'Member is an approved Life Member exempt from annual PMA dues remittance per Secretariat register.',
                'no_remittance_confirmed' => '1',
            ])
            ->assertRedirect();

        $this->assertSame(0, PmaRemittanceFiling::query()->count());

        $record = ReturnedControlNumber::query()->firstOrFail();
        $this->assertSame(PmaReturnedControlLinkageMode::EvidencedNoRemittance, $record->remittance_linkage_mode);
        $this->assertNull($record->pma_remittance_filing_id);
        $this->assertNull($record->cogs_control_number_request_link_id);
        $this->assertSame(PmaNoRemittanceReason::ExemptMembershipClassification, $record->no_remittance_reason);
        $this->assertTrue($record->no_remittance_confirmed);
        $this->assertSame(ReturnedControlStagingStatus::StagedForReview, $record->staging_status);
        $this->assertTrue((bool) ($record->match_diagnostics['operational_exemption_observed'] ?? false));

        $this->actingAs($actor)
            ->post('/staff/pma/returned-controls', [
                'control_number_literal' => 'PMA-CN-2026-EXEMPT-INVALID',
                'return_source' => 'PMA National Life Member COGS Return Email #04',
                'member_id' => (string) $exemptMember->id,
                'fiscal_year_id' => (string) $fiscalYear->id,
                'external_return_date_unknown' => '1',
                'external_issuance_date_unknown' => '1',
                'remittance_linkage_mode' => PmaReturnedControlLinkageMode::EvidencedNoRemittance->value,
                'no_remittance_reason' => PmaNoRemittanceReason::ExemptMembershipClassification->value,
                'no_remittance_evidence_source' => 'TBD',
                'no_remittance_evidence_basis' => 'short',
                'no_remittance_confirmed' => '0',
            ])
            ->assertSessionHasErrors([
                'no_remittance_evidence_source',
                'no_remittance_evidence_basis',
                'no_remittance_confirmed',
            ]);

        $this->assertSame(1, ReturnedControlNumber::query()->count());
        $this->assertSame(0, PmaRemittanceFiling::query()->count());
    }

    public function test_holds_same_name_member_ambiguity_and_identifier_mismatch_and_allows_pma_number_disambiguation(): void
    {
        $actor = $this->createAuthorizedActor();
        $fiscalYear = FiscalYear::factory()->create([
            'label' => 'FY 2025-2026',
            'starts_on' => '2025-06-01',
            'ends_on' => '2026-05-31',
        ]);
        $filing = PmaRemittanceFiling::factory()->create([
            'recorded_by_user_id' => $actor->id,
        ]);

        $elenaOne = Member::factory()->create([
            'first_name' => 'Elena',
            'middle_name' => 'Cruz',
            'last_name' => 'Santos',
            'pma_number' => 'PMA-SAME-1001',
        ]);
        $elenaTwo = Member::factory()->create([
            'first_name' => 'Elena',
            'middle_name' => 'Ramos',
            'last_name' => 'Santos',
            'pma_number' => 'PMA-SAME-1002',
        ]);

        $this->actingAs($actor)
            ->post('/staff/pma/returned-controls', [
                'control_number_literal' => 'PMA-CN-SAME-NAME-01',
                'return_source' => 'PMA National Return Sheet July 2026',
                'reported_member_name' => 'Elena Santos',
                'fiscal_year_id' => (string) $fiscalYear->id,
                'external_return_date' => '2026-07-15',
                'external_return_date_unknown' => '0',
                'external_issuance_date_unknown' => '1',
                'remittance_linkage_mode' => PmaReturnedControlLinkageMode::EvidencedRemittance->value,
                'pma_remittance_filing_id' => (string) $filing->id,
            ])
            ->assertRedirect();

        $reportedOnly = ReturnedControlNumber::query()
            ->where('control_number_literal', 'PMA-CN-SAME-NAME-01')
            ->firstOrFail();
        $this->assertNull($reportedOnly->member_id);
        $this->assertSame(ReturnedControlStagingStatus::Held, $reportedOnly->staging_status);
        $this->assertSame([ReturnedControlHoldReason::AmbiguousSameNameMember->value], $reportedOnly->hold_reasons);
        $this->assertEqualsCanonicalizing(
            [$elenaOne->id, $elenaTwo->id],
            $reportedOnly->match_diagnostics['candidate_member_ids'] ?? [],
        );

        $this->actingAs($actor)
            ->post('/staff/pma/returned-controls', [
                'control_number_literal' => 'PMA-CN-SAME-NAME-02',
                'return_source' => 'PMA National Return Sheet July 2026',
                'member_id' => (string) $elenaOne->id,
                'fiscal_year_id' => (string) $fiscalYear->id,
                'external_return_date' => '2026-07-15',
                'external_return_date_unknown' => '0',
                'external_issuance_date_unknown' => '1',
                'remittance_linkage_mode' => PmaReturnedControlLinkageMode::EvidencedRemittance->value,
                'pma_remittance_filing_id' => (string) $filing->id,
            ])
            ->assertRedirect();

        $selectedWithoutPma = ReturnedControlNumber::query()
            ->where('control_number_literal', 'PMA-CN-SAME-NAME-02')
            ->firstOrFail();
        $this->assertNull($selectedWithoutPma->member_id);
        $this->assertSame(ReturnedControlStagingStatus::Held, $selectedWithoutPma->staging_status);
        $this->assertSame([ReturnedControlHoldReason::AmbiguousSameNameMember->value], $selectedWithoutPma->hold_reasons);

        $this->actingAs($actor)
            ->post('/staff/pma/returned-controls', [
                'control_number_literal' => 'PMA-CN-SAME-NAME-03',
                'return_source' => 'PMA National Return Sheet July 2026',
                'member_id' => (string) $elenaOne->id,
                'reported_pma_number' => 'PMA-SAME-1002',
                'fiscal_year_id' => (string) $fiscalYear->id,
                'external_return_date' => '2026-07-15',
                'external_return_date_unknown' => '0',
                'external_issuance_date_unknown' => '1',
                'remittance_linkage_mode' => PmaReturnedControlLinkageMode::EvidencedRemittance->value,
                'pma_remittance_filing_id' => (string) $filing->id,
            ])
            ->assertRedirect();

        $mismatch = ReturnedControlNumber::query()
            ->where('control_number_literal', 'PMA-CN-SAME-NAME-03')
            ->firstOrFail();
        $this->assertNull($mismatch->member_id);
        $this->assertSame(ReturnedControlStagingStatus::Held, $mismatch->staging_status);
        $this->assertSame([ReturnedControlHoldReason::MemberIdentifierMismatch->value], $mismatch->hold_reasons);

        $this->actingAs($actor)
            ->post('/staff/pma/returned-controls', [
                'control_number_literal' => 'PMA-CN-SAME-NAME-04',
                'return_source' => 'PMA National Return Sheet July 2026',
                'member_id' => (string) $elenaOne->id,
                'reported_pma_number' => 'pma-same-1001',
                'fiscal_year_id' => (string) $fiscalYear->id,
                'external_return_date' => '2026-07-15',
                'external_return_date_unknown' => '0',
                'external_issuance_date_unknown' => '1',
                'remittance_linkage_mode' => PmaReturnedControlLinkageMode::EvidencedRemittance->value,
                'pma_remittance_filing_id' => (string) $filing->id,
            ])
            ->assertRedirect();

        $disambiguated = ReturnedControlNumber::query()
            ->where('control_number_literal', 'PMA-CN-SAME-NAME-04')
            ->firstOrFail();
        $this->assertSame($elenaOne->id, $disambiguated->member_id);
        $this->assertSame(ReturnedControlStagingStatus::StagedForReview, $disambiguated->staging_status);
        $this->assertSame([], $disambiguated->hold_reasons);
    }

    public function test_holds_repeated_control_number_across_members_and_different_period_without_overwriting_existing_record(): void
    {
        $actor = $this->createAuthorizedActor();
        $memberA = Member::factory()->create(['first_name' => 'Clara', 'last_name' => 'Navarro']);
        $memberB = Member::factory()->create(['first_name' => 'Rafael', 'last_name' => 'Mendoza']);
        $fy2025 = FiscalYear::factory()->create([
            'label' => 'FY 2025-2026',
            'starts_on' => '2025-06-01',
            'ends_on' => '2026-05-31',
        ]);
        $fy2026 = FiscalYear::factory()->create([
            'label' => 'FY 2026-2027',
            'starts_on' => '2026-06-01',
            'ends_on' => '2027-05-31',
        ]);
        $filing = PmaRemittanceFiling::factory()->create(['recorded_by_user_id' => $actor->id]);

        $this->actingAs($actor)
            ->post('/staff/pma/returned-controls', [
                'control_number_literal' => 'PMA-CN-2026-00555',
                'return_source' => 'PMA National Return Email Batch #10',
                'member_id' => (string) $memberA->id,
                'fiscal_year_id' => (string) $fy2025->id,
                'external_return_date' => '2026-07-10',
                'external_return_date_unknown' => '0',
                'external_issuance_date_unknown' => '1',
                'remittance_linkage_mode' => PmaReturnedControlLinkageMode::EvidencedRemittance->value,
                'pma_remittance_filing_id' => (string) $filing->id,
            ])
            ->assertRedirect();

        $original = ReturnedControlNumber::query()->firstOrFail();
        $originalSnapshot = $original->only([
            'control_number_literal',
            'member_id',
            'fiscal_year_id',
            'staging_status',
            'hold_reasons',
            'encoded_at',
            'submission_fingerprint',
        ]);

        $this->actingAs($actor)
            ->post('/staff/pma/returned-controls', [
                'control_number_literal' => 'pma-cn-2026-00555',
                'return_source' => 'PMA National Return Email Batch #11',
                'member_id' => (string) $memberB->id,
                'fiscal_year_id' => (string) $fy2025->id,
                'external_return_date' => '2026-07-11',
                'external_return_date_unknown' => '0',
                'external_issuance_date_unknown' => '1',
                'remittance_linkage_mode' => PmaReturnedControlLinkageMode::EvidencedRemittance->value,
                'pma_remittance_filing_id' => (string) $filing->id,
            ])
            ->assertRedirect();

        $original->refresh();
        $this->assertEquals($originalSnapshot, $original->only(array_keys($originalSnapshot)));

        $acrossMembers = ReturnedControlNumber::query()
            ->where('id', '!=', $original->id)
            ->firstOrFail();
        $this->assertSame($memberB->id, $acrossMembers->member_id);
        $this->assertSame(ReturnedControlStagingStatus::Held, $acrossMembers->staging_status);
        $this->assertSame(
            [ReturnedControlHoldReason::RepeatedControlNumberAcrossMembers->value],
            $acrossMembers->hold_reasons,
        );
        $this->assertSame([$original->id], $acrossMembers->match_diagnostics['conflicting_returned_control_ids'] ?? []);

        $this->actingAs($actor)
            ->get("/staff/pma/returned-controls/{$original->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->has('returnedControl.conflictingControls', 1)
                ->where('returnedControl.conflictingControls.0.id', (string) $acrossMembers->id)
            );

        $this->actingAs($actor)
            ->post('/staff/pma/returned-controls', [
                'control_number_literal' => 'PMA-CN-2026-00555',
                'return_source' => 'PMA National Return Email Batch #12',
                'member_id' => (string) $memberA->id,
                'fiscal_year_id' => (string) $fy2026->id,
                'external_return_date' => '2026-07-12',
                'external_return_date_unknown' => '0',
                'external_issuance_date_unknown' => '1',
                'remittance_linkage_mode' => PmaReturnedControlLinkageMode::EvidencedRemittance->value,
                'pma_remittance_filing_id' => (string) $filing->id,
            ])
            ->assertRedirect();

        $sameMemberOtherYear = ReturnedControlNumber::query()->latest('id')->firstOrFail();
        $this->assertSame(ReturnedControlStagingStatus::Held, $sameMemberOtherYear->staging_status);
        $this->assertContains(
            ReturnedControlHoldReason::RepeatedControlNumberAcrossMembers->value,
            $sameMemberOtherYear->hold_reasons,
        );
        $this->assertSame(3, ReturnedControlNumber::query()->count());
    }

    public function test_holds_missing_fiscal_year_and_compound_references_literally_and_detects_compound_token_overlap(): void
    {
        $actor = $this->createAuthorizedActor();
        $memberA = Member::factory()->create(['first_name' => 'Liza', 'last_name' => 'Bautista']);
        $memberB = Member::factory()->create(['first_name' => 'Diego', 'last_name' => 'Villanueva']);
        $fiscalYear = FiscalYear::factory()->create([
            'label' => 'FY 2025-2026',
            'starts_on' => '2025-06-01',
            'ends_on' => '2026-05-31',
        ]);
        $filing = PmaRemittanceFiling::factory()->create(['recorded_by_user_id' => $actor->id]);

        $this->actingAs($actor)
            ->post('/staff/pma/returned-controls', [
                'control_number_literal' => 'PMA-CN-NO-YEAR-01',
                'return_source' => 'PMA National Unlabeled Sheet Return',
                'member_id' => (string) $memberA->id,
                'fiscal_year_id' => '',
                'external_return_date' => '2026-07-16',
                'external_return_date_unknown' => '0',
                'external_issuance_date_unknown' => '1',
                'remittance_linkage_mode' => PmaReturnedControlLinkageMode::EvidencedRemittance->value,
                'pma_remittance_filing_id' => (string) $filing->id,
            ])
            ->assertRedirect();

        $missingYear = ReturnedControlNumber::query()
            ->where('control_number_literal', 'PMA-CN-NO-YEAR-01')
            ->firstOrFail();
        $this->assertNull($missingYear->fiscal_year_id);
        $this->assertSame(ReturnedControlStagingStatus::Held, $missingYear->staging_status);
        $this->assertSame([ReturnedControlHoldReason::MissingFiscalPeriod->value], $missingYear->hold_reasons);

        $compoundLiteral = 'PMA-CN-2026-00701 / PMA-CN-2026-00702';

        $this->actingAs($actor)
            ->post('/staff/pma/returned-controls', [
                'control_number_literal' => $compoundLiteral,
                'return_source' => 'PMA National Combined Batch Sheet',
                'member_id' => (string) $memberA->id,
                'fiscal_year_id' => (string) $fiscalYear->id,
                'external_return_date' => '2026-07-16',
                'external_return_date_unknown' => '0',
                'external_issuance_date_unknown' => '1',
                'remittance_linkage_mode' => PmaReturnedControlLinkageMode::EvidencedRemittance->value,
                'pma_remittance_filing_id' => (string) $filing->id,
            ])
            ->assertRedirect();

        $compoundRecord = ReturnedControlNumber::query()
            ->where('control_number_literal', $compoundLiteral)
            ->firstOrFail();
        $this->assertSame($compoundLiteral, $compoundRecord->control_number_literal);
        $this->assertTrue($compoundRecord->is_compound_reference);
        $this->assertSame(ReturnedControlStagingStatus::Held, $compoundRecord->staging_status);
        $this->assertSame([ReturnedControlHoldReason::CompoundControlReference->value], $compoundRecord->hold_reasons);
        $this->assertSame(
            ['pma-cn-2026-00701', 'pma-cn-2026-00702'],
            $compoundRecord->match_diagnostics['detected_compound_tokens'] ?? [],
        );

        $this->actingAs($actor)
            ->post('/staff/pma/returned-controls', [
                'control_number_literal' => 'PMA-CN-2026-00701',
                'return_source' => 'PMA National Follow-up Return Email',
                'member_id' => (string) $memberB->id,
                'fiscal_year_id' => (string) $fiscalYear->id,
                'external_return_date' => '2026-07-17',
                'external_return_date_unknown' => '0',
                'external_issuance_date_unknown' => '1',
                'remittance_linkage_mode' => PmaReturnedControlLinkageMode::EvidencedRemittance->value,
                'pma_remittance_filing_id' => (string) $filing->id,
            ])
            ->assertRedirect();

        $overlapRecord = ReturnedControlNumber::query()
            ->where('control_number_literal', 'PMA-CN-2026-00701')
            ->firstOrFail();
        $this->assertSame(ReturnedControlStagingStatus::Held, $overlapRecord->staging_status);
        $this->assertSame(
            [ReturnedControlHoldReason::RepeatedControlNumberAcrossMembers->value],
            $overlapRecord->hold_reasons,
        );
        $this->assertSame([$compoundRecord->id], $overlapRecord->match_diagnostics['conflicting_returned_control_ids'] ?? []);

        $this->actingAs($actor)
            ->post('/staff/pma/returned-controls', [
                'control_number_literal' => 'COGS-2026/00412',
                'return_source' => 'PMA National Standard Slash Format Email',
                'member_id' => (string) $memberB->id,
                'fiscal_year_id' => (string) $fiscalYear->id,
                'external_return_date' => '2026-07-17',
                'external_return_date_unknown' => '0',
                'external_issuance_date_unknown' => '1',
                'remittance_linkage_mode' => PmaReturnedControlLinkageMode::EvidencedRemittance->value,
                'pma_remittance_filing_id' => (string) $filing->id,
            ])
            ->assertRedirect();

        $singleSlashYear = ReturnedControlNumber::query()
            ->where('control_number_literal', 'COGS-2026/00412')
            ->firstOrFail();
        $this->assertFalse($singleSlashYear->is_compound_reference);
        $this->assertSame(ReturnedControlStagingStatus::StagedForReview, $singleSlashYear->staging_status);
    }

    public function test_identical_retry_is_idempotent_and_reused_key_with_different_payload_is_rejected_without_writes(): void
    {
        $actor = $this->createAuthorizedActor();
        $member = Member::factory()->create(['first_name' => 'Nora', 'last_name' => 'Aquino']);
        $fiscalYear = FiscalYear::factory()->create([
            'label' => 'FY 2025-2026',
            'starts_on' => '2025-06-01',
            'ends_on' => '2026-05-31',
        ]);
        $filing = PmaRemittanceFiling::factory()->create(['recorded_by_user_id' => $actor->id]);

        $payload = [
            'control_number_literal' => 'PMA-CN-IDEM-2026-01',
            'return_source' => 'PMA National Return Email Batch #30',
            'member_id' => (string) $member->id,
            'fiscal_year_id' => (string) $fiscalYear->id,
            'external_return_date' => '2026-07-18',
            'external_return_date_unknown' => '0',
            'external_issuance_date_unknown' => '1',
            'remittance_linkage_mode' => PmaReturnedControlLinkageMode::EvidencedRemittance->value,
            'pma_remittance_filing_id' => (string) $filing->id,
            'idempotency_key' => 'rcn-idem-key-01',
        ];

        $firstResponse = $this->actingAs($actor)->post('/staff/pma/returned-controls', $payload);
        $record = ReturnedControlNumber::query()->firstOrFail();
        $firstResponse->assertRedirect("/staff/pma/returned-controls/{$record->id}");

        $retryWithKey = $this->actingAs($actor)->post('/staff/pma/returned-controls', $payload);
        $retryWithKey->assertRedirect("/staff/pma/returned-controls/{$record->id}");
        $retryWithKey->assertSessionHas(
            'status',
            'Matching returned PMA control number was already recorded (idempotent retry; existing record preserved).',
        );
        $this->assertSame(1, ReturnedControlNumber::query()->count());

        $payloadWithoutKey = $payload;
        unset($payloadWithoutKey['idempotency_key']);
        $retryByFingerprint = $this->actingAs($actor)->post('/staff/pma/returned-controls', $payloadWithoutKey);
        $retryByFingerprint->assertRedirect("/staff/pma/returned-controls/{$record->id}");
        $this->assertSame(1, ReturnedControlNumber::query()->count());

        $mutatedPayload = $payload;
        $mutatedPayload['control_number_literal'] = 'PMA-CN-IDEM-2026-02';
        $this->actingAs($actor)
            ->post('/staff/pma/returned-controls', $mutatedPayload)
            ->assertSessionHasErrors('idempotency_key');

        $this->assertSame(1, ReturnedControlNumber::query()->count());
        $this->assertSame('PMA-CN-IDEM-2026-01', $record->fresh()->control_number_literal);
    }

    public function test_rejects_invalid_and_unsafe_inputs_with_zero_database_writes_and_filters_index_cleanly(): void
    {
        $actor = $this->createAuthorizedActor();
        $member = Member::factory()->create(['first_name' => 'Gino', 'last_name' => 'Salazar']);
        $fiscalYear = FiscalYear::factory()->create([
            'label' => 'FY 2025-2026',
            'starts_on' => '2025-06-01',
            'ends_on' => '2026-05-31',
        ]);
        $filingOne = PmaRemittanceFiling::factory()->create(['recorded_by_user_id' => $actor->id]);
        $filingTwo = PmaRemittanceFiling::factory()->create(['recorded_by_user_id' => $actor->id]);
        $request = CogsControlNumberRequest::factory()->create(['created_by_user_id' => $actor->id]);
        $requestLink = CogsControlNumberRequestLink::factory()->create([
            'pma_remittance_filing_id' => $filingOne->id,
            'cogs_control_number_request_id' => $request->id,
            'linked_by_user_id' => $actor->id,
        ]);

        $this->actingAs($actor)
            ->post('/staff/pma/returned-controls', [
                'control_number_literal' => 'TBD',
                'return_source' => 'https://example.invalid/only-url',
                'return_source_reference' => 'javascript:alert(1)',
                'external_return_date' => '2026-07-10',
                'external_return_date_unknown' => '1',
                'external_issuance_date' => '',
                'external_issuance_date_unknown' => '0',
                'remittance_linkage_mode' => PmaReturnedControlLinkageMode::EvidencedRemittance->value,
            ])
            ->assertSessionHasErrors([
                'control_number_literal',
                'return_source',
                'return_source_reference',
                'member_id',
                'external_return_date',
                'external_issuance_date',
                'pma_remittance_filing_id',
            ]);

        $this->actingAs($actor)
            ->post('/staff/pma/returned-controls', [
                'control_number_literal' => 'PMA-CN-MISMATCH-LINK-01',
                'return_source' => 'PMA National Return Email Batch #50',
                'member_id' => (string) $member->id,
                'fiscal_year_id' => (string) $fiscalYear->id,
                'external_return_date_unknown' => '1',
                'external_issuance_date_unknown' => '1',
                'remittance_linkage_mode' => PmaReturnedControlLinkageMode::EvidencedRemittance->value,
                'cogs_control_number_request_link_id' => (string) $requestLink->id,
                'pma_remittance_filing_id' => (string) $filingTwo->id,
            ])
            ->assertSessionHasErrors('pma_remittance_filing_id');

        $this->assertSame(0, ReturnedControlNumber::query()->count());

        ReturnedControlNumber::factory()->create([
            'control_number_literal' => 'PMA-CN-FILTER-STAGED',
            'control_number_normalized' => 'pma-cn-filter-staged',
            'member_id' => $member->id,
            'fiscal_year_id' => $fiscalYear->id,
            'pma_remittance_filing_id' => $filingOne->id,
            'encoded_by_user_id' => $actor->id,
        ]);

        ReturnedControlNumber::factory()->evidencedNoRemittance()->held([
            ReturnedControlHoldReason::MissingFiscalPeriod->value,
        ])->create([
            'control_number_literal' => 'PMA-CN-FILTER-HELD',
            'control_number_normalized' => 'pma-cn-filter-held',
            'member_id' => $member->id,
            'fiscal_year_id' => null,
            'encoded_by_user_id' => $actor->id,
        ]);

        $this->actingAs($actor)
            ->get('/staff/pma/returned-controls?staging_status=held&linkage_mode=evidenced_no_remittance&fiscal_year_id=missing&search=FILTER-HELD')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/pma/returned-controls/index')
                ->where('summaryCounts.total', 2)
                ->where('summaryCounts.stagedForReview', 1)
                ->where('summaryCounts.held', 1)
                ->has('returnedControls', 1)
                ->where('returnedControls.0.controlNumberLiteral', 'PMA-CN-FILTER-HELD')
            );
    }
}
