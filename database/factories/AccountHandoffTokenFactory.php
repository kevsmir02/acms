<?php

namespace Database\Factories;

use App\Enums\AccountVerificationPermittedUse;
use App\Enums\AccountVerificationPurpose;
use App\Models\AccountHandoffToken;
use App\Models\AccountVerificationDecision;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<AccountHandoffToken> */
class AccountHandoffTokenFactory extends Factory
{
    protected $model = AccountHandoffToken::class;

    public function definition(): array
    {
        $issuedAt = CarbonImmutable::now('UTC');

        return [
            'verification_decision_id' => AccountVerificationDecision::factory(),
            'member_id' => static function (array $attributes): int {
                /** @var AccountVerificationDecision $decision */
                $decision = AccountVerificationDecision::query()->findOrFail((int) $attributes['verification_decision_id']);

                return $decision->member_id;
            },
            'purpose' => AccountVerificationPurpose::AccountActivation,
            'permitted_use' => AccountVerificationPermittedUse::SinglePasswordSetup,
            'target_email' => static function (array $attributes): string {
                /** @var AccountVerificationDecision $decision */
                $decision = AccountVerificationDecision::query()->findOrFail((int) $attributes['verification_decision_id']);

                return $decision->target_email;
            },
            'token_hash' => AccountHandoffToken::hashRawToken(bin2hex(random_bytes(32))),
            'issued_at' => $issuedAt,
            'expires_at' => $issuedAt->addHour(),
            'redeemed_at' => null,
            'revoked_at' => null,
        ];
    }

    public function forDecision(AccountVerificationDecision $decision, ?string $rawToken = null): static
    {
        return $this->state(fn (): array => [
            'verification_decision_id' => $decision->id,
            'member_id' => $decision->member_id,
            'purpose' => $decision->purpose,
            'permitted_use' => $decision->permitted_use,
            'target_email' => $decision->target_email,
            'token_hash' => AccountHandoffToken::hashRawToken($rawToken ?? bin2hex(random_bytes(32))),
            'issued_at' => $decision->decided_at,
            'expires_at' => $decision->expires_at,
        ]);
    }
}
