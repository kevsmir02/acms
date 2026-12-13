<?php

namespace Tests\Feature;

use App\Enums\ElectionPreparationStatus;
use App\Enums\ElectionVoterRollAdmissionBasis;
use App\Enums\ElectionVoterRollEntryStatus;
use App\Enums\ElectionVoterRollVersionStatus;
use App\Enums\ElectionVotingStatus;
use App\Enums\FeeScheduleKind;
use App\Enums\MemberStanding;
use App\Enums\Permission;
use App\Models\Election;
use App\Models\ElectionVoterParticipation;
use App\Models\ElectionVoterRollEntry;
use App\Models\ElectionVoterRollVersion;
use App\Models\FeeSchedule;
use App\Models\FiscalYear;
use App\Models\Member;
use App\Models\MembershipClassification;
use App\Models\User;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ParityDirectoryFinanceOperationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_matrix_07_roster_default_stays_minimal_while_opt_in_comparison_view_exposes_comparison_columns(): void
    {
        $classification = MembershipClassification::activeDefault();
        $member = Member::factory()->create([
            'membership_classification_id' => $classification->id,
            'membership_classification' => $classification->name,
            'pma_number' => 'PMA-COMP-007',
            'prc_number' => 'PRC-COMP-007',
            'contact_email' => 'compare.doctor@synthetic.acms.test',
            'phone' => '+63-917-007-0007',
            'mailing_address' => '707 Comparison Lane, Angeles City',
            'birth_date' => '1982-05-14',
            'field_of_practice' => 'Pediatrics',
            'licence_expiry_date' => '2029-05-14',
            'standing' => MemberStanding::Active,
        ]);

        $staff = User::factory()->create(['member_id' => null, 'activated_at' => CarbonImmutable::now('UTC')]);
        $staff->grantPermission(Permission::BrowseRoster);

        $defaultProps = $this->actingAs($staff)
            ->get(route('staff.members.index'))
            ->assertOk()
            ->viewData('page')['props'];

        $defaultRow = collect($defaultProps['members'])->firstWhere('id', (string) $member->id);
        $this->assertSame('summary', $defaultProps['filters']['view'] ?? null);
        $this->assertArrayNotHasKey('prcNumber', $defaultRow);
        $this->assertArrayNotHasKey('mailingAddress', $defaultRow);
        $this->assertArrayNotHasKey('contactEmail', $defaultRow);

        $comparisonProps = $this->actingAs($staff)
            ->get(route('staff.members.index', ['view' => 'comparison']))
            ->assertOk()
            ->viewData('page')['props'];

        $comparisonRow = collect($comparisonProps['members'])->firstWhere('id', (string) $member->id);
        $this->assertSame('comparison', $comparisonProps['filters']['view'] ?? null);
        $this->assertSame('PRC-COMP-007', $comparisonRow['prcNumber']);
        $this->assertSame('compare.doctor@synthetic.acms.test', $comparisonRow['contactEmail']);
        $this->assertSame('+63-917-007-0007', $comparisonRow['phone']);
        $this->assertSame('707 Comparison Lane, Angeles City', $comparisonRow['mailingAddress']);
        $this->assertSame('1982-05-14', $comparisonRow['birthDate']);
        $this->assertSame('Pediatrics', $comparisonRow['fieldOfPractice']);
        $this->assertSame('2029-05-14', $comparisonRow['licenceExpiryDate']);
    }

    public function test_matrix_14_classifications_catalogue_surfaces_created_updated_and_legacy_source_timestamps(): void
    {
        $classification = MembershipClassification::factory()->create([
            'name' => 'Honorary Parity Test',
            'is_active' => true,
            'is_default' => false,
            'legacy_source_dataset' => 'synthetic-legacy-source-shaped-v1',
            'legacy_source_collection' => 'member_category',
            'legacy_source_record_ref' => '9',
            'legacy_source_created_at' => '2021-01-10 08:00:00',
            'legacy_source_updated_at' => '2024-03-15 12:30:00',
        ]);

        $staff = User::factory()->create(['member_id' => null, 'activated_at' => CarbonImmutable::now('UTC')]);
        $staff->grantPermission(Permission::ManageClassifications);

        $props = $this->actingAs($staff)
            ->get(route('staff.classifications.index'))
            ->assertOk()
            ->viewData('page')['props'];

        $row = collect($props['classifications'])->firstWhere('id', (string) $classification->id);
        $this->assertNotNull($row);
        $this->assertNotEmpty($row['createdAt'] ?? null);
        $this->assertNotEmpty($row['updatedAt'] ?? null);
        $this->assertSame('2021-01-10 08:00:00', $row['legacySourceCreatedAt'] ?? null);
        $this->assertSame('2024-03-15 12:30:00', $row['legacySourceUpdatedAt'] ?? null);
    }

    public function test_matrix_17_assessments_index_accepts_cohort_prefill_shortcut_from_fee_schedules(): void
    {
        $classification = MembershipClassification::activeDefault();
        $fiscalYear = FiscalYear::query()->create([
            'label' => '2027-2028',
            'starts_on' => '2027-06-01',
            'ends_on' => '2028-05-31',
        ]);
        $schedule = FeeSchedule::query()->create([
            'fiscal_year_id' => $fiscalYear->id,
            'membership_classification_id' => $classification->id,
            'name' => 'FY 2027-2028 Regular Dues',
            'kind' => FeeScheduleKind::AnnualDues,
            'nominal_total' => Money::fromDecimalString('2900.00'),
            'is_active' => true,
        ]);

        $staff = User::factory()->create(['member_id' => null, 'activated_at' => CarbonImmutable::now('UTC')]);
        $staff->grantPermission(Permission::ManageFinanceAssessments);

        $props = $this->actingAs($staff)
            ->get(route('staff.finance.assessments.index', [
                'fee_schedule_id' => $schedule->id,
                'target_mode' => 'cohort',
                'open_assign' => '1',
            ]))
            ->assertOk()
            ->viewData('page')['props'];

        $this->assertSame((string) $schedule->id, $props['assignPrefill']['feeScheduleId'] ?? null);
        $this->assertSame('cohort', $props['assignPrefill']['targetMode'] ?? null);
        $this->assertTrue($props['assignPrefill']['openAssign'] ?? false);
    }

    public function test_matrix_60_election_participation_report_includes_participant_prc_number_without_ballot_linkage(): void
    {
        $actor = User::factory()->create(['member_id' => null, 'activated_at' => CarbonImmutable::now('UTC')]);
        $actor->grantPermission(Permission::ViewElections);
        $actor->grantPermission(Permission::ViewElectionParticipation);

        $classification = MembershipClassification::activeDefault();
        $member = Member::factory()->create([
            'membership_classification_id' => $classification->id,
            'membership_classification' => $classification->name,
            'pma_number' => 'PMA-PART-60',
            'prc_number' => 'PRC-PART-60',
            'standing' => MemberStanding::Active,
        ]);
        $voterUser = User::factory()->create(['member_id' => $member->id, 'activated_at' => CarbonImmutable::now('UTC')]);

        $now = CarbonImmutable::now('UTC');
        $election = Election::factory()->create([
            'preparation_status' => ElectionPreparationStatus::Prepared,
            'voting_status' => ElectionVotingStatus::Disabled,
            'prepared_at' => $now->subMinutes(30),
            'prepared_by_user_id' => $actor->id,
            'voting_opens_at' => $now->subHour(),
            'voting_closes_at' => $now->addHour(),
            'created_by_user_id' => $actor->id,
            'updated_by_user_id' => $actor->id,
        ]);

        $version = ElectionVoterRollVersion::factory()->create([
            'election_id' => $election->id,
            'version_number' => 1,
            'status' => ElectionVoterRollVersionStatus::Draft,
            'is_current' => false,
            'created_by_user_id' => $actor->id,
            'updated_by_user_id' => $actor->id,
        ]);

        $entry = ElectionVoterRollEntry::factory()->create([
            'election_id' => $election->id,
            'election_voter_roll_version_id' => $version->id,
            'member_id' => $member->id,
            'entry_status' => ElectionVoterRollEntryStatus::Admitted,
            'admission_basis' => ElectionVoterRollAdmissionBasis::ApprovedRollList,
            'grants_roll_eligibility' => true,
            'recorded_by_user_id' => $actor->id,
            'updated_by_user_id' => $actor->id,
        ]);

        $version->forceFill([
            'status' => ElectionVoterRollVersionStatus::Frozen,
            'is_current' => true,
            'frozen_at' => $now->subMinutes(30),
            'frozen_by_user_id' => $actor->id,
            'effective_changes_snapshot' => [
                'parent_version_number' => null,
                'admitted_count' => 1,
                'carried_forward_count' => 0,
                'newly_admitted_count' => 1,
                'exempt_count' => 0,
                'removed_count' => 0,
                'held_unresolved_count' => 0,
            ],
        ])->save();

        ElectionVoterParticipation::query()->create([
            'election_id' => $election->id,
            'member_id' => $member->id,
            'voter_roll_version_id' => $version->id,
            'voter_roll_entry_id' => $entry->id,
            'submitted_by_user_id' => $voterUser->id,
            'confirmed_at' => $now,
            'receipt_reference' => 'SYN-RCPT-PART-6060',
            'idempotency_key' => 'idem-part-60',
            'created_at' => $now,
        ]);

        $props = $this->actingAs($actor)
            ->get(route('staff.elections.participation.show', ['election' => $election->id]))
            ->assertOk()
            ->viewData('page')['props'];

        $this->assertCount(1, $props['participants']);
        $this->assertSame('PRC-PART-60', $props['participants'][0]['prcNumber'] ?? null);
        $this->assertSame('PMA-PART-60', $props['participants'][0]['pmaNumber']);
        $this->assertStringNotContainsString('SYN-RCPT-PART-6060', json_encode($props, JSON_THROW_ON_ERROR));
    }
}
