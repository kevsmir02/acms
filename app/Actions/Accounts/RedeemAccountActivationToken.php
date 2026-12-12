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
use App\Support\Accounts\MemberPasswordPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class RedeemAccountActivationToken
{
    public function __construct(
        private readonly AccountActivationGateGuard $gateGuard,
    ) {}

    public function execute(string $rawToken, string $password): User
    {
        $trimmedToken = trim($rawToken);

        if ($trimmedToken === '') {
            throw InvalidAccountActivationTokenException::generic();
        }

        $tokenHash = AccountHandoffToken::hashRawToken($trimmedToken);

        $lookup = AccountHandoffToken::query()
            ->select(['id', 'verification_decision_id', 'member_id'])
            ->where('token_hash', $tokenHash)
            ->first();

        if ($lookup === null) {
            throw InvalidAccountActivationTokenException::generic();
        }

        $gateGuard = $this->gateGuard;

        /** @var array{user: User, member_id: int, decision_id: int, is_synthetic: bool, handling_mode: string} $outcome */
        $outcome = DB::transaction(static function () use ($lookup, $tokenHash, $password, $gateGuard): array {
            $member = Member::query()
                ->whereKey($lookup->member_id)
                ->orderBy('id')
                ->lockForUpdate()
                ->first();

            if ($member === null || $member->standing->isClosed()) {
                throw InvalidAccountActivationTokenException::generic();
            }

            $decision = AccountVerificationDecision::query()
                ->whereKey($lookup->verification_decision_id)
                ->orderBy('id')
                ->lockForUpdate()
                ->first();

            if ($decision === null) {
                throw InvalidAccountActivationTokenException::generic();
            }

            $token = AccountHandoffToken::query()
                ->whereKey($lookup->id)
                ->where('token_hash', $tokenHash)
                ->orderBy('id')
                ->lockForUpdate()
                ->first();

            if ($token === null) {
                throw InvalidAccountActivationTokenException::generic();
            }

            if ($decision->is_synthetic) {
                try {
                    $gateGuard->assertSyntheticDecisionRedeemable($member->getConnectionName());
                } catch (AccountActivationGateException) {
                    throw InvalidAccountActivationTokenException::generic();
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
                || $decision->member_id !== $member->id
                || $token->target_email !== $decision->target_email
            ) {
                throw InvalidAccountActivationTokenException::generic();
            }

            $emailSharedWithOtherMember = Member::query()
                ->whereRaw('LOWER(BTRIM(contact_email)) = ?', [$decision->target_email])
                ->where('id', '!=', $member->id)
                ->exists();

            if ($emailSharedWithOtherMember) {
                throw InvalidAccountActivationTokenException::generic();
            }

            $emailOwnedByOtherUser = User::query()
                ->where('email', $decision->target_email)
                ->where(static function (Builder $query) use ($member): void {
                    $query->whereNull('member_id')
                        ->orWhere('member_id', '!=', $member->id);
                })
                ->exists();

            if ($emailOwnedByOtherUser) {
                throw InvalidAccountActivationTokenException::generic();
            }

            $existingAccount = User::query()
                ->where('member_id', $member->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->first();

            if ($existingAccount !== null && $existingAccount->isActivated()) {
                throw InvalidAccountActivationTokenException::generic();
            }

            if (
                $decision->handling_mode === AccountVerificationHandlingMode::Assisted
                && $existingAccount !== null
                && $existingAccount->hasAnyStaffPermission()
            ) {
                throw InvalidAccountActivationTokenException::generic();
            }

            MemberPasswordPolicy::assertIndependentOfMemberIdentifiers($password, $member);

            $emailVerifiedAt = $decision->handling_mode === AccountVerificationHandlingMode::SelfService
                ? $now
                : null;

            if ($existingAccount !== null) {
                $existingAccount->update([
                    'email' => $decision->target_email,
                    'password' => $password,
                    'email_verified_at' => $emailVerifiedAt,
                    'activated_at' => $now,
                    'remember_token' => Str::random(60),
                ]);

                $activatedUser = $existingAccount->refresh();
            } else {
                $activatedUser = User::query()->create([
                    'email' => $decision->target_email,
                    'password' => $password,
                    'email_verified_at' => $emailVerifiedAt,
                    'activated_at' => $now,
                    'member_id' => $member->id,
                ]);
            }

            $decision->update([
                'status' => AccountVerificationDecisionStatus::Consumed,
                'uses_count' => $decision->max_uses,
                'consumed_at' => $now,
                'consumed_by_user_id' => $activatedUser->id,
            ]);

            $token->update([
                'redeemed_at' => $now,
            ]);

            return [
                'user' => $activatedUser,
                'member_id' => $member->id,
                'decision_id' => $decision->id,
                'is_synthetic' => $decision->is_synthetic,
                'handling_mode' => $decision->handling_mode->value,
            ];
        });

        Log::info('member.account_activation.completed', [
            'member_id' => $outcome['member_id'],
            'user_id' => $outcome['user']->id,
            'decision_id' => $outcome['decision_id'],
            'is_synthetic' => $outcome['is_synthetic'],
            'handling_mode' => $outcome['handling_mode'],
        ]);

        return $outcome['user'];
    }
}
