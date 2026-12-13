<?php

namespace Tests\Feature;

use App\Enums\LegacyConversionState;
use App\Enums\LegacySourceCollection;
use App\Enums\MemberAdminEventType;
use App\Enums\MemberIdentityClassification;
use App\Enums\MemberIdentityDecisionOutcome;
use App\Enums\MemberIdentityDecisionReviewStatus;
use App\Enums\MemberIdentityResolutionStatus;
use App\Enums\MemberStanding;
use App\Enums\Permission;
use App\Models\ConfirmedPayment;
use App\Models\LegacyConversionRun;
use App\Models\LegacyIdentityCandidate;
use App\Models\LegacyImportBatch;
use App\Models\Member;
use App\Models\MemberAdminEvent;
use App\Models\MemberIdentityDecision;
use App\Models\Obligation;
use App\Models\PaymentSubmission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MemberIdentityResolutionWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_same_external_identifier_on_two_distinct_people_is_held_and_kept_separate_without_merge_takeover_or_duplicate_postings(): void
    {
        $reconciler = User::factory()->create(['email' => 'reconciler.m5@synthetic.acms.test']);
        $reconciler->grantPermission(Permission::ViewMigrationReconciliation);
        $reconciler->grantPermission(Permission::RecordMigrationDispositions);

        $existingMember = Member::factory()->create([
            'first_name' => 'Elena',
            'last_name' => 'Santos',
            'pma_number' => 'SYN-PMA-SHARED-700',
            'prc_number' => 'SYN-PRC-7001',
        ]);
        $existingSignIn = User::factory()->create([
            'email' => 'elena.shared@synthetic.acms.test',
            'member_id' => $existingMember->id,
        ]);
        $existingObligation = Obligation::factory()->create([
            'member_id' => $existingMember->id,
        ]);

        $secondPersonCandidate = LegacyIdentityCandidate::factory()->create([
            'legacy_source_dataset' => 'synthetic-m5-competing',
            'legacy_source_collection' => 'users',
            'legacy_source_record_ref' => 'm5-204',
            'first_name' => 'Carlos',
            'last_name' => 'Navarro',
            'pma_number' => 'syn-pma-shared-700',
            'prc_number' => 'SYN-PRC-7002',
            'resolved_member_id' => null,
        ]);

        $peerCandidate = LegacyIdentityCandidate::factory()->create([
            'legacy_source_dataset' => 'synthetic-m5-competing',
            'legacy_source_collection' => 'users',
            'legacy_source_record_ref' => 'm5-205',
            'first_name' => 'Beatriz',
            'last_name' => 'Aquino',
            'pma_number' => 'SYN-PMA-SHARED-700',
            'prc_number' => 'SYN-PRC-7003',
            'resolved_member_id' => null,
        ]);

        $this->actingAs($reconciler)
            ->get('/staff/migration/reconciliation/identities/'.$secondPersonCandidate->id)
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/migration/identities/show')
                ->where('candidate.id', (string) $secondPersonCandidate->id)
                ->where('candidate.resolutionStatus', MemberIdentityResolutionStatus::HeldForReview->value)
                ->where('assessment.suggestedClassification', MemberIdentityClassification::CompetingIdentifier->value)
                ->where('assessment.mergeBlockedByGate05', true)
                ->has('assessment.collidingMembers', 1)
                ->where('assessment.collidingMembers.0.id', (string) $existingMember->id)
                ->where('assessment.collidingMembers.0.hasSignInAccount', true)
                ->has('assessment.collidingCandidates', 1)
                ->where('assessment.collidingCandidates.0.id', (string) $peerCandidate->id)
            );

        $this->actingAs($reconciler)
            ->post('/staff/migration/reconciliation/identities/'.$secondPersonCandidate->id.'/decisions', [
                'identity_classification' => MemberIdentityClassification::CompetingIdentifier->value,
                'decision_outcome' => MemberIdentityDecisionOutcome::KeepSeparateIdentities->value,
                'rationale' => 'Verified distinct physicians with different PRC numbers despite shared legacy PMA entry.',
                'evidence_reference' => 'SYN-M5-SEP-2026-01',
            ])
            ->assertRedirect('/staff/migration/reconciliation/identities/'.$secondPersonCandidate->id);

        $secondPersonCandidate->refresh();
        $this->assertSame(MemberIdentityClassification::CompetingIdentifier, $secondPersonCandidate->identity_classification);
        $this->assertSame(MemberIdentityResolutionStatus::KeptSeparate, $secondPersonCandidate->resolution_status);
        $this->assertNull($secondPersonCandidate->resolved_member_id);
        $this->assertNotNull($secondPersonCandidate->active_decision_id);

        $decision = MemberIdentityDecision::query()->findOrFail($secondPersonCandidate->active_decision_id);
        $this->assertSame($reconciler->id, $decision->actor_user_id);
        $this->assertSame('SYN-M5-SEP-2026-01', $decision->evidence_reference);
        $this->assertSame('m5-204', $decision->source_references['candidate']['record_ref']);
        $this->assertCount(1, $decision->source_references['colliding_member_refs']);
        $this->assertCount(1, $decision->source_references['colliding_candidate_refs']);

        $existingMember->refresh();
        $existingSignIn->refresh();
        $this->assertSame($existingMember->id, $existingSignIn->member_id);
        $this->assertSame('SYN-PMA-SHARED-700', $existingMember->pma_number);
        $this->assertSame(1, Member::query()->count());
        $this->assertSame(1, Obligation::query()->where('member_id', $existingMember->id)->count());
        $this->assertDatabaseHas('obligations', ['id' => $existingObligation->id, 'member_id' => $existingMember->id]);
        $this->assertSame(0, PaymentSubmission::query()->count());
        $this->assertSame(0, ConfirmedPayment::query()->count());
    }

    public function test_corrected_identifier_requires_operational_authority_applies_nonconflicting_mapping_and_changed_decision_requires_independent_review(): void
    {
        $reconcilerOnly = User::factory()->create(['email' => 'reconciler.only.m5@synthetic.acms.test']);
        $reconcilerOnly->grantPermission(Permission::ViewMigrationReconciliation);
        $reconcilerOnly->grantPermission(Permission::RecordMigrationDispositions);

        $consolidationOperator = User::factory()->create(['email' => 'consolidator.m5@synthetic.acms.test']);
        $consolidationOperator->grantPermission(Permission::ViewMigrationReconciliation);
        $consolidationOperator->grantPermission(Permission::RecordMigrationDispositions);
        $consolidationOperator->grantPermission(Permission::ManageMembers);

        $targetMember = Member::factory()->create([
            'first_name' => 'Lourdes',
            'last_name' => 'Villanueva',
            'pma_number' => 'SYN-PMA-OLD-301',
            'prc_number' => 'SYN-PRC-OLD-301',
        ]);
        $targetSignIn = User::factory()->create([
            'email' => 'lourdes.m5@synthetic.acms.test',
            'member_id' => $targetMember->id,
        ]);
        $existingObligation = Obligation::factory()->create([
            'member_id' => $targetMember->id,
        ]);

        $otherMember = Member::factory()->create([
            'first_name' => 'Ramon',
            'last_name' => 'Mendoza',
            'pma_number' => 'SYN-PMA-TAKEN-999',
            'prc_number' => 'SYN-PRC-TAKEN-999',
        ]);

        $candidate = LegacyIdentityCandidate::factory()->create([
            'legacy_source_dataset' => 'synthetic-m5-corrected',
            'legacy_source_collection' => 'users',
            'legacy_source_record_ref' => 'm5-301',
            'first_name' => 'Lourdes',
            'last_name' => 'Villanueva',
            'pma_number' => 'SYN-PMA-TAKEN-999',
            'prc_number' => 'SYN-PRC-OLD-301',
            'resolved_member_id' => null,
        ]);

        $this->actingAs($reconcilerOnly)
            ->post('/staff/migration/reconciliation/identities/'.$candidate->id.'/decisions', [
                'identity_classification' => MemberIdentityClassification::CompetingIdentifier->value,
                'decision_outcome' => MemberIdentityDecisionOutcome::AuthorizeNonconflictingMapping->value,
                'target_member_id' => $targetMember->id,
                'corrected_pma_number' => $otherMember->pma_number,
                'rationale' => 'Conflicting corrected PMA should be rejected.',
                'evidence_reference' => 'SYN-M5-BAD-01',
            ])
            ->assertSessionHasErrors('corrected_pma_number');

        $this->assertSame(0, MemberIdentityDecision::query()->count());

        $this->actingAs($reconcilerOnly)
            ->post('/staff/migration/reconciliation/identities/'.$candidate->id.'/decisions', [
                'identity_classification' => MemberIdentityClassification::CompetingIdentifier->value,
                'decision_outcome' => MemberIdentityDecisionOutcome::AuthorizeNonconflictingMapping->value,
                'target_member_id' => $targetMember->id,
                'corrected_pma_number' => 'SYN-PMA-CORR-301',
                'corrected_prc_number' => 'SYN-PRC-CORR-301',
                'rationale' => 'Confirmed clerical PMA transcription error; verified corrected PMA and PRC numbers belong exclusively to Lourdes Villanueva.',
                'evidence_reference' => 'SYN-M5-CORR-2026-01',
            ])
            ->assertRedirect('/staff/migration/reconciliation/identities/'.$candidate->id);

        $candidate->refresh();
        $this->assertSame(MemberIdentityResolutionStatus::MappingAuthorized, $candidate->resolution_status);
        $this->assertNull($candidate->resolved_member_id);
        $this->assertSame('SYN-PMA-OLD-301', $targetMember->fresh()->pma_number);

        $this->actingAs($reconcilerOnly)
            ->post('/staff/migration/reconciliation/identities/'.$candidate->id.'/apply')
            ->assertForbidden();

        $this->assertNull($candidate->fresh()->resolved_member_id);
        $this->assertSame('SYN-PMA-OLD-301', $targetMember->fresh()->pma_number);

        $this->actingAs($consolidationOperator)
            ->post('/staff/migration/reconciliation/identities/'.$candidate->id.'/apply')
            ->assertRedirect('/staff/migration/reconciliation/identities/'.$candidate->id);

        $candidate->refresh();
        $targetMember->refresh();
        $targetSignIn->refresh();
        $firstDecision = MemberIdentityDecision::query()->findOrFail($candidate->active_decision_id);

        $this->assertSame(MemberIdentityResolutionStatus::MappingApplied, $candidate->resolution_status);
        $this->assertSame($targetMember->id, $candidate->resolved_member_id);
        $this->assertSame('SYN-PMA-CORR-301', $targetMember->pma_number);
        $this->assertSame('SYN-PRC-CORR-301', $targetMember->prc_number);
        $this->assertSame($targetMember->id, $targetSignIn->member_id);
        $this->assertSame(1, Obligation::query()->where('member_id', $targetMember->id)->count());
        $this->assertDatabaseHas('obligations', ['id' => $existingObligation->id, 'member_id' => $targetMember->id]);
        $this->assertNotNull($firstDecision->applied_at);
        $this->assertSame($consolidationOperator->id, $firstDecision->applied_by_user_id);
        $this->assertTrue($firstDecision->is_active_application);
        $this->assertFalse($firstDecision->application_snapshot['sign_in_account_touched']);
        $this->assertFalse($firstDecision->application_snapshot['existing_account_merged']);
        $this->assertSame(0, $firstDecision->application_snapshot['obligations_duplicated']);

        $adminEvent = MemberAdminEvent::query()
            ->where('member_id', $targetMember->id)
            ->where('event_type', MemberAdminEventType::Updated->value)
            ->sole();
        $this->assertTrue($adminEvent->is_protected_change);
        $this->assertSame('SYN-M5-CORR-2026-01', $adminEvent->external_approval_reference);
        $this->assertSame(['pma_number' => 'SYN-PMA-OLD-301', 'prc_number' => 'SYN-PRC-OLD-301'], $adminEvent->prior_values);
        $this->assertSame(['pma_number' => 'SYN-PMA-CORR-301', 'prc_number' => 'SYN-PRC-CORR-301'], $adminEvent->new_values);

        $this->actingAs($consolidationOperator)
            ->post('/staff/migration/reconciliation/identities/'.$candidate->id.'/apply')
            ->assertSessionHasErrors('mapping');

        $this->actingAs($reconcilerOnly)
            ->post('/staff/migration/reconciliation/identities/'.$candidate->id.'/decisions', [
                'identity_classification' => MemberIdentityClassification::CompetingIdentifier->value,
                'decision_outcome' => MemberIdentityDecisionOutcome::KeepSeparateIdentities->value,
                'rationale' => 'New archival evidence indicates legacy record belongs to a separate person; proposing reversal for review.',
                'evidence_reference' => 'SYN-M5-REV-2026-02',
            ])
            ->assertRedirect('/staff/migration/reconciliation/identities/'.$candidate->id);

        $candidate->refresh();
        $this->assertSame(MemberIdentityResolutionStatus::PendingDecisionReview, $candidate->resolution_status);
        $this->assertSame($firstDecision->id, $candidate->active_decision_id);
        $this->assertNotNull($candidate->pending_review_decision_id);

        $pendingDecision = MemberIdentityDecision::query()->findOrFail($candidate->pending_review_decision_id);
        $this->assertSame(2, $pendingDecision->decision_sequence);
        $this->assertSame($firstDecision->id, $pendingDecision->supersedes_decision_id);
        $this->assertTrue($pendingDecision->requires_review);
        $this->assertSame(MemberIdentityDecisionReviewStatus::PendingReview, $pendingDecision->review_status);

        $this->actingAs($reconcilerOnly)
            ->post('/staff/migration/reconciliation/identities/'.$candidate->id.'/decisions/'.$pendingDecision->id.'/review', [
                'review_outcome' => 'approve',
                'review_notes' => 'Attempted self-approval by proposer.',
            ])
            ->assertSessionHasErrors('review_outcome');

        $this->assertSame(MemberIdentityDecisionReviewStatus::PendingReview, $pendingDecision->fresh()->review_status);

        $this->actingAs($consolidationOperator)
            ->post('/staff/migration/reconciliation/identities/'.$candidate->id.'/decisions/'.$pendingDecision->id.'/review', [
                'review_outcome' => 'approve',
                'review_notes' => 'Independently verified archival evidence; approving separation and detaching prior mapping link.',
                'review_authority_reference' => 'SYN-M5-REVIEW-2026-02',
            ])
            ->assertRedirect('/staff/migration/reconciliation/identities/'.$candidate->id);

        $candidate->refresh();
        $pendingDecision->refresh();
        $firstDecision->refresh();

        $this->assertSame(MemberIdentityDecisionReviewStatus::Approved, $pendingDecision->review_status);
        $this->assertSame($consolidationOperator->id, $pendingDecision->reviewed_by_user_id);
        $this->assertSame('SYN-M5-REVIEW-2026-02', $pendingDecision->review_authority_reference);
        $this->assertSame($pendingDecision->id, $candidate->active_decision_id);
        $this->assertNull($candidate->pending_review_decision_id);
        $this->assertSame(MemberIdentityResolutionStatus::KeptSeparate, $candidate->resolution_status);
        $this->assertNull($candidate->resolved_member_id);
        $this->assertFalse($firstDecision->is_active_application);
        $this->assertSame(2, MemberIdentityDecision::query()->where('identity_candidate_id', $candidate->id)->count());
    }

    public function test_dual_role_fixture_is_distinguished_as_single_person_without_competing_identity_or_takeover(): void
    {
        $reconciler = User::factory()->create(['email' => 'reconciler.dual@synthetic.acms.test']);
        $reconciler->grantPermission(Permission::ViewMigrationReconciliation);
        $reconciler->grantPermission(Permission::RecordMigrationDispositions);

        $dualRoleMember = Member::factory()->create([
            'first_name' => 'Marco',
            'last_name' => 'Reyes',
            'pma_number' => 'SYN-PMA-DUAL-401',
            'prc_number' => 'SYN-PRC-DUAL-401',
        ]);
        $dualRoleUser = User::factory()->create([
            'email' => 'marco.dualrole@synthetic.acms.test',
            'member_id' => $dualRoleMember->id,
        ]);
        $dualRoleUser->grantPermission(Permission::BrowseRoster);

        $memberOnly = Member::factory()->create([
            'first_name' => 'Rosa',
            'last_name' => 'Bautista',
            'pma_number' => 'SYN-PMA-MEM-402',
            'prc_number' => 'SYN-PRC-MEM-402',
        ]);
        User::factory()->create([
            'email' => 'rosa.memberonly@synthetic.acms.test',
            'member_id' => $memberOnly->id,
        ]);

        $dualRoleCandidate = LegacyIdentityCandidate::factory()->create([
            'legacy_source_dataset' => 'synthetic-m5-dual',
            'legacy_source_collection' => 'users',
            'legacy_source_record_ref' => 'm5-dual-401',
            'first_name' => 'Marco',
            'last_name' => 'Reyes',
            'pma_number' => 'SYN-PMA-DUAL-401',
            'prc_number' => 'SYN-PRC-DUAL-401',
        ]);

        $this->actingAs($reconciler)
            ->get('/staff/migration/reconciliation/identities')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/migration/identities/index')
                ->has('dualRoleAccounts', 1)
                ->where('dualRoleAccounts.0.memberId', (string) $dualRoleMember->id)
                ->where('dualRoleAccounts.0.signInEmail', 'marco.dualrole@synthetic.acms.test')
                ->where('dualRoleAccounts.0.staffPermissions.0', Permission::BrowseRoster->value)
                ->where('candidates.0.assessment.suggestedClassification', MemberIdentityClassification::DualRole->value)
                ->where('candidates.0.assessment.hasDualRoleReference', true)
            );

        $this->actingAs($reconciler)
            ->post('/staff/migration/reconciliation/identities/'.$dualRoleCandidate->id.'/decisions', [
                'identity_classification' => MemberIdentityClassification::DualRole->value,
                'decision_outcome' => MemberIdentityDecisionOutcome::ConfirmDualRole->value,
                'target_member_id' => $memberOnly->id,
                'rationale' => 'Non-dual-role member must be rejected.',
                'evidence_reference' => 'SYN-M5-DUAL-BAD',
            ])
            ->assertSessionHasErrors('target_member_id');

        $this->actingAs($reconciler)
            ->post('/staff/migration/reconciliation/identities/'.$dualRoleCandidate->id.'/decisions', [
                'identity_classification' => MemberIdentityClassification::DualRole->value,
                'decision_outcome' => MemberIdentityDecisionOutcome::ConfirmDualRole->value,
                'target_member_id' => $dualRoleMember->id,
                'rationale' => 'Confirmed single person holding both Member record and BrowseRoster staff permission; not a competing identity.',
                'evidence_reference' => 'SYN-M5-DUAL-2026-01',
            ])
            ->assertRedirect('/staff/migration/reconciliation/identities/'.$dualRoleCandidate->id);

        $dualRoleCandidate->refresh();
        $dualRoleUser->refresh();
        $this->assertSame(MemberIdentityClassification::DualRole, $dualRoleCandidate->identity_classification);
        $this->assertSame(MemberIdentityResolutionStatus::ConfirmedDualRole, $dualRoleCandidate->resolution_status);
        $this->assertNull($dualRoleCandidate->resolved_member_id);
        $this->assertSame($dualRoleMember->id, $dualRoleUser->member_id);
        $this->assertTrue($dualRoleUser->hasPermission(Permission::BrowseRoster));
    }

    public function test_placeholder_identifier_is_distinguished_and_held_cleanly_without_false_collision_or_mapping(): void
    {
        $reconciler = User::factory()->create(['email' => 'reconciler.placeholder@synthetic.acms.test']);
        $reconciler->grantPermission(Permission::ViewMigrationReconciliation);
        $reconciler->grantPermission(Permission::RecordMigrationDispositions);

        $targetMember = Member::factory()->create([
            'pma_number' => 'SYN-PMA-REAL-501',
            'prc_number' => 'SYN-PRC-REAL-501',
        ]);

        $placeholderA = LegacyIdentityCandidate::factory()->create([
            'legacy_source_dataset' => 'synthetic-m5-placeholder',
            'legacy_source_collection' => 'users',
            'legacy_source_record_ref' => 'm5-ph-1',
            'first_name' => 'Sample',
            'last_name' => 'Placeholder',
            'pma_number' => '000000',
            'prc_number' => 'N/A',
        ]);

        LegacyIdentityCandidate::factory()->create([
            'legacy_source_dataset' => 'synthetic-m5-placeholder',
            'legacy_source_collection' => 'users',
            'legacy_source_record_ref' => 'm5-ph-2',
            'first_name' => 'Temp',
            'last_name' => 'Account',
            'pma_number' => '000000',
            'prc_number' => 'N/A',
        ]);

        $this->actingAs($reconciler)
            ->get('/staff/migration/reconciliation/identities/'.$placeholderA->id)
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('assessment.suggestedClassification', MemberIdentityClassification::Placeholder->value)
                ->where('assessment.isPlaceholder', true)
                ->has('assessment.collidingMembers', 0)
                ->has('assessment.collidingCandidates', 0)
            );

        $this->actingAs($reconciler)
            ->post('/staff/migration/reconciliation/identities/'.$placeholderA->id.'/decisions', [
                'identity_classification' => MemberIdentityClassification::CompetingIdentifier->value,
                'decision_outcome' => MemberIdentityDecisionOutcome::AuthorizeNonconflictingMapping->value,
                'target_member_id' => $targetMember->id,
                'corrected_pma_number' => 'N/A',
                'rationale' => 'Placeholder corrected identifier must be rejected.',
                'evidence_reference' => 'SYN-M5-PH-BAD',
            ])
            ->assertSessionHasErrors('corrected_pma_number');

        $this->actingAs($reconciler)
            ->post('/staff/migration/reconciliation/identities/'.$placeholderA->id.'/decisions', [
                'identity_classification' => MemberIdentityClassification::Placeholder->value,
                'decision_outcome' => MemberIdentityDecisionOutcome::ConfirmPlaceholder->value,
                'rationale' => 'Legacy sentinel 000000 / N/A placeholder row; held without mapping to any real Member.',
            ])
            ->assertRedirect('/staff/migration/reconciliation/identities/'.$placeholderA->id);

        $placeholderA->refresh();
        $this->assertSame(MemberIdentityClassification::Placeholder, $placeholderA->identity_classification);
        $this->assertSame(MemberIdentityResolutionStatus::ConfirmedPlaceholder, $placeholderA->resolution_status);
        $this->assertNull($placeholderA->resolved_member_id);
    }

    public function test_existing_account_merges_are_blocked_until_gate_05_and_unauthorized_actors_receive_403_with_zero_state_mutation(): void
    {
        $memberOne = Member::factory()->create([
            'pma_number' => 'SYN-PMA-MERGE-801',
            'prc_number' => 'SYN-PRC-MERGE-801',
        ]);
        $memberTwo = Member::factory()->create([
            'pma_number' => 'SYN-PMA-MERGE-801',
            'prc_number' => 'SYN-PRC-MERGE-802',
        ]);
        $memberOneUser = User::factory()->create(['member_id' => $memberOne->id]);
        $memberTwoUser = User::factory()->create(['member_id' => $memberTwo->id]);
        $outsider = User::factory()->create(['member_id' => null]);

        $rosterOnly = User::factory()->create();
        $rosterOnly->grantPermission(Permission::BrowseRoster);

        $membersOnly = User::factory()->create();
        $membersOnly->grantPermission(Permission::BrowseRoster);
        $membersOnly->grantPermission(Permission::ManageMembers);

        $viewerOnly = User::factory()->create();
        $viewerOnly->grantPermission(Permission::ViewMigrationReconciliation);

        $consolidator = User::factory()->create();
        $consolidator->grantPermission(Permission::ViewMigrationReconciliation);
        $consolidator->grantPermission(Permission::RecordMigrationDispositions);
        $consolidator->grantPermission(Permission::ManageMembers);

        $candidate = LegacyIdentityCandidate::factory()->create([
            'pma_number' => 'SYN-PMA-MERGE-801',
            'prc_number' => 'SYN-PRC-MERGE-801',
        ]);

        foreach ([$memberOneUser, $outsider, $rosterOnly, $membersOnly] as $unauthorizedUser) {
            $this->actingAs($unauthorizedUser)
                ->get('/staff/migration/reconciliation/identities')
                ->assertForbidden();

            $this->actingAs($unauthorizedUser)
                ->get('/staff/migration/reconciliation/identities/'.$candidate->id)
                ->assertForbidden();

            $this->actingAs($unauthorizedUser)
                ->post('/staff/migration/reconciliation/identities/'.$candidate->id.'/decisions', [
                    'identity_classification' => MemberIdentityClassification::Placeholder->value,
                    'decision_outcome' => MemberIdentityDecisionOutcome::ConfirmPlaceholder->value,
                    'rationale' => 'Unauthorized attempt.',
                ])
                ->assertForbidden();

            $this->actingAs($unauthorizedUser)
                ->post('/staff/migration/reconciliation/identities/merge-existing-accounts', [
                    'primary_member_id' => $memberOne->id,
                    'secondary_member_id' => $memberTwo->id,
                ])
                ->assertForbidden();
        }

        $this->actingAs($viewerOnly)
            ->get('/staff/migration/reconciliation/identities')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('canRecordDecisions', false)
                ->where('canApplyMappings', false)
                ->has('operationalCompetingIdentifiers', 1)
                ->where('operationalCompetingIdentifiers.0.identifierField', 'pma_number')
            );

        $this->actingAs($viewerOnly)
            ->post('/staff/migration/reconciliation/identities/'.$candidate->id.'/decisions', [
                'identity_classification' => MemberIdentityClassification::Placeholder->value,
                'decision_outcome' => MemberIdentityDecisionOutcome::ConfirmPlaceholder->value,
                'rationale' => 'Read-only viewer cannot write.',
            ])
            ->assertForbidden();

        $this->actingAs($consolidator)
            ->post('/staff/migration/reconciliation/identities/merge-existing-accounts', [
                'primary_member_id' => $memberOne->id,
                'secondary_member_id' => $memberTwo->id,
            ])
            ->assertSessionHasErrors('merge');

        $this->assertSame(2, Member::query()->count());
        $this->assertSame($memberOne->id, $memberOneUser->fresh()->member_id);
        $this->assertSame($memberTwo->id, $memberTwoUser->fresh()->member_id);
        $this->assertSame(0, MemberIdentityDecision::query()->count());

        $this->actingAs($consolidator)
            ->post('/staff/migration/reconciliation/identities/'.$candidate->id.'/decisions', [
                'identity_classification' => MemberIdentityClassification::CompetingIdentifier->value,
                'decision_outcome' => MemberIdentityDecisionOutcome::HoldExistingAccountMergeGate05->value,
                'rationale' => 'Two existing operational Members share this PMA identifier; holding merge pending GATE-05 authority.',
                'evidence_reference' => 'SYN-GATE05-HOLD-01',
            ])
            ->assertRedirect('/staff/migration/reconciliation/identities/'.$candidate->id);

        $candidate->refresh();
        $this->assertSame(MemberIdentityResolutionStatus::MergeHeldGate05, $candidate->resolution_status);
        $this->assertNull($candidate->resolved_member_id);

        $closedMember = Member::factory()->create([
            'standing' => MemberStanding::Deceased,
            'closed_at' => now(),
            'closed_by_user_id' => $consolidator->id,
            'closure_reason' => 'Documented synthetic closure.',
            'closure_approval_reference' => 'SYN-CLOSE-900',
            'pma_number' => 'SYN-PMA-CLOSED-900',
        ]);
        $closedCandidate = LegacyIdentityCandidate::factory()->create([
            'pma_number' => 'SYN-PMA-NEW-900',
        ]);

        $this->actingAs($consolidator)
            ->post('/staff/migration/reconciliation/identities/'.$closedCandidate->id.'/decisions', [
                'identity_classification' => MemberIdentityClassification::CompetingIdentifier->value,
                'decision_outcome' => MemberIdentityDecisionOutcome::AuthorizeNonconflictingMapping->value,
                'target_member_id' => $closedMember->id,
                'corrected_pma_number' => 'SYN-PMA-NEW-901',
                'rationale' => 'Should reject closed member target.',
                'evidence_reference' => 'SYN-M5-CLOSED-BAD',
            ])
            ->assertSessionHasErrors('target_member_id');
    }

    public function test_legacy_member_conversion_holds_candidates_in_pending_review_placeholder_and_gate_05_states(): void
    {
        $operator = User::factory()->create(['email' => 'operator.m5.h2@synthetic.acms.test']);
        $operator->grantPermission(Permission::ViewMigrationReconciliation);
        $operator->grantPermission(Permission::RecordMigrationDispositions);

        $this->artisan('acms:stage-legacy-dataset', ['--synthetic' => true])
            ->assertSuccessful();

        $batch = LegacyImportBatch::query()->sole();

        $candidate104 = LegacyIdentityCandidate::query()
            ->where('legacy_source_dataset', $batch->dataset_id)
            ->where('legacy_source_collection', LegacySourceCollection::Users->value)
            ->where('legacy_source_record_ref', '104')
            ->sole();

        $this->actingAs($operator)
            ->post('/staff/migration/reconciliation/identities/'.$candidate104->id.'/decisions', [
                'identity_classification' => MemberIdentityClassification::CompetingIdentifier->value,
                'decision_outcome' => MemberIdentityDecisionOutcome::HoldExistingAccountMergeGate05->value,
                'rationale' => 'Hold duplicate PMA record pending GATE-05.',
                'evidence_reference' => 'SYN-M5-H2-GATE05',
            ])
            ->assertRedirect();

        $exitCode = Artisan::call('acms:convert-legacy-members', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => $operator->email,
            '--authorization-ref' => 'SYN-M5-H2-AUTH-01',
            '--mapping-version' => 'members-v1',
            '--expected-sha256' => $batch->source_sha256,
        ]);

        $this->assertSame(0, $exitCode, Artisan::output());

        $run = LegacyConversionRun::query()->sole();
        $this->assertSame(3, $run->converted_units_count);
        $this->assertSame(6, $run->held_units_count);
        $this->assertSame(3, Member::query()->count());

        $staged104 = $batch->stagedRecords()
            ->where('legacy_source_collection', LegacySourceCollection::Users->value)
            ->where('legacy_source_record_ref', '104')
            ->sole();
        $this->assertSame(LegacyConversionState::BlockedByDiscrepancy, $staged104->conversion_state);
        $this->assertNull($staged104->converted_target_id);
    }
}
