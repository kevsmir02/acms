<?php

namespace Tests\Feature;

use App\Actions\Accounts\AuthorizeMemberAccountActivation;
use App\Enums\AccountContactChannelOwnership;
use App\Enums\AccountVerificationDecisionStatus;
use App\Enums\CogsEligibilityCheckCode;
use App\Enums\CogsEligibilityFindingState;
use App\Enums\CogsEligibilityOverallStatus;
use App\Enums\FeeScheduleComponentType;
use App\Enums\FeeScheduleKind;
use App\Enums\LegacyDiscrepancyCode;
use App\Enums\LegacyDiscrepancyDispositionStatus;
use App\Enums\MemberAdminEventType;
use App\Enums\MemberStanding;
use App\Enums\ObligationEventType;
use App\Enums\ObligationKind;
use App\Enums\ObligationStatus;
use App\Enums\Permission;
use App\Enums\PrcLicenceVerificationStatus;
use App\Models\AccountHandoffToken;
use App\Models\AccountVerificationDecision;
use App\Models\BalanceDefinition;
use App\Models\ConfirmedPayment;
use App\Models\FeeSchedule;
use App\Models\FeeScheduleComponent;
use App\Models\FiscalYear;
use App\Models\LegacyImportBatch;
use App\Models\LegacyReconciliationDiscrepancy;
use App\Models\LegacyStagedRecord;
use App\Models\Member;
use App\Models\MemberAdminEvent;
use App\Models\MembershipClassification;
use App\Models\Obligation;
use App\Models\ObligationEvent;
use App\Models\PaymentAllocation;
use App\Models\PaymentSubmission;
use App\Models\PrcLicenceVerification;
use App\Models\User;
use App\Queries\Certificates\EvaluateCogsEligibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProtectedMemberChangesAndClosureTest extends TestCase
{
    use RefreshDatabase;

    public function test_synthetic_approved_protected_correction_retains_actor_approval_prior_values_and_reason_and_flags_q17(): void
    {
        $regular = MembershipClassification::activeDefault();
        $lifeMember = MembershipClassification::factory()->create([
            'name' => 'Life Member',
            'is_active' => true,
            'is_default' => false,
        ]);

        $member = Member::factory()
            ->forClassification($regular)
            ->create([
                'first_name' => 'Elena',
                'middle_name' => 'Cruz',
                'last_name' => 'Santos',
                'pma_number' => 'PMA-M4-1001',
                'prc_number' => '0094101',
                'birth_date' => '1980-03-14',
                'contact_email' => 'elena.m4@synthetic.acms.test',
                'phone' => '+63 917 555 4101',
                'designations' => [],
                'standing' => MemberStanding::Active->value,
            ]);

        $unpaidDues = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'status' => ObligationStatus::Active,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'needs_review' => false,
        ]);

        $staff = User::factory()->create([
            'email' => 'membership.officer.m4@synthetic.acms.test',
            'member_id' => null,
        ]);
        $staff->grantPermission(Permission::ManageMembers);
        $staff->grantPermission(Permission::BrowseRoster);

        $loggedMessages = [];
        Event::listen(MessageLogged::class, static function (MessageLogged $event) use (&$loggedMessages): void {
            $loggedMessages[] = $event->message.' '.json_encode($event->context);
        });

        $this->actingAs($staff)
            ->patch("/staff/members/{$member->id}", [
                'first_name' => 'Elena Maria',
                'middle_name' => 'Cruz',
                'last_name' => 'Santos-Reyes',
                'pma_number' => 'PMA-M4-1099',
                'prc_number' => '0094199',
                'birth_date' => '1980-03-15',
                'contact_email' => 'elena.m4@synthetic.acms.test',
                'phone' => '+63 917 555 4101',
                'membership_classification_id' => $lifeMember->id,
                'designations' => ['Past President'],
                'standing' => MemberStanding::Active->value,
                'external_approval_reference' => 'SYN-GATE05-CORR-2026-01',
                'change_reason' => 'Approved synthetic civil registry and classification correction.',
            ])
            ->assertRedirect("/staff/members/{$member->id}")
            ->assertSessionHas('status', 'Member record has been updated.');

        $member->refresh();
        $this->assertSame('Elena Maria', $member->first_name);
        $this->assertSame('Santos-Reyes', $member->last_name);
        $this->assertSame('PMA-M4-1099', $member->pma_number);
        $this->assertSame('0094199', $member->prc_number);
        $this->assertSame('1980-03-15', $member->birth_date?->format('Y-m-d'));
        $this->assertSame($lifeMember->id, $member->membership_classification_id);
        $this->assertSame(['Past President'], $member->designations);

        $auditEvent = MemberAdminEvent::query()->where('member_id', $member->id)->sole();
        $this->assertSame($staff->id, $auditEvent->actor_user_id);
        $this->assertSame(MemberAdminEventType::Updated, $auditEvent->event_type);
        $this->assertTrue($auditEvent->is_protected_change);
        $this->assertSame('SYN-GATE05-CORR-2026-01', $auditEvent->external_approval_reference);
        $this->assertSame('Approved synthetic civil registry and classification correction.', $auditEvent->change_reason);
        $priorValues = $auditEvent->prior_values ?? [];
        ksort($priorValues);
        $this->assertSame([
            'birth_date' => '1980-03-14',
            'designations' => [],
            'first_name' => 'Elena',
            'last_name' => 'Santos',
            'membership_classification' => 'Regular Member',
            'membership_classification_id' => $regular->id,
            'pma_number' => 'PMA-M4-1001',
            'prc_number' => '0094101',
        ], $priorValues);

        $newValues = $auditEvent->new_values ?? [];
        ksort($newValues);
        $this->assertSame([
            'birth_date' => '1980-03-15',
            'designations' => ['Past President'],
            'first_name' => 'Elena Maria',
            'last_name' => 'Santos-Reyes',
            'membership_classification' => 'Life Member',
            'membership_classification_id' => $lifeMember->id,
            'pma_number' => 'PMA-M4-1099',
            'prc_number' => '0094199',
        ], $newValues);

        $serializedChangedFields = json_encode($auditEvent->changed_fields, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('Elena Maria', $serializedChangedFields);
        $this->assertStringNotContainsString('0094199', $serializedChangedFields);

        $combinedLogs = implode("\n", $loggedMessages);
        $this->assertStringNotContainsString('Elena Maria', $combinedLogs);
        $this->assertStringNotContainsString('0094199', $combinedLogs);

        $unpaidDues->refresh();
        $this->assertTrue($unpaidDues->needs_review);
        $this->assertSame('2900.00', $unpaidDues->amount_owed->toDecimalString());
        $this->assertDatabaseHas('obligation_events', [
            'obligation_id' => $unpaidDues->id,
            'event_type' => ObligationEventType::ReviewFlagged->value,
            'external_approval_reference' => 'SYN-GATE05-CORR-2026-01',
        ]);
    }

    public function test_missing_approval_reference_or_reason_rejects_protected_changes_with_zero_side_effects_while_routine_contact_edits_succeed(): void
    {
        $regular = MembershipClassification::activeDefault();
        $lifeMember = MembershipClassification::factory()->create([
            'name' => 'Life Member',
            'is_active' => true,
            'is_default' => false,
        ]);

        $member = Member::factory()
            ->forClassification($regular)
            ->create([
                'first_name' => 'Marco',
                'last_name' => 'Reyes',
                'pma_number' => 'PMA-M4-2001',
                'prc_number' => '0094201',
                'birth_date' => '1982-04-20',
                'contact_email' => 'marco.m4@synthetic.acms.test',
                'phone' => '+63 918 555 4201',
                'designations' => [],
                'standing' => MemberStanding::Active->value,
            ]);

        $unpaidDues = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'status' => ObligationStatus::Active,
            'needs_review' => false,
        ]);

        $staff = User::factory()->create(['member_id' => null]);
        $staff->grantPermission(Permission::ManageMembers);

        $this->actingAs($staff)
            ->from("/staff/members/{$member->id}/edit")
            ->patch("/staff/members/{$member->id}", [
                'first_name' => 'Marco',
                'last_name' => 'Reyes',
                'pma_number' => 'PMA-M4-2001',
                'prc_number' => '0094299',
                'birth_date' => '1982-04-20',
                'membership_classification_id' => $lifeMember->id,
                'designations' => ['Officer'],
                'standing' => MemberStanding::Active->value,
                'change_reason' => 'Missing approval ref attempt.',
            ])
            ->assertRedirect("/staff/members/{$member->id}/edit")
            ->assertSessionHasErrors('external_approval_reference');

        $this->actingAs($staff)
            ->from("/staff/members/{$member->id}/edit")
            ->patch("/staff/members/{$member->id}", [
                'first_name' => 'Marco',
                'last_name' => 'Reyes',
                'pma_number' => 'PMA-M4-2001',
                'prc_number' => '0094299',
                'birth_date' => '1982-04-20',
                'membership_classification_id' => $regular->id,
                'designations' => [],
                'standing' => MemberStanding::Active->value,
                'external_approval_reference' => 'SYN-GATE05-NO-REASON-01',
            ])
            ->assertRedirect("/staff/members/{$member->id}/edit")
            ->assertSessionHasErrors('change_reason');

        $member->refresh();
        $unpaidDues->refresh();
        $this->assertSame('0094201', $member->prc_number);
        $this->assertSame($regular->id, $member->membership_classification_id);
        $this->assertSame([], $member->designations);
        $this->assertFalse($unpaidDues->needs_review);
        $this->assertSame(0, MemberAdminEvent::query()->where('member_id', $member->id)->count());
        $this->assertSame(0, ObligationEvent::query()->where('obligation_id', $unpaidDues->id)->count());

        $this->actingAs($staff)
            ->patch("/staff/members/{$member->id}", [
                'first_name' => 'Marco',
                'last_name' => 'Reyes',
                'pma_number' => 'PMA-M4-2001',
                'prc_number' => '0094201',
                'birth_date' => '1982-04-20',
                'contact_email' => 'marco.m4.updated@synthetic.acms.test',
                'phone' => '+63 918 555 4299',
                'membership_classification_id' => $regular->id,
                'designations' => [],
                'standing' => MemberStanding::Active->value,
            ])
            ->assertRedirect("/staff/members/{$member->id}/edit")
            ->assertSessionHasNoErrors();

        $member->refresh();
        $this->assertSame('marco.m4.updated@synthetic.acms.test', $member->contact_email);
        $this->assertSame('+63 918 555 4299', $member->phone);

        $routineEvent = MemberAdminEvent::query()->where('member_id', $member->id)->sole();
        $this->assertFalse($routineEvent->is_protected_change);
        $this->assertNull($routineEvent->external_approval_reference);
        $routinePrior = $routineEvent->prior_values ?? [];
        ksort($routinePrior);
        $this->assertSame([
            'contact_email' => 'marco.m4@synthetic.acms.test',
            'phone' => '+63 918 555 4201',
        ], $routinePrior);

        $routineNew = $routineEvent->new_values ?? [];
        ksort($routineNew);
        $this->assertSame([
            'contact_email' => 'marco.m4.updated@synthetic.acms.test',
            'phone' => '+63 918 555 4299',
        ], $routineNew);
    }

    public function test_disputed_prc_and_conflicting_identifier_changes_remain_unresolved_with_zero_side_effects(): void
    {
        $regular = MembershipClassification::activeDefault();
        $lifeMember = MembershipClassification::factory()->create([
            'name' => 'Life Member',
            'is_active' => true,
            'is_default' => false,
        ]);

        $otherMember = Member::factory()
            ->forClassification($regular)
            ->create([
                'first_name' => 'Clara',
                'last_name' => 'Bautista',
                'pma_number' => 'PMA-M4-EXIST-1',
                'prc_number' => '0098888',
            ]);

        $targetMember = Member::factory()
            ->forClassification($regular)
            ->create([
                'first_name' => 'Tomas',
                'last_name' => 'Aquino',
                'pma_number' => 'PMA-M4-TARGET-1',
                'prc_number' => '0098111',
                'phone' => '+63 917 555 8111',
            ]);

        $unpaidDues = Obligation::factory()->create([
            'member_id' => $targetMember->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'status' => ObligationStatus::Active,
            'needs_review' => false,
        ]);

        $staff = User::factory()->create(['member_id' => null]);
        $staff->grantPermission(Permission::ManageMembers);

        $this->actingAs($staff)
            ->from("/staff/members/{$targetMember->id}/edit")
            ->patch("/staff/members/{$targetMember->id}", [
                'first_name' => 'Tomas',
                'last_name' => 'Aquino',
                'pma_number' => 'PMA-M4-TARGET-1',
                'prc_number' => $otherMember->prc_number,
                'phone' => '+63 917 555 9999',
                'membership_classification_id' => $lifeMember->id,
                'designations' => ['Officer'],
                'standing' => MemberStanding::Active->value,
                'external_approval_reference' => 'SYN-DISPUTE-PRC-01',
                'change_reason' => 'Attempted PRC update matching another member.',
            ])
            ->assertRedirect("/staff/members/{$targetMember->id}/edit")
            ->assertSessionHasErrors('prc_number');

        $this->actingAs($staff)
            ->from("/staff/members/{$targetMember->id}/edit")
            ->patch("/staff/members/{$targetMember->id}", [
                'first_name' => 'Tomas',
                'last_name' => 'Aquino',
                'pma_number' => strtolower((string) $otherMember->pma_number),
                'prc_number' => '0098111',
                'membership_classification_id' => $regular->id,
                'designations' => [],
                'standing' => MemberStanding::Active->value,
                'external_approval_reference' => 'SYN-DISPUTE-PMA-01',
                'change_reason' => 'Attempted PMA update matching another member.',
            ])
            ->assertRedirect("/staff/members/{$targetMember->id}/edit")
            ->assertSessionHasErrors('pma_number');

        $this->actingAs($staff)
            ->from("/staff/members/{$targetMember->id}/edit")
            ->patch("/staff/members/{$targetMember->id}", [
                'first_name' => 'Tomas',
                'last_name' => 'Aquino',
                'pma_number' => 'PMA-M4-TARGET-1',
                'prc_number' => '0098999',
                'membership_classification_id' => $regular->id,
                'designations' => [],
                'standing' => MemberStanding::Active->value,
                'external_approval_reference' => 'SYN-DISPUTE-FLAG-01',
                'change_reason' => 'Held as explicitly disputed.',
                'is_disputed' => true,
            ])
            ->assertRedirect("/staff/members/{$targetMember->id}/edit")
            ->assertSessionHasErrors('member');

        PrcLicenceVerification::factory()->create([
            'member_id' => $targetMember->id,
            'verification_status' => PrcLicenceVerificationStatus::RequiresReview,
            'verified_prc_number' => '0098111',
            'verified_by_user_id' => $staff->id,
        ]);

        $this->actingAs($staff)
            ->from("/staff/members/{$targetMember->id}/edit")
            ->patch("/staff/members/{$targetMember->id}", [
                'first_name' => 'Tomas',
                'last_name' => 'Aquino',
                'pma_number' => 'PMA-M4-TARGET-1',
                'prc_number' => '0098777',
                'membership_classification_id' => $regular->id,
                'designations' => [],
                'standing' => MemberStanding::Active->value,
                'external_approval_reference' => 'SYN-DISPUTE-VERIF-01',
                'change_reason' => 'Attempted PRC overwrite while PRC verification requires review.',
            ])
            ->assertRedirect("/staff/members/{$targetMember->id}/edit")
            ->assertSessionHasErrors('prc_number');

        $legacyMember = Member::factory()
            ->forClassification($regular)
            ->withHistoricalProvenance(
                'synthetic-legacy-m4',
                'users',
                'syn-m4-dup-01',
                'Regular Member',
            )
            ->create([
                'pma_number' => 'PMA-M4-LEG-01',
                'prc_number' => '0098222',
            ]);

        $batch = LegacyImportBatch::factory()->create([
            'dataset_id' => 'synthetic-legacy-m4',
            'initiated_by_user_id' => $staff->id,
        ]);

        $staged = LegacyStagedRecord::factory()->create([
            'batch_id' => $batch->id,
            'legacy_source_dataset' => 'synthetic-legacy-m4',
            'legacy_source_collection' => 'users',
            'legacy_source_record_ref' => 'syn-m4-dup-01',
        ]);

        LegacyReconciliationDiscrepancy::factory()->create([
            'batch_id' => $batch->id,
            'staged_record_id' => $staged->id,
            'legacy_source_collection' => 'users',
            'legacy_source_record_ref' => 'syn-m4-dup-01',
            'discrepancy_code' => LegacyDiscrepancyCode::DuplicatePmaNumber,
            'disposition_status' => LegacyDiscrepancyDispositionStatus::Open,
        ]);

        $this->actingAs($staff)
            ->from("/staff/members/{$legacyMember->id}/edit")
            ->patch("/staff/members/{$legacyMember->id}", [
                'first_name' => $legacyMember->first_name,
                'last_name' => $legacyMember->last_name,
                'pma_number' => 'PMA-M4-LEG-99',
                'prc_number' => '0098222',
                'membership_classification_id' => $regular->id,
                'designations' => [],
                'standing' => MemberStanding::Active->value,
                'external_approval_reference' => 'SYN-DISPUTE-LEG-01',
                'change_reason' => 'Attempted PMA overwrite with open legacy discrepancy.',
            ])
            ->assertRedirect("/staff/members/{$legacyMember->id}/edit")
            ->assertSessionHasErrors('pma_number');

        $targetMember->refresh();
        $unpaidDues->refresh();
        $legacyMember->refresh();

        $this->assertSame('0098111', $targetMember->prc_number);
        $this->assertSame('PMA-M4-TARGET-1', $targetMember->pma_number);
        $this->assertSame('+63 917 555 8111', $targetMember->phone);
        $this->assertSame($regular->id, $targetMember->membership_classification_id);
        $this->assertSame([], $targetMember->designations);
        $this->assertFalse($unpaidDues->needs_review);
        $this->assertSame('PMA-M4-LEG-01', $legacyMember->pma_number);
        $this->assertSame(0, MemberAdminEvent::query()->whereIn('member_id', [$targetMember->id, $legacyMember->id])->count());
        $this->assertSame(0, ObligationEvent::query()->where('obligation_id', $unpaidDues->id)->count());
    }

    public function test_documented_deceased_closure_suspends_signin_revokes_activation_tokens_flags_unsettled_obligations_and_retains_finance_history(): void
    {
        $regular = MembershipClassification::activeDefault();

        $member = Member::factory()
            ->forClassification($regular)
            ->create([
                'first_name' => 'Ricardo',
                'last_name' => 'Mendoza',
                'pma_number' => 'PMA-M4-CLOSE-01',
                'prc_number' => '0095001',
                'standing' => MemberStanding::Active->value,
            ]);

        $linkedAccount = User::factory()->forMember($member)->create([
            'email' => 'ricardo.m4.closed@synthetic.acms.test',
            'password' => 'AcmsSynthetic!2026',
            'remember_token' => 'initial-remember-token-before-closure',
        ]);

        $unpaidDues = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'status' => ObligationStatus::Active,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'needs_review' => false,
        ]);

        $balanceDef = BalanceDefinition::factory()->create(['is_active' => true]);
        $unsettledHistorical = Obligation::factory()->historicalBalance($balanceDef)->create([
            'member_id' => $member->id,
            'original_amount_owed' => '1500.00',
            'amount_owed' => '1500.00',
            'needs_review' => false,
        ]);

        $settledObligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'status' => ObligationStatus::Active,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'needs_review' => false,
        ]);

        $staff = User::factory()->create([
            'email' => 'officer.closure@synthetic.acms.test',
            'member_id' => null,
        ]);
        $staff->grantPermission(Permission::ManageMembers);
        $staff->grantPermission(Permission::BrowseRoster);
        $staff->grantPermission(Permission::ProvisionAccounts);

        $submission = PaymentSubmission::factory()->confirmed()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $linkedAccount->id,
            'submitted_amount' => '2900.00',
        ]);
        $confirmedPayment = ConfirmedPayment::factory()->create([
            'payment_submission_id' => $submission->id,
            'member_id' => $member->id,
            'confirmed_amount' => '2900.00',
            'approved_by_user_id' => $staff->id,
        ]);
        $allocation = PaymentAllocation::factory()->create([
            'confirmed_payment_id' => $confirmedPayment->id,
            'obligation_id' => $settledObligation->id,
            'allocated_amount' => '2900.00',
        ]);

        $unlinkedMember = Member::factory()->forClassification($regular)->create([
            'first_name' => 'Lourdes',
            'last_name' => 'Castillo',
            'pma_number' => 'PMA-M4-CLOSE-02',
            'prc_number' => '0095002',
            'standing' => MemberStanding::Active->value,
        ]);

        $authAction = app(AuthorizeMemberAccountActivation::class);
        $handoff = $authAction->execute(
            actor: $staff,
            member: $unlinkedMember,
            targetEmail: 'lourdes.m4.closed@synthetic.acms.test',
            channelOwnership: AccountContactChannelOwnership::VerifiedMemberOwned,
            evidenceReference: 'SYN-ACT-BEFORE-CLOSURE',
        );

        $this->actingAs($staff)
            ->patch("/staff/members/{$member->id}", [
                'first_name' => $member->first_name,
                'last_name' => $member->last_name,
                'pma_number' => $member->pma_number,
                'prc_number' => $member->prc_number,
                'membership_classification_id' => $regular->id,
                'designations' => [],
                'standing' => MemberStanding::Deceased->value,
                'external_approval_reference' => 'SYN-CERT-DEATH-2026-01',
                'change_reason' => 'Documented deceased closure verified under synthetic GATE-05 notice.',
            ])
            ->assertRedirect("/staff/members/{$member->id}")
            ->assertSessionHas('status', 'Member record has been closed (deceased).');

        $member->refresh();
        $linkedAccount->refresh();

        $this->assertSame(MemberStanding::Deceased, $member->standing);
        $this->assertNotNull($member->closed_at);
        $this->assertSame($staff->id, $member->closed_by_user_id);
        $this->assertSame('SYN-CERT-DEATH-2026-01', $member->closure_approval_reference);
        $this->assertSame('Documented deceased closure verified under synthetic GATE-05 notice.', $member->closure_reason);

        $closureEvent = MemberAdminEvent::query()
            ->where('member_id', $member->id)
            ->where('event_type', MemberAdminEventType::MembershipClosed->value)
            ->sole();
        $this->assertSame($staff->id, $closureEvent->actor_user_id);
        $this->assertTrue($closureEvent->is_protected_change);
        $this->assertSame('SYN-CERT-DEATH-2026-01', $closureEvent->external_approval_reference);
        $this->assertSame('Documented deceased closure verified under synthetic GATE-05 notice.', $closureEvent->change_reason);
        $this->assertSame(['standing' => 'active'], $closureEvent->prior_values);
        $this->assertSame(['standing' => 'deceased'], $closureEvent->new_values);

        $this->assertSame($member->id, $linkedAccount->member_id);
        $this->assertNotSame('initial-remember-token-before-closure', $linkedAccount->remember_token);

        $unpaidDues->refresh();
        $unsettledHistorical->refresh();
        $settledObligation->refresh();

        $this->assertTrue($unpaidDues->needs_review);
        $this->assertSame(ObligationStatus::Active, $unpaidDues->status);
        $this->assertSame('2900.00', $unpaidDues->amount_owed->toDecimalString());
        $this->assertTrue($unsettledHistorical->needs_review);
        $this->assertSame(ObligationStatus::Active, $unsettledHistorical->status);
        $this->assertSame('1500.00', $unsettledHistorical->amount_owed->toDecimalString());
        $this->assertFalse($settledObligation->needs_review);

        $this->assertDatabaseHas('obligation_events', [
            'obligation_id' => $unpaidDues->id,
            'event_type' => ObligationEventType::ReviewFlagged->value,
            'external_approval_reference' => 'SYN-CERT-DEATH-2026-01',
        ]);
        $this->assertDatabaseHas('obligation_events', [
            'obligation_id' => $unsettledHistorical->id,
            'event_type' => ObligationEventType::ReviewFlagged->value,
            'external_approval_reference' => 'SYN-CERT-DEATH-2026-01',
        ]);
        $this->assertDatabaseHas('confirmed_payments', ['id' => $confirmedPayment->id, 'confirmed_amount' => '2900.00']);
        $this->assertDatabaseHas('payment_allocations', ['id' => $allocation->id, 'allocated_amount' => '2900.00']);

        $this->actingAs($staff)
            ->patch("/staff/members/{$unlinkedMember->id}", [
                'first_name' => $unlinkedMember->first_name,
                'last_name' => $unlinkedMember->last_name,
                'pma_number' => $unlinkedMember->pma_number,
                'prc_number' => $unlinkedMember->prc_number,
                'membership_classification_id' => $regular->id,
                'designations' => [],
                'standing' => MemberStanding::Deceased->value,
                'external_approval_reference' => 'SYN-CERT-DEATH-2026-02',
                'change_reason' => 'Documented closure revoking pending activation handoff.',
            ])
            ->assertRedirect("/staff/members/{$unlinkedMember->id}");

        $decision = AccountVerificationDecision::query()->findOrFail($handoff->decision->id);
        $token = AccountHandoffToken::query()->findOrFail($handoff->handoffToken->id);
        $this->assertSame(AccountVerificationDecisionStatus::Revoked, $decision->status);
        $this->assertNotNull($decision->revoked_at);
        $this->assertNotNull($token->revoked_at);

        $this->actingAs($staff)
            ->post("/staff/members/{$unlinkedMember->id}/account-activation", [
                'target_email' => 'lourdes.m4.retry@synthetic.acms.test',
                'channel_ownership' => AccountContactChannelOwnership::VerifiedMemberOwned->value,
                'evidence_reference' => 'SYN-RETRY-CLOSED',
            ])
            ->assertSessionHasErrors('activation');

        $this->actingAs($staff)
            ->post("/staff/members/{$unlinkedMember->id}/sign-in-account", [
                'email' => 'lourdes.m4.synth@synthetic.acms.test',
                'password' => 'ClosedMemberPass!2026',
                'password_confirmation' => 'ClosedMemberPass!2026',
            ])
            ->assertSessionHasErrors('sign_in_account');

        $this->post('/logout');

        $this->post('/login', [
            'email' => 'ricardo.m4.closed@synthetic.acms.test',
            'password' => 'AcmsSynthetic!2026',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->actingAs($linkedAccount)
            ->get('/profile')
            ->assertRedirect('/login');
        $this->assertGuest();

        $this->post('/activate-account', [
            'token' => $handoff->rawToken,
            'password' => 'FreshClosedMemberPass!2026',
            'password_confirmation' => 'FreshClosedMemberPass!2026',
        ])->assertSessionHasErrors('token');
    }

    public function test_inactive_and_resigned_remain_distinct_from_deceased_closure_and_retain_signin_access(): void
    {
        $regular = MembershipClassification::activeDefault();
        $member = Member::factory()
            ->forClassification($regular)
            ->create([
                'first_name' => 'Teresa',
                'last_name' => 'Villanueva',
                'standing' => MemberStanding::Active->value,
            ]);

        $account = User::factory()->forMember($member)->create([
            'email' => 'teresa.m4.nondeceased@synthetic.acms.test',
            'password' => 'AcmsSynthetic!2026',
        ]);

        $unpaidDues = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'status' => ObligationStatus::Active,
            'needs_review' => false,
        ]);

        $staff = User::factory()->create(['member_id' => null]);
        $staff->grantPermission(Permission::ManageMembers);

        foreach ([MemberStanding::Inactive, MemberStanding::Resigned] as $standing) {
            $this->actingAs($staff)
                ->patch("/staff/members/{$member->id}", [
                    'first_name' => $member->first_name,
                    'last_name' => $member->last_name,
                    'membership_classification_id' => $regular->id,
                    'designations' => [],
                    'standing' => $standing->value,
                    'external_approval_reference' => 'SYN-STAND-'.strtoupper($standing->value),
                    'change_reason' => 'Approved standing transition to '.$standing->label().'.',
                ])
                ->assertRedirect("/staff/members/{$member->id}/edit");

            $member->refresh();
            $this->assertSame($standing, $member->standing);
            $this->assertNull($member->closed_at);
            $this->assertNull($member->closed_by_user_id);
            $this->assertNull($member->closure_reason);
            $this->assertNull($member->closure_approval_reference);
            $this->assertFalse($unpaidDues->fresh()?->needs_review);

            $this->post('/logout');

            $this->post('/login', [
                'email' => 'teresa.m4.nondeceased@synthetic.acms.test',
                'password' => 'AcmsSynthetic!2026',
            ])->assertRedirect('/profile');

            $this->actingAs($account)->get('/profile')->assertOk();
            $this->post('/logout');
        }

        $this->assertSame(
            0,
            MemberAdminEvent::query()
                ->where('member_id', $member->id)
                ->where('event_type', MemberAdminEventType::MembershipClosed->value)
                ->count(),
        );
    }

    public function test_attempted_reentry_via_standing_reversal_or_reenrollment_is_denied_fail_closed_with_zero_side_effects(): void
    {
        $regular = MembershipClassification::activeDefault();
        $closedMember = Member::factory()
            ->forClassification($regular)
            ->deceased(
                reason: 'Verified synthetic closure notice.',
                approvalReference: 'SYN-CLOSE-REENTRY-01',
            )
            ->create([
                'first_name' => 'Arturo',
                'last_name' => 'Soriano',
                'pma_number' => 'PMA-M4-DEAD-01',
                'prc_number' => '0096101',
            ]);

        $staff = User::factory()->create(['member_id' => null]);
        $staff->grantPermission(Permission::ManageMembers);

        foreach ([MemberStanding::Active, MemberStanding::Inactive, MemberStanding::Resigned] as $attemptedStanding) {
            $this->actingAs($staff)
                ->from("/staff/members/{$closedMember->id}/edit")
                ->patch("/staff/members/{$closedMember->id}", [
                    'first_name' => $closedMember->first_name,
                    'last_name' => $closedMember->last_name,
                    'pma_number' => $closedMember->pma_number,
                    'prc_number' => $closedMember->prc_number,
                    'membership_classification_id' => $regular->id,
                    'designations' => [],
                    'standing' => $attemptedStanding->value,
                    'external_approval_reference' => 'SYN-REENTRY-ATTEMPT-01',
                    'change_reason' => 'Attempted unauthorized re-entry.',
                ])
                ->assertRedirect("/staff/members/{$closedMember->id}/edit")
                ->assertSessionHasErrors('standing');
        }

        $closedMember->refresh();
        $this->assertSame(MemberStanding::Deceased, $closedMember->standing);
        $this->assertSame('SYN-CLOSE-REENTRY-01', $closedMember->closure_approval_reference);
        $this->assertSame(0, MemberAdminEvent::query()->where('member_id', $closedMember->id)->count());

        $this->actingAs($staff)
            ->from('/staff/members/create')
            ->post('/staff/members', [
                'first_name' => 'Arturo',
                'last_name' => 'Soriano',
                'pma_number' => 'pma-m4-dead-01',
                'prc_number' => '0096999',
                'membership_classification_id' => $regular->id,
            ])
            ->assertRedirect('/staff/members/create')
            ->assertSessionHasErrors('pma_number');

        $this->actingAs($staff)
            ->from('/staff/members/create')
            ->post('/staff/members', [
                'first_name' => 'Arturo',
                'last_name' => 'Soriano',
                'pma_number' => 'PMA-M4-FRESH-01',
                'prc_number' => '0096101',
                'membership_classification_id' => $regular->id,
            ])
            ->assertRedirect('/staff/members/create')
            ->assertSessionHasErrors('prc_number');

        $this->assertSame(1, Member::query()->count());
        $this->assertSame(0, MemberAdminEvent::query()->count());
    }

    public function test_deceased_members_are_excluded_from_cohort_batch_and_individual_assessments_and_blocked_from_cogs_clearance(): void
    {
        $regular = MembershipClassification::activeDefault();
        $fy2026 = FiscalYear::factory()->forStartYear(2026)->create(['label' => 'FY 2026-2027']);

        $schedule = FeeSchedule::factory()->create([
            'name' => 'Regular Annual Dues FY 2026-2027',
            'kind' => FeeScheduleKind::AnnualDues,
            'fiscal_year_id' => $fy2026->id,
            'membership_classification_id' => $regular->id,
            'nominal_total' => '2900.00',
            'is_active' => true,
            'deactivated_at' => null,
        ]);

        FeeScheduleComponent::factory()->create([
            'fee_schedule_id' => $schedule->id,
            'component_type' => FeeScheduleComponentType::PmaDues,
            'label' => 'PMA Dues',
            'amount' => '1500.00',
            'is_exempt' => false,
            'sort_order' => 0,
        ]);
        FeeScheduleComponent::factory()->create([
            'fee_schedule_id' => $schedule->id,
            'component_type' => FeeScheduleComponentType::AcmsDues,
            'label' => 'ACMS Dues',
            'amount' => '1400.00',
            'is_exempt' => false,
            'sort_order' => 1,
        ]);

        $activeMember = Member::factory()->forClassification($regular)->create([
            'first_name' => 'Active',
            'last_name' => 'Physician',
            'standing' => MemberStanding::Active,
        ]);
        $inactiveMember = Member::factory()->forClassification($regular)->create([
            'first_name' => 'Inactive',
            'last_name' => 'Physician',
            'standing' => MemberStanding::Inactive,
        ]);
        $deceasedMember = Member::factory()->forClassification($regular)->deceased()->create([
            'first_name' => 'Closed',
            'last_name' => 'Physician',
        ]);

        $financeStaff = User::factory()->create(['member_id' => null]);
        $financeStaff->grantPermission(Permission::ManageFinanceAssessments);

        $cohortPreview = $this->actingAs($financeStaff)
            ->postJson('/staff/finance/assessments/preview', [
                'fee_schedule_id' => (string) $schedule->id,
                'target_mode' => 'cohort',
                'membership_classification_id' => (string) $regular->id,
            ])
            ->assertOk()
            ->assertJsonPath('matchingMemberCount', 3)
            ->assertJsonPath('activeMemberCount', 1)
            ->assertJsonPath('excludedByStandingCount', 2)
            ->assertJsonPath('eligibleMemberCount', 1)
            ->assertJsonPath('eligibleMemberIds', [(string) $activeMember->id])
            ->assertJsonPath('canExecute', true);

        $this->actingAs($financeStaff)
            ->post('/staff/finance/assessments', [
                'fee_schedule_id' => (string) $schedule->id,
                'target_mode' => 'cohort',
                'membership_classification_id' => (string) $regular->id,
                'preview_fingerprint' => (string) $cohortPreview->json('previewFingerprint'),
                'confirmed_preview' => true,
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(1, Obligation::query()->where('member_id', $activeMember->id)->count());
        $this->assertSame(0, Obligation::query()->where('member_id', $deceasedMember->id)->count());

        $batchPreview = $this->actingAs($financeStaff)
            ->postJson('/staff/finance/assessments/preview', [
                'fee_schedule_id' => (string) $schedule->id,
                'target_mode' => 'batch',
                'member_ids' => [(string) $inactiveMember->id, (string) $deceasedMember->id],
            ])
            ->assertOk()
            ->assertJsonPath('excludedByStandingCount', 1)
            ->assertJsonPath('canExecute', false);

        $this->actingAs($financeStaff)
            ->post('/staff/finance/assessments', [
                'fee_schedule_id' => (string) $schedule->id,
                'target_mode' => 'batch',
                'member_ids' => [(string) $inactiveMember->id, (string) $deceasedMember->id],
                'preview_fingerprint' => (string) $batchPreview->json('previewFingerprint'),
                'confirmed_preview' => true,
            ])
            ->assertSessionHasErrors('assessment');

        $this->assertSame(0, Obligation::query()->where('member_id', $deceasedMember->id)->count());
        $this->assertSame(0, Obligation::query()->where('member_id', $inactiveMember->id)->count());

        $this->actingAs($financeStaff)
            ->post('/staff/finance/assessments', [
                'fee_schedule_id' => (string) $schedule->id,
                'target_mode' => 'individual',
                'member_id' => (string) $deceasedMember->id,
            ])
            ->assertSessionHasErrors('assessment');

        $this->assertSame(0, Obligation::query()->where('member_id', $deceasedMember->id)->count());

        $this->actingAs($financeStaff)
            ->post('/staff/finance/assessments', [
                'fee_schedule_id' => (string) $schedule->id,
                'target_mode' => 'individual',
                'member_id' => (string) $inactiveMember->id,
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(1, Obligation::query()->where('member_id', $inactiveMember->id)->count());

        $cogsEvaluator = app(EvaluateCogsEligibility::class);
        $evaluation = $cogsEvaluator->evaluate($deceasedMember, $fy2026);
        $this->assertSame(CogsEligibilityOverallStatus::NotEligible, $evaluation->overallStatus);
        $standingFinding = $evaluation->findingsByCode[CogsEligibilityCheckCode::MemberStanding->value];
        $this->assertSame(CogsEligibilityFindingState::Unsatisfied, $standingFinding->state);
        $this->assertSame('closed_deceased_standing', $standingFinding->reasonCode);
    }

    public function test_roster_standing_filter_and_member_detail_surface_closure_metadata_and_attributable_audit_history(): void
    {
        $regular = MembershipClassification::activeDefault();

        $activeMember = Member::factory()->forClassification($regular)->create([
            'first_name' => 'Alpha',
            'last_name' => 'ActiveDoc',
            'standing' => MemberStanding::Active,
        ]);
        $inactiveMember = Member::factory()->forClassification($regular)->create([
            'first_name' => 'Beta',
            'last_name' => 'InactiveDoc',
            'standing' => MemberStanding::Inactive,
        ]);
        $resignedMember = Member::factory()->forClassification($regular)->create([
            'first_name' => 'Gamma',
            'last_name' => 'ResignedDoc',
            'standing' => MemberStanding::Resigned,
        ]);
        $memberToClose = Member::factory()->forClassification($regular)->create([
            'first_name' => 'Delta',
            'last_name' => 'ClosedDoc',
            'standing' => MemberStanding::Active,
        ]);

        $staff = User::factory()->create([
            'email' => 'roster.closure.officer@synthetic.acms.test',
            'member_id' => null,
        ]);
        $staff->grantPermission(Permission::BrowseRoster);
        $staff->grantPermission(Permission::ManageMembers);
        $staff->grantPermission(Permission::ProvisionAccounts);

        $this->actingAs($staff)
            ->patch("/staff/members/{$memberToClose->id}", [
                'first_name' => $memberToClose->first_name,
                'last_name' => $memberToClose->last_name,
                'membership_classification_id' => $regular->id,
                'designations' => [],
                'standing' => MemberStanding::Deceased->value,
                'external_approval_reference' => 'SYN-CLOSURE-DETAIL-01',
                'change_reason' => 'Verified synthetic closure for roster listing test.',
            ])
            ->assertRedirect("/staff/members/{$memberToClose->id}");

        $this->actingAs($staff)
            ->get('/staff/members?standing=deceased')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/members/index')
                ->where('filters.standing', 'deceased')
                ->has('filterOptions.standings', 4)
                ->has('members', 1)
                ->where('members.0.id', (string) $memberToClose->id)
                ->where('members.0.standing', 'deceased')
            );

        $this->actingAs($staff)
            ->get('/staff/members?standing=inactive')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('filters.standing', 'inactive')
                ->has('members', 1)
                ->where('members.0.id', (string) $inactiveMember->id)
            );

        $this->actingAs($staff)
            ->get('/staff/members?standing=resigned')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('filters.standing', 'resigned')
                ->has('members', 1)
                ->where('members.0.id', (string) $resignedMember->id)
            );

        $this->actingAs($staff)
            ->get("/staff/members/{$memberToClose->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/members/show')
                ->where('member.standing', 'deceased')
                ->where('member.isClosed', true)
                ->where('member.closedByEmail', 'roster.closure.officer@synthetic.acms.test')
                ->where('member.closureApprovalReference', 'SYN-CLOSURE-DETAIL-01')
                ->where('member.closureReason', 'Verified synthetic closure for roster listing test.')
                ->where('accountActivation.isMemberClosed', true)
                ->where('accountActivation.canIssue', false)
                ->where('accountProvisioning.enabled', false)
                ->has('adminEvents', 1)
                ->where('adminEvents.0.eventType', 'membership_closed')
                ->where('adminEvents.0.isProtectedChange', true)
                ->where('adminEvents.0.actorEmail', 'roster.closure.officer@synthetic.acms.test')
                ->where('adminEvents.0.externalApprovalReference', 'SYN-CLOSURE-DETAIL-01')
                ->where('adminEvents.0.changeReason', 'Verified synthetic closure for roster listing test.')
                ->where('adminEvents.0.priorValues.standing', 'active')
                ->where('adminEvents.0.newValues.standing', 'deceased')
            );

        $this->assertNotNull($activeMember->id);
    }
}
