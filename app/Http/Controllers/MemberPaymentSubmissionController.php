<?php

namespace App\Http\Controllers;

use App\Actions\Finance\ReplacePaymentProof;
use App\Actions\Finance\SubmitPaymentProof;
use App\Enums\PaymentSubmitterRole;
use App\Http\Requests\ReplacePaymentSubmissionRequest;
use App\Http\Requests\StorePaymentSubmissionRequest;
use App\Models\Member;
use App\Models\PaymentSubmission;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

class MemberPaymentSubmissionController
{
    public function store(
        StorePaymentSubmissionRequest $request,
        SubmitPaymentProof $submitPaymentProof,
    ): RedirectResponse {
        $user = $request->user();
        $member = $user?->member;

        if ($user === null || ! $member instanceof Member) {
            abort(403);
        }

        Gate::forUser($user)->authorize('submitOwnPaymentProof', $member);

        $submitPaymentProof->execute(
            $user,
            $member,
            PaymentSubmitterRole::Member,
            $request->submittedAmount(),
            $request->transferDate(),
            $request->obligationIds(),
            $request->proofFile(),
            $request->additionalTransferForSubmissionId(),
        );

        $statusMessage = $request->additionalTransferForSubmissionId() !== null
            ? 'Your additional transfer proof has been submitted for review.'
            : 'Your payment proof has been submitted for review.';

        return redirect()
            ->route('member.obligations.index')
            ->with('status', $statusMessage);
    }

    public function replace(
        ReplacePaymentSubmissionRequest $request,
        int $submission,
        ReplacePaymentProof $replacePaymentProof,
    ): RedirectResponse {
        $user = $request->user();
        $member = $user?->member;

        if ($user === null || ! $member instanceof Member) {
            abort(403);
        }

        $record = PaymentSubmission::query()->find($submission);

        if (! $record instanceof PaymentSubmission) {
            abort(403);
        }

        Gate::forUser($user)->authorize('replaceOwn', $record);

        $replacePaymentProof->execute(
            $user,
            $record,
            PaymentSubmitterRole::Member,
            $request->submittedAmount(),
            $request->transferDate(),
            $request->proofFile(),
            $request->obligationIds(),
        );

        return redirect()
            ->route('member.obligations.index')
            ->with('status', 'Your replacement payment proof has been submitted for review.');
    }
}
