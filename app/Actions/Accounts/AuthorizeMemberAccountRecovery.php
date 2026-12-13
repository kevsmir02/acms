<?php

namespace App\Actions\Accounts;

use App\Enums\AccountContactChannelOwnership;
use App\Enums\AccountVerificationDecisionStatus;
use App\Enums\AccountVerificationPermittedUse;
use App\Enums\AccountVerificationPurpose;
use App\Enums\MemberAdminEventType;
use App\Models\AccountHandoffToken;
use App\Models\AccountVerificationDecision;
use App\Models\Member;
use App\Models\MemberAdminEvent;
use App\Models\User;
use App\Support\Accounts\AccountActivationGateGuard;
use App\Support\Accounts\AccountRecoveryAuthorizationResult;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthorizeMemberAccountRecovery
{
    public function __construct(
        private readonly AccountActivationGateGuard $gateGuard,
    ) {}

    public function execute(
        User $actor,
        Member $member,
        string $targetEmail,
        AccountContactChannelOwnership $channelOwnership,
        string $evidenceReference,
        ?int $ttlMinutes = null,
    ): AccountRecoveryAuthorizationResult {
        $isSynthetic = $this->gateGuard->assertCanIssue($member->getConnectionName());

        $normalizedEmail = Str::lower(trim($targetEmail));
        $trimmedEvidence = trim($evidenceReference);
        $effectiveTtl = max(5, $ttlMinutes ?? (int) config('acms.account_recovery.token_ttl_minutes', 60));

        if (! $channelOwnership->isPermittedForSelfService()) {
            throw ValidationException::withMessages([
                'channel_ownership' => 'Only an independently verified member-owned contact channel may be used for account recovery. Unverified, shared, or secretary-/third-party-managed contacts must remain in assisted handling.',
            ]);
        }

        if ($trimmedEvidence === '') {
            throw ValidationException::withMessages([
                'evidence_reference' => 'Provide a minimal verification evidence reference before issuing a recovery handoff.',
            ]);
        }

        /** @var AccountRecoveryAuthorizationResult $result */
        $result = DB::transaction(static function () use (
            $actor,
            $member,
            $normalizedEmail,
            $channelOwnership,
            $trimmedEvidence,
            $effectiveTtl,
            $isSynthetic,
        ): AccountRecoveryAuthorizationResult {
            $lockedMember = Member::query()
                ->whereKey($member->getKey())
                ->orderBy('id')
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedMember->standing->isClosed()) {
                throw ValidationException::withMessages([
                    'recovery' => 'Account recovery cannot be authorized for a closed (deceased) membership record.',
                ]);
            }

            $existingAccount = User::query()
                ->where('member_id', $lockedMember->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->first();

            if ($existingAccount === null) {
                throw ValidationException::withMessages([
                    'recovery' => 'This member does not have a linked Sign-in account. Use verified account activation instead of account recovery.',
                ]);
            }

            if (! $existingAccount->isActivated()) {
                throw ValidationException::withMessages([
                    'recovery' => 'This member’s Sign-in account has not been activated yet. Use verified account activation instead of account recovery.',
                ]);
            }

            if ($existingAccount->hasAnyStaffPermission()) {
                throw ValidationException::withMessages([
                    'recovery' => 'Account recovery for a privileged Sign-in account holding staff permissions is blocked pending separate GATE-05 privileged recovery authority. Standard member recovery cannot infer privileged recovery authority.',
                ]);
            }

            $boundEmail = Str::lower(trim($existingAccount->email));

            if ($normalizedEmail !== $boundEmail) {
                throw ValidationException::withMessages([
                    'target_email' => 'Account recovery must target the member’s existing bound Sign-in email address. Changing a Sign-in email binding is not permitted through recovery.',
                ]);
            }

            $emailSharedWithOtherMember = Member::query()
                ->whereRaw('LOWER(BTRIM(contact_email)) = ?', [$normalizedEmail])
                ->where('id', '!=', $lockedMember->id)
                ->exists();

            if ($emailSharedWithOtherMember) {
                throw ValidationException::withMessages([
                    'target_email' => 'This email address is recorded on another member profile and cannot be used as an exclusive member-owned recovery channel.',
                ]);
            }

            $emailActivelyBoundToOtherMember = AccountVerificationDecision::query()
                ->where('target_email', $normalizedEmail)
                ->where('status', AccountVerificationDecisionStatus::Approved->value)
                ->where('member_id', '!=', $lockedMember->id)
                ->exists();

            if ($emailActivelyBoundToOtherMember) {
                throw ValidationException::withMessages([
                    'target_email' => 'This email address already has an active verification binding for another member.',
                ]);
            }

            $now = CarbonImmutable::now('UTC');
            $expiresAt = $now->addMinutes($effectiveTtl);

            $priorDecisions = AccountVerificationDecision::query()
                ->where('member_id', $lockedMember->id)
                ->where('purpose', AccountVerificationPurpose::AccountRecovery->value)
                ->where('status', AccountVerificationDecisionStatus::Approved->value)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($priorDecisions->isNotEmpty()) {
                $priorDecisionIds = $priorDecisions->pluck('id')->all();

                AccountHandoffToken::query()
                    ->whereIn('verification_decision_id', $priorDecisionIds)
                    ->whereNull('redeemed_at')
                    ->whereNull('revoked_at')
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->update(['revoked_at' => $now]);

                foreach ($priorDecisions as $priorDecision) {
                    $priorDecision->update([
                        'status' => AccountVerificationDecisionStatus::Superseded,
                        'revoked_at' => $now,
                        'revoked_by_user_id' => $actor->id,
                        'revocation_reason' => 'Superseded by a newer recovery verification decision.',
                    ]);
                }
            }

            $decision = AccountVerificationDecision::query()->create([
                'member_id' => $lockedMember->id,
                'actor_user_id' => $actor->id,
                'purpose' => AccountVerificationPurpose::AccountRecovery,
                'permitted_use' => AccountVerificationPermittedUse::SinglePasswordReset,
                'target_email' => $normalizedEmail,
                'channel_ownership' => $channelOwnership,
                'status' => AccountVerificationDecisionStatus::Approved,
                'evidence_reference' => $trimmedEvidence,
                'is_synthetic' => $isSynthetic,
                'max_uses' => 1,
                'uses_count' => 0,
                'decided_at' => $now,
                'expires_at' => $expiresAt,
            ]);

            $rawToken = bin2hex(random_bytes(32));
            $tokenHash = AccountHandoffToken::hashRawToken($rawToken);

            $handoffToken = AccountHandoffToken::query()->create([
                'verification_decision_id' => $decision->id,
                'member_id' => $lockedMember->id,
                'purpose' => AccountVerificationPurpose::AccountRecovery,
                'permitted_use' => AccountVerificationPermittedUse::SinglePasswordReset,
                'target_email' => $normalizedEmail,
                'token_hash' => $tokenHash,
                'issued_at' => $now,
                'expires_at' => $expiresAt,
            ]);

            MemberAdminEvent::query()->create([
                'actor_user_id' => $actor->id,
                'member_id' => $lockedMember->id,
                'event_type' => MemberAdminEventType::AccountRecoveryAuthorized,
                'occurred_at' => $now,
                'changed_fields' => ['account_recovery'],
                'external_approval_reference' => $trimmedEvidence,
            ]);

            return new AccountRecoveryAuthorizationResult(
                decision: $decision,
                handoffToken: $handoffToken,
                rawToken: $rawToken,
            );
        });

        Log::info('member.account_recovery.authorized', [
            'actor_user_id' => $actor->id,
            'member_id' => $member->id,
            'decision_id' => $result->decision->id,
            'is_synthetic' => $result->decision->is_synthetic,
        ]);

        return $result;
    }
}
