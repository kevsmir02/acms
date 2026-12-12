<?php

namespace App\Actions\Accounts;

use App\Enums\AccountVerificationDecisionStatus;
use App\Enums\AccountVerificationHandlingMode;
use App\Enums\AccountVerificationPurpose;
use App\Enums\MemberAdminEventType;
use App\Models\AccountHandoffToken;
use App\Models\AccountVerificationDecision;
use App\Models\Member;
use App\Models\MemberAdminEvent;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class RevokeAccountVerificationDecision
{
    public function execute(
        User $actor,
        Member $member,
        AccountVerificationDecision $decision,
        ?string $reason = null,
        AccountVerificationPurpose $expectedPurpose = AccountVerificationPurpose::AccountActivation,
        AccountVerificationHandlingMode $expectedHandlingMode = AccountVerificationHandlingMode::SelfService,
    ): AccountVerificationDecision {
        $trimmedReason = $reason !== null && trim($reason) !== ''
            ? trim($reason)
            : 'Revoked by authorized staff.';

        $isAssisted = $expectedHandlingMode === AccountVerificationHandlingMode::Assisted;

        $errorKey = $isAssisted
            ? 'assisted_access'
            : ($expectedPurpose === AccountVerificationPurpose::AccountRecovery ? 'recovery' : 'activation');

        $workflowLabel = $isAssisted
            ? 'assisted account access'
            : ($expectedPurpose === AccountVerificationPurpose::AccountRecovery ? 'recovery' : 'activation');

        /** @var AccountVerificationDecision $revokedDecision */
        $revokedDecision = DB::transaction(static function () use (
            $actor,
            $member,
            $decision,
            $trimmedReason,
            $expectedPurpose,
            $expectedHandlingMode,
            $isAssisted,
            $errorKey,
            $workflowLabel,
        ): AccountVerificationDecision {
            $lockedMember = Member::query()
                ->whereKey($member->getKey())
                ->orderBy('id')
                ->lockForUpdate()
                ->firstOrFail();

            $lockedDecision = AccountVerificationDecision::query()
                ->whereKey($decision->getKey())
                ->orderBy('id')
                ->lockForUpdate()
                ->firstOrFail();

            if (
                $lockedDecision->member_id !== $lockedMember->id
                || $lockedDecision->purpose !== $expectedPurpose
                || $lockedDecision->handling_mode !== $expectedHandlingMode
            ) {
                throw ValidationException::withMessages([
                    $errorKey => "The selected verification decision does not belong to this member {$workflowLabel} workflow.",
                ]);
            }

            if ($lockedDecision->status !== AccountVerificationDecisionStatus::Approved) {
                throw ValidationException::withMessages([
                    $errorKey => "Only an active approved {$workflowLabel} decision can be revoked.",
                ]);
            }

            $now = CarbonImmutable::now('UTC');

            $lockedToken = AccountHandoffToken::query()
                ->where('verification_decision_id', $lockedDecision->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->first();

            if ($lockedToken !== null && $lockedToken->redeemed_at === null && $lockedToken->revoked_at === null) {
                $lockedToken->update(['revoked_at' => $now]);
            }

            $lockedDecision->update([
                'status' => AccountVerificationDecisionStatus::Revoked,
                'revoked_at' => $now,
                'revoked_by_user_id' => $actor->id,
                'revocation_reason' => $trimmedReason,
            ]);

            $eventType = match ([$isAssisted, $expectedPurpose]) {
                [true, AccountVerificationPurpose::AccountRecovery] => MemberAdminEventType::AssistedAccountRecoveryRevoked,
                [true, AccountVerificationPurpose::AccountActivation] => MemberAdminEventType::AssistedAccountActivationRevoked,
                [false, AccountVerificationPurpose::AccountRecovery] => MemberAdminEventType::AccountRecoveryRevoked,
                default => MemberAdminEventType::AccountActivationRevoked,
            };

            $changedField = match ([$isAssisted, $expectedPurpose]) {
                [true, AccountVerificationPurpose::AccountRecovery] => 'assisted_account_recovery',
                [true, AccountVerificationPurpose::AccountActivation] => 'assisted_account_activation',
                [false, AccountVerificationPurpose::AccountRecovery] => 'account_recovery',
                default => 'account_activation',
            };

            MemberAdminEvent::query()->create([
                'actor_user_id' => $actor->id,
                'member_id' => $lockedMember->id,
                'event_type' => $eventType,
                'occurred_at' => $now,
                'changed_fields' => [$changedField],
                'external_approval_reference' => $lockedDecision->evidence_reference,
                'change_reason' => $isAssisted ? $trimmedReason : null,
            ]);

            return $lockedDecision;
        });

        Log::info(
            $isAssisted
                ? 'member.assisted_account_access.revoked'
                : ($expectedPurpose === AccountVerificationPurpose::AccountRecovery
                    ? 'member.account_recovery.revoked'
                    : 'member.account_activation.revoked'),
            [
                'actor_user_id' => $actor->id,
                'member_id' => $member->id,
                'decision_id' => $revokedDecision->id,
                'handling_mode' => $expectedHandlingMode->value,
            ],
        );

        return $revokedDecision;
    }
}
