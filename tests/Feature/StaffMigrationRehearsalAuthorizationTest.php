<?php

namespace Tests\Feature;

use App\Enums\MigrationRehearsalMode;
use App\Enums\Permission;
use App\Models\MigrationRecoveryRehearsal;
use App\Models\MigrationRehearsalRun;
use App\Models\User;
use App\Support\SyntheticFixtures\SyntheticFixtureSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StaffMigrationRehearsalAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_enforces_reconciliation_view_authorization_and_renders_complete_rehearsal_and_recovery_evidence(): void
    {
        Storage::fake('legacy_media');
        Storage::fake('historical_cogs_artifacts');
        Storage::fake('legacy_election_archives');
        Storage::fake('payment_proofs');
        Storage::fake('cogs_certificates');
        Storage::fake('pma_remittance_filings');
        Storage::fake('rehearsal_recovery_bundles');

        $this->artisan('acms:seed-synthetic-fixtures')->assertSuccessful();

        $this->artisan('acms:rehearse-migration', [
            '--mode' => MigrationRehearsalMode::Clean->value,
            '--synthetic' => true,
            '--operator' => SyntheticFixtureSeeder::STAFF_RECONCILIATION_REVIEWER_EMAIL,
            '--election-custodian' => SyntheticFixtureSeeder::STAFF_ELECTION_ARCHIVE_CUSTODIAN_EMAIL,
            '--authorization-ref' => 'SYN-H8-UI-01',
        ])->assertSuccessful();

        $run = MigrationRehearsalRun::query()->latest('id')->firstOrFail();

        $this->artisan('acms:freeze-migration-source', [
            '--rehearsal' => (string) $run->id,
            '--synthetic' => true,
            '--operator' => SyntheticFixtureSeeder::STAFF_RECONCILIATION_REVIEWER_EMAIL,
            '--authorization-ref' => 'SYN-H8-UI-FREEZE',
        ])->assertSuccessful();

        $this->artisan('acms:rehearsal-capture-recovery', [
            '--rehearsal' => (string) $run->id,
            '--synthetic' => true,
            '--operator' => SyntheticFixtureSeeder::STAFF_RECONCILIATION_REVIEWER_EMAIL,
            '--authorization-ref' => 'SYN-H8-UI-CAP',
        ])->assertSuccessful();

        $recovery = MigrationRecoveryRehearsal::query()->latest('id')->firstOrFail();

        $this->artisan('acms:rehearsal-restore-recovery', [
            '--recovery' => (string) $recovery->id,
            '--synthetic' => true,
            '--operator' => SyntheticFixtureSeeder::STAFF_RECONCILIATION_REVIEWER_EMAIL,
            '--authorization-ref' => 'SYN-H8-UI-RESTORE',
        ])->assertSuccessful();

        $this->get('/staff/migration/reconciliation/rehearsals')->assertRedirect(route('login'));
        $this->get('/staff/migration/reconciliation/rehearsals/'.$run->id)->assertRedirect(route('login'));

        $deniedEmails = [
            SyntheticFixtureSeeder::PRIMARY_MEMBER_EMAIL,
            SyntheticFixtureSeeder::STAFF_OPERATOR_EMAIL,
            SyntheticFixtureSeeder::STAFF_FINANCE_REPORTS_EMAIL,
            SyntheticFixtureSeeder::STAFF_ELECTION_ARCHIVE_CUSTODIAN_EMAIL,
            SyntheticFixtureSeeder::OUTSIDER_EMAIL,
        ];

        foreach ($deniedEmails as $email) {
            $deniedUser = User::query()->where('email', $email)->firstOrFail();

            $this->actingAs($deniedUser)
                ->get('/staff/migration/reconciliation/rehearsals')
                ->assertForbidden();

            $this->actingAs($deniedUser)
                ->get('/staff/migration/reconciliation/rehearsals/'.$run->id)
                ->assertForbidden();
        }

        $deactivatedViewer = User::factory()->create([
            'email' => 'deactivated.reconciler@synthetic.acms.test',
            'activated_at' => null,
        ]);
        $deactivatedViewer->grantPermission(Permission::ViewMigrationReconciliation);

        $this->actingAs($deactivatedViewer)
            ->get('/staff/migration/reconciliation/rehearsals')
            ->assertForbidden();

        $viewer = User::query()->where('email', SyntheticFixtureSeeder::STAFF_RECONCILIATION_VIEWER_EMAIL)->firstOrFail();

        $this->actingAs($viewer)
            ->get('/staff/migration/reconciliation/rehearsals')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('staff/migration/rehearsals/index')
                ->where('authorityHolds.liveCutoverAuthorized', false)
                ->has('rehearsals', 1)
                ->where('rehearsals.0.id', (string) $run->id)
                ->where('rehearsals.0.manifestUnaccountedCount', 0)
                ->has('sourceFreezes', 1)
                ->has('recoveryRehearsals', 1)
                ->where('recoveryRehearsals.0.status', 'verified')
                ->where('recoveryRehearsals.0.countsMatch100Percent', true)
                ->where('recoveryRehearsals.0.signedTotalsMatch100Percent', true)
                ->where('recoveryRehearsals.0.artifactHashesMatch100Percent', true)
                ->where('recoveryRehearsals.0.ownershipAndDenialsVerified', true),
            );

        $this->actingAs($viewer)
            ->get('/staff/migration/reconciliation/rehearsals/'.$run->id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('staff/migration/rehearsals/show')
                ->where('rehearsal.id', (string) $run->id)
                ->where('rehearsal.liveCutoverAuthorized', false)
                ->where('rehearsal.repairPolicyMode', 'forward_repair_default')
                ->where('rehearsal.reverseTransferStatus', 'held_pending_release_authority')
                ->where('rehearsal.manifestUnaccountedCount', 0)
                ->has('rehearsal.reconciliationSnapshot.targetCounts')
                ->has('rehearsal.reconciliationSnapshot.signedMonetaryTotals')
                ->has('rehearsal.reconciliationSnapshot.artifactHashes')
                ->has('rehearsal.reconciliationSnapshot.deniedAccessChecks')
                ->has('rehearsal.recoveryRehearsals', 1),
            );
    }
}
