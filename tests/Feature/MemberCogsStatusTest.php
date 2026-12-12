<?php

namespace Tests\Feature;

use App\Actions\Certificates\RecordPrcLicenceVerification;
use App\Enums\MemberStanding;
use App\Enums\ObligationKind;
use App\Enums\ObligationProvenanceSource;
use App\Enums\ObligationStatus;
use App\Enums\PaymentSubmissionStatus;
use App\Enums\Permission;
use App\Enums\PrcLicenceVerificationStatus;
use App\Models\BalanceDefinition;
use App\Models\ConfirmedPayment;
use App\Models\FeeSchedule;
use App\Models\FiscalYear;
use App\Models\Member;
use App\Models\Obligation;
use App\Models\PaymentAllocation;
use App\Models\PaymentReviewAttempt;
use App\Models\PaymentSubmission;
use App\Models\PaymentSubmissionObligation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MemberCogsStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_sees_only_safe_own_cogs_status_without_leaking_staff_notes_or_other_members(): void
    {
        $staff = User::factory()->create(['email' => 'secret.verifier.staff@synthetic.acms.test']);
        $fiscalYear = FiscalYear::factory()->create([
            'label' => 'FY 2025-2026',
            'starts_on' => '2025-06-01',
            'ends_on' => '2026-05-31',
        ]);

        $member = Member::factory()->create([
            'first_name' => 'Elena',
            'last_name' => 'Santos',
            'standing' => MemberStanding::Active,
            'prc_number' => '0095101',
            'licence_expiry_date' => '2028-04-12',
        ]);
        $memberUser = User::factory()->forMember($member)->create();

        $otherMember = Member::factory()->create([
            'first_name' => 'PeerOnly',
            'last_name' => 'ConfidentialMember',
            'prc_number' => '0095999',
        ]);

        $this->createPaidAnnualDues($member, $fiscalYear, $staff, '2900.00');

        $arrearsDefinition = BalanceDefinition::factory()->create([
            'title' => 'Synthetic Historical Dues Arrears',
        ]);
        Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::HistoricalBalance,
            'fiscal_year_id' => null,
            'fee_schedule_id' => null,
            'balance_definition_id' => $arrearsDefinition->id,
            'assigned_by_user_id' => $staff->id,
            'original_amount_owed' => '1500.00',
            'amount_owed' => '1500.00',
            'status' => ObligationStatus::Active,
            'needs_review' => true,
            'review_flagged_at' => CarbonImmutable::now('UTC'),
            'review_flag_reason' => 'CONFIDENTIAL-STAFF-REVIEW-REASON-7741',
            'covered_period_label' => 'FY 2023-2024',
            'provenance_source' => ObligationProvenanceSource::LegacyArchive,
            'provenance_notes' => 'CONFIDENTIAL-PROVENANCE-NOTE-8852',
        ]);

        app(RecordPrcLicenceVerification::class)->execute(
            actor: $staff,
            member: $member,
            status: PrcLicenceVerificationStatus::Verified,
            verifiedExpiryDate: '2029-05-31',
            verifiedPrcNumber: '0095101',
            evidenceSource: 'CONFIDENTIAL-PRC-SOURCE-9963',
            externalEvidenceReference: 'CONFIDENTIAL-PRC-REF-1122',
            verificationNotes: 'CONFIDENTIAL-VERIFICATION-NOTE-3344',
        );

        $response = $this->actingAs($memberUser)
            ->get(route('member.cogs-status.show', ['fiscal_year' => $fiscalYear->id]));

        $response->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('member/cogs-status')
                ->where('member.id', (string) $member->id)
                ->where('evaluation.overallStatus', 'requires_review')
                ->where('evaluation.certificateAvailability.isReleased', false)
                ->where('evaluation.certificateAvailability.downloadUrl', null)
                ->has('evaluation.requirements', 5)
                ->where('evaluation.requirements.1.code', 'period_dues')
                ->where('evaluation.requirements.1.state', 'satisfied')
                ->where('evaluation.requirements.2.code', 'older_arrears')
                ->where('evaluation.requirements.2.state', 'review')
                ->where('evaluation.requirements.4.code', 'verified_prc_licence')
                ->where('evaluation.requirements.4.state', 'satisfied')
            );

        $rawContent = $response->getContent();
        $this->assertIsString($rawContent);
        $this->assertStringNotContainsString('CONFIDENTIAL-STAFF-REVIEW-REASON-7741', $rawContent);
        $this->assertStringNotContainsString('CONFIDENTIAL-PROVENANCE-NOTE-8852', $rawContent);
        $this->assertStringNotContainsString('CONFIDENTIAL-PRC-SOURCE-9963', $rawContent);
        $this->assertStringNotContainsString('CONFIDENTIAL-PRC-REF-1122', $rawContent);
        $this->assertStringNotContainsString('CONFIDENTIAL-VERIFICATION-NOTE-3344', $rawContent);
        $this->assertStringNotContainsString('secret.verifier.staff@synthetic.acms.test', $rawContent);
        $this->assertStringNotContainsString('ConfidentialMember', $rawContent);

        $this->actingAs($memberUser)
            ->get(route('staff.cogs.eligibility.show', ['member' => $otherMember->id]))
            ->assertForbidden();
    }

    public function test_profile_edit_to_licence_expiry_date_cannot_clear_prc_check_or_enable_download(): void
    {
        $staff = User::factory()->create();
        $fiscalYear = FiscalYear::factory()->create([
            'label' => 'FY 2025-2026',
            'starts_on' => '2025-06-01',
            'ends_on' => '2026-05-31',
        ]);

        $member = Member::factory()->create([
            'standing' => MemberStanding::Active,
            'prc_number' => '0095102',
            'licence_expiry_date' => '2025-01-01',
            'contact_email' => 'member.edit@synthetic.acms.test',
        ]);
        $memberUser = User::factory()->forMember($member)->create();

        $this->createPaidAnnualDues($member, $fiscalYear, $staff, '2900.00');

        $this->actingAs($memberUser)
            ->patch(route('member.profile.update'), [
                'contact_email' => 'member.edit@synthetic.acms.test',
                'phone' => $member->phone ?? '+63 917 555 0199',
                'mailing_address' => $member->mailing_address ?? '101 Synthetic Street',
                'field_of_practice' => $member->field_of_practice ?? 'Internal Medicine',
                'licence_expiry_date' => '2032-12-31',
            ])
            ->assertRedirect(route('member.profile.show'));

        $this->actingAs($memberUser)
            ->get(route('member.cogs-status.show', ['fiscal_year' => $fiscalYear->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('evaluation.overallStatus', 'not_eligible')
                ->where('evaluation.requirements.4.code', 'verified_prc_licence')
                ->where('evaluation.requirements.4.state', 'unsatisfied')
                ->where('evaluation.certificateAvailability.isReleased', false)
                ->where('evaluation.certificateAvailability.downloadUrl', null)
            );
    }

    public function test_full_clearance_shows_eligible_status_without_early_download_and_denies_unlinked_accounts(): void
    {
        $staff = User::factory()->create();
        $fiscalYear = FiscalYear::factory()->create([
            'label' => 'FY 2025-2026',
            'starts_on' => '2025-06-01',
            'ends_on' => '2026-05-31',
        ]);
        $member = Member::factory()->create([
            'standing' => MemberStanding::Active,
            'prc_number' => '0095103',
        ]);
        $memberUser = User::factory()->forMember($member)->create();

        $this->createPaidAnnualDues($member, $fiscalYear, $staff, '2900.00');

        app(RecordPrcLicenceVerification::class)->execute(
            actor: $staff,
            member: $member,
            status: PrcLicenceVerificationStatus::Verified,
            verifiedExpiryDate: '2029-05-31',
            verifiedPrcNumber: '0095103',
            evidenceSource: 'PRC LERIS Online Verification',
            externalEvidenceReference: 'LERIS-SYN-CLEAR-5103',
        );

        $this->actingAs($memberUser)
            ->get(route('member.cogs-status.show', ['fiscal_year' => $fiscalYear->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('evaluation.overallStatus', 'cleared')
                ->where('evaluation.certificateAvailability.isReleased', false)
                ->where('evaluation.certificateAvailability.downloadUrl', null)
            );

        $outsider = User::factory()->create();
        $staffOnly = User::factory()->create();
        $staffOnly->grantPermission(Permission::ViewCogsEligibility);

        $this->actingAs($outsider)
            ->get(route('member.cogs-status.show'))
            ->assertForbidden();

        $this->actingAs($staffOnly)
            ->get(route('member.cogs-status.show'))
            ->assertForbidden();
    }

    private function createPaidAnnualDues(
        Member $member,
        FiscalYear $fiscalYear,
        User $staff,
        string $amount,
    ): Obligation {
        $schedule = FeeSchedule::factory()->create([
            'fiscal_year_id' => $fiscalYear->id,
            'name' => 'Annual Dues '.$fiscalYear->label,
            'nominal_total' => $amount,
        ]);

        $obligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fiscalYear->id,
            'fee_schedule_id' => $schedule->id,
            'assigned_by_user_id' => $staff->id,
            'original_amount_owed' => $amount,
            'amount_owed' => $amount,
            'status' => ObligationStatus::Active,
        ]);

        $submission = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $staff->id,
            'submitted_amount' => $amount,
            'status' => PaymentSubmissionStatus::Confirmed,
        ]);

        PaymentSubmissionObligation::create([
            'payment_submission_id' => $submission->id,
            'obligation_id' => $obligation->id,
        ]);

        $attempt = PaymentReviewAttempt::factory()->approved()->create([
            'payment_submission_id' => $submission->id,
            'submitted_by_user_id' => $staff->id,
            'decided_by_user_id' => $staff->id,
            'submitted_amount' => $amount,
        ]);

        $confirmedPayment = ConfirmedPayment::factory()->create([
            'payment_submission_id' => $submission->id,
            'payment_review_attempt_id' => $attempt->id,
            'member_id' => $member->id,
            'confirmed_amount' => $amount,
            'approved_by_user_id' => $staff->id,
        ]);

        PaymentAllocation::factory()->create([
            'confirmed_payment_id' => $confirmedPayment->id,
            'obligation_id' => $obligation->id,
            'allocated_amount' => $amount,
        ]);

        return $obligation;
    }
}
