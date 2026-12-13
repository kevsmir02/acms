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
use App\Support\Accounts\AccountActivationAuthorizationResult;
use App\Support\Accounts\AccountActivationGateGuard;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthorizeMemberAccountActivation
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
    ): AccountActivationAuthorizationResult {
        $isSynthetic = $this->gateGuard->assertCanIssue($member->getConnectionName());

        $normalizedEmail = Str::lower(trim($targetEmail));
        $trimmedEvidence = trim($evidenceReference);
        $effectiveTtl = max(5, $ttlMinutes ?? (int) config('acms.account_activation.token_ttl_minutes', 60));

        if (! $channelOwnership->isPermittedForSelfService()) {
            throw ValidationException::withMessages([
                'channel_ownership' => 'Only an independently verified member-owned contact channel may be bound for account activation. Unverified, shared, or secretary-/third-party-managed contacts cannot grant self-service access.',
            ]);
        }

        if ($trimmedEvidence === '') {
            throw ValidationException::withMessages([
                'evidence_reference' => 'Provide a minimal verification evidence reference before issuing an activation handoff.',
            ]);
        }

        /** @var AccountActivationAuthorizationResult $result */
        $result = DB::transaction(static function () use (
            $actor,
            $member,
            $normalizedEmail,
            $channelOwnership,
            $trimmedEvidence,
            $effectiveTtl,
            $isSynthetic,
        ): AccountActivationAuthorizationResult {
            $lockedMember = Member::query()
                ->whereKey($member->getKey())
                ->orderBy('id')
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedMember->standing->isClosed()) {
                throw ValidationException::withMessages([
                    'activation' => 'Account activation cannot be authorized for a closed (deceased) membership record.',
                ]);
            }

            $existingAccount = User::query()
                ->where('member_id', $lockedMember->id)
                ->lockForUpdate()
                ->first();

            if ($existingAccount !== null && $existingAccount->isActivated()) {
                throw ValidationException::withMessages([
                    'activation' => 'This member already has an activated Sign-in account.',
                ]);
            }

            $emailOwnedByOtherUser = User::query()
                ->where('email', $normalizedEmail)
                ->where(static function (Builder $query) use ($lockedMember): void {
                    $query->whereNull('member_id')
                        ->orWhere('member_id', '!=', $lockedMember->id);
                })
                ->exists();

            if ($emailOwnedByOtherUser) {
                throw ValidationException::withMessages([
                    'target_email' => 'This sign-in email address is already assigned to another Sign-in account.',
                ]);
            }

            $emailSharedWithOtherMember = Member::query()
                ->whereRaw('LOWER(BTRIM(contact_email)) = ?', [$normalizedEmail])
                ->where('id', '!=', $lockedMember->id)
                ->exists();

            if ($emailSharedWithOtherMember) {
                throw ValidationException::withMessages([
                    'target_email' => 'This email address is recorded on another member profile and cannot be bound as an exclusive member-owned activation channel.',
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
                ->where('purpose', AccountVerificationPurpose::AccountActivation->value)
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
                        'revocation_reason' => 'Superseded by a newer activation verification decision.',
                    ]);
                }
            }

            $decision = AccountVerificationDecision::query()->create([
                'member_id' => $lockedMember->id,
                'actor_user_id' => $actor->id,
                'purpose' => AccountVerificationPurpose::AccountActivation,
                'permitted_use' => AccountVerificationPermittedUse::SinglePasswordSetup,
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
                'purpose' => AccountVerificationPurpose::AccountActivation,
                'permitted_use' => AccountVerificationPermittedUse::SinglePasswordSetup,
                'target_email' => $normalizedEmail,
                'token_hash' => $tokenHash,
                'issued_at' => $now,
                'expires_at' => $expiresAt,
            ]);

            MemberAdminEvent::query()->create([
                'actor_user_id' => $actor->id,
                'member_id' => $lockedMember->id,
                'event_type' => MemberAdminEventType::AccountActivationAuthorized,
                'occurred_at' => $now,
                'changed_fields' => ['account_activation'],
                'external_approval_reference' => $trimmedEvidence,
            ]);

            return new AccountActivationAuthorizationResult(
                decision: $decision,
                handoffToken: $handoffToken,
                rawToken: $rawToken,
            );
        });

        Log::info('member.account_activation.authorized', [
            'actor_user_id' => $actor->id,
            'member_id' => $member->id,
            'decision_id' => $result->decision->id,
            'is_synthetic' => $result->decision->is_synthetic,
        ]);

        return $result;
    }
}
