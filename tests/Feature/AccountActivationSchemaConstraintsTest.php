<?php

namespace Tests\Feature;

use App\Enums\AccountContactChannelOwnership;
use App\Enums\AccountVerificationDecisionStatus;
use App\Enums\AccountVerificationPermittedUse;
use App\Enums\AccountVerificationPurpose;
use App\Models\AccountHandoffToken;
use App\Models\AccountVerificationDecision;
use App\Models\Member;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AccountActivationSchemaConstraintsTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_rejects_approved_decisions_for_unverified_shared_or_third_party_managed_channels(): void
    {
        $member = Member::factory()->create();
        $actor = User::factory()->create(['member_id' => null]);
        $now = now()->utc();

        foreach ([
            AccountContactChannelOwnership::Unverified,
            AccountContactChannelOwnership::Shared,
            AccountContactChannelOwnership::ThirdPartyManaged,
        ] as $disallowedOwnership) {
            $this->assertQueryConstraintFails(static function () use ($member, $actor, $now, $disallowedOwnership): void {
                DB::table('account_verification_decisions')->insert([
                    'member_id' => $member->id,
                    'actor_user_id' => $actor->id,
                    'purpose' => AccountVerificationPurpose::AccountActivation->value,
                    'permitted_use' => AccountVerificationPermittedUse::SinglePasswordSetup->value,
                    'target_email' => 'member.blocked@synthetic.acms.test',
                    'channel_ownership' => $disallowedOwnership->value,
                    'status' => AccountVerificationDecisionStatus::Approved->value,
                    'evidence_reference' => 'SYN-VERIFY-001',
                    'is_synthetic' => true,
                    'max_uses' => 1,
                    'uses_count' => 0,
                    'decided_at' => $now,
                    'expires_at' => $now->copy()->addHour(),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            });
        }

        $this->assertSame(0, AccountVerificationDecision::query()->count());
    }

    public function test_database_enforces_single_active_approved_decision_per_member_purpose_and_per_target_email(): void
    {
        $memberA = Member::factory()->create();
        $memberB = Member::factory()->create();
        $actor = User::factory()->create(['member_id' => null]);

        AccountVerificationDecision::factory()
            ->forMember($memberA)
            ->decidedBy($actor)
            ->create([
                'target_email' => 'unique.verified@synthetic.acms.test',
                'status' => AccountVerificationDecisionStatus::Approved,
            ]);

        $this->assertQueryConstraintFails(static function () use ($memberA, $actor): void {
            AccountVerificationDecision::factory()
                ->forMember($memberA)
                ->decidedBy($actor)
                ->create([
                    'target_email' => 'second.verified@synthetic.acms.test',
                    'status' => AccountVerificationDecisionStatus::Approved,
                ]);
        });

        $this->assertQueryConstraintFails(static function () use ($memberB, $actor): void {
            AccountVerificationDecision::factory()
                ->forMember($memberB)
                ->decidedBy($actor)
                ->create([
                    'target_email' => 'unique.verified@synthetic.acms.test',
                    'status' => AccountVerificationDecisionStatus::Approved,
                ]);
        });

        $this->assertSame(1, AccountVerificationDecision::query()->count());
    }

    public function test_database_enforces_token_hash_format_and_mutually_exclusive_redeemed_or_revoked_state(): void
    {
        $member = Member::factory()->create();
        $actor = User::factory()->create(['member_id' => null]);
        $decision = AccountVerificationDecision::factory()
            ->forMember($member)
            ->decidedBy($actor)
            ->create();

        $now = now()->utc();

        $this->assertQueryConstraintFails(static function () use ($decision, $member, $now): void {
            DB::table('account_handoff_tokens')->insert([
                'verification_decision_id' => $decision->id,
                'member_id' => $member->id,
                'purpose' => AccountVerificationPurpose::AccountActivation->value,
                'permitted_use' => AccountVerificationPermittedUse::SinglePasswordSetup->value,
                'target_email' => $decision->target_email,
                'token_hash' => 'not-a-sha256-hex-digest',
                'issued_at' => $now,
                'expires_at' => $now->copy()->addHour(),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        });

        $this->assertQueryConstraintFails(static function () use ($decision, $member, $now): void {
            DB::table('account_handoff_tokens')->insert([
                'verification_decision_id' => $decision->id,
                'member_id' => $member->id,
                'purpose' => AccountVerificationPurpose::AccountActivation->value,
                'permitted_use' => AccountVerificationPermittedUse::SinglePasswordSetup->value,
                'target_email' => $decision->target_email,
                'token_hash' => hash('sha256', 'synthetic-token-both-states'),
                'issued_at' => $now,
                'expires_at' => $now->copy()->addHour(),
                'redeemed_at' => $now,
                'revoked_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        });

        $this->assertSame(0, AccountHandoffToken::query()->count());
    }

    private function assertQueryConstraintFails(callable $callback): void
    {
        try {
            DB::transaction(static function () use ($callback): void {
                $callback();
            });
            $this->fail('Expected QueryException was not thrown.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
    }
}
