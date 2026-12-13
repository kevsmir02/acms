<?php

namespace Tests\Feature;

use App\Enums\LegacyConversionRunStatus;
use App\Enums\LegacyConversionScope;
use App\Enums\LegacyImportBatchStatus;
use App\Enums\LegacyMediaCategory;
use App\Enums\LegacyMediaDisposition;
use App\Enums\MemberStanding;
use App\Enums\ObligationKind;
use App\Enums\ObligationStatus;
use App\Enums\PaymentDeclineReason;
use App\Enums\PaymentReviewDecision;
use App\Enums\PaymentSubmissionStatus;
use App\Enums\PaymentSubmitterRole;
use App\Enums\Permission;
use App\Models\ConfirmedPayment;
use App\Models\LegacyConversionRun;
use App\Models\LegacyImportBatch;
use App\Models\LegacyMediaArtifact;
use App\Models\Member;
use App\Models\MembershipClassification;
use App\Models\Obligation;
use App\Models\PaymentAllocation;
use App\Models\PaymentReviewAttempt;
use App\Models\PaymentSubmission;
use App\Models\PaymentSubmissionObligation;
use App\Models\User;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ParityProofRetrievalAndMemberSettlementTest extends TestCase
{
    use RefreshDatabase;

    public function test_matrix_58_29_h10_recovered_legacy_proof_is_discoverable_for_authorized_member_and_reviewer_and_blocked_for_others(): void
    {
        Storage::fake('legacy_media');
        Storage::fake('payment_proofs');

        $classification = MembershipClassification::activeDefault();
        $ownerMember = Member::factory()->create([
            'membership_classification_id' => $classification->id,
            'membership_classification' => $classification->name,
            'standing' => MemberStanding::Active,
        ]);
        $otherMember = Member::factory()->create([
            'membership_classification_id' => $classification->id,
            'membership_classification' => $classification->name,
            'standing' => MemberStanding::Active,
        ]);

        $ownerUser = User::factory()->create(['member_id' => $ownerMember->id, 'activated_at' => CarbonImmutable::now('UTC')]);
        $otherUser = User::factory()->create(['member_id' => $otherMember->id, 'activated_at' => CarbonImmutable::now('UTC')]);
        $reviewerUser = User::factory()->create(['member_id' => null, 'activated_at' => CarbonImmutable::now('UTC')]);
        $reviewerUser->grantPermission(Permission::VerifyPayments);

        $correctorOnlyUser = User::factory()->create(['member_id' => null, 'activated_at' => CarbonImmutable::now('UTC')]);
        $correctorOnlyUser->grantPermission(Permission::CorrectPaidAllocations);

        $obligation = Obligation::factory()->create([
            'member_id' => $ownerMember->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'amount_owed' => Money::fromDecimalString('2500.00'),
            'original_amount_owed' => Money::fromDecimalString('2500.00'),
            'status' => ObligationStatus::Active,
        ]);

        $submission = PaymentSubmission::query()->create([
            'member_id' => $ownerMember->id,
            'created_by_user_id' => $ownerUser->id,
            'submitted_by_role' => PaymentSubmitterRole::Member,
            'status' => PaymentSubmissionStatus::AwaitingReview,
            'submitted_amount' => Money::fromDecimalString('2500.00'),
            'transfer_date' => null,
            'legacy_source_dataset' => 'synthetic-legacy-v1',
            'legacy_source_collection' => 'user_payments',
            'legacy_source_record_ref' => '9001',
        ]);

        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $submission->id,
            'obligation_id' => $obligation->id,
        ]);

        $missingAttempt = PaymentReviewAttempt::query()->create([
            'payment_submission_id' => $submission->id,
            'attempt_number' => 1,
            'is_current' => true,
            'submitted_by_user_id' => $ownerUser->id,
            'submitted_by_role' => PaymentSubmitterRole::Member,
            'submitted_amount' => Money::fromDecimalString('2500.00'),
            'claimed_obligations_snapshot' => [[
                'obligationId' => (string) $obligation->id,
                'title' => 'Synthetic FY Dues',
                'obligationKind' => ObligationKind::AnnualDues->value,
                'fiscalYearLabel' => '2025-2026',
                'coveredPeriodLabel' => 'FY 2025-2026',
                'amountOwed' => '2500.00',
            ]],
            'submitted_at' => null,
            'submitted_date_unknown' => true,
            'proof_file_missing' => true,
            'decision' => PaymentReviewDecision::Pending,
        ]);

        $directProofContent = "\x89PNG\r\n\x1a\n".str_repeat('A', 64);
        Storage::disk('payment_proofs')->put('proofs/direct-corrector-test.png', $directProofContent);
        $directAttempt = PaymentReviewAttempt::query()->create([
            'payment_submission_id' => $submission->id,
            'attempt_number' => 2,
            'previous_attempt_id' => $missingAttempt->id,
            'is_current' => false,
            'submitted_by_user_id' => $ownerUser->id,
            'submitted_by_role' => PaymentSubmitterRole::Member,
            'submitted_amount' => Money::fromDecimalString('2500.00'),
            'claimed_obligations_snapshot' => $missingAttempt->claimed_obligations_snapshot,
            'submitted_at' => CarbonImmutable::now('UTC'),
            'submitted_date_unknown' => false,
            'proof_disk' => 'payment_proofs',
            'proof_storage_key' => 'proofs/direct-corrector-test.png',
            'proof_mime_type' => 'image/png',
            'proof_size_bytes' => strlen($directProofContent),
            'proof_sha256' => hash('sha256', $directProofContent),
            'proof_file_missing' => false,
            'decision' => PaymentReviewDecision::Declined,
            'decided_by_user_id' => $reviewerUser->id,
            'decided_at' => CarbonImmutable::now('UTC'),
            'decline_reason' => PaymentDeclineReason::cases()[0],
        ]);

        $this->actingAs($correctorOnlyUser)
            ->get(route('payment-proofs.show', ['attempt' => $directAttempt->id]))
            ->assertOk();

        $beforeRecoveryMemberProps = $this->actingAs($ownerUser)
            ->get(route('member.obligations.index'))
            ->assertOk()
            ->viewData('page')['props'];
        $this->assertNull($beforeRecoveryMemberProps['submissions'][0]['proofUrl']);
        $this->assertTrue($beforeRecoveryMemberProps['submissions'][0]['proofFileMissing'] ?? false);

        $recoveredBytes = 'GIF89a'.str_repeat('B', 40);
        $storageKey = 'recovered/proof/recovered-proof-9001-v2.gif';
        Storage::disk('legacy_media')->put($storageKey, $recoveredBytes);

        $batch = LegacyImportBatch::query()->create([
            'dataset_id' => 'synthetic-legacy-v1',
            'source_label' => 'Synthetic Media Recovery Test',
            'source_sha256' => hash('sha256', 'manifest-1'),
            'is_synthetic' => true,
            'status' => LegacyImportBatchStatus::Staged,
            'staged_at' => CarbonImmutable::now('UTC'),
            'staged_record_count' => 1,
        ]);

        $conversionRun = LegacyConversionRun::query()->create([
            'batch_id' => $batch->id,
            'conversion_scope' => LegacyConversionScope::Media,
            'mapping_version' => 'media-v1',
            'is_synthetic' => true,
            'source_dataset_id' => 'synthetic-legacy-v1',
            'source_sha256' => hash('sha256', 'source-1'),
            'input_snapshot_sha256' => hash('sha256', 'input-1'),
            'dispositions_snapshot_sha256' => hash('sha256', 'disp-1'),
            'authorization_reference' => 'PARITY-MEDIA-58',
            'initiated_by_user_id' => $reviewerUser->id,
            'status' => LegacyConversionRunStatus::Completed,
            'started_at' => CarbonImmutable::now('UTC'),
            'completed_at' => CarbonImmutable::now('UTC'),
        ]);

        $recoveredArtifact = LegacyMediaArtifact::query()->create([
            'batch_id' => $batch->id,
            'last_conversion_run_id' => $conversionRun->id,
            'legacy_source_dataset' => 'synthetic-legacy-v1',
            'manifest_entry_key' => 'proof-9001-v2',
            'media_category' => LegacyMediaCategory::Proof,
            'source_collection' => 'user_payments',
            'source_record_ref' => '9001',
            'source_relative_path' => 'uploads/proof_9001.gif',
            'original_basename' => 'proof_9001.gif',
            'normalized_basename' => 'proof_9001.gif',
            'content_version' => 2,
            'source_version' => 'v1',
            'owner_member_id' => $ownerMember->id,
            'linked_payment_submission_id' => $submission->id,
            'linked_payment_review_attempt_id' => $missingAttempt->id,
            'disposition' => LegacyMediaDisposition::Recovered,
            'is_restricted' => false,
            'is_historical_read_only' => true,
            'expected_sha256' => hash('sha256', $recoveredBytes),
            'actual_sha256' => hash('sha256', $recoveredBytes),
            'storage_disk' => 'legacy_media',
            'storage_key' => $storageKey,
            'detected_mime_type' => 'image/gif',
            'size_bytes' => strlen($recoveredBytes),
            'disposition_reason_code' => 'verified_recovered',
            'disposition_summary' => 'Recovered synthetic historical GIF proof.',
            'verified_at' => CarbonImmutable::now('UTC'),
        ]);

        $expectedRecoveredUrl = route('legacy-media.show', ['artifact' => $recoveredArtifact->id]);

        $memberProps = $this->actingAs($ownerUser)
            ->get(route('member.obligations.index'))
            ->assertOk()
            ->viewData('page')['props'];
        $this->assertSame($expectedRecoveredUrl, $memberProps['submissions'][0]['proofUrl']);
        $this->assertTrue($memberProps['submissions'][0]['isRecoveredLegacyMedia']);
        $this->assertSame(2, $memberProps['submissions'][0]['recoveredLegacyMediaVersion']);
        $this->assertFalse($memberProps['submissions'][0]['proofFileMissing']);

        $this->actingAs($ownerUser)
            ->get($expectedRecoveredUrl)
            ->assertOk();

        $this->actingAs($otherUser)
            ->get($expectedRecoveredUrl)
            ->assertForbidden();

        $reviewerProps = $this->actingAs($reviewerUser)
            ->get(route('staff.finance.verifications.show', ['submission' => $submission->id]))
            ->assertOk()
            ->viewData('page')['props'];

        $this->assertSame($expectedRecoveredUrl, $reviewerProps['submission']['currentAttempt']['proofUrl']);
        $this->assertTrue($reviewerProps['submission']['currentAttempt']['isRecoveredLegacyMedia']);
        $this->assertFalse($reviewerProps['submission']['currentAttempt']['proofFileMissing']);
        $this->assertSame('image/gif', $reviewerProps['submission']['currentAttempt']['proofMimeType']);

        $this->actingAs($reviewerUser)
            ->get($expectedRecoveredUrl)
            ->assertOk();
    }

    public function test_matrix_15_staff_member_detail_surfaces_per_obligation_settlement_status_and_authorized_proof_drilldown(): void
    {
        Storage::fake('payment_proofs');

        $classification = MembershipClassification::activeDefault();
        $member = Member::factory()->create([
            'membership_classification_id' => $classification->id,
            'membership_classification' => $classification->name,
            'standing' => MemberStanding::Active,
        ]);

        $memberUser = User::factory()->create(['member_id' => $member->id, 'activated_at' => CarbonImmutable::now('UTC')]);
        $rosterOnlyStaff = User::factory()->create(['member_id' => null, 'activated_at' => CarbonImmutable::now('UTC')]);
        $rosterOnlyStaff->grantPermission(Permission::BrowseRoster);

        $reviewerStaff = User::factory()->create(['member_id' => null, 'activated_at' => CarbonImmutable::now('UTC')]);
        $reviewerStaff->grantPermission(Permission::BrowseRoster);
        $reviewerStaff->grantPermission(Permission::VerifyPayments);

        $paidObligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'amount_owed' => Money::fromDecimalString('2500.00'),
            'original_amount_owed' => Money::fromDecimalString('2500.00'),
            'status' => ObligationStatus::Active,
        ]);

        $awaitingObligation = Obligation::factory()->historicalBalance()->create([
            'member_id' => $member->id,
            'amount_owed' => Money::fromDecimalString('1800.00'),
            'original_amount_owed' => Money::fromDecimalString('1800.00'),
            'status' => ObligationStatus::Active,
        ]);

        $paidSubmission = PaymentSubmission::query()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_by_role' => PaymentSubmitterRole::Member,
            'status' => PaymentSubmissionStatus::Confirmed,
            'submitted_amount' => Money::fromDecimalString('2500.00'),
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $paidSubmission->id,
            'obligation_id' => $paidObligation->id,
        ]);
        $paidAttempt = PaymentReviewAttempt::query()->create([
            'payment_submission_id' => $paidSubmission->id,
            'attempt_number' => 1,
            'is_current' => true,
            'submitted_by_user_id' => $memberUser->id,
            'submitted_by_role' => PaymentSubmitterRole::Member,
            'submitted_amount' => Money::fromDecimalString('2500.00'),
            'claimed_obligations_snapshot' => [[
                'obligationId' => (string) $paidObligation->id,
                'title' => 'Synthetic Paid Dues',
                'obligationKind' => ObligationKind::AnnualDues->value,
                'fiscalYearLabel' => '2025-2026',
                'coveredPeriodLabel' => 'FY 2025-2026',
                'amountOwed' => '2500.00',
            ]],
            'submitted_at' => CarbonImmutable::now('UTC'),
            'submitted_date_unknown' => false,
            'proof_file_missing' => true,
            'decision' => PaymentReviewDecision::Approved,
            'decided_by_user_id' => $reviewerStaff->id,
            'decided_at' => CarbonImmutable::now('UTC'),
        ]);
        $confirmedPayment = ConfirmedPayment::query()->create([
            'member_id' => $member->id,
            'payment_submission_id' => $paidSubmission->id,
            'payment_review_attempt_id' => $paidAttempt->id,
            'approved_by_user_id' => $reviewerStaff->id,
            'confirmed_amount' => Money::fromDecimalString('2500.00'),
            'approved_at' => CarbonImmutable::now('UTC'),
            'approval_date_unknown' => false,
        ]);
        PaymentAllocation::query()->create([
            'confirmed_payment_id' => $confirmedPayment->id,
            'obligation_id' => $paidObligation->id,
            'allocated_amount' => Money::fromDecimalString('2500.00'),
        ]);

        $proofBytes = "\x89PNG\r\n\x1a\n".str_repeat('Z', 32);
        Storage::disk('payment_proofs')->put('proofs/awaiting-15.png', $proofBytes);

        $awaitingSubmission = PaymentSubmission::query()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_by_role' => PaymentSubmitterRole::Member,
            'status' => PaymentSubmissionStatus::AwaitingReview,
            'submitted_amount' => Money::fromDecimalString('1800.00'),
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $awaitingSubmission->id,
            'obligation_id' => $awaitingObligation->id,
        ]);
        $awaitingAttempt = PaymentReviewAttempt::query()->create([
            'payment_submission_id' => $awaitingSubmission->id,
            'attempt_number' => 1,
            'is_current' => true,
            'submitted_by_user_id' => $memberUser->id,
            'submitted_by_role' => PaymentSubmitterRole::Member,
            'submitted_amount' => Money::fromDecimalString('1800.00'),
            'claimed_obligations_snapshot' => [[
                'obligationId' => (string) $awaitingObligation->id,
                'title' => 'Synthetic Historical Balance',
                'obligationKind' => ObligationKind::HistoricalBalance->value,
                'fiscalYearLabel' => null,
                'coveredPeriodLabel' => 'Prior Balance',
                'amountOwed' => '1800.00',
            ]],
            'submitted_at' => CarbonImmutable::now('UTC'),
            'submitted_date_unknown' => false,
            'proof_disk' => 'payment_proofs',
            'proof_storage_key' => 'proofs/awaiting-15.png',
            'proof_mime_type' => 'image/png',
            'proof_size_bytes' => strlen($proofBytes),
            'proof_sha256' => hash('sha256', $proofBytes),
            'proof_file_missing' => false,
            'decision' => PaymentReviewDecision::Pending,
        ]);

        $reviewerDetailProps = $this->actingAs($reviewerStaff)
            ->get(route('staff.members.show', ['member' => $member->id]))
            ->assertOk()
            ->viewData('page')['props'];

        $byId = collect($reviewerDetailProps['obligations'])->keyBy('id');

        $paidRow = $byId->get((string) $paidObligation->id);
        $this->assertSame('paid', $paidRow['settlementStatus']);
        $this->assertSame((string) $confirmedPayment->id, $paidRow['confirmedAllocation']['confirmedPaymentId']);
        $this->assertFalse($paidRow['canReviseOrVoid']);

        $awaitingRow = $byId->get((string) $awaitingObligation->id);
        $this->assertSame('awaiting_review', $awaitingRow['settlementStatus']);
        $this->assertSame(
            route('staff.finance.verifications.show', ['submission' => $awaitingSubmission->id]),
            $awaitingRow['latestSubmission']['verificationUrl'],
        );
        $this->assertSame(
            route('payment-proofs.show', ['attempt' => $awaitingAttempt->id]),
            $awaitingRow['latestSubmission']['proofUrl'],
        );
        $this->assertFalse($awaitingRow['canReviseOrVoid']);

        $rosterOnlyProps = $this->actingAs($rosterOnlyStaff)
            ->get(route('staff.members.show', ['member' => $member->id]))
            ->assertOk()
            ->viewData('page')['props'];
        $rosterAwaitingRow = collect($rosterOnlyProps['obligations'])->firstWhere('id', (string) $awaitingObligation->id);
        $this->assertSame('awaiting_review', $rosterAwaitingRow['settlementStatus']);
        $this->assertNull($rosterAwaitingRow['latestSubmission']['verificationUrl']);
        $this->assertNull($rosterAwaitingRow['latestSubmission']['proofUrl']);
    }
}
