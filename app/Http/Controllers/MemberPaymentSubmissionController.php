<?php

namespace App\Http\Controllers;

use App\Actions\Finance\SubmitPaymentProof;
use App\Enums\PaymentSubmitterRole;
use App\Http\Requests\StorePaymentSubmissionRequest;
use App\Models\Member;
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
        );

        return redirect()
            ->route('member.obligations.index')
            ->with('status', 'Your payment proof has been submitted for review.');
    }
}
