<?php

namespace App\Http\Controllers;

use App\Contracts\Finance\ObligationSettlementGuard;
use App\Enums\ObligationStatus;
use App\Http\Presenters\MemberObligationPresenter;
use App\Models\Member;
use App\Models\Obligation;
use App\Models\PaymentSubmission;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class MemberObligationController
{
    public function index(
        Request $request,
        ObligationSettlementGuard $settlementGuard,
    ): Response {
        $user = $request->user();
        $member = $user?->member;

        if ($user === null || ! $member instanceof Member) {
            abort(403);
        }

        Gate::forUser($user)->authorize('viewOwnObligations', $member);

        $member->loadMissing('classification:id,name');

        $activeObligations = Obligation::query()
            ->with([
                'fiscalYear:id,label,starts_on,ends_on',
                'balanceDefinition:id,title',
                'paymentAllocation.confirmedPayment',
            ])
            ->where('member_id', $member->id)
            ->where('status', ObligationStatus::Active->value)
            ->orderByDesc('assigned_at')
            ->orderByDesc('id')
            ->get();

        $submissions = PaymentSubmission::query()
            ->with([
                'currentAttempt.paymentSubmission:id,member_id',
                'currentAttempt.recoveredLegacyMediaArtifacts.ownerMember:id,standing',
                'obligationLinks:id,payment_submission_id,obligation_id',
                'confirmedPayment.allocations.obligation.fiscalYear:id,label',
                'confirmedPayment.allocations.obligation.balanceDefinition:id,title',
                'confirmedPayment.allocationCorrections.actor:id,email',
                'confirmedPaymentTransfer.confirmedPayment.allocations.obligation.fiscalYear:id,label',
                'confirmedPaymentTransfer.confirmedPayment.allocations.obligation.balanceDefinition:id,title',
                'confirmedPaymentTransfer.confirmedPayment.allocationCorrections.actor:id,email',
            ])
            ->where('member_id', $member->id)
            ->orderByDesc('id')
            ->get();

        return Inertia::render(
            'member/obligations',
            MemberObligationPresenter::page(
                $member,
                $activeObligations,
                $submissions,
                $settlementGuard,
                viewer: $user,
            ),
        );
    }
}
