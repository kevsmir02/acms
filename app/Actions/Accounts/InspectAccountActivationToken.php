<?php

namespace App\Actions\Accounts;

use App\Enums\AccountVerificationDecisionStatus;
use App\Enums\AccountVerificationHandlingMode;
use App\Enums\AccountVerificationPurpose;
use App\Models\AccountHandoffToken;
use App\Models\AccountVerificationDecision;
use App\Models\Member;
use App\Models\User;
use App\Support\Accounts\AccountActivationGateException;
use App\Support\Accounts\AccountActivationGateGuard;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

class InspectAccountActivationToken
{
    public function __construct(
        private readonly AccountActivationGateGuard $gateGuard,
    ) {}

    /**
     * @return array{
     *     valid: bool,
     *     verifiedEmail: string|null,
     *     expiresAt: string|null,
     *     isSynthetic: bool,
     *     handlingMode: string|null,
     * }
     */
    public function execute(string $rawToken): array
    {
        $trimmed = trim($rawToken);

        if ($trimmed === '') {
            return $this->invalid();
        }

        $tokenHash = AccountHandoffToken::hashRawToken($trimmed);

        $token = AccountHandoffToken::query()
            ->with(['verificationDecision', 'member'])
            ->where('token_hash', $tokenHash)
            ->first();

        if ($token === null) {
            return $this->invalid();
        }

        $decision = $token->verificationDecision;
        $member = $token->member;

        if (! $decision instanceof AccountVerificationDecision || ! $member instanceof Member) {
            return $this->invalid();
        }

        if ($member->standing->isClosed()) {
            return $this->invalid();
        }

        if ($decision->is_synthetic) {
            try {
                $this->gateGuard->assertSyntheticDecisionRedeemable($member->getConnectionName());
            } catch (AccountActivationGateException) {
                return $this->invalid();
            }
        }

        $now = CarbonImmutable::now('UTC');

        if (
            ! $token->isUsable($now)
            || ! $decision->isActiveForPurpose(AccountVerificationPurpose::AccountActivation, $now)
            || $token->purpose !== AccountVerificationPurpose::AccountActivation
            || ! $token->permitted_use->allowsPasswordSetup()
            || ! $decision->isChannelValidForHandlingMode()
            || $decision->status !== AccountVerificationDecisionStatus::Approved
            || $token->member_id !== $decision->member_id
            || $token->target_email !== $decision->target_email
        ) {
            return $this->invalid();
        }

        $existingAccount = User::query()->where('member_id', $member->id)->first();

        if ($existingAccount !== null && $existingAccount->isActivated()) {
            return $this->invalid();
        }

        if (
            $decision->handling_mode === AccountVerificationHandlingMode::Assisted
            && $existingAccount !== null
            && $existingAccount->hasAnyStaffPermission()
        ) {
            return $this->invalid();
        }

        $emailSharedWithOtherMember = Member::query()
            ->whereRaw('LOWER(BTRIM(contact_email)) = ?', [$decision->target_email])
            ->where('id', '!=', $member->id)
            ->exists();

        if ($emailSharedWithOtherMember) {
            return $this->invalid();
        }

        $emailOwnedByOtherUser = User::query()
            ->where('email', $decision->target_email)
            ->where(static function (Builder $query) use ($member): void {
                $query->whereNull('member_id')
                    ->orWhere('member_id', '!=', $member->id);
            })
            ->exists();

        if ($emailOwnedByOtherUser) {
            return $this->invalid();
        }

        return [
            'valid' => true,
            'verifiedEmail' => $decision->target_email,
            'expiresAt' => $token->expires_at->toIso8601String(),
            'isSynthetic' => $decision->is_synthetic,
            'handlingMode' => $decision->handling_mode->value,
        ];
    }

    /**
     * @return array{
     *     valid: false,
     *     verifiedEmail: null,
     *     expiresAt: null,
     *     isSynthetic: false,
     *     handlingMode: null,
     * }
     */
    private function invalid(): array
    {
        return [
            'valid' => false,
            'verifiedEmail' => null,
            'expiresAt' => null,
            'isSynthetic' => false,
            'handlingMode' => null,
        ];
    }
}
