<?php

namespace Tests\Feature;

use App\Actions\Certificates\RecordPrcLicenceVerification;
use App\Enums\CogsEligibilityCheckCode;
use App\Enums\CogsEligibilityFindingState;
use App\Enums\CogsEligibilityOverallStatus;
use App\Enums\MemberStanding;
use App\Enums\ObligationKind;
use App\Enums\ObligationProvenanceSource;
use App\Enums\ObligationStatus;
use App\Enums\PaymentDeclineReason;
use App\Enums\PaymentReviewDecision;
use App\Enums\PaymentSubmissionStatus;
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
use App\Models\PrcLicenceVerification;
use App\Models\User;
use App\Queries\Certificates\EvaluateCogsEligibility;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use LogicException;
use Tests\TestCase;

class CogsEligibilityEvaluationTest extends TestCase
{
    use RefreshDatabase;

    private CarbonImmutable $evaluatedAt;

    protected function setUp(): void
    {
        parent::setUp();

        $this->evaluatedAt = CarbonImmutable::parse('2026-07-15 02:00:00', 'UTC');
    }

    public function test_paid_current_year_with_older_arrears_is_not_eligible_and_attributes_arrears(): void
    {
        $staff = User::factory()->create();
        $member = Member::factory()->create([
            'standing' => MemberStanding::Active,
            'prc_number' => '0093101',
            'licence_expiry_date' => '2028-06-30',
        ]);
        $fiscalYear = FiscalYear::factory()->create([
            'label' => 'FY 2025-2026',
            'starts_on' => '2025-06-01',
            'ends_on' => '2026-05-31',
        ]);

        $currentDues = $this->createPaidAnnualDues($member, $fiscalYear, $staff, '2900.00');

        $arrearsDefinition = BalanceDefinition::factory()->create([
            'title' => 'Synthetic Historical Dues Arrears',
        ]);

        $olderArrears = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::HistoricalBalance,
            'fiscal_year_id' => null,
            'fee_schedule_id' => null,
            'balance_definition_id' => $arrearsDefinition->id,
            'assigned_by_user_id' => $staff->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'status' => ObligationStatus::Active,
            'covered_period_label' => 'FY 2024-2025',
            'provenance_source' => ObligationProvenanceSource::LegacyCurrent,
            'provenance_notes' => 'Internal staff arrears provenance note.',
        ]);

        $this->recordValidPrcVerification($member, $staff, '2028-06-30', '0093101');

        $evaluation = app(EvaluateCogsEligibility::class)->evaluate($member, $fiscalYear, $this->evaluatedAt);

        $this->assertSame(CogsEligibilityOverallStatus::NotEligible, $evaluation->overallStatus);
        $this->assertSame(CogsEligibilityFindingState::Satisfied, $evaluation->finding(CogsEligibilityCheckCode::MemberStanding)->state);
        $this->assertSame(CogsEligibilityFindingState::Satisfied, $evaluation->finding(CogsEligibilityCheckCode::PeriodDues)->state);
        $this->assertSame(CogsEligibilityFindingState::Unsatisfied, $evaluation->finding(CogsEligibilityCheckCode::OlderArrears)->state);
        $this->assertSame('unpaid_older_arrears', $evaluation->finding(CogsEligibilityCheckCode::OlderArrears)->reasonCode);
        $this->assertSame(CogsEligibilityFindingState::Unsatisfied, $evaluation->finding(CogsEligibilityCheckCode::ApprovedPaymentProofs)->state);
        $this->assertSame(CogsEligibilityFindingState::Satisfied, $evaluation->finding(CogsEligibilityCheckCode::VerifiedPrcLicence)->state);

        $this->assertStringContainsString((string) $currentDues->id, json_encode($evaluation->finding(CogsEligibilityCheckCode::PeriodDues)->attribution, JSON_THROW_ON_ERROR));
        $this->assertStringContainsString((string) $olderArrears->id, json_encode($evaluation->finding(CogsEligibilityCheckCode::OlderArrears)->attribution, JSON_THROW_ON_ERROR));
    }

    public function test_profile_licence_expiry_date_alone_never_clears_prc_check_and_expired_verified_prc_fails(): void
    {
        $staff = User::factory()->create();
        $member = Member::factory()->create([
            'standing' => MemberStanding::Active,
            'prc_number' => '0093102',
            'licence_expiry_date' => '2030-12-31',
        ]);
        $fiscalYear = FiscalYear::factory()->create([
            'label' => 'FY 2025-2026',
            'starts_on' => '2025-06-01',
            'ends_on' => '2026-05-31',
        ]);

        $this->createPaidAnnualDues($member, $fiscalYear, $staff, '2900.00');

        $unverifiedEval = app(EvaluateCogsEligibility::class)->evaluate($member, $fiscalYear, $this->evaluatedAt);

        $this->assertSame(CogsEligibilityOverallStatus::NotEligible, $unverifiedEval->overallStatus);
        $this->assertSame(CogsEligibilityFindingState::Unsatisfied, $unverifiedEval->finding(CogsEligibilityCheckCode::VerifiedPrcLicence)->state);
        $this->assertSame('prc_unverified', $unverifiedEval->finding(CogsEligibilityCheckCode::VerifiedPrcLicence)->reasonCode);

        app(RecordPrcLicenceVerification::class)->execute(
            actor: $staff,
            member: $member,
            status: PrcLicenceVerificationStatus::Verified,
            verifiedExpiryDate: '2026-06-01',
            verifiedPrcNumber: '0093102',
            evidenceSource: 'PRC LERIS Online Verification',
            externalEvidenceReference: 'LERIS-SYN-EXP-01',
            verificationNotes: 'Expired card inspected.',
        );

        $expiredEval = app(EvaluateCogsEligibility::class)->evaluate($member, $fiscalYear, $this->evaluatedAt);

        $this->assertSame(CogsEligibilityOverallStatus::NotEligible, $expiredEval->overallStatus);
        $this->assertSame(CogsEligibilityFindingState::Unsatisfied, $expiredEval->finding(CogsEligibilityCheckCode::VerifiedPrcLicence)->state);
        $this->assertSame('prc_expired', $expiredEval->finding(CogsEligibilityCheckCode::VerifiedPrcLicence)->reasonCode);

        app(RecordPrcLicenceVerification::class)->execute(
            actor: $staff,
            member: $member,
            status: PrcLicenceVerificationStatus::Verified,
            verifiedExpiryDate: '2028-06-01',
            verifiedPrcNumber: '0099999',
            evidenceSource: 'PRC LERIS Online Verification',
            externalEvidenceReference: 'LERIS-SYN-MISMATCH-02',
            verificationNotes: 'PRC number mismatch observed.',
        );

        $mismatchEval = app(EvaluateCogsEligibility::class)->evaluate($member, $fiscalYear, $this->evaluatedAt);

        $this->assertSame(CogsEligibilityOverallStatus::RequiresReview, $mismatchEval->overallStatus);
        $this->assertSame(CogsEligibilityFindingState::Review, $mismatchEval->finding(CogsEligibilityCheckCode::VerifiedPrcLicence)->state);
        $this->assertSame('prc_number_mismatch', $mismatchEval->finding(CogsEligibilityCheckCode::VerifiedPrcLicence)->reasonCode);
    }

    public function test_unknown_assessment_returns_review_state_instead_of_satisfied_or_unsatisfied(): void
    {
        $staff = User::factory()->create();
        $member = Member::factory()->create([
            'standing' => MemberStanding::Active,
            'prc_number' => '0093103',
        ]);
        $fiscalYear = FiscalYear::factory()->create([
            'label' => 'FY 2025-2026',
            'starts_on' => '2025-06-01',
            'ends_on' => '2026-05-31',
        ]);

        $this->recordValidPrcVerification($member, $staff, '2028-05-31', '0093103');

        $evaluation = app(EvaluateCogsEligibility::class)->evaluate($member, $fiscalYear, $this->evaluatedAt);

        $this->assertSame(CogsEligibilityOverallStatus::RequiresReview, $evaluation->overallStatus);
        $this->assertSame(CogsEligibilityFindingState::Satisfied, $evaluation->finding(CogsEligibilityCheckCode::MemberStanding)->state);
        $this->assertSame(CogsEligibilityFindingState::Review, $evaluation->finding(CogsEligibilityCheckCode::PeriodDues)->state);
        $this->assertSame('unknown_assessment', $evaluation->finding(CogsEligibilityCheckCode::PeriodDues)->reasonCode);
        $this->assertSame(CogsEligibilityFindingState::Satisfied, $evaluation->finding(CogsEligibilityCheckCode::OlderArrears)->state);
        $this->assertSame(CogsEligibilityFindingState::Review, $evaluation->finding(CogsEligibilityCheckCode::ApprovedPaymentProofs)->state);
        $this->assertSame(CogsEligibilityFindingState::Satisfied, $evaluation->finding(CogsEligibilityCheckCode::VerifiedPrcLicence)->state);
    }

    public function test_documented_exemption_clears_period_dues_and_payment_proofs_while_undocumented_zero_requires_review(): void
    {
        $staff = User::factory()->create();
        $member = Member::factory()->create([
            'standing' => MemberStanding::Active,
            'prc_number' => '0093104',
        ]);
        $fiscalYear = FiscalYear::factory()->create([
            'label' => 'FY 2025-2026',
            'starts_on' => '2025-06-01',
            'ends_on' => '2026-05-31',
        ]);

        $exemptSchedule = FeeSchedule::factory()->create([
            'fiscal_year_id' => $fiscalYear->id,
            'name' => 'Life Member Annual Dues Exemption',
            'nominal_total' => '0.00',
            'exemption_metadata' => [
                'ruleLabel' => 'Life Member full annual dues exemption',
                'notes' => 'Exempt from local annual dues.',
                'exemptComponents' => ['pma_dues', 'acms_dues', 'mutual_aid_dues'],
            ],
        ]);

        Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fiscalYear->id,
            'fee_schedule_id' => $exemptSchedule->id,
            'assigned_by_user_id' => $staff->id,
            'original_amount_owed' => '0.00',
            'amount_owed' => '0.00',
            'exemption_basis' => [
                'ruleLabel' => 'Life Member full annual dues exemption',
                'notes' => 'Exempt from local annual dues.',
                'exemptComponents' => ['pma_dues', 'acms_dues', 'mutual_aid_dues'],
            ],
            'original_exemption_basis' => [
                'ruleLabel' => 'Life Member full annual dues exemption',
                'notes' => 'Exempt from local annual dues.',
                'exemptComponents' => ['pma_dues', 'acms_dues', 'mutual_aid_dues'],
            ],
            'status' => ObligationStatus::Active,
        ]);

        $this->recordValidPrcVerification($member, $staff, '2028-05-31', '0093104');

        $exemptEval = app(EvaluateCogsEligibility::class)->evaluate($member, $fiscalYear, $this->evaluatedAt);

        $this->assertSame(CogsEligibilityOverallStatus::ClearedForEligibility, $exemptEval->overallStatus);
        $this->assertSame(CogsEligibilityFindingState::Satisfied, $exemptEval->finding(CogsEligibilityCheckCode::PeriodDues)->state);
        $this->assertSame('documented_exemption', $exemptEval->finding(CogsEligibilityCheckCode::PeriodDues)->reasonCode);
        $this->assertSame(CogsEligibilityFindingState::Satisfied, $exemptEval->finding(CogsEligibilityCheckCode::ApprovedPaymentProofs)->state);
        $this->assertSame('no_payment_proof_required_exempt', $exemptEval->finding(CogsEligibilityCheckCode::ApprovedPaymentProofs)->reasonCode);

        $undocumentedMember = Member::factory()->create([
            'standing' => MemberStanding::Active,
            'prc_number' => '0093105',
        ]);
        $zeroSchedule = FeeSchedule::factory()->create([
            'fiscal_year_id' => $fiscalYear->id,
            'name' => 'Zero Assessment Without Basis',
            'nominal_total' => '0.00',
        ]);
        Obligation::factory()->create([
            'member_id' => $undocumentedMember->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fiscalYear->id,
            'fee_schedule_id' => $zeroSchedule->id,
            'assigned_by_user_id' => $staff->id,
            'original_amount_owed' => '0.00',
            'amount_owed' => '0.00',
            'exemption_basis' => null,
            'original_exemption_basis' => null,
            'status' => ObligationStatus::Active,
        ]);
        $this->recordValidPrcVerification($undocumentedMember, $staff, '2028-05-31', '0093105');

        $undocumentedEval = app(EvaluateCogsEligibility::class)->evaluate($undocumentedMember, $fiscalYear, $this->evaluatedAt);

        $this->assertSame(CogsEligibilityOverallStatus::RequiresReview, $undocumentedEval->overallStatus);
        $this->assertSame(CogsEligibilityFindingState::Review, $undocumentedEval->finding(CogsEligibilityCheckCode::PeriodDues)->state);
        $this->assertSame('undocumented_zero_assessment', $undocumentedEval->finding(CogsEligibilityCheckCode::PeriodDues)->reasonCode);
    }

    public function test_disputed_balance_enters_review_state_instead_of_clearing_or_forcing_payment(): void
    {
        $staff = User::factory()->create();
        $member = Member::factory()->create([
            'standing' => MemberStanding::Active,
            'prc_number' => '0093106',
        ]);
        $fiscalYear = FiscalYear::factory()->create([
            'label' => 'FY 2025-2026',
            'starts_on' => '2025-06-01',
            'ends_on' => '2026-05-31',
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
            'review_flag_reason' => 'Disputed historical balance pending secretariat ledger check.',
            'covered_period_label' => 'FY 2023-2024',
            'provenance_source' => ObligationProvenanceSource::LegacyArchive,
        ]);

        $this->recordValidPrcVerification($member, $staff, '2028-05-31', '0093106');

        $evaluation = app(EvaluateCogsEligibility::class)->evaluate($member, $fiscalYear, $this->evaluatedAt);

        $this->assertSame(CogsEligibilityOverallStatus::RequiresReview, $evaluation->overallStatus);
        $this->assertSame(CogsEligibilityFindingState::Satisfied, $evaluation->finding(CogsEligibilityCheckCode::PeriodDues)->state);
        $this->assertSame(CogsEligibilityFindingState::Review, $evaluation->finding(CogsEligibilityCheckCode::OlderArrears)->state);
        $this->assertSame('disputed_balance', $evaluation->finding(CogsEligibilityCheckCode::OlderArrears)->reasonCode);
        $this->assertSame(CogsEligibilityFindingState::Review, $evaluation->finding(CogsEligibilityCheckCode::ApprovedPaymentProofs)->state);
        $this->assertSame(CogsEligibilityFindingState::Satisfied, $evaluation->finding(CogsEligibilityCheckCode::VerifiedPrcLicence)->state);
    }

    public function test_full_clearance_satisfies_all_five_checks_and_ignores_future_fiscal_year_obligations(): void
    {
        $staff = User::factory()->create();
        $member = Member::factory()->create([
            'standing' => MemberStanding::Active,
            'prc_number' => '0093107',
        ]);
        $targetYear = FiscalYear::factory()->create([
            'label' => 'FY 2025-2026',
            'starts_on' => '2025-06-01',
            'ends_on' => '2026-05-31',
        ]);
        $futureYear = FiscalYear::factory()->create([
            'label' => 'FY 2026-2027',
            'starts_on' => '2026-06-01',
            'ends_on' => '2027-05-31',
        ]);

        $this->createPaidAnnualDues($member, $targetYear, $staff, '2900.00');

        $futureSchedule = FeeSchedule::factory()->create([
            'fiscal_year_id' => $futureYear->id,
            'name' => 'Future Annual Dues',
            'nominal_total' => '2900.00',
        ]);
        Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $futureYear->id,
            'fee_schedule_id' => $futureSchedule->id,
            'assigned_by_user_id' => $staff->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'status' => ObligationStatus::Active,
        ]);

        $this->recordValidPrcVerification($member, $staff, '2028-05-31', '0093107');

        $evaluation = app(EvaluateCogsEligibility::class)->evaluate($member, $targetYear, $this->evaluatedAt);

        $this->assertSame(CogsEligibilityOverallStatus::ClearedForEligibility, $evaluation->overallStatus);
        foreach (CogsEligibilityCheckCode::cases() as $code) {
            $this->assertSame(CogsEligibilityFindingState::Satisfied, $evaluation->finding($code)->state);
        }
    }

    public function test_inactive_standing_and_pending_or_declined_proofs_produce_expected_states(): void
    {
        $staff = User::factory()->create();
        $member = Member::factory()->create([
            'standing' => MemberStanding::Inactive,
            'prc_number' => '0093108',
        ]);
        $fiscalYear = FiscalYear::factory()->create([
            'label' => 'FY 2025-2026',
            'starts_on' => '2025-06-01',
            'ends_on' => '2026-05-31',
        ]);
        $schedule = FeeSchedule::factory()->create([
            'fiscal_year_id' => $fiscalYear->id,
            'nominal_total' => '2900.00',
        ]);
        $obligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fiscalYear->id,
            'fee_schedule_id' => $schedule->id,
            'assigned_by_user_id' => $staff->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'status' => ObligationStatus::Active,
        ]);

        $submission = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $staff->id,
            'submitted_amount' => '2900.00',
            'status' => PaymentSubmissionStatus::AwaitingReview,
        ]);
        PaymentSubmissionObligation::create([
            'payment_submission_id' => $submission->id,
            'obligation_id' => $obligation->id,
        ]);
        PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $submission->id,
            'submitted_by_user_id' => $staff->id,
            'submitted_amount' => '2900.00',
            'decision' => PaymentReviewDecision::Pending,
        ]);

        $this->recordValidPrcVerification($member, $staff, '2028-05-31', '0093108');

        $awaitingEval = app(EvaluateCogsEligibility::class)->evaluate($member, $fiscalYear, $this->evaluatedAt);

        $this->assertSame(CogsEligibilityOverallStatus::NotEligible, $awaitingEval->overallStatus);
        $this->assertSame(CogsEligibilityFindingState::Unsatisfied, $awaitingEval->finding(CogsEligibilityCheckCode::MemberStanding)->state);
        $this->assertSame(CogsEligibilityFindingState::Unsatisfied, $awaitingEval->finding(CogsEligibilityCheckCode::PeriodDues)->state);
        $this->assertSame(CogsEligibilityFindingState::Review, $awaitingEval->finding(CogsEligibilityCheckCode::ApprovedPaymentProofs)->state);
        $this->assertSame('payment_proof_awaiting_review', $awaitingEval->finding(CogsEligibilityCheckCode::ApprovedPaymentProofs)->reasonCode);

        $submission->update(['status' => PaymentSubmissionStatus::Declined]);
        $submission->currentAttempt()->update([
            'decision' => PaymentReviewDecision::Declined,
            'decline_reason' => PaymentDeclineReason::UnreadableOrWrongProof,
        ]);

        $declinedEval = app(EvaluateCogsEligibility::class)->evaluate($member, $fiscalYear, $this->evaluatedAt);

        $this->assertSame(CogsEligibilityFindingState::Unsatisfied, $declinedEval->finding(CogsEligibilityCheckCode::ApprovedPaymentProofs)->state);
        $this->assertSame('payment_proof_declined', $declinedEval->finding(CogsEligibilityCheckCode::ApprovedPaymentProofs)->reasonCode);
    }

    public function test_prc_verification_enforces_schema_constraints_immutability_and_idempotency(): void
    {
        $staff = User::factory()->create();
        $member = Member::factory()->create(['prc_number' => '0093109']);

        $result = app(RecordPrcLicenceVerification::class)->execute(
            actor: $staff,
            member: $member,
            status: PrcLicenceVerificationStatus::Verified,
            verifiedExpiryDate: '2028-09-30',
            verifiedPrcNumber: '0093109',
            evidenceSource: 'PRC LERIS Online Verification',
            externalEvidenceReference: 'LERIS-IDEMP-01',
            verificationNotes: 'Initial verified record.',
            idempotencyKey: 'prc-key-1001',
        );

        $this->assertFalse($result->wasReplay);

        $replay = app(RecordPrcLicenceVerification::class)->execute(
            actor: $staff,
            member: $member,
            status: PrcLicenceVerificationStatus::Verified,
            verifiedExpiryDate: '2028-09-30',
            verifiedPrcNumber: '0093109',
            evidenceSource: 'PRC LERIS Online Verification',
            externalEvidenceReference: 'LERIS-IDEMP-01',
            verificationNotes: 'Initial verified record.',
            idempotencyKey: 'prc-key-1001',
        );

        $this->assertTrue($replay->wasReplay);
        $this->assertSame($result->verification->id, $replay->verification->id);
        $this->assertSame(1, PrcLicenceVerification::query()->where('member_id', $member->id)->count());

        try {
            app(RecordPrcLicenceVerification::class)->execute(
                actor: $staff,
                member: $member,
                status: PrcLicenceVerificationStatus::Verified,
                verifiedExpiryDate: '2029-09-30',
                verifiedPrcNumber: '0093109',
                evidenceSource: 'PRC LERIS Online Verification',
                externalEvidenceReference: 'LERIS-IDEMP-02',
                verificationNotes: null,
                idempotencyKey: 'prc-key-1001',
            );
            $this->fail('Expected idempotency conflict validation exception.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('idempotency_key', $exception->errors());
        }

        try {
            $result->verification->update(['verification_notes' => 'Mutated']);
            $this->fail('Expected immutability exception on update.');
        } catch (LogicException) {
            $this->assertTrue(true);
        }

        try {
            $result->verification->delete();
            $this->fail('Expected immutability exception on delete.');
        } catch (LogicException) {
            $this->assertTrue(true);
        }

        $this->expectException(QueryException::class);
        PrcLicenceVerification::query()->insert([
            'member_id' => $member->id,
            'verification_status' => PrcLicenceVerificationStatus::Verified->value,
            'verified_expiry_date' => null,
            'evidence_source' => 'PRC LERIS',
            'external_evidence_reference' => 'MISSING-EXPIRY',
            'verified_by_user_id' => $staff->id,
            'verified_at' => CarbonImmutable::now('UTC'),
        ]);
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

    private function recordValidPrcVerification(
        Member $member,
        User $staff,
        string $expiryDate,
        ?string $prcNumber,
    ): PrcLicenceVerification {
        return app(RecordPrcLicenceVerification::class)->execute(
            actor: $staff,
            member: $member,
            status: PrcLicenceVerificationStatus::Verified,
            verifiedExpiryDate: $expiryDate,
            verifiedPrcNumber: $prcNumber,
            evidenceSource: 'PRC LERIS Online Verification',
            externalEvidenceReference: 'LERIS-SYN-VALID-'.$member->id,
            verificationNotes: 'Synthetic verified PRC record.',
        )->verification;
    }
}
