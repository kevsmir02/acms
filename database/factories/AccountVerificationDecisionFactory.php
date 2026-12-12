<?php

namespace Database\Factories;

use App\Enums\AccountAssistedVerificationMethod;
use App\Enums\AccountChannelFailureReason;
use App\Enums\AccountContactChannelOwnership;
use App\Enums\AccountVerificationDecisionStatus;
use App\Enums\AccountVerificationHandlingMode;
use App\Enums\AccountVerificationPermittedUse;
use App\Enums\AccountVerificationPurpose;
use App\Models\AccountVerificationDecision;
use App\Models\Member;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<AccountVerificationDecision> */
class AccountVerificationDecisionFactory extends Factory
{
    protected $model = AccountVerificationDecision::class;

    public function definition(): array
    {
        $decidedAt = CarbonImmutable::now('UTC');

        return [
            'member_id' => Member::factory(),
            'actor_user_id' => User::factory(),
            'purpose' => AccountVerificationPurpose::AccountActivation,
            'permitted_use' => AccountVerificationPermittedUse::SinglePasswordSetup,
            'handling_mode' => AccountVerificationHandlingMode::SelfService,
            'target_email' => strtolower(fake()->unique()->safeEmail()),
            'channel_ownership' => AccountContactChannelOwnership::VerifiedMemberOwned,
            'channel_failure_reason' => null,
            'verification_method' => null,
            'status' => AccountVerificationDecisionStatus::Approved,
            'evidence_reference' => 'SYN-VERIFY-'.fake()->numerify('2026-####'),
            'evidence_verified_at' => null,
            'is_synthetic' => true,
            'max_uses' => 1,
            'uses_count' => 0,
            'decided_at' => $decidedAt,
            'expires_at' => $decidedAt->addHour(),
            'consumed_at' => null,
            'consumed_by_user_id' => null,
            'revoked_at' => null,
            'revoked_by_user_id' => null,
            'revocation_reason' => null,
        ];
    }

    public function forMember(Member $member): static
    {
        return $this->state(fn (): array => [
            'member_id' => $member->id,
        ]);
    }

    public function decidedBy(User $actor): static
    {
        return $this->state(fn (): array => [
            'actor_user_id' => $actor->id,
        ]);
    }

    public function forPurpose(AccountVerificationPurpose $purpose): static
    {
        return $this->state(fn (): array => [
            'purpose' => $purpose,
            'permitted_use' => AccountVerificationPermittedUse::forPurpose($purpose),
        ]);
    }

    public function expired(): static
    {
        $decidedAt = CarbonImmutable::now('UTC')->subHours(2);

        return $this->state(fn (): array => [
            'decided_at' => $decidedAt,
            'expires_at' => $decidedAt->addHour(),
        ]);
    }

    public function assisted(
        AccountChannelFailureReason $channelFailureReason = AccountChannelFailureReason::MissingEmail,
        AccountAssistedVerificationMethod $verificationMethod = AccountAssistedVerificationMethod::InPersonIdAndRosterMatch,
        ?CarbonImmutable $evidenceVerifiedAt = null,
    ): static {
        $verifiedAt = $evidenceVerifiedAt ?? CarbonImmutable::now('UTC')->subMinutes(5);

        return $this->state(fn (): array => [
            'handling_mode' => AccountVerificationHandlingMode::Assisted,
            'channel_ownership' => $channelFailureReason->channelOwnership(),
            'channel_failure_reason' => $channelFailureReason,
            'verification_method' => $verificationMethod,
            'evidence_verified_at' => $verifiedAt,
        ]);
    }

    public function revoked(?User $revokedBy = null, string $reason = 'Revoked by authorized staff.'): static
    {
        return $this->state(fn (): array => [
            'status' => AccountVerificationDecisionStatus::Revoked,
            'revoked_at' => CarbonImmutable::now('UTC'),
            'revoked_by_user_id' => $revokedBy?->id,
            'revocation_reason' => $reason,
        ]);
    }
}
