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
            ])
            ->where('member_id', $member->id)
            ->where('status', ObligationStatus::Active->value)
            ->orderByDesc('assigned_at')
            ->orderByDesc('id')
            ->get();

        $submissions = PaymentSubmission::query()
            ->with([
                'currentAttempt',
                'obligationLinks:id,payment_submission_id,obligation_id',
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
            ),
        );
    }
}
