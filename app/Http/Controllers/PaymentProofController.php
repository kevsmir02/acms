<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Models\PaymentReviewAttempt;
use App\Support\Finance\PaymentProofStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PaymentProofController
{
    public function show(
        Request $request,
        int $attempt,
        PaymentProofStorage $proofStorage,
    ): StreamedResponse {
        $user = $request->user();

        if ($user === null || ! $user->isActivated()) {
            abort(403);
        }

        $isAuthorizedStaff = $user->hasPermission(Permission::VerifyPayments)
            || $user->hasPermission(Permission::CorrectPaidAllocations)
            || $user->hasPermission(Permission::SubmitPaymentsOnBehalf);

        if (! $isAuthorizedStaff && $user->member_id === null) {
            abort(403);
        }

        $attemptModel = PaymentReviewAttempt::query()
            ->with('paymentSubmission:id,member_id')
            ->find($attempt);

        if (! $attemptModel instanceof PaymentReviewAttempt) {
            abort($isAuthorizedStaff ? 404 : 403);
        }

        Gate::forUser($user)->authorize('viewProof', $attemptModel);

        return $proofStorage->streamResponse($attemptModel);
    }
}
