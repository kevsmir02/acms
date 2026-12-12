<?php

namespace App\Actions\Accounts;

use App\Enums\AccountContactChannelOwnership;
use App\Enums\AccountRecoveryRequestReason;
use App\Enums\AccountVerificationDecisionStatus;
use App\Enums\AccountVerificationHandlingMode;
use App\Models\AccountVerificationDecision;
use App\Models\Member;
use App\Models\User;
use App\Support\Accounts\AccountRecoveryRequestOutcome;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class RequestAccountRecovery
{
    public function execute(string $email): AccountRecoveryRequestOutcome
    {
        $normalizedEmail = Str::lower(trim($email));
        $outcome = $this->evaluate($normalizedEmail);

        Log::info('member.account_recovery.request_received', [
            'routed_to_assisted_handling' => $outcome->routedToAssistedHandling,
            'reason' => $outcome->reason->value,
        ]);

        return $outcome;
    }

    private function evaluate(string $normalizedEmail): AccountRecoveryRequestOutcome
    {
        if ($normalizedEmail === '') {
            return new AccountRecoveryRequestOutcome(
                routedToAssistedHandling: true,
                reason: AccountRecoveryRequestReason::UnknownContact,
            );
        }

        $user = User::query()
            ->where('email', $normalizedEmail)
            ->first();

        if ($user === null) {
            return new AccountRecoveryRequestOutcome(
                routedToAssistedHandling: true,
                reason: AccountRecoveryRequestReason::UnknownContact,
            );
        }

        if ($user->hasAnyStaffPermission()) {
            return new AccountRecoveryRequestOutcome(
                routedToAssistedHandling: true,
                reason: AccountRecoveryRequestReason::PrivilegedAccountRequiresSeparateAuthority,
            );
        }

        if ($user->member_id === null) {
            return new AccountRecoveryRequestOutcome(
                routedToAssistedHandling: true,
                reason: AccountRecoveryRequestReason::UnlinkedAccount,
            );
        }

        if (! $user->isActivated()) {
            return new AccountRecoveryRequestOutcome(
                routedToAssistedHandling: true,
                reason: AccountRecoveryRequestReason::AccountNotActivated,
            );
        }

        $member = Member::query()
            ->select(['id', 'standing'])
            ->find($user->member_id);

        if ($member === null || ! $member->standing->allowsSignIn()) {
            return new AccountRecoveryRequestOutcome(
                routedToAssistedHandling: true,
                reason: AccountRecoveryRequestReason::ClosedMembership,
            );
        }

        $emailSharedWithOtherMember = Member::query()
            ->whereRaw('LOWER(BTRIM(contact_email)) = ?', [$normalizedEmail])
            ->where('id', '!=', $member->id)
            ->exists();

        if ($emailSharedWithOtherMember) {
            return new AccountRecoveryRequestOutcome(
                routedToAssistedHandling: true,
                reason: AccountRecoveryRequestReason::SharedContactChannel,
            );
        }

        $latestDecisionForEmail = AccountVerificationDecision::query()
            ->where('member_id', $member->id)
            ->where('target_email', $normalizedEmail)
            ->orderByDesc('decided_at')
            ->orderByDesc('id')
            ->first();

        if (
            $latestDecisionForEmail === null
            || $latestDecisionForEmail->handling_mode !== AccountVerificationHandlingMode::SelfService
            || $latestDecisionForEmail->channel_ownership !== AccountContactChannelOwnership::VerifiedMemberOwned
            || ! in_array($latestDecisionForEmail->status, [
                AccountVerificationDecisionStatus::Approved,
                AccountVerificationDecisionStatus::Consumed,
            ], true)
        ) {
            return new AccountRecoveryRequestOutcome(
                routedToAssistedHandling: true,
                reason: AccountRecoveryRequestReason::UnverifiedOrThirdPartyChannel,
            );
        }

        return new AccountRecoveryRequestOutcome(
            routedToAssistedHandling: false,
            reason: AccountRecoveryRequestReason::EligibleVerifiedBinding,
        );
    }
}
