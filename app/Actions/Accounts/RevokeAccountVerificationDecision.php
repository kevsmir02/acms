<?php

namespace App\Actions\Accounts;

use App\Enums\AccountVerificationDecisionStatus;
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
    ): AccountVerificationDecision {
        $trimmedReason = $reason !== null && trim($reason) !== ''
            ? trim($reason)
            : 'Revoked by authorized staff.';

        /** @var AccountVerificationDecision $revokedDecision */
        $revokedDecision = DB::transaction(static function () use ($actor, $member, $decision, $trimmedReason): AccountVerificationDecision {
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
                || $lockedDecision->purpose !== AccountVerificationPurpose::AccountActivation
            ) {
                throw ValidationException::withMessages([
                    'activation' => 'The selected verification decision does not belong to this member activation workflow.',
                ]);
            }

            if ($lockedDecision->status !== AccountVerificationDecisionStatus::Approved) {
                throw ValidationException::withMessages([
                    'activation' => 'Only an active approved activation decision can be revoked.',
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

            MemberAdminEvent::query()->create([
                'actor_user_id' => $actor->id,
                'member_id' => $lockedMember->id,
                'event_type' => MemberAdminEventType::AccountActivationRevoked,
                'occurred_at' => $now,
                'changed_fields' => ['account_activation'],
                'external_approval_reference' => $lockedDecision->evidence_reference,
            ]);

            return $lockedDecision;
        });

        Log::info('member.account_activation.revoked', [
            'actor_user_id' => $actor->id,
            'member_id' => $member->id,
            'decision_id' => $revokedDecision->id,
        ]);

        return $revokedDecision;
    }
}
