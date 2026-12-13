<?php

namespace Tests\Feature;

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
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AccountRecoverySchemaConstraintsTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_accepts_account_recovery_with_single_password_reset_and_rejects_mismatched_purpose_and_permitted_use(): void
    {
        $member = Member::factory()->create();
        $actor = User::factory()->create(['member_id' => null]);
        $now = now()->utc();

        $decision = AccountVerificationDecision::factory()
            ->forMember($member)
            ->decidedBy($actor)
            ->forPurpose(AccountVerificationPurpose::AccountRecovery)
            ->create([
                'target_email' => 'recovery.schema@synthetic.acms.test',
            ]);

        $this->assertSame(AccountVerificationPurpose::AccountRecovery, $decision->purpose);
        $this->assertSame(AccountVerificationPermittedUse::SinglePasswordReset, $decision->permitted_use);

        $token = AccountHandoffToken::factory()
            ->forDecision($decision, bin2hex(random_bytes(32)))
            ->create();

        $this->assertSame(AccountVerificationPurpose::AccountRecovery, $token->purpose);
        $this->assertSame(AccountVerificationPermittedUse::SinglePasswordReset, $token->permitted_use);

        $otherMember = Member::factory()->create();

        $this->assertQueryConstraintFails(static function () use ($otherMember, $actor, $now): void {
            DB::table('account_verification_decisions')->insert([
                'member_id' => $otherMember->id,
                'actor_user_id' => $actor->id,
                'purpose' => AccountVerificationPurpose::AccountRecovery->value,
                'permitted_use' => AccountVerificationPermittedUse::SinglePasswordSetup->value,
                'target_email' => 'mismatched.recovery@synthetic.acms.test',
                'channel_ownership' => AccountContactChannelOwnership::VerifiedMemberOwned->value,
                'status' => AccountVerificationDecisionStatus::Approved->value,
                'evidence_reference' => 'SYN-REC-MISMATCH-1',
                'is_synthetic' => true,
                'max_uses' => 1,
                'uses_count' => 0,
                'decided_at' => $now,
                'expires_at' => $now->copy()->addHour(),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        });

        $this->assertQueryConstraintFails(static function () use ($otherMember, $actor, $now): void {
            DB::table('account_verification_decisions')->insert([
                'member_id' => $otherMember->id,
                'actor_user_id' => $actor->id,
                'purpose' => AccountVerificationPurpose::AccountActivation->value,
                'permitted_use' => AccountVerificationPermittedUse::SinglePasswordReset->value,
                'target_email' => 'mismatched.activation@synthetic.acms.test',
                'channel_ownership' => AccountContactChannelOwnership::VerifiedMemberOwned->value,
                'status' => AccountVerificationDecisionStatus::Approved->value,
                'evidence_reference' => 'SYN-ACT-MISMATCH-1',
                'is_synthetic' => true,
                'max_uses' => 1,
                'uses_count' => 0,
                'decided_at' => $now,
                'expires_at' => $now->copy()->addHour(),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        });

        $secondDecision = AccountVerificationDecision::factory()
            ->forMember($otherMember)
            ->decidedBy($actor)
            ->forPurpose(AccountVerificationPurpose::AccountRecovery)
            ->create([
                'target_email' => 'second.recovery@synthetic.acms.test',
            ]);

        $this->assertQueryConstraintFails(static function () use ($secondDecision, $otherMember, $now): void {
            DB::table('account_handoff_tokens')->insert([
                'verification_decision_id' => $secondDecision->id,
                'member_id' => $otherMember->id,
                'purpose' => AccountVerificationPurpose::AccountRecovery->value,
                'permitted_use' => AccountVerificationPermittedUse::SinglePasswordSetup->value,
                'target_email' => $secondDecision->target_email,
                'token_hash' => hash('sha256', 'mismatched-recovery-token'),
                'issued_at' => $now,
                'expires_at' => $now->copy()->addHour(),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        });
    }

    public function test_database_accepts_account_recovery_admin_event_types(): void
    {
        $member = Member::factory()->create();
        $actor = User::factory()->create(['member_id' => null]);
        $now = now()->utc();

        $authorizedEvent = MemberAdminEvent::query()->create([
            'actor_user_id' => $actor->id,
            'member_id' => $member->id,
            'event_type' => MemberAdminEventType::AccountRecoveryAuthorized,
            'occurred_at' => $now,
            'changed_fields' => ['account_recovery'],
            'external_approval_reference' => 'SYN-REC-EVENT-1',
        ]);

        $revokedEvent = MemberAdminEvent::query()->create([
            'actor_user_id' => $actor->id,
            'member_id' => $member->id,
            'event_type' => MemberAdminEventType::AccountRecoveryRevoked,
            'occurred_at' => $now->copy()->addSecond(),
            'changed_fields' => ['account_recovery'],
            'external_approval_reference' => 'SYN-REC-EVENT-1',
        ]);

        $this->assertSame(MemberAdminEventType::AccountRecoveryAuthorized, $authorizedEvent->fresh()?->event_type);
        $this->assertSame(MemberAdminEventType::AccountRecoveryRevoked, $revokedEvent->fresh()?->event_type);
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
