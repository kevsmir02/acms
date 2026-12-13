<?php

namespace Tests\Feature;

use App\Enums\AccountAssistedVerificationMethod;
use App\Enums\AccountChannelFailureReason;
use App\Enums\AccountContactChannelOwnership;
use App\Enums\AccountVerificationDecisionStatus;
use App\Enums\AccountVerificationHandlingMode;
use App\Enums\AccountVerificationPermittedUse;
use App\Enums\AccountVerificationPurpose;
use App\Enums\MemberAdminEventType;
use App\Models\AccountVerificationDecision;
use App\Models\Member;
use App\Models\MemberAdminEvent;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AssistedAccountAccessSchemaConstraintsTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_accepts_assisted_decisions_with_complete_metadata_and_rejects_incomplete_or_inconsistent_rows(): void
    {
        $member = Member::factory()->create();
        $actor = User::factory()->create(['member_id' => null]);
        $now = now()->utc();

        $decision = AccountVerificationDecision::factory()
            ->forMember($member)
            ->decidedBy($actor)
            ->assisted(
                channelFailureReason: AccountChannelFailureReason::MissingEmail,
                verificationMethod: AccountAssistedVerificationMethod::InPersonIdAndRosterMatch,
            )
            ->create([
                'target_email' => 'assisted.schema.ok@synthetic.acms.test',
            ]);

        $fresh = $decision->fresh();
        $this->assertNotNull($fresh);
        $this->assertSame(AccountVerificationHandlingMode::Assisted, $fresh->handling_mode);
        $this->assertSame(AccountChannelFailureReason::MissingEmail, $fresh->channel_failure_reason);
        $this->assertSame(AccountAssistedVerificationMethod::InPersonIdAndRosterMatch, $fresh->verification_method);
        $this->assertNotNull($fresh->evidence_verified_at);

        $otherMember = Member::factory()->create();

        $this->assertQueryConstraintFails(static function () use ($otherMember, $actor, $now): void {
            DB::table('account_verification_decisions')->insert([
                'member_id' => $otherMember->id,
                'actor_user_id' => $actor->id,
                'purpose' => AccountVerificationPurpose::AccountActivation->value,
                'permitted_use' => AccountVerificationPermittedUse::SinglePasswordSetup->value,
                'handling_mode' => AccountVerificationHandlingMode::Assisted->value,
                'channel_failure_reason' => null,
                'verification_method' => AccountAssistedVerificationMethod::InPersonIdAndRosterMatch->value,
                'evidence_verified_at' => $now->copy()->subMinutes(5),
                'target_email' => 'assisted.missing.reason@synthetic.acms.test',
                'channel_ownership' => AccountContactChannelOwnership::Unverified->value,
                'status' => AccountVerificationDecisionStatus::Approved->value,
                'evidence_reference' => 'SYN-ASSIST-SCHEMA-1',
                'is_synthetic' => true,
                'max_uses' => 1,
                'uses_count' => 0,
                'decided_at' => $now,
                'expires_at' => $now->copy()->addMinutes(30),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        });

        $this->assertQueryConstraintFails(static function () use ($otherMember, $actor, $now): void {
            DB::table('account_verification_decisions')->insert([
                'member_id' => $otherMember->id,
                'actor_user_id' => $actor->id,
                'purpose' => AccountVerificationPurpose::AccountActivation->value,
                'permitted_use' => AccountVerificationPermittedUse::SinglePasswordSetup->value,
                'handling_mode' => AccountVerificationHandlingMode::Assisted->value,
                'channel_failure_reason' => AccountChannelFailureReason::SharedEmail->value,
                'verification_method' => AccountAssistedVerificationMethod::OfficialMemberCallback->value,
                'evidence_verified_at' => $now->copy()->addMinutes(10),
                'target_email' => 'assisted.future.evidence@synthetic.acms.test',
                'channel_ownership' => AccountContactChannelOwnership::Shared->value,
                'status' => AccountVerificationDecisionStatus::Approved->value,
                'evidence_reference' => 'SYN-ASSIST-SCHEMA-2',
                'is_synthetic' => true,
                'max_uses' => 1,
                'uses_count' => 0,
                'decided_at' => $now,
                'expires_at' => $now->copy()->addMinutes(30),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        });

        $this->assertQueryConstraintFails(static function () use ($otherMember, $actor, $now): void {
            DB::table('account_verification_decisions')->insert([
                'member_id' => $otherMember->id,
                'actor_user_id' => $actor->id,
                'purpose' => AccountVerificationPurpose::AccountActivation->value,
                'permitted_use' => AccountVerificationPermittedUse::SinglePasswordSetup->value,
                'handling_mode' => AccountVerificationHandlingMode::SelfService->value,
                'channel_failure_reason' => AccountChannelFailureReason::MissingEmail->value,
                'verification_method' => null,
                'evidence_verified_at' => null,
                'target_email' => 'selfservice.with.failure@synthetic.acms.test',
                'channel_ownership' => AccountContactChannelOwnership::VerifiedMemberOwned->value,
                'status' => AccountVerificationDecisionStatus::Approved->value,
                'evidence_reference' => 'SYN-ASSIST-SCHEMA-3',
                'is_synthetic' => true,
                'max_uses' => 1,
                'uses_count' => 0,
                'decided_at' => $now,
                'expires_at' => $now->copy()->addMinutes(30),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        });

        $this->assertSame(1, AccountVerificationDecision::query()->count());
    }

    public function test_database_accepts_assisted_account_access_admin_event_types(): void
    {
        $member = Member::factory()->create();
        $actor = User::factory()->create(['member_id' => null]);
        $now = now()->utc();

        $eventTypes = [
            MemberAdminEventType::AssistedAccountActivationAuthorized,
            MemberAdminEventType::AssistedAccountActivationRevoked,
            MemberAdminEventType::AssistedAccountRecoveryAuthorized,
            MemberAdminEventType::AssistedAccountRecoveryRevoked,
        ];

        foreach ($eventTypes as $index => $eventType) {
            $event = MemberAdminEvent::query()->create([
                'actor_user_id' => $actor->id,
                'member_id' => $member->id,
                'event_type' => $eventType,
                'occurred_at' => $now->copy()->addSeconds($index),
                'changed_fields' => ['assisted_account_access'],
                'external_approval_reference' => 'SYN-ASSIST-EVENT-'.$index,
            ]);

            $this->assertSame($eventType, $event->fresh()?->event_type);
        }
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
