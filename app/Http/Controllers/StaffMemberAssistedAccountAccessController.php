<?php

namespace App\Http\Controllers;

use App\Actions\Accounts\AuthorizeAssistedAccountAccess;
use App\Actions\Accounts\RevokeAccountVerificationDecision;
use App\Enums\AccountAssistedVerificationMethod;
use App\Enums\AccountChannelFailureReason;
use App\Enums\AccountVerificationHandlingMode;
use App\Enums\AccountVerificationPurpose;
use App\Enums\Permission;
use App\Http\Requests\AuthorizeAssistedAccountAccessRequest;
use App\Http\Requests\RevokeAssistedAccountAccessRequest;
use App\Models\AccountVerificationDecision;
use App\Models\Member;
use App\Models\User;
use App\Support\Accounts\AccountActivationGateException;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

class StaffMemberAssistedAccountAccessController
{
    public function store(
        AuthorizeAssistedAccountAccessRequest $request,
        string $member,
        AuthorizeAssistedAccountAccess $authorizeAssistedAccess,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('assistAccountAccess', Member::class);

        $record = $this->findMemberOrFail($member);

        Gate::forUser($user)->authorize('assistAccountAccess', $record);

        /** @var array{
         *     purpose: string,
         *     confirmed_member_id: int|string,
         *     target_email: string,
         *     channel_failure_reason: string,
         *     verification_method: string,
         *     evidence_reference: string,
         *     evidence_verified_at: string,
         * } $validated
         */
        $validated = $request->validated();

        $purpose = AccountVerificationPurpose::from($validated['purpose']);
        $channelFailureReason = AccountChannelFailureReason::from($validated['channel_failure_reason']);
        $verificationMethod = AccountAssistedVerificationMethod::from($validated['verification_method']);
        $evidenceVerifiedAt = CarbonImmutable::parse($validated['evidence_verified_at'], 'Asia/Manila')->utc();

        try {
            $result = $authorizeAssistedAccess->execute(
                actor: $user,
                member: $record,
                confirmedMemberId: (int) $validated['confirmed_member_id'],
                purpose: $purpose,
                targetEmail: $validated['target_email'],
                channelFailureReason: $channelFailureReason,
                verificationMethod: $verificationMethod,
                evidenceReference: $validated['evidence_reference'],
                evidenceVerifiedAt: $evidenceVerifiedAt,
            );
        } catch (AccountActivationGateException) {
            abort(403);
        }

        $handoffUrl = $purpose === AccountVerificationPurpose::AccountRecovery
            ? route('account.recovery.show', ['token' => $result->rawToken])
            : route('account.activation.show', ['token' => $result->rawToken]);

        $statusMessage = $purpose === AccountVerificationPurpose::AccountRecovery
            ? 'Assisted account recovery handoff has been authorized.'
            : 'Assisted account activation handoff has been authorized.';

        return $this->redirectForActor($user, $record)
            ->with('status', $statusMessage)
            ->with('assisted_account_access_handoff', [
                'memberId' => (string) $record->id,
                'decisionId' => (string) $result->decision->id,
                'purpose' => $purpose->value,
                'purposeLabel' => $purpose->label(),
                'handoffUrl' => $handoffUrl,
                'targetEmail' => $result->decision->target_email,
                'channelFailureReasonLabel' => $channelFailureReason->label(),
                'verificationMethodLabel' => $verificationMethod->label(),
                'expiresAt' => $result->decision->expires_at->toIso8601String(),
                'isSynthetic' => $result->decision->is_synthetic,
            ]);
    }

    public function revoke(
        RevokeAssistedAccountAccessRequest $request,
        string $member,
        string $decision,
        RevokeAccountVerificationDecision $revokeDecision,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('assistAccountAccess', Member::class);

        $record = $this->findMemberOrFail($member);

        Gate::forUser($user)->authorize('assistAccountAccess', $record);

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
            expectedPurpose: $verificationDecision->purpose,
            expectedHandlingMode: AccountVerificationHandlingMode::Assisted,
        );

        return $this->redirectForActor($user, $record)
            ->with('status', 'Assisted account access handoff has been revoked.');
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
