<?php

namespace App\Http\Controllers;

use App\Actions\Finance\ReplacePaymentProof;
use App\Actions\Finance\SubmitPaymentProof;
use App\Contracts\Finance\ObligationSettlementGuard;
use App\Enums\ObligationStatus;
use App\Enums\PaymentSubmitterRole;
use App\Enums\Permission;
use App\Http\Presenters\MemberObligationPresenter;
use App\Http\Requests\ReplaceStaffPaymentSubmissionRequest;
use App\Http\Requests\StoreStaffPaymentSubmissionRequest;
use App\Models\Member;
use App\Models\Obligation;
use App\Models\PaymentSubmission;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class StaffPaymentSubmissionController
{
    public function index(
        Request $request,
        ObligationSettlementGuard $settlementGuard,
    ): Response {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('submitOnBehalf', PaymentSubmission::class);

        $canBrowseRoster = $user->hasPermission(Permission::BrowseRoster);

        $memberOptions = Member::query()
            ->with('classification:id,name')
            ->select([
                'id',
                'first_name',
                'middle_name',
                'last_name',
                'pma_number',
                'prc_number',
                'membership_classification_id',
                'membership_classification',
                'standing',
            ])
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->orderBy('middle_name')
            ->orderBy('id')
            ->get();

        $rawMemberParam = $request->query('member');
        $requestedMemberId = is_string($rawMemberParam)
            ? filter_var($rawMemberParam, FILTER_VALIDATE_INT)
            : false;

        $selectedMember = $requestedMemberId !== false && $requestedMemberId > 0
            ? $memberOptions->firstWhere('id', $requestedMemberId)
            : null;

        $presentedMember = null;

        if ($selectedMember instanceof Member) {
            $activeObligations = Obligation::query()
                ->with([
                    'fiscalYear:id,label,starts_on,ends_on',
                    'balanceDefinition:id,title',
                    'paymentAllocation.confirmedPayment',
                ])
                ->where('member_id', $selectedMember->id)
                ->where('status', ObligationStatus::Active->value)
                ->orderByDesc('assigned_at')
                ->orderByDesc('id')
                ->get();

            $submissions = PaymentSubmission::query()
                ->with([
                    'currentAttempt.submittedBy:id,email',
                    'currentAttempt.decidedBy:id,email',
                    'currentAttempt.paymentSubmission:id,member_id',
                    'currentAttempt.recoveredLegacyMediaArtifacts.ownerMember:id,standing',
                    'attempts.submittedBy:id,email',
                    'attempts.decidedBy:id,email',
                    'attempts.paymentSubmission:id,member_id',
                    'attempts.recoveredLegacyMediaArtifacts.ownerMember:id,standing',
                    'obligationLinks:id,payment_submission_id,obligation_id',
                    'confirmedPayment.allocations.obligation.fiscalYear:id,label',
                    'confirmedPayment.allocations.obligation.balanceDefinition:id,title',
                    'confirmedPayment.allocationCorrections.actor:id,email',
                    'confirmedPaymentTransfer.confirmedPayment.allocations.obligation.fiscalYear:id,label',
                    'confirmedPaymentTransfer.confirmedPayment.allocations.obligation.balanceDefinition:id,title',
                    'confirmedPaymentTransfer.confirmedPayment.allocationCorrections.actor:id,email',
                ])
                ->where('member_id', $selectedMember->id)
                ->orderByDesc('id')
                ->get();

            $presentedMember = MemberObligationPresenter::page(
                $selectedMember,
                $activeObligations,
                $submissions,
                $settlementGuard,
                includeAttemptHistory: true,
                viewer: $user,
            );
        }

        return Inertia::render('staff/finance/payment-submissions/index', [
            'memberOptions' => $memberOptions
                ->map(static fn (Member $member): array => [
                    'id' => (string) $member->id,
                    'fullName' => $member->fullName(),
                    'pmaNumber' => $member->pma_number,
                    'prcNumber' => $canBrowseRoster ? $member->prc_number : null,
                    'membershipClassification' => $member->membershipClassificationLabel(),
                ])
                ->values()
                ->all(),
            'selectedMemberId' => $selectedMember instanceof Member ? (string) $selectedMember->id : null,
            'selectedMember' => $presentedMember,
        ]);
    }

    public function store(
        StoreStaffPaymentSubmissionRequest $request,
        int $member,
        SubmitPaymentProof $submitPaymentProof,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('submitOnBehalf', PaymentSubmission::class);

        $record = Member::query()->findOrFail($member);

        Gate::forUser($user)->authorize('submitPaymentOnBehalf', $record);

        $submitPaymentProof->execute(
            $user,
            $record,
            PaymentSubmitterRole::StaffOnBehalf,
            $request->submittedAmount(),
            $request->transferDate(),
            $request->obligationIds(),
            $request->proofFile(),
            $request->additionalTransferForSubmissionId(),
        );

        $statusMessage = $request->additionalTransferForSubmissionId() !== null
            ? 'Additional transfer proof has been submitted on behalf of the member for review.'
            : 'Payment proof has been submitted on behalf of the member for review.';

        return redirect()
            ->route('staff.finance.payment-submissions.index', ['member' => $record->id])
            ->with('status', $statusMessage);
    }

    public function replace(
        ReplaceStaffPaymentSubmissionRequest $request,
        int $submission,
        ReplacePaymentProof $replacePaymentProof,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('submitOnBehalf', PaymentSubmission::class);

        $record = PaymentSubmission::query()->findOrFail($submission);

        Gate::forUser($user)->authorize('replaceOnBehalf', $record);

        $replacePaymentProof->execute(
            $user,
            $record,
            PaymentSubmitterRole::StaffOnBehalf,
            $request->submittedAmount(),
            $request->transferDate(),
            $request->proofFile(),
            $request->obligationIds(),
        );

        return redirect()
            ->route('staff.finance.payment-submissions.index', ['member' => $record->member_id])
            ->with('status', 'Replacement payment proof has been submitted on behalf of the member for review.');
    }
}
