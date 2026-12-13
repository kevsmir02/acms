<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Models\LegacyElectionArchive;
use App\Models\LegacyImportBatch;
use App\Models\Member;
use App\Models\User;
use App\Support\SyntheticFixtures\SyntheticFixtureSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LegacyElectionArchiveAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_denies_guests_members_ordinary_staff_migration_staff_and_live_election_staff_across_all_archive_routes(): void
    {
        Storage::fake('legacy_election_archives');

        $archive = $this->preserveSyntheticArchivesAndReturn('acms-election-2022');

        $this->get('/staff/elections/archives')->assertRedirect('/login');
        $this->get('/staff/elections/archives/'.$archive->id)->assertRedirect('/login');
        $this->get('/staff/elections/archives/'.$archive->id.'/custody-dossier')->assertRedirect('/login');

        $member = Member::factory()->create();
        $memberUser = User::factory()->create(['member_id' => $member->id]);
        $outsider = User::factory()->create(['member_id' => null]);

        $deactivatedCustodian = User::factory()->create(['activated_at' => null]);
        $deactivatedCustodian->grantPermission(Permission::ViewElectionArchives);

        $preserveOnlyCustodian = User::factory()->create();
        $preserveOnlyCustodian->grantPermission(Permission::PreserveElectionArchives);

        $deniedPermissionSets = [
            [Permission::BrowseRoster],
            [Permission::ManageMembers],
            [Permission::VerifyPayments],
            [Permission::ViewMigrationReconciliation, Permission::RecordMigrationDispositions],
            [Permission::ViewElections],
            [Permission::ManageElectionSetup],
            [Permission::ManageElectionVoterRoll],
            [Permission::ViewElectionParticipation],
            [Permission::ViewElectionCounts, Permission::ViewElectionInterimCounts],
            [Permission::CertifyElectionResults],
        ];

        $deniedUsers = [$memberUser, $outsider, $deactivatedCustodian, $preserveOnlyCustodian];

        foreach ($deniedPermissionSets as $permissions) {
            $user = User::factory()->create();

            foreach ($permissions as $permission) {
                $user->grantPermission($permission);
            }

            $deniedUsers[] = $user;
        }

        foreach ($deniedUsers as $deniedUser) {
            $this->actingAs($deniedUser)
                ->get('/staff/elections/archives')
                ->assertForbidden();

            $this->actingAs($deniedUser)
                ->get('/staff/elections/archives/'.$archive->id)
                ->assertForbidden();

            $this->actingAs($deniedUser)
                ->get('/staff/elections/archives/'.$archive->id.'/custody-dossier')
                ->assertForbidden();
        }
    }

    public function test_authorized_ballot_custodian_views_aggregate_only_archives_and_downloads_dossier_with_zero_named_ballot_leakage(): void
    {
        Storage::fake('legacy_election_archives');

        $archive2022 = $this->preserveSyntheticArchivesAndReturn('acms-election-2022');
        $archive2023 = LegacyElectionArchive::query()
            ->where('stable_election_key', 'acms-election-2023')
            ->sole();
        $archive2024 = LegacyElectionArchive::query()
            ->where('stable_election_key', 'acms-election-2024')
            ->sole();

        $custodian = User::factory()->create(['email' => 'custodian.viewer@synthetic.acms.test']);
        $custodian->grantPermission(Permission::ViewElectionArchives);

        $this->assertSame('staff.elections.archives.index', $custodian->defaultHomeRouteName());

        $indexResponse = $this->actingAs($custodian)
            ->get('/staff/elections/archives');

        $indexResponse->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('staff/elections/archives/index')
                ->where('summary.totalArchives', 3)
                ->where('summary.absentRosterCount', 1)
                ->where('summary.unresolvedCandidateCount', 1)
                ->where('summary.repeatedGroupCount', 4)
                ->where('summary.sealedBallotCount', 7)
                ->has('archives', 3)
                ->where('custodyHolds.gates', ['GATE-01', 'GATE-06'])
                ->where('custodyHolds.canDiscloseNamedBallots', false)
                ->where('custodyHolds.canPromoteToCertifiedResult', false)
                ->where('custodyHolds.canSubstituteCurrentRoster', false)
            );

        $this->assertStringNotContainsString('SECRET-VOTER-', (string) $indexResponse->getContent());

        $this->actingAs($custodian)
            ->get('/staff/elections/archives?roster_disposition=absent')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('archives', 1)
                ->where('archives.0.stableElectionKey', 'acms-election-2024')
                ->where('archives.0.rosterDisposition', 'absent')
            );

        $show2022 = $this->actingAs($custodian)
            ->get('/staff/elections/archives/'.$archive2022->id);

        $show2022->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('staff/elections/archives/show')
                ->where('archive.stableElectionKey', 'acms-election-2022')
                ->where('archive.rosterDisposition', 'preserved')
                ->where('archive.rosterEntryCount', 3)
                ->where('archive.usesCurrentRosterSubstitution', false)
                ->where('archive.convertsParticipationToEligibility', false)
                ->where('archive.certificationInferred', false)
                ->where('archive.namedBallotAccessRestricted', true)
                ->where('archive.unresolvedCandidateCount', 1)
                ->where('archive.repeatedGroupCount', 3)
                ->where('archive.recordedBallotCount', 3)
                ->where('archive.repeatedChoiceBallotCount', 2)
                ->where('candidates.0.legacyCandidateId', '1')
                ->where('candidates.0.candidateName', 'Dr. Aurora Bautista')
                ->has('candidates', 4)
                ->has('candidateTallies', 4)
                ->has('repeatedGroups', 3)
                ->has('recordedResults', 3)
                ->where('recordedResults.0.isInferredWinner', false)
                ->where('ballotVaultSummary.sealedBallotCount', 3)
                ->where('ballotVaultSummary.namedVoterRedacted', true)
                ->where('ballotVaultSummary.broadNamedBallotAccessEnabled', false)
                ->where('custodyHolds.gates', ['GATE-01', 'GATE-06'])
                ->where('custodyHolds.canDiscloseNamedBallots', false)
                ->where('custodyHolds.canPromoteToCertifiedResult', false)
                ->where('custodyHolds.canSubstituteCurrentRoster', false)
            );

        $this->assertStringNotContainsString('SECRET-VOTER-', (string) $show2022->getContent());

        $this->actingAs($custodian)
            ->get('/staff/elections/archives/'.$archive2023->id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('archive.stableElectionKey', 'acms-election-2023')
                ->where('candidates.0.legacyCandidateId', '1')
                ->where('candidates.0.candidateName', 'Dr. Clarissa Mendoza')
            );

        $this->actingAs($custodian)
            ->get('/staff/elections/archives/'.$archive2024->id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('archive.stableElectionKey', 'acms-election-2024')
                ->where('archive.rosterDisposition', 'absent')
                ->where('archive.rosterEntryCount', 0)
                ->where('archive.usesCurrentRosterSubstitution', false)
                ->where('candidates.0.legacyCandidateId', '1')
                ->where('candidates.0.candidateName', 'Dr. Gabriel Soriano')
            );

        $dossierResponse = $this->actingAs($custodian)
            ->get('/staff/elections/archives/'.$archive2022->id.'/custody-dossier');

        $dossierResponse->assertOk();
        $dossierResponse->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('attachment;', (string) $dossierResponse->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', strtolower((string) $dossierResponse->headers->get('Cache-Control')));

        $rawDossier = (string) $dossierResponse->getContent();
        $this->assertStringNotContainsString('SECRET-VOTER-', $rawDossier);
        $this->assertStringNotContainsString('selected_candidate_ids', $rawDossier);

        /** @var array<string, mixed> $decoded */
        $decoded = json_decode($rawDossier, true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('acms-election-2022', $decoded['archive']['stableElectionKey']);
        $this->assertSame(['GATE-01', 'GATE-06'], $decoded['custodyHolds']['gates']);
        $this->assertFalse($decoded['custodyHolds']['canDiscloseNamedBallots']);
        $this->assertFalse($decoded['custodyHolds']['canPromoteToCertifiedResult']);
        $this->assertFalse($decoded['custodyHolds']['canSubstituteCurrentRoster']);
        $this->assertSame(3, $decoded['ballotVaultSummary']['sealedBallotCount']);
        $this->assertTrue($decoded['ballotVaultSummary']['namedVoterRedacted']);
        $this->assertFalse($decoded['ballotVaultSummary']['broadNamedBallotAccessEnabled']);
    }

    private function preserveSyntheticArchivesAndReturn(string $stableKey): LegacyElectionArchive
    {
        $custodian = User::factory()->create([
            'email' => SyntheticFixtureSeeder::STAFF_ELECTION_ARCHIVE_CUSTODIAN_EMAIL,
        ]);
        $custodian->grantPermission(Permission::ViewElectionArchives);
        $custodian->grantPermission(Permission::PreserveElectionArchives);

        $this->artisan('acms:stage-legacy-dataset', ['--synthetic' => true])
            ->assertSuccessful();

        $batch = LegacyImportBatch::query()->sole();

        $this->artisan('acms:preserve-legacy-election-archives', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => $custodian->email,
            '--authorization-ref' => 'SYN-H7-AUTH-TEST',
        ])->assertSuccessful();

        return LegacyElectionArchive::query()
            ->where('stable_election_key', $stableKey)
            ->sole();
    }
}
