<?php

namespace Tests\Feature;

use App\Enums\AccountAssistedVerificationMethod;
use App\Enums\AccountChannelFailureReason;
use App\Enums\AccountVerificationPurpose;
use App\Enums\MemberIdentityClassification;
use App\Enums\MemberIdentityDecisionOutcome;
use App\Enums\MemberIdentityResolutionStatus;
use App\Enums\MigrationRehearsalMode;
use App\Enums\MigrationRehearsalStatus;
use App\Enums\MigrationRepairPolicyMode;
use App\Enums\MigrationReverseTransferStatus;
use App\Enums\Permission;
use App\Enums\RecoveryRehearsalStatus;
use App\Models\Election;
use App\Models\HistoricalCogsRecord;
use App\Models\LegacyElectionArchive;
use App\Models\LegacyIdentityCandidate;
use App\Models\LegacyMediaArtifact;
use App\Models\Member;
use App\Models\MigrationRecoveryRehearsal;
use App\Models\MigrationRehearsalRun;
use App\Models\User;
use App\Support\Database\DatabaseTargetGuard;
use App\Support\Database\DatabaseTargetGuardException;
use App\Support\SyntheticFixtures\SyntheticFixtureSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CompletionCrossWorkstreamSecurityAndHoldsTest extends TestCase
{
    use RefreshDatabase;

    public function test_enforces_staff_first_dual_role_boundaries_and_cross_workstream_forbidden_denials(): void
    {
        Storage::fake('legacy_media');
        Storage::fake('historical_cogs_artifacts');
        Storage::fake('legacy_election_archives');

        $this->artisan('acms:seed-synthetic-fixtures')->assertSuccessful();

        $rehearsalExit = Artisan::call('acms:rehearse-migration', [
            '--mode' => MigrationRehearsalMode::Clean->value,
            '--synthetic' => true,
            '--operator' => SyntheticFixtureSeeder::STAFF_RECONCILIATION_REVIEWER_EMAIL,
            '--election-custodian' => SyntheticFixtureSeeder::STAFF_ELECTION_ARCHIVE_CUSTODIAN_EMAIL,
            '--authorization-ref' => 'SYN-V1-SEC-01',
        ]);
        $this->assertSame(0, $rehearsalExit, Artisan::output());

        $election = Election::factory()->create();
        $rehearsalRun = MigrationRehearsalRun::query()->latest('id')->firstOrFail();
        $archive = LegacyElectionArchive::query()->firstOrFail();
        $recoveredMedia = LegacyMediaArtifact::query()->where('manifest_entry_key', 'proof-5001-receipt-v1')->firstOrFail();
        $restrictedMedia = LegacyMediaArtifact::query()->where('manifest_entry_key', 'proof-5001-wrong-owner')->firstOrFail();
        $historicalCogs = HistoricalCogsRecord::query()->where('legacy_source_record_ref', 'hist-cogs-1001')->firstOrFail();

        $santosAccount = User::query()->where('email', SyntheticFixtureSeeder::PRIMARY_MEMBER_EMAIL)->firstOrFail();
        $santosMember = $santosAccount->member;
        $this->assertInstanceOf(Member::class, $santosMember);

        $dualRole = User::factory()->create([
            'email' => 'v1.dualrole.officer@synthetic.acms.test',
            'member_id' => Member::factory()->create()->id,
        ]);
        $dualRole->grantPermission(Permission::BrowseRoster);
        $dualRole->grantPermission(Permission::ViewFinancialReports);

        $this->actingAs($dualRole)
            ->get('/')
            ->assertRedirect(route('staff.members.index'));

        $this->actingAs($dualRole)->get('/profile')->assertOk();
        $this->actingAs($dualRole)->get('/obligations')->assertOk();
        $this->actingAs($dualRole)->get('/cogs-status')->assertOk();
        $this->actingAs($dualRole)->get('/elections')->assertOk();
        $this->actingAs($dualRole)->get('/staff/finance/reports/verified-collections')->assertOk();
        $this->actingAs($dualRole)->get('/staff/elections/archives')->assertForbidden();
        $this->actingAs($dualRole)->get('/staff/migration/reconciliation/rehearsals')->assertForbidden();
        $this->actingAs($dualRole)->get('/staff/cogs/certificates')->assertForbidden();

        $financeVerifier = User::query()->where('email', SyntheticFixtureSeeder::STAFF_PAYMENT_VERIFIER_EMAIL)->firstOrFail();
        $this->actingAs($financeVerifier)->get('/staff/elections/archives')->assertForbidden();
        $this->actingAs($financeVerifier)->get("/staff/elections/archives/{$archive->id}")->assertForbidden();
        $this->actingAs($financeVerifier)->get("/staff/elections/{$election->id}/certification")->assertForbidden();
        $this->actingAs($financeVerifier)->get('/staff/migration/reconciliation/media')->assertForbidden();
        $this->actingAs($financeVerifier)->get("/legacy-media/{$recoveredMedia->id}")->assertOk();
        $this->actingAs($financeVerifier)->get("/legacy-media/{$restrictedMedia->id}")->assertForbidden();
        $this->actingAs($financeVerifier)->get('/staff/cogs/historical')->assertForbidden();
        $this->actingAs($financeVerifier)->get("/historical-cogs/{$historicalCogs->id}/download")->assertForbidden();
        $this->actingAs($financeVerifier)->get('/staff/cogs/certificates/create')->assertForbidden();

        $electionOperator = User::query()->where('email', SyntheticFixtureSeeder::STAFF_ELECTION_OPERATOR_EMAIL)->firstOrFail();
        $this->actingAs($electionOperator)->get('/staff/finance/verifications')->assertForbidden();
        $this->actingAs($electionOperator)->get('/staff/finance/reports/verified-collections')->assertForbidden();
        $this->actingAs($electionOperator)->get('/staff/cogs/certificates')->assertForbidden();
        $this->actingAs($electionOperator)->get('/staff/cogs/historical')->assertForbidden();
        $this->actingAs($electionOperator)->get('/staff/migration/reconciliation/rehearsals')->assertForbidden();
        $this->actingAs($electionOperator)->get('/staff/members/create')->assertForbidden();

        $rosterOnly = User::query()->where('email', SyntheticFixtureSeeder::STAFF_OPERATOR_EMAIL)->firstOrFail();
        $this->actingAs($rosterOnly)->get('/staff/members')->assertOk();
        $this->actingAs($rosterOnly)->get('/staff/migration/reconciliation/media')->assertForbidden();
        $this->actingAs($rosterOnly)->get("/legacy-media/{$recoveredMedia->id}")->assertForbidden();
        $this->actingAs($rosterOnly)->get('/staff/cogs/historical')->assertForbidden();
        $this->actingAs($rosterOnly)->get('/staff/elections/archives')->assertForbidden();
        $this->actingAs($rosterOnly)->get("/staff/elections/{$election->id}/certification")->assertForbidden();

        $this->actingAs($santosAccount)->get('/staff/members')->assertForbidden();
        $this->actingAs($santosAccount)->get('/staff/finance/verifications')->assertForbidden();
        $this->actingAs($santosAccount)->get('/staff/finance/reports/verified-collections')->assertForbidden();
        $this->actingAs($santosAccount)->get('/staff/pma/remittance-filings')->assertForbidden();
        $this->actingAs($santosAccount)->get('/staff/cogs/certificates')->assertForbidden();
        $this->actingAs($santosAccount)->get('/staff/cogs/historical')->assertForbidden();
        $this->actingAs($santosAccount)->get('/staff/elections')->assertForbidden();
        $this->actingAs($santosAccount)->get('/staff/elections/archives')->assertForbidden();
        $this->actingAs($santosAccount)->get('/staff/migration/reconciliation')->assertForbidden();
        $this->actingAs($santosAccount)->get("/staff/migration/reconciliation/rehearsals/{$rehearsalRun->id}")->assertForbidden();
        $this->actingAs($santosAccount)->get("/legacy-media/{$recoveredMedia->id}")->assertForbidden();
        $this->actingAs($santosAccount)->get("/historical-cogs/{$historicalCogs->id}/download")->assertForbidden();

        $outsider = User::query()->where('email', SyntheticFixtureSeeder::OUTSIDER_EMAIL)->firstOrFail();
        $this->actingAs($outsider)->get('/profile')->assertForbidden();
        $this->actingAs($outsider)->get('/obligations')->assertForbidden();
        $this->actingAs($outsider)->get('/cogs-status')->assertForbidden();
        $this->actingAs($outsider)->get('/elections')->assertForbidden();
        $this->actingAs($outsider)->get('/staff/members')->assertForbidden();
    }

    public function test_revoked_access_handoff_replay_cannot_restore_access_and_sends_zero_real_mail(): void
    {
        Mail::fake();
        $this->artisan('acms:seed-synthetic-fixtures')->assertSuccessful();

        $accountsHelper = User::query()->where('email', SyntheticFixtureSeeder::STAFF_ACCOUNTS_HELPER_EMAIL)->firstOrFail();
        $unlinkedMember = Member::factory()->create([
            'first_name' => 'Revoked',
            'last_name' => 'Handoff',
            'contact_email' => 'revoked.handoff@synthetic.acms.test',
        ]);

        $issueResponse = $this->actingAs($accountsHelper)
            ->post("/staff/members/{$unlinkedMember->id}/assisted-account-access", [
                'purpose' => AccountVerificationPurpose::AccountActivation->value,
                'confirmed_member_id' => $unlinkedMember->id,
                'target_email' => 'revoked.signin@synthetic.acms.test',
                'channel_failure_reason' => AccountChannelFailureReason::MissingEmail->value,
                'verification_method' => AccountAssistedVerificationMethod::InPersonIdAndRosterMatch->value,
                'evidence_reference' => 'SYN-V1-REVOKE-01',
                'evidence_verified_at' => now()->subMinutes(10)->format('Y-m-d H:i:s'),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        Mail::assertNothingSent();
        Mail::assertNothingQueued();

        $handoff = $issueResponse->getSession()->get('assisted_account_access_handoff');
        $this->assertIsArray($handoff);
        $decisionId = (string) $handoff['decisionId'];
        $rawToken = basename((string) parse_url((string) $handoff['handoffUrl'], PHP_URL_PATH));

        $this->actingAs($accountsHelper)
            ->post("/staff/members/{$unlinkedMember->id}/assisted-account-access/{$decisionId}/revoke", [
                'revocation_reason' => 'Member reported misdirected handoff reference before redemption.',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->post('/logout');

        $this->get("/activate-account/{$rawToken}")
            ->assertOk();

        $this->post('/activate-account', [
            'token' => $rawToken,
            'password' => 'RevokedReplay!2026',
            'password_confirmation' => 'RevokedReplay!2026',
        ])->assertSessionHasErrors('token');

        $this->assertSame(0, User::query()->where('email', 'revoked.signin@synthetic.acms.test')->count());
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
    }

    public function test_exercises_all_m5_identity_dispositions_while_holding_existing_account_merges_for_gate_05(): void
    {
        $this->artisan('acms:seed-synthetic-fixtures')->assertSuccessful();

        $reconciler = User::query()->where('email', SyntheticFixtureSeeder::STAFF_RECONCILIATION_REVIEWER_EMAIL)->firstOrFail();
        $targetMember = Member::factory()->create([
            'first_name' => 'Elena',
            'last_name' => 'IdentityTarget',
            'pma_number' => 'PMA-V1-ID-TARGET',
            'prc_number' => '0088111',
        ]);
        $targetDualRoleAccount = User::factory()->create([
            'email' => 'v1.m5.dualrole.target@synthetic.acms.test',
            'member_id' => $targetMember->id,
        ]);
        $targetDualRoleAccount->grantPermission(Permission::BrowseRoster);

        $placeholder = LegacyIdentityCandidate::factory()->create([
            'legacy_source_dataset' => 'synthetic-v1-m5',
            'legacy_source_collection' => 'users',
            'legacy_source_record_ref' => 'm5-placeholder',
            'first_name' => 'Test',
            'last_name' => 'Placeholder',
        ]);

        $this->actingAs($reconciler)
            ->post("/staff/migration/reconciliation/identities/{$placeholder->id}/decisions", [
                'identity_classification' => MemberIdentityClassification::Placeholder->value,
                'decision_outcome' => MemberIdentityDecisionOutcome::ConfirmPlaceholder->value,
                'rationale' => 'Confirmed legacy placeholder record; excluded from member mapping.',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(MemberIdentityResolutionStatus::ConfirmedPlaceholder, $placeholder->fresh()?->resolution_status);

        $dualRoleCandidate = LegacyIdentityCandidate::factory()->create([
            'legacy_source_dataset' => 'synthetic-v1-m5',
            'legacy_source_collection' => 'users',
            'legacy_source_record_ref' => 'm5-dual-role',
            'first_name' => 'Elena',
            'last_name' => 'IdentityTarget',
        ]);

        $this->actingAs($reconciler)
            ->post("/staff/migration/reconciliation/identities/{$dualRoleCandidate->id}/decisions", [
                'identity_classification' => MemberIdentityClassification::DualRole->value,
                'decision_outcome' => MemberIdentityDecisionOutcome::ConfirmDualRole->value,
                'target_member_id' => $targetMember->id,
                'rationale' => 'Confirmed same person holding staff and member legacy records.',
                'evidence_reference' => 'SYN-M5-DUAL-01',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(MemberIdentityResolutionStatus::ConfirmedDualRole, $dualRoleCandidate->fresh()?->resolution_status);

        $separateCandidate = LegacyIdentityCandidate::factory()->create([
            'legacy_source_dataset' => 'synthetic-v1-m5',
            'legacy_source_collection' => 'users',
            'legacy_source_record_ref' => 'm5-separate',
            'first_name' => 'Distinct',
            'last_name' => 'Physician',
        ]);

        $this->actingAs($reconciler)
            ->post("/staff/migration/reconciliation/identities/{$separateCandidate->id}/decisions", [
                'identity_classification' => MemberIdentityClassification::CompetingIdentifier->value,
                'decision_outcome' => MemberIdentityDecisionOutcome::KeepSeparateIdentities->value,
                'rationale' => 'Confirmed two distinct physicians despite legacy identifier collision.',
                'evidence_reference' => 'SYN-M5-SEP-01',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(MemberIdentityResolutionStatus::KeptSeparate, $separateCandidate->fresh()?->resolution_status);

        $mappingCandidate = LegacyIdentityCandidate::factory()->create([
            'legacy_source_dataset' => 'synthetic-v1-m5',
            'legacy_source_collection' => 'users',
            'legacy_source_record_ref' => 'm5-mapping',
            'first_name' => 'Elena',
            'last_name' => 'IdentityTarget',
            'pma_number' => 'PMA-V1-ID-MAP',
            'prc_number' => '0088112',
        ]);

        $this->actingAs($reconciler)
            ->post("/staff/migration/reconciliation/identities/{$mappingCandidate->id}/decisions", [
                'identity_classification' => MemberIdentityClassification::CompetingIdentifier->value,
                'decision_outcome' => MemberIdentityDecisionOutcome::AuthorizeNonconflictingMapping->value,
                'target_member_id' => $targetMember->id,
                'corrected_pma_number' => 'PMA-V1-ID-TARGET',
                'corrected_prc_number' => '0088112',
                'rationale' => 'Authorized nonconflicting mapping updating PRC record.',
                'evidence_reference' => 'SYN-M5-MAP-01',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $mappingApplier = User::factory()->create(['email' => 'v1.m5.applier@synthetic.acms.test', 'member_id' => null]);
        $mappingApplier->grantPermission(Permission::ViewMigrationReconciliation);
        $mappingApplier->grantPermission(Permission::RecordMigrationDispositions);
        $mappingApplier->grantPermission(Permission::ManageMembers);

        $this->actingAs($mappingApplier)
            ->post("/staff/migration/reconciliation/identities/{$mappingCandidate->id}/apply")
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(MemberIdentityResolutionStatus::MappingApplied, $mappingCandidate->fresh()?->resolution_status);
        $this->assertSame($targetMember->id, $mappingCandidate->fresh()?->resolved_member_id);
        $this->assertSame('0088112', $targetMember->fresh()?->prc_number);

        $otherMember = Member::factory()->create();
        $memberCountBefore = Member::query()->count();

        $this->actingAs($mappingApplier)
            ->post('/staff/migration/reconciliation/identities/merge-existing-accounts', [
                'primary_member_id' => $targetMember->id,
                'secondary_member_id' => $otherMember->id,
            ])
            ->assertSessionHasErrors('merge');

        $this->assertSame($memberCountBefore, Member::query()->count());
    }

    public function test_verifies_h8_joint_recovery_rollback_policy_and_production_safety_guards(): void
    {
        Storage::fake('legacy_media');
        Storage::fake('historical_cogs_artifacts');
        Storage::fake('legacy_election_archives');

        $this->artisan('acms:seed-synthetic-fixtures')->assertSuccessful();

        $nonSyntheticExit = Artisan::call('acms:rehearse-migration', [
            '--mode' => MigrationRehearsalMode::Clean->value,
            '--operator' => SyntheticFixtureSeeder::STAFF_RECONCILIATION_REVIEWER_EMAIL,
            '--election-custodian' => SyntheticFixtureSeeder::STAFF_ELECTION_ARCHIVE_CUSTODIAN_EMAIL,
            '--authorization-ref' => 'SYN-V1-REFUSED',
        ]);
        $this->assertSame(1, $nonSyntheticExit);
        $this->assertSame(0, MigrationRehearsalRun::query()->count());

        $preWriteMemberCount = Member::query()->count();
        $preWriteAbortExit = Artisan::call('acms:rehearse-migration', [
            '--mode' => MigrationRehearsalMode::Clean->value,
            '--simulate-pre-write-abort' => true,
            '--synthetic' => true,
            '--operator' => SyntheticFixtureSeeder::STAFF_RECONCILIATION_REVIEWER_EMAIL,
            '--election-custodian' => SyntheticFixtureSeeder::STAFF_ELECTION_ARCHIVE_CUSTODIAN_EMAIL,
            '--authorization-ref' => 'SYN-V1-ABORT-01',
        ]);
        $this->assertSame(1, $preWriteAbortExit);
        $this->assertSame($preWriteMemberCount, Member::query()->count());

        $abortedRun = MigrationRehearsalRun::query()->latest('id')->firstOrFail();
        $this->assertSame(MigrationRehearsalStatus::RolledBackPreWrite, $abortedRun->status);
        $this->assertSame(MigrationRepairPolicyMode::PreWriteRollbackAvailable, $abortedRun->repair_policy_mode);

        $cleanExit = Artisan::call('acms:rehearse-migration', [
            '--mode' => MigrationRehearsalMode::Clean->value,
            '--synthetic' => true,
            '--operator' => SyntheticFixtureSeeder::STAFF_RECONCILIATION_REVIEWER_EMAIL,
            '--election-custodian' => SyntheticFixtureSeeder::STAFF_ELECTION_ARCHIVE_CUSTODIAN_EMAIL,
            '--authorization-ref' => 'SYN-V1-REC-CLEAN',
        ]);
        $this->assertSame(0, $cleanExit, Artisan::output());

        $completedRun = MigrationRehearsalRun::query()->latest('id')->firstOrFail();
        $this->assertSame(0, $completedRun->manifest_unaccounted_count);
        $this->assertFalse($completedRun->live_cutover_authorized);
        $this->assertSame(MigrationRepairPolicyMode::ForwardRepairDefault, $completedRun->repair_policy_mode);
        $this->assertSame(MigrationReverseTransferStatus::HeldPendingReleaseAuthority, $completedRun->reverse_transfer_status);

        $rollbackExit = Artisan::call('acms:rehearsal-evaluate-rollback', [
            '--rehearsal' => (string) $completedRun->id,
            '--action' => 'rollback',
            '--synthetic' => true,
            '--operator' => SyntheticFixtureSeeder::STAFF_RECONCILIATION_REVIEWER_EMAIL,
        ]);
        $this->assertSame(1, $rollbackExit);
        $this->assertStringContainsString('forward repair', strtolower(Artisan::output()));

        $reverseExit = Artisan::call('acms:rehearsal-evaluate-rollback', [
            '--rehearsal' => (string) $completedRun->id,
            '--action' => 'reverse_transfer',
            '--synthetic' => true,
            '--operator' => SyntheticFixtureSeeder::STAFF_RECONCILIATION_REVIEWER_EMAIL,
        ]);
        $this->assertSame(1, $reverseExit);
        $this->assertStringContainsString('GATE-02', Artisan::output());

        $captureExit = Artisan::call('acms:rehearsal-capture-recovery', [
            '--rehearsal' => (string) $completedRun->id,
            '--synthetic' => true,
            '--operator' => SyntheticFixtureSeeder::STAFF_RECONCILIATION_REVIEWER_EMAIL,
            '--authorization-ref' => 'SYN-V1-CAP-01',
        ]);
        $this->assertSame(0, $captureExit, Artisan::output());

        $recovery = MigrationRecoveryRehearsal::query()->latest('id')->firstOrFail();
        $this->assertSame(RecoveryRehearsalStatus::Captured, $recovery->status);
        $this->assertGreaterThan(0, $recovery->private_objects_count);

        $restoreExit = Artisan::call('acms:rehearsal-restore-recovery', [
            '--recovery' => (string) $recovery->id,
            '--synthetic' => true,
            '--operator' => SyntheticFixtureSeeder::STAFF_RECONCILIATION_REVIEWER_EMAIL,
            '--authorization-ref' => 'SYN-V1-RESTORE-01',
        ]);
        $this->assertSame(0, $restoreExit, Artisan::output());

        $recovery->refresh();
        $this->assertSame(RecoveryRehearsalStatus::Verified, $recovery->status);
        $this->assertTrue($recovery->counts_match_100_percent);
        $this->assertTrue($recovery->signed_totals_match_100_percent);
        $this->assertTrue($recovery->artifact_hashes_match_100_percent);
        $this->assertTrue($recovery->ownership_and_denials_verified);

        $originalHost = config('database.connections.pgsql.host');
        config()->set('database.connections.pgsql.host', 'prod-db.internal.invalid');

        try {
            $this->expectException(DatabaseTargetGuardException::class);
            app(DatabaseTargetGuard::class)->assertSafeForDestructiveTestOperation();
        } finally {
            config()->set('database.connections.pgsql.host', $originalHost);
        }
    }
}
