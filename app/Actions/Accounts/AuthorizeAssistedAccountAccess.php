<?php

namespace App\Actions\Accounts;

use App\Enums\AccountAssistedVerificationMethod;
use App\Enums\AccountChannelFailureReason;
use App\Enums\AccountVerificationDecisionStatus;
use App\Enums\AccountVerificationHandlingMode;
use App\Enums\AccountVerificationPermittedUse;
use App\Enums\AccountVerificationPurpose;
use App\Enums\MemberAdminEventType;
use App\Models\AccountHandoffToken;
use App\Models\AccountVerificationDecision;
use App\Models\Member;
use App\Models\MemberAdminEvent;
use App\Models\User;
use App\Support\Accounts\AccountActivationGateGuard;
use App\Support\Accounts\AssistedAccountAccessAuthorizationResult;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthorizeAssistedAccountAccess
{
    public function __construct(
        private readonly AccountActivationGateGuard $gateGuard,
    ) {}

    public function execute(
        User $actor,
        Member $member,
        int $confirmedMemberId,
        AccountVerificationPurpose $purpose,
        string $targetEmail,
        AccountChannelFailureReason $channelFailureReason,
        AccountAssistedVerificationMethod $verificationMethod,
        string $evidenceReference,
        CarbonImmutable $evidenceVerifiedAt,
        ?int $ttlMinutes = null,
    ): AssistedAccountAccessAuthorizationResult {
        $isSynthetic = $this->gateGuard->assertCanIssue($member->getConnectionName());

        if ($confirmedMemberId !== $member->id) {
            throw ValidationException::withMessages([
                'confirmed_member_id' => 'The confirmed member record does not match the target member for this assisted handoff.',
            ]);
        }

        $normalizedEmail = Str::lower(trim($targetEmail));
        $trimmedEvidence = trim($evidenceReference);
        $effectiveTtl = max(5, $ttlMinutes ?? (int) config('acms.account_assistance.token_ttl_minutes', 30));
        $maxEvidenceAgeHours = max(1, (int) config('acms.account_assistance.max_evidence_age_hours', 24));

        if ($trimmedEvidence === '') {
            throw ValidationException::withMessages([
                'evidence_reference' => 'Provide an approved external identity verification evidence reference before issuing an assisted handoff.',
            ]);
        }

        $now = CarbonImmutable::now('UTC');
        $verifiedAtUtc = $evidenceVerifiedAt->utc();

        if ($verifiedAtUtc->greaterThan($now)) {
            throw ValidationException::withMessages([
                'evidence_verified_at' => 'Identity verification timestamp cannot be in the future.',
            ]);
        }

        if ($verifiedAtUtc->lessThan($now->subHours($maxEvidenceAgeHours))) {
            throw ValidationException::withMessages([
                'evidence_verified_at' => 'Identity verification evidence is stale. Re-verify the member’s identity within the approved window before issuing an assisted handoff.',
            ]);
        }

        /** @var AssistedAccountAccessAuthorizationResult $result */
        $result = DB::transaction(static function () use (
            $actor,
            $member,
            $purpose,
            $normalizedEmail,
            $channelFailureReason,
            $verificationMethod,
            $trimmedEvidence,
            $verifiedAtUtc,
            $effectiveTtl,
            $isSynthetic,
            $now,
        ): AssistedAccountAccessAuthorizationResult {
            $lockedMember = Member::query()
                ->whereKey($member->getKey())
                ->orderBy('id')
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedMember->standing->isClosed()) {
                throw ValidationException::withMessages([
                    'assisted_access' => 'Assisted account access cannot be authorized for a closed (deceased) membership record.',
                ]);
            }

            $existingAccount = User::query()
                ->where('member_id', $lockedMember->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->first();

            if ($existingAccount !== null && $existingAccount->hasAnyStaffPermission()) {
                throw ValidationException::withMessages([
                    'assisted_access' => 'Assisted access for a privileged Sign-in account holding staff permissions is blocked pending separate GATE-05 privileged recovery authority. Assisted member handling cannot infer privileged authority.',
                ]);
            }

            if ($purpose === AccountVerificationPurpose::AccountActivation) {
                if ($existingAccount !== null && $existingAccount->isActivated()) {
                    throw ValidationException::withMessages([
                        'assisted_access' => 'This member already has an activated Sign-in account. Use assisted account recovery instead.',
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
                        'target_email' => 'This email address is recorded on another member profile and cannot be assigned as a new Sign-in email. Enter a distinct member-specific Sign-in email address.',
                    ]);
                }
            } else {
                if ($existingAccount === null) {
                    throw ValidationException::withMessages([
                        'assisted_access' => 'This member does not have a linked Sign-in account. Use assisted account activation instead of recovery.',
                    ]);
                }

                if (! $existingAccount->isActivated()) {
                    throw ValidationException::withMessages([
                        'assisted_access' => 'This member’s Sign-in account has not been activated yet. Use assisted account activation instead of recovery.',
                    ]);
                }

                $boundEmail = Str::lower(trim($existingAccount->email));

                if ($normalizedEmail !== $boundEmail) {
                    throw ValidationException::withMessages([
                        'target_email' => 'Assisted account recovery must target the member’s existing bound Sign-in email address. Changing a Sign-in email binding is not permitted through recovery.',
                    ]);
                }

                $emailOwnedByOtherUser = User::query()
                    ->where('email', $normalizedEmail)
                    ->whereKeyNot($existingAccount->id)
                    ->exists();

                if ($emailOwnedByOtherUser) {
                    throw ValidationException::withMessages([
                        'target_email' => 'This sign-in email address is assigned to another Sign-in account.',
                    ]);
                }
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

            $expiresAt = $now->addMinutes($effectiveTtl);

            $priorDecisions = AccountVerificationDecision::query()
                ->where('member_id', $lockedMember->id)
                ->where('purpose', $purpose->value)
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
                        'revocation_reason' => 'Superseded by a newer assisted account access decision.',
                    ]);
                }
            }

            $permittedUse = AccountVerificationPermittedUse::forPurpose($purpose);

            $decision = AccountVerificationDecision::query()->create([
                'member_id' => $lockedMember->id,
                'actor_user_id' => $actor->id,
                'purpose' => $purpose,
                'permitted_use' => $permittedUse,
                'handling_mode' => AccountVerificationHandlingMode::Assisted,
                'target_email' => $normalizedEmail,
                'channel_ownership' => $channelFailureReason->channelOwnership(),
                'channel_failure_reason' => $channelFailureReason,
                'verification_method' => $verificationMethod,
                'status' => AccountVerificationDecisionStatus::Approved,
                'evidence_reference' => $trimmedEvidence,
                'evidence_verified_at' => $verifiedAtUtc,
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
                'purpose' => $purpose,
                'permitted_use' => $permittedUse,
                'target_email' => $normalizedEmail,
                'token_hash' => $tokenHash,
                'issued_at' => $now,
                'expires_at' => $expiresAt,
            ]);

            MemberAdminEvent::query()->create([
                'actor_user_id' => $actor->id,
                'member_id' => $lockedMember->id,
                'event_type' => $purpose === AccountVerificationPurpose::AccountRecovery
                    ? MemberAdminEventType::AssistedAccountRecoveryAuthorized
                    : MemberAdminEventType::AssistedAccountActivationAuthorized,
                'occurred_at' => $now,
                'changed_fields' => [
                    $purpose === AccountVerificationPurpose::AccountRecovery
                        ? 'assisted_account_recovery'
                        : 'assisted_account_activation',
                ],
                'external_approval_reference' => $trimmedEvidence,
                'change_reason' => sprintf(
                    '%s (%s)',
                    $channelFailureReason->label(),
                    $verificationMethod->label(),
                ),
            ]);

            return new AssistedAccountAccessAuthorizationResult(
                decision: $decision,
                handoffToken: $handoffToken,
                rawToken: $rawToken,
            );
        });

        Log::info('member.assisted_account_access.authorized', [
            'actor_user_id' => $actor->id,
            'member_id' => $member->id,
            'decision_id' => $result->decision->id,
            'purpose' => $purpose->value,
            'channel_failure_reason' => $channelFailureReason->value,
            'verification_method' => $verificationMethod->value,
            'is_synthetic' => $result->decision->is_synthetic,
        ]);

        return $result;
    }
}
