<?php

namespace Tests\Feature;

use App\Enums\ElectionVoterRollAdmissionBasis;
use App\Enums\ElectionVoterRollEntryStatus;
use App\Enums\MemberStanding;
use App\Enums\Permission;
use App\Models\Election;
use App\Models\ElectionCandidate;
use App\Models\ElectionPosition;
use App\Models\ElectionVoterRollVersion;
use App\Models\Member;
use App\Models\MembershipClassification;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ParityElectionsOperationsAndJourneyTest extends TestCase
{
    use RefreshDatabase;

    public function test_matrix_54_62_65_complete_permitted_setup_to_result_journey_with_candidate_media_and_interim_authorization(): void
    {
        Storage::fake('election_candidate_photos');
        config()->set('acms.elections.synthetic_ballot_rehearsal_enabled', true);

        $setupStaff = User::factory()->create(['member_id' => null, 'activated_at' => CarbonImmutable::now('UTC')]);
        $setupStaff->grantPermission(Permission::ViewElections);
        $setupStaff->grantPermission(Permission::ManageElectionSetup);
        $setupStaff->grantPermission(Permission::ManageElectionVoterRoll);

        $reportsStaff = User::factory()->create(['member_id' => null, 'activated_at' => CarbonImmutable::now('UTC')]);
        $reportsStaff->grantPermission(Permission::ViewElections);
        $reportsStaff->grantPermission(Permission::ViewElectionParticipation);
        $reportsStaff->grantPermission(Permission::ViewElectionCounts);
        $reportsStaff->grantPermission(Permission::ViewElectionInterimCounts);

        $outsider = User::factory()->create(['member_id' => null, 'activated_at' => CarbonImmutable::now('UTC')]);

        $classification = MembershipClassification::activeDefault();
        $voterMember = Member::factory()->create([
            'membership_classification_id' => $classification->id,
            'membership_classification' => $classification->name,
            'pma_number' => 'PMA-ELEC-65',
            'prc_number' => 'PRC-ELEC-65',
            'standing' => MemberStanding::Active,
        ]);
        $voterUser = User::factory()->create([
            'member_id' => $voterMember->id,
            'activated_at' => CarbonImmutable::now('UTC'),
        ]);

        $nowManila = CarbonImmutable::now('Asia/Manila');
        $opensInput = $nowManila->subHour()->format('Y-m-d\TH:i');
        $closesInput = $nowManila->addHours(3)->format('Y-m-d\TH:i');

        $this->app->detectEnvironment(static fn (): string => 'production');
        try {
            $this->actingAs($setupStaff)
                ->withSession(['_token' => 'prod-csrf'])
                ->post(route('staff.elections.store'), [
                    '_token' => 'prod-csrf',
                    'election_code' => 'SYN-PROD-BLOCKED-65',
                    'title' => 'Blocked Production Rehearsal Attempt',
                    'authority_source' => 'Local COMELEC',
                    'authority_reference' => 'SYN-REF-PROD-65',
                    'voting_opens_at' => $opensInput,
                    'voting_closes_at' => $closesInput,
                    'is_synthetic_rehearsal' => true,
                ])
                ->assertForbidden();
        } finally {
            $this->app->detectEnvironment(static fn (): string => 'testing');
        }

        $this->actingAs($setupStaff)
            ->post(route('staff.elections.store'), [
                'election_code' => 'SYN-PARITY-65-FULL',
                'title' => 'Synthetic Complete Setup-to-Result Election',
                'scope_label' => 'Annual General Assembly Rehearsal',
                'authority_source' => 'Synthetic Local COMELEC',
                'authority_reference' => 'SYN-COMELEC-65-01',
                'voting_opens_at' => $opensInput,
                'voting_closes_at' => $closesInput,
                'ballot_min_selections' => 1,
                'ballot_max_selections' => 15,
                'is_synthetic_rehearsal' => true,
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $election = Election::query()->where('election_code', 'SYN-PARITY-65-FULL')->sole();
        $this->assertTrue($election->is_synthetic_rehearsal);

        $this->actingAs($setupStaff)
            ->post(route('staff.elections.positions.store', ['election' => $election->id]), [
                'title' => 'Synthetic President',
                'seat_count' => 1,
                'sort_order' => 1,
                'authority_reference' => 'SYN-POS-65-01',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $position = ElectionPosition::query()->where('election_id', $election->id)->sole();
        $candidatePhoto = UploadedFile::fake()->image('candidate-alpha.png', 240, 240);

        $this->actingAs($setupStaff)
            ->post(route('staff.elections.candidates.store', ['election' => $election->id]), [
                'election_position_id' => $position->id,
                'display_name' => 'Dr. Clara Visual Candidate',
                'candidate_code' => 'PRES-65A',
                'biography' => 'Internal Medicine specialist serving Angeles City chapter committees.',
                'photo' => $candidatePhoto,
                'sort_order' => 1,
                'approval_source' => 'Synthetic COMELEC',
                'approval_reference' => 'SYN-CAND-65-01',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $candidate = ElectionCandidate::query()->where('election_id', $election->id)->sole();
        $this->assertSame('Internal Medicine specialist serving Angeles City chapter committees.', $candidate->biography);
        $this->assertNotNull($candidate->photo_storage_key);

        $staffShowProps = $this->actingAs($setupStaff)
            ->get(route('staff.elections.show', ['election' => $election->id]))
            ->assertOk()
            ->viewData('page')['props'];
        $this->assertSame(
            'Internal Medicine specialist serving Angeles City chapter committees.',
            $staffShowProps['candidates'][0]['biography'] ?? null,
        );
        $candidatePhotoUrl = $staffShowProps['candidates'][0]['photoUrl'] ?? null;
        $this->assertNotNull($candidatePhotoUrl);

        $this->actingAs($setupStaff)->get($candidatePhotoUrl)->assertOk();
        $this->actingAs($outsider)->get($candidatePhotoUrl)->assertForbidden();

        $this->actingAs($setupStaff)
            ->post(route('staff.elections.voter-roll.versions.store', ['election' => $election->id]), [
                'list_source' => 'Synthetic Verified Roster',
                'authority_reference' => 'SYN-ROLL-65-01',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $rollVersion = ElectionVoterRollVersion::query()->where('election_id', $election->id)->sole();

        $this->actingAs($setupStaff)
            ->post(route('staff.elections.voter-roll.entries.store', ['election' => $election->id, 'version' => $rollVersion->id]), [
                'member_id' => $voterMember->id,
                'entry_status' => ElectionVoterRollEntryStatus::Admitted->value,
                'admission_basis' => ElectionVoterRollAdmissionBasis::ApprovedRollList->value,
                'source_reference' => 'SYN-ROLL-ROW-65',
                'authority_reference' => 'SYN-ROLL-65-01',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->actingAs($setupStaff)
            ->post(route('staff.elections.voter-roll.versions.freeze', ['election' => $election->id, 'version' => $rollVersion->id]), [
                'authority_reference' => 'SYN-ROLL-FREEZE-65',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->actingAs($setupStaff)
            ->post(route('staff.elections.prepare', ['election' => $election->id]), [
                'authority_reference' => 'SYN-PREP-65-01',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->actingAs($reportsStaff)
            ->post("/staff/elections/{$election->id}/interim-counts-authorization", [
                'interim_counts_authorized' => true,
                'authority_reference' => 'UNAUTHORIZED-REF',
                'change_reason' => 'Should be forbidden without ManageElectionSetup.',
            ])
            ->assertForbidden();

        $this->actingAs($setupStaff)
            ->post("/staff/elections/{$election->id}/interim-counts-authorization", [
                'interim_counts_authorized' => true,
                'authority_reference' => 'COMELEC-RES-2026-INTERIM-62',
                'change_reason' => 'Authorized interim tally disclosure during voting window.',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('staff.elections.show', ['election' => $election->id]));

        $ballotProps = $this->actingAs($voterUser)
            ->get(route('member.elections.ballot.show', ['election' => $election->id]))
            ->assertOk()
            ->viewData('page')['props'];

        $this->assertTrue($ballotProps['canSubmitBallot']);
        $this->assertSame(
            'Internal Medicine specialist serving Angeles City chapter committees.',
            $ballotProps['positions'][0]['candidates'][0]['biography'] ?? null,
        );
        $this->assertSame($candidatePhotoUrl, $ballotProps['positions'][0]['candidates'][0]['photoUrl'] ?? null);
        $this->actingAs($voterUser)->get($candidatePhotoUrl)->assertOk();

        $this->actingAs($voterUser)
            ->post(route('member.elections.ballot.confirm', ['election' => $election->id]), [
                'candidate_ids' => [$candidate->id],
                'idempotency_key' => 'idem-matrix-65-journey',
                'expected_window_opens_at' => $ballotProps['window']['opensAt'],
                'expected_window_closes_at' => $ballotProps['window']['closesAt'],
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('member.elections.ballot.show', ['election' => $election->id]));

        $confirmedBallotProps = $this->actingAs($voterUser)
            ->get(route('member.elections.ballot.show', ['election' => $election->id]))
            ->assertOk()
            ->viewData('page')['props'];

        $this->assertNotNull($confirmedBallotProps['participation']);
        $this->assertSame(
            ['Dr. Clara Visual Candidate'],
            array_column($confirmedBallotProps['acceptedSelectionSummary']['positions'][0]['candidates'], 'displayName'),
        );

        $participationProps = $this->actingAs($reportsStaff)
            ->get(route('staff.elections.participation.show', ['election' => $election->id]))
            ->assertOk()
            ->viewData('page')['props'];
        $this->assertSame('PRC-ELEC-65', $participationProps['participants'][0]['prcNumber']);

        $countsProps = $this->actingAs($reportsStaff)
            ->get(route('staff.elections.counts.show', ['election' => $election->id]))
            ->assertOk()
            ->viewData('page')['props'];
        $this->assertSame('interim_authorized', $countsProps['disclosure']['status']);
        $this->assertSame('COMELEC-RES-2026-INTERIM-62', $countsProps['disclosure']['interimAuthorityReference']);
        $this->assertSame(1, $countsProps['tally']['acceptedBallotsCount']);
        $this->assertSame(1, $countsProps['positions'][0]['candidates'][0]['voteCount']);

        $this->actingAs($reportsStaff)
            ->get(route('staff.elections.counts.filing', ['election' => $election->id]))
            ->assertOk();
    }
}
