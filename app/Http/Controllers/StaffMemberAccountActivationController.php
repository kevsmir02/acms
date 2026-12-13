<?php

namespace App\Http\Controllers;

use App\Actions\Accounts\AuthorizeMemberAccountActivation;
use App\Actions\Accounts\RevokeAccountVerificationDecision;
use App\Enums\AccountContactChannelOwnership;
use App\Enums\Permission;
use App\Http\Requests\AuthorizeMemberAccountActivationRequest;
use App\Http\Requests\RevokeAccountVerificationDecisionRequest;
use App\Models\AccountVerificationDecision;
use App\Models\Member;
use App\Models\User;
use App\Support\Accounts\AccountActivationGateException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

class StaffMemberAccountActivationController
{
    public function store(
        AuthorizeMemberAccountActivationRequest $request,
        string $member,
        AuthorizeMemberAccountActivation $authorizeActivation,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('provisionSignInAccount', Member::class);

        $record = $this->findMemberOrFail($member);

        Gate::forUser($user)->authorize('provisionSignInAccount', $record);

        /** @var array{target_email: string, channel_ownership: string, evidence_reference: string} $validated */
        $validated = $request->validated();

        try {
            $result = $authorizeActivation->execute(
                actor: $user,
                member: $record,
                targetEmail: $validated['target_email'],
                channelOwnership: AccountContactChannelOwnership::from($validated['channel_ownership']),
                evidenceReference: $validated['evidence_reference'],
            );
        } catch (AccountActivationGateException) {
            abort(403);
        }

        $activationUrl = route('account.activation.show', ['token' => $result->rawToken]);

        return $this->redirectForActor($user, $record)
            ->with('status', 'Verified account activation handoff has been authorized.')
            ->with('account_activation_handoff', [
                'memberId' => (string) $record->id,
                'decisionId' => (string) $result->decision->id,
                'activationUrl' => $activationUrl,
                'targetEmail' => $result->decision->target_email,
                'expiresAt' => $result->decision->expires_at->toIso8601String(),
                'isSynthetic' => $result->decision->is_synthetic,
            ]);
    }

    public function revoke(
        RevokeAccountVerificationDecisionRequest $request,
        string $member,
        string $decision,
        RevokeAccountVerificationDecision $revokeDecision,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('provisionSignInAccount', Member::class);

        $record = $this->findMemberOrFail($member);

        Gate::forUser($user)->authorize('provisionSignInAccount', $record);

        $decisionId = filter_var($decision, FILTER_VALIDATE_INT);

        if ($decisionId === false || $decisionId <= 0) {
            abort(404);
        }

        $verificationDecision = AccountVerificationDecision::query()->findOrFail($decisionId);

        /** @var array{reason?: string|null} $validated */
        $validated = $request->validated();

        $revokeDecision->execute(
            actor: $user,
            member: $record,
            decision: $verificationDecision,
            reason: $validated['reason'] ?? null,
        );

        return $this->redirectForActor($user, $record)
            ->with('status', 'Account activation verification decision has been revoked.');
    }

    private function findMemberOrFail(string $member): Member
    {
        $memberId = filter_var($member, FILTER_VALIDATE_INT);

        if ($memberId === false || $memberId <= 0) {
            abort(404);
        }

        return Member::query()->findOrFail($memberId);
    }

    private function redirectForActor(User $user, Member $member): RedirectResponse
    {
        if ($user->hasPermission(Permission::BrowseRoster)) {
            return redirect()->route('staff.members.show', ['member' => $member->id]);
        }

        if ($user->hasPermission(Permission::ManageMembers)) {
            return redirect()->route('staff.members.edit', ['member' => $member->id]);
        }

        return redirect()->route('home');
    }
}
