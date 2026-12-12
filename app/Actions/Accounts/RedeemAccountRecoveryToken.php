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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class RedeemAccountRecoveryToken
{
    public function __construct(
        private readonly AccountActivationGateGuard $gateGuard,
    ) {}

    public function execute(string $rawToken, string $password): User
    {
        $trimmedToken = trim($rawToken);

        if ($trimmedToken === '') {
            throw InvalidAccountRecoveryTokenException::generic();
        }

        $tokenHash = AccountHandoffToken::hashRawToken($trimmedToken);

        $lookup = AccountHandoffToken::query()
            ->select(['id', 'verification_decision_id', 'member_id'])
            ->where('token_hash', $tokenHash)
            ->first();

        if ($lookup === null) {
            throw InvalidAccountRecoveryTokenException::generic();
        }

        $gateGuard = $this->gateGuard;

        /** @var array{user: User, member_id: int, decision_id: int, is_synthetic: bool, handling_mode: string, invalidated_sessions_count: int} $outcome */
        $outcome = DB::transaction(static function () use ($lookup, $tokenHash, $password, $gateGuard): array {
            $member = Member::query()
                ->whereKey($lookup->member_id)
                ->orderBy('id')
                ->lockForUpdate()
                ->first();

            if ($member === null || $member->standing->isClosed()) {
                throw InvalidAccountRecoveryTokenException::generic();
            }

            $decision = AccountVerificationDecision::query()
                ->whereKey($lookup->verification_decision_id)
                ->orderBy('id')
                ->lockForUpdate()
                ->first();

            if ($decision === null) {
                throw InvalidAccountRecoveryTokenException::generic();
            }

            $token = AccountHandoffToken::query()
                ->whereKey($lookup->id)
                ->where('token_hash', $tokenHash)
                ->orderBy('id')
                ->lockForUpdate()
                ->first();

            if ($token === null) {
                throw InvalidAccountRecoveryTokenException::generic();
            }

            if ($decision->is_synthetic) {
                try {
                    $gateGuard->assertSyntheticDecisionRedeemable($member->getConnectionName());
                } catch (AccountActivationGateException) {
                    throw InvalidAccountRecoveryTokenException::generic();
                }
            }

            $now = CarbonImmutable::now('UTC');

            if (
                ! $token->isUsable($now)
                || ! $decision->isActiveForPurpose(AccountVerificationPurpose::AccountRecovery, $now)
                || $token->purpose !== AccountVerificationPurpose::AccountRecovery
                || ! $token->permitted_use->allowsPasswordReset()
                || ! $decision->isChannelValidForHandlingMode()
                || $decision->status !== AccountVerificationDecisionStatus::Approved
                || $token->member_id !== $decision->member_id
                || $decision->member_id !== $member->id
                || $token->target_email !== $decision->target_email
            ) {
                throw InvalidAccountRecoveryTokenException::generic();
            }

            $existingAccount = User::query()
                ->where('member_id', $member->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->first();

            if (
                $existingAccount === null
                || ! $existingAccount->isActivated()
                || $existingAccount->hasAnyStaffPermission()
                || Str::lower(trim($existingAccount->email)) !== $decision->target_email
            ) {
                throw InvalidAccountRecoveryTokenException::generic();
            }

            if ($decision->handling_mode === AccountVerificationHandlingMode::SelfService) {
                $emailSharedWithOtherMember = Member::query()
                    ->whereRaw('LOWER(BTRIM(contact_email)) = ?', [$decision->target_email])
                    ->where('id', '!=', $member->id)
                    ->exists();

                if ($emailSharedWithOtherMember) {
                    throw InvalidAccountRecoveryTokenException::generic();
                }
            }

            $emailOwnedByOtherUser = User::query()
                ->where('email', $decision->target_email)
                ->whereKeyNot($existingAccount->id)
                ->exists();

            if ($emailOwnedByOtherUser) {
                throw InvalidAccountRecoveryTokenException::generic();
            }

            MemberPasswordPolicy::assertIndependentOfMemberIdentifiers($password, $member);

            $existingAccount->forceFill([
                'password' => $password,
                'remember_token' => Str::random(60),
            ])->save();

            $invalidatedSessionsCount = 0;

            if (Schema::hasTable('sessions')) {
                $invalidatedSessionsCount = DB::table('sessions')
                    ->where('user_id', $existingAccount->id)
                    ->delete();
            }

            $decision->update([
                'status' => AccountVerificationDecisionStatus::Consumed,
                'uses_count' => $decision->max_uses,
                'consumed_at' => $now,
                'consumed_by_user_id' => $existingAccount->id,
            ]);

            $token->update([
                'redeemed_at' => $now,
            ]);

            return [
                'user' => $existingAccount->refresh(),
                'member_id' => $member->id,
                'decision_id' => $decision->id,
                'is_synthetic' => $decision->is_synthetic,
                'handling_mode' => $decision->handling_mode->value,
                'invalidated_sessions_count' => $invalidatedSessionsCount,
            ];
        });

        Log::info('member.account_recovery.completed', [
            'member_id' => $outcome['member_id'],
            'user_id' => $outcome['user']->id,
            'decision_id' => $outcome['decision_id'],
            'is_synthetic' => $outcome['is_synthetic'],
            'handling_mode' => $outcome['handling_mode'],
            'invalidated_sessions_count' => $outcome['invalidated_sessions_count'],
        ]);

        return $outcome['user'];
    }
}
