<?php

namespace Tests\Unit;

use App\Enums\Permission;
use App\Models\Election;
use App\Models\Member;
use App\Models\User;
use App\Policies\ElectionPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ElectionPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_election_policy_separates_setup_roll_participation_counts_interim_and_certification_privileges(): void
    {
        $policy = new ElectionPolicy;

        $defaultElection = Election::factory()->create([
            'interim_counts_authorized' => false,
            'interim_counts_authority_reference' => null,
        ]);

        $interimAuthorizedElection = Election::factory()->create([
            'interim_counts_authorized' => true,
            'interim_counts_authority_reference' => 'SYN-COMELEC-INTERIM-2027-01',
        ]);

        $designatedMember = Member::factory()->create([
            'designations' => ['Past President', 'Officer'],
        ]);
        $memberUser = User::factory()->forMember($designatedMember)->create();
        $outsider = User::factory()->create(['member_id' => null]);

        $setupOperator = User::factory()->create(['member_id' => null]);
        $setupOperator->grantPermission(Permission::ViewElections);
        $setupOperator->grantPermission(Permission::ManageElectionSetup);

        $rollOfficer = User::factory()->create(['member_id' => null]);
        $rollOfficer->grantPermission(Permission::ViewElections);
        $rollOfficer->grantPermission(Permission::ManageElectionVoterRoll);

        $observer = User::factory()->create(['member_id' => null]);
        $observer->grantPermission(Permission::ViewElections);

        $participationOfficer = User::factory()->create(['member_id' => null]);
        $participationOfficer->grantPermission(Permission::ViewElectionParticipation);

        $countsOfficer = User::factory()->create(['member_id' => null]);
        $countsOfficer->grantPermission(Permission::ViewElectionCounts);

        $interimOnlyOfficer = User::factory()->create(['member_id' => null]);
        $interimOnlyOfficer->grantPermission(Permission::ViewElectionInterimCounts);

        $interimCountsOfficer = User::factory()->create(['member_id' => null]);
        $interimCountsOfficer->grantPermission(Permission::ViewElectionCounts);
        $interimCountsOfficer->grantPermission(Permission::ViewElectionInterimCounts);

        $certifier = User::factory()->create(['member_id' => null]);
        $certifier->grantPermission(Permission::CertifyElectionResults);

        foreach ([$memberUser, $outsider] as $denied) {
            $this->assertFalse($policy->viewAny($denied));
            $this->assertFalse($policy->view($denied, $defaultElection));
            $this->assertFalse($policy->viewVoterRoll($denied, $defaultElection));
            $this->assertFalse($policy->viewParticipation($denied, $defaultElection));
            $this->assertFalse($policy->viewCounts($denied, $defaultElection));
            $this->assertFalse($policy->viewInterimCounts($denied, $interimAuthorizedElection));
            $this->assertFalse($policy->certifyResults($denied, $defaultElection));
            $this->assertFalse($policy->openVoting($denied, $defaultElection));
        }

        foreach ([$setupOperator, $rollOfficer, $observer] as $operationalUser) {
            $this->assertTrue($policy->viewAny($operationalUser));
            $this->assertTrue($policy->view($operationalUser, $defaultElection));
            $this->assertTrue($policy->viewVoterRoll($operationalUser, $defaultElection));
            $this->assertFalse($policy->viewParticipation($operationalUser, $defaultElection));
            $this->assertFalse($policy->viewCounts($operationalUser, $defaultElection));
            $this->assertFalse($policy->viewInterimCounts($operationalUser, $interimAuthorizedElection));
            $this->assertFalse($policy->certifyResults($operationalUser, $defaultElection));
        }

        $this->assertTrue($policy->viewAny($participationOfficer));
        $this->assertTrue($policy->view($participationOfficer, $defaultElection));
        $this->assertTrue($policy->viewParticipation($participationOfficer, $defaultElection));
        $this->assertFalse($policy->viewVoterRoll($participationOfficer, $defaultElection));
        $this->assertFalse($policy->viewCounts($participationOfficer, $defaultElection));
        $this->assertFalse($policy->viewInterimCounts($participationOfficer, $interimAuthorizedElection));
        $this->assertFalse($policy->certifyResults($participationOfficer, $defaultElection));

        $this->assertTrue($policy->viewAny($countsOfficer));
        $this->assertTrue($policy->view($countsOfficer, $defaultElection));
        $this->assertTrue($policy->viewCounts($countsOfficer, $defaultElection));
        $this->assertFalse($policy->viewParticipation($countsOfficer, $defaultElection));
        $this->assertFalse($policy->viewVoterRoll($countsOfficer, $defaultElection));
        $this->assertFalse($policy->viewInterimCounts($countsOfficer, $defaultElection));
        $this->assertFalse($policy->viewInterimCounts($countsOfficer, $interimAuthorizedElection));
        $this->assertFalse($policy->certifyResults($countsOfficer, $defaultElection));

        $this->assertTrue($policy->viewAny($interimOnlyOfficer));
        $this->assertFalse($policy->viewCounts($interimOnlyOfficer, $interimAuthorizedElection));
        $this->assertFalse($policy->viewInterimCounts($interimOnlyOfficer, $interimAuthorizedElection));

        $this->assertTrue($policy->viewAny($interimCountsOfficer));
        $this->assertTrue($policy->viewCounts($interimCountsOfficer, $defaultElection));
        $this->assertFalse($policy->viewInterimCounts($interimCountsOfficer, $defaultElection));
        $this->assertTrue($policy->viewInterimCounts($interimCountsOfficer, $interimAuthorizedElection));
        $this->assertFalse($policy->viewParticipation($interimCountsOfficer, $defaultElection));
        $this->assertFalse($policy->viewVoterRoll($interimCountsOfficer, $defaultElection));
        $this->assertFalse($policy->certifyResults($interimCountsOfficer, $defaultElection));

        $this->assertTrue($policy->viewAny($certifier));
        $this->assertTrue($policy->view($certifier, $defaultElection));
        $this->assertFalse($policy->viewVoterRoll($certifier, $defaultElection));
        $this->assertFalse($policy->viewParticipation($certifier, $defaultElection));
        $this->assertFalse($policy->viewCounts($certifier, $defaultElection));
        $this->assertFalse($policy->viewInterimCounts($certifier, $interimAuthorizedElection));
        $this->assertFalse($policy->certifyResults($certifier, $defaultElection));
        $this->assertFalse($policy->openVoting($certifier, $defaultElection));
    }
}
