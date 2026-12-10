<?php

namespace Tests\Feature;

use App\Actions\Members\UpdateOwnMemberProfile;
use App\Enums\Permission;
use App\Models\Member;
use App\Models\MemberProfileEvent;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MemberProfileUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_member_can_update_all_six_permitted_fields_and_records_minimal_event(): void
    {
        $member = Member::factory()->create([
            'contact_email' => 'old.contact@synthetic.acms.test',
            'phone' => '+63 917 555 0101',
            'mailing_address' => '101 Old Clinic Road, Angeles City',
            'birth_date' => '1978-04-12',
            'field_of_practice' => 'Internal Medicine',
            'licence_expiry_date' => '2028-04-12',
        ]);

        $user = User::factory()->forMember($member)->create([
            'email' => 'elena.signin@synthetic.acms.test',
        ]);

        $payload = [
            'contact_email' => 'new.contact@synthetic.acms.test',
            'phone' => '+63 917 555 0999',
            'mailing_address' => '450 Updated Medical Center, Angeles City, Pampanga',
            'birth_date' => '1979-05-20',
            'field_of_practice' => 'Cardiology',
            'licence_expiry_date' => '2030-05-20',
        ];

        $response = $this->actingAs($user)
            ->from('/profile')
            ->patch('/profile', $payload);

        $response->assertRedirect('/profile');
        $response->assertSessionHas('status', 'Your profile has been updated.');

        $this->actingAs($user)
            ->get('/profile')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('member/profile')
                ->where('member.contactEmail', 'new.contact@synthetic.acms.test')
                ->where('member.phone', '+63 917 555 0999')
                ->where('member.mailingAddress', '450 Updated Medical Center, Angeles City, Pampanga')
                ->where('member.birthDate', '1979-05-20')
                ->where('member.fieldOfPractice', 'Cardiology')
                ->where('member.licenceExpiryDate', '2030-05-20')
            );

        $events = MemberProfileEvent::query()->get();
        $this->assertCount(1, $events);

        $event = $events->first();
        $this->assertNotNull($event);
        $this->assertSame($user->id, $event->actor_user_id);
        $this->assertSame($member->id, $event->member_id);
        $this->assertNotNull($event->occurred_at);
        $this->assertSame([
            'birth_date',
            'contact_email',
            'field_of_practice',
            'licence_expiry_date',
            'mailing_address',
            'phone',
        ], $event->changed_fields);

        $serializedEvent = json_encode($event->toArray(), JSON_THROW_ON_ERROR);
        foreach ($payload as $submittedValue) {
            $this->assertStringNotContainsString($submittedValue, $serializedEvent);
        }
    }

    public function test_partial_update_records_only_changed_field_names_and_noop_records_no_event(): void
    {
        $member = Member::factory()->create([
            'contact_email' => 'steady@synthetic.acms.test',
            'phone' => '+63 917 555 0101',
            'mailing_address' => '101 Clinic Road, Angeles City',
            'birth_date' => '1978-04-12',
            'field_of_practice' => 'Internal Medicine',
            'licence_expiry_date' => '2028-04-12',
        ]);

        $user = User::factory()->forMember($member)->create();

        $this->actingAs($user)
            ->patch('/profile', [
                'contact_email' => 'steady@synthetic.acms.test',
                'phone' => '+63 917 555 0202',
                'mailing_address' => '101 Clinic Road, Angeles City',
                'birth_date' => '1978-04-12',
                'field_of_practice' => 'Pulmonology',
                'licence_expiry_date' => '2028-04-12',
            ])
            ->assertRedirect('/profile')
            ->assertSessionHas('status', 'Your profile has been updated.');

        $this->assertSame(1, MemberProfileEvent::query()->count());
        $this->assertSame(
            ['field_of_practice', 'phone'],
            MemberProfileEvent::query()->firstOrFail()->changed_fields,
        );

        $this->actingAs($user)
            ->patch('/profile', [
                'contact_email' => 'steady@synthetic.acms.test',
                'phone' => '+63 917 555 0202',
                'mailing_address' => '101 Clinic Road, Angeles City',
                'birth_date' => '1978-04-12',
                'field_of_practice' => 'Pulmonology',
                'licence_expiry_date' => '2028-04-12',
            ])
            ->assertRedirect('/profile')
            ->assertSessionHas('status', 'No profile changes were needed.');

        $this->assertSame(1, MemberProfileEvent::query()->count());
    }

    public function test_invalid_submission_for_all_six_fields_returns_errors_leaves_previous_values_intact_and_writes_no_event(): void
    {
        $member = Member::factory()->create([
            'contact_email' => 'original@synthetic.acms.test',
            'phone' => '+63 917 555 0101',
            'mailing_address' => '101 Original Street, Angeles City',
            'birth_date' => '1978-04-12',
            'field_of_practice' => 'Internal Medicine',
            'licence_expiry_date' => '2028-04-12',
        ]);

        $user = User::factory()->forMember($member)->create();

        $response = $this->actingAs($user)
            ->from('/profile')
            ->patch('/profile', [
                'contact_email' => 'not-a-valid-email',
                'phone' => 'invalid-phone-letters!@#',
                'mailing_address' => str_repeat('A', 501),
                'birth_date' => '2099-01-01',
                'field_of_practice' => str_repeat('B', 129),
                'licence_expiry_date' => '2028-02-30',
            ]);

        $response
            ->assertRedirect('/profile')
            ->assertSessionHasErrors([
                'contact_email',
                'phone',
                'mailing_address',
                'birth_date',
                'field_of_practice',
                'licence_expiry_date',
            ]);

        $this->actingAs($user)
            ->get('/profile')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('member/profile')
                ->where('member.contactEmail', 'original@synthetic.acms.test')
                ->where('member.phone', '+63 917 555 0101')
                ->where('member.mailingAddress', '101 Original Street, Angeles City')
                ->where('member.birthDate', '1978-04-12')
                ->where('member.fieldOfPractice', 'Internal Medicine')
                ->where('member.licenceExpiryDate', '2028-04-12')
            );

        $this->assertSame(0, MemberProfileEvent::query()->count());
    }

    public function test_past_licence_expiry_date_is_accepted_as_profile_information_without_eligibility_gating(): void
    {
        $member = Member::factory()->create([
            'licence_expiry_date' => '2028-04-12',
        ]);

        $user = User::factory()->forMember($member)->create();

        $this->actingAs($user)
            ->patch('/profile', [
                'licence_expiry_date' => '2022-06-30',
            ])
            ->assertRedirect('/profile')
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Your profile has been updated.');

        $member->refresh();
        $this->assertSame('2022-06-30', $member->licence_expiry_date?->format('Y-m-d'));
        $this->assertSame(['licence_expiry_date'], MemberProfileEvent::query()->firstOrFail()->changed_fields);
    }

    public function test_anonymous_and_unlinked_accounts_cannot_update_any_profile_and_see_no_peer_data(): void
    {
        $member = Member::factory()->create([
            'pma_number' => 'PMA-SECRET-301',
            'prc_number' => '0033301',
            'contact_email' => 'protected.member@synthetic.acms.test',
            'phone' => '+63 917 555 0301',
        ]);

        $guestResponse = $this->patch('/profile', [
            'contact_email' => 'guest.overwrite@synthetic.acms.test',
        ]);
        $guestResponse->assertRedirect('/login');
        $guestResponse->assertDontSee($member->pma_number);
        $guestResponse->assertDontSee($member->contact_email);

        $outsider = User::factory()->create([
            'email' => 'outsider.edit@synthetic.acms.test',
            'member_id' => null,
        ]);

        $outsiderResponse = $this->actingAs($outsider)->patch('/profile', [
            'member_id' => $member->id,
            'contact_email' => 'outsider.overwrite@synthetic.acms.test',
        ]);
        $outsiderResponse->assertForbidden();
        $outsiderResponse->assertDontSee($member->pma_number);
        $outsiderResponse->assertDontSee($member->prc_number);
        $outsiderResponse->assertDontSee($member->contact_email);

        $staffOperator = User::factory()->create([
            'email' => 'staff.edit@synthetic.acms.test',
            'member_id' => null,
        ]);
        $staffOperator->grantPermission(Permission::BrowseRoster);

        $staffResponse = $this->actingAs($staffOperator)->patch('/profile', [
            'member_id' => $member->id,
            'contact_email' => 'staff.overwrite@synthetic.acms.test',
        ]);
        $staffResponse->assertForbidden();
        $staffResponse->assertDontSee($member->pma_number);
        $staffResponse->assertDontSee($member->contact_email);

        $member->refresh();
        $this->assertSame('protected.member@synthetic.acms.test', $member->contact_email);
        $this->assertSame('+63 917 555 0301', $member->phone);
        $this->assertSame(0, MemberProfileEvent::query()->count());
    }

    public function test_direct_request_targeting_another_member_is_denied_without_exposing_or_modifying_peer_record(): void
    {
        $memberA = Member::factory()->create([
            'contact_email' => 'member.a@synthetic.acms.test',
            'phone' => '+63 917 555 0401',
        ]);
        $userA = User::factory()->forMember($memberA)->create([
            'email' => 'account.a@synthetic.acms.test',
        ]);

        $memberB = Member::factory()->create([
            'first_name' => 'Peer',
            'last_name' => 'Protected',
            'pma_number' => 'PMA-PEER-402',
            'prc_number' => '0044402',
            'contact_email' => 'member.b@synthetic.acms.test',
            'phone' => '+63 918 555 0402',
        ]);

        $responseByMemberId = $this->actingAs($userA)->patch('/profile', [
            'member_id' => $memberB->id,
            'contact_email' => 'hijacked@synthetic.acms.test',
            'phone' => '+63 999 555 9999',
        ]);

        $responseByMemberId->assertForbidden();
        $responseByMemberId->assertDontSee($memberB->pma_number);
        $responseByMemberId->assertDontSee($memberB->prc_number);
        $responseByMemberId->assertDontSee($memberB->contact_email);
        $responseByMemberId->assertDontSee($memberB->phone);

        $responseById = $this->actingAs($userA)->patch('/profile', [
            'id' => $memberB->id,
            'contact_email' => 'hijacked-by-id@synthetic.acms.test',
        ]);

        $responseById->assertForbidden();
        $responseById->assertDontSee($memberB->pma_number);
        $responseById->assertDontSee($memberB->contact_email);

        $memberA->refresh();
        $memberB->refresh();
        $this->assertSame('member.a@synthetic.acms.test', $memberA->contact_email);
        $this->assertSame('member.b@synthetic.acms.test', $memberB->contact_email);
        $this->assertSame('+63 918 555 0402', $memberB->phone);
        $this->assertSame(0, MemberProfileEvent::query()->count());
    }

    public function test_prohibited_fields_and_sign_in_identity_remain_untouched_during_profile_contact_update(): void
    {
        $member = Member::factory()
            ->withHistoricalProvenance(
                'synthetic-legacy-2026-12',
                'legacy_members',
                'syn-protected-501',
                'Life Member - Past President',
            )
            ->create([
                'first_name' => 'Elena',
                'middle_name' => 'Cruz',
                'last_name' => 'Santos',
                'pma_number' => 'PMA-ORIG-501',
                'prc_number' => '0055501',
                'contact_email' => 'old.contact@synthetic.acms.test',
                'phone' => '+63 917 555 0501',
                'designations' => ['Past President'],
            ]);

        $verifiedAt = now()->subDays(10)->startOfSecond()->utc();
        $activatedAt = now()->subDays(12)->startOfSecond()->utc();

        $user = User::factory()->forMember($member)->create([
            'email' => 'signin.identity@synthetic.acms.test',
            'email_verified_at' => $verifiedAt,
            'activated_at' => $activatedAt,
        ]);

        $originalMemberId = $member->id;
        $originalPasswordHash = $user->getRawOriginal('password');

        $this->actingAs($user)
            ->from('/profile')
            ->patch('/profile', [
                'contact_email' => 'updated.contact@synthetic.acms.test',
                'phone' => '+63 917 555 9501',
                'first_name' => 'Tampered',
                'middle_name' => 'Tampered',
                'last_name' => 'Tampered',
                'pma_number' => 'PMA-HACK-999',
                'prc_number' => '9999999',
                'membership_classification' => 'Emeritus Member',
                'historical_classification' => 'Regular Member',
                'designations' => ['Officer'],
                'legacy_source_dataset' => 'tampered-dataset',
                'legacy_source_collection' => 'tampered-collection',
                'legacy_source_record_ref' => 'tampered-ref',
                'email' => 'tampered.signin@synthetic.acms.test',
                'password' => 'TamperedPass!2026',
                'email_verified_at' => null,
                'activated_at' => null,
                'role' => 'admin',
                'permission' => Permission::BrowseRoster->value,
                'permissions' => [Permission::BrowseRoster->value],
                'user_id' => 999999,
            ])
            ->assertRedirect('/profile')
            ->assertSessionHas('status', 'Your profile has been updated.');

        $member->refresh();
        $user->refresh();

        $this->assertSame($originalMemberId, $member->id);
        $this->assertSame('updated.contact@synthetic.acms.test', $member->contact_email);
        $this->assertSame('+63 917 555 9501', $member->phone);
        $this->assertSame('Elena', $member->first_name);
        $this->assertSame('Cruz', $member->middle_name);
        $this->assertSame('Santos', $member->last_name);
        $this->assertSame('PMA-ORIG-501', $member->pma_number);
        $this->assertSame('0055501', $member->prc_number);
        $this->assertSame('Life Member - Past President', $member->membership_classification);
        $this->assertSame('Life Member - Past President', $member->historical_classification);
        $this->assertSame(['Past President'], $member->designations);
        $this->assertSame('synthetic-legacy-2026-12', $member->legacy_source_dataset);
        $this->assertSame('legacy_members', $member->legacy_source_collection);
        $this->assertSame('syn-protected-501', $member->legacy_source_record_ref);

        $this->assertSame('signin.identity@synthetic.acms.test', $user->email);
        $this->assertSame($originalPasswordHash, $user->getRawOriginal('password'));
        $this->assertSame($verifiedAt->toIso8601String(), $user->email_verified_at?->utc()->toIso8601String());
        $this->assertSame($activatedAt->toIso8601String(), $user->activated_at?->utc()->toIso8601String());
        $this->assertSame($originalMemberId, $user->member_id);
        $this->assertFalse($user->hasPermission(Permission::BrowseRoster));

        $event = MemberProfileEvent::query()->firstOrFail();
        $this->assertSame(['contact_email', 'phone'], $event->changed_fields);
    }

    public function test_failed_event_write_rolls_back_member_profile_update_in_postgresql_without_logging_personal_values(): void
    {
        $member = Member::factory()->create([
            'contact_email' => 'before.rollback@synthetic.acms.test',
            'phone' => '+63 917 555 0601',
            'mailing_address' => '601 Before Street, Angeles City',
        ]);

        $user = User::factory()->forMember($member)->create([
            'email' => 'rollback.account@synthetic.acms.test',
        ]);

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION fail_member_profile_event_insert()
            RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'simulated member_profile_events write failure';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER trigger_fail_member_profile_event_insert
            BEFORE INSERT ON member_profile_events
            FOR EACH ROW EXECUTE FUNCTION fail_member_profile_event_insert();
        SQL);

        $loggedMessages = [];
        Log::listen(static function (MessageLogged $event) use (&$loggedMessages): void {
            $loggedMessages[] = $event->message.' '.json_encode($event->context);
        });

        $submittedPayload = [
            'contact_email' => 'secret.after.rollback@synthetic.acms.test',
            'phone' => '+63 999 888 7777',
            'mailing_address' => '999 Confidential Avenue, Angeles City',
        ];

        $response = $this->actingAs($user)->patch('/profile', $submittedPayload);

        $response->assertStatus(500);

        $member->refresh();
        $this->assertSame('before.rollback@synthetic.acms.test', $member->contact_email);
        $this->assertSame('+63 917 555 0601', $member->phone);
        $this->assertSame('601 Before Street, Angeles City', $member->mailing_address);
        $this->assertSame(0, MemberProfileEvent::query()->count());

        $combinedLogs = implode("\n", $loggedMessages);
        foreach ($submittedPayload as $submittedValue) {
            $this->assertStringNotContainsString($submittedValue, $combinedLogs);
        }
        $this->assertStringNotContainsString($user->getRawOriginal('password'), $combinedLogs);
    }

    public function test_failed_profile_write_leaves_no_event_and_logs_no_personal_values(): void
    {
        $member = Member::factory()->create([
            'contact_email' => 'before.profile.fail@synthetic.acms.test',
            'field_of_practice' => 'Internal Medicine',
        ]);

        $user = User::factory()->forMember($member)->create();

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION fail_member_profile_update()
            RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'simulated members update failure';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER trigger_fail_member_profile_update
            BEFORE UPDATE ON members
            FOR EACH ROW EXECUTE FUNCTION fail_member_profile_update();
        SQL);

        $loggedMessages = [];
        Log::listen(static function (MessageLogged $event) use (&$loggedMessages): void {
            $loggedMessages[] = $event->message.' '.json_encode($event->context);
        });

        $submittedPayload = [
            'contact_email' => 'secret.failed.profile@synthetic.acms.test',
            'field_of_practice' => 'Neurosurgery Confidential',
        ];

        $response = $this->actingAs($user)->patch('/profile', $submittedPayload);

        $response->assertStatus(500);

        $member->refresh();
        $this->assertSame('before.profile.fail@synthetic.acms.test', $member->contact_email);
        $this->assertSame('Internal Medicine', $member->field_of_practice);
        $this->assertSame(0, MemberProfileEvent::query()->count());

        $combinedLogs = implode("\n", $loggedMessages);
        foreach ($submittedPayload as $submittedValue) {
            $this->assertStringNotContainsString($submittedValue, $combinedLogs);
        }
    }

    public function test_successful_profile_update_keeps_submitted_personal_values_and_credentials_out_of_events_and_logs(): void
    {
        $member = Member::factory()->create([
            'contact_email' => 'initial.private@synthetic.acms.test',
            'phone' => '+63 917 555 0701',
            'mailing_address' => '701 Initial Road, Angeles City',
            'birth_date' => '1975-03-10',
            'field_of_practice' => 'Dermatology',
            'licence_expiry_date' => '2027-03-10',
        ]);

        $user = User::factory()->forMember($member)->create([
            'email' => 'signin.private@synthetic.acms.test',
            'password' => 'SuperSecretCred!2026',
        ]);

        $loggedMessages = [];
        Log::listen(static function (MessageLogged $event) use (&$loggedMessages): void {
            $loggedMessages[] = $event->message.' '.json_encode($event->context);
        });

        $submittedPayload = [
            'contact_email' => 'updated.private@synthetic.acms.test',
            'phone' => '+63 917 555 7777',
            'mailing_address' => '777 Private Residence, Angeles City',
            'birth_date' => '1976-08-19',
            'field_of_practice' => 'Ophthalmology',
            'licence_expiry_date' => '2031-08-19',
        ];

        $this->actingAs($user)
            ->patch('/profile', $submittedPayload)
            ->assertRedirect('/profile');

        $event = MemberProfileEvent::query()->firstOrFail();
        $serializedEvent = json_encode($event->toArray(), JSON_THROW_ON_ERROR);
        $combinedLogs = implode("\n", $loggedMessages);

        foreach ($submittedPayload as $submittedValue) {
            $this->assertStringNotContainsString($submittedValue, $serializedEvent);
            $this->assertStringNotContainsString($submittedValue, $combinedLogs);
        }

        $this->assertStringNotContainsString('SuperSecretCred!2026', $serializedEvent);
        $this->assertStringNotContainsString('SuperSecretCred!2026', $combinedLogs);
        $this->assertStringNotContainsString($user->getRawOriginal('password'), $serializedEvent);
        $this->assertStringNotContainsString($user->getRawOriginal('password'), $combinedLogs);
    }

    public function test_profile_update_locks_row_in_transaction_and_computes_changed_fields_against_latest_committed_state(): void
    {
        $member = Member::factory()->create([
            'contact_email' => 'initial.lock@synthetic.acms.test',
            'phone' => '+63 917 555 0101',
            'field_of_practice' => 'Internal Medicine',
        ]);

        $user = User::factory()->forMember($member)->create();

        $staleMember = Member::query()->findOrFail($member->id);

        Member::query()->whereKey($member->id)->update([
            'contact_email' => 'concurrent.commit@synthetic.acms.test',
            'phone' => '+63 917 555 0202',
        ]);

        $executedSql = [];
        DB::listen(static function (QueryExecuted $query) use (&$executedSql): void {
            $executedSql[] = strtolower($query->sql);
        });

        $action = app(UpdateOwnMemberProfile::class);
        $event = $action->execute($user, $staleMember, [
            'phone' => '+63 917 555 0202',
            'field_of_practice' => 'Cardiology',
        ]);

        $this->assertNotNull($event);
        $this->assertSame(['field_of_practice'], $event->changed_fields);
        $this->assertTrue(
            collect($executedSql)->contains(
                static fn (string $sql): bool => str_contains($sql, 'from "members"') && str_contains($sql, 'for update'),
            ),
            'Expected profile update to lock the members row with FOR UPDATE.',
        );

        $this->assertSame('concurrent.commit@synthetic.acms.test', $staleMember->contact_email);
        $this->assertSame('+63 917 555 0202', $staleMember->phone);
        $this->assertSame('Cardiology', $staleMember->field_of_practice);

        $staleRetryModel = Member::query()->findOrFail($member->id);

        Member::query()->whereKey($member->id)->update([
            'field_of_practice' => 'Neurology',
        ]);

        $retryEvent = $action->execute($user, $staleRetryModel, [
            'field_of_practice' => 'Neurology',
        ]);

        $this->assertNull($retryEvent);
        $this->assertSame('Neurology', $staleRetryModel->field_of_practice);
        $this->assertSame(1, MemberProfileEvent::query()->count());
    }

    public function test_retrying_identical_http_profile_submission_is_idempotent_and_emits_no_duplicate_event(): void
    {
        $member = Member::factory()->create([
            'contact_email' => 'before.retry@synthetic.acms.test',
            'phone' => '+63 917 555 0801',
        ]);

        $user = User::factory()->forMember($member)->create();

        $payload = [
            'contact_email' => 'after.retry@synthetic.acms.test',
            'phone' => '+63 917 555 0802',
        ];

        $this->actingAs($user)
            ->from('/profile')
            ->patch('/profile', $payload)
            ->assertRedirect('/profile')
            ->assertSessionHas('status', 'Your profile has been updated.');

        $this->actingAs($user)
            ->from('/profile')
            ->patch('/profile', $payload)
            ->assertRedirect('/profile')
            ->assertSessionHas('status', 'No profile changes were needed.');

        $member->refresh();
        $this->assertSame('after.retry@synthetic.acms.test', $member->contact_email);
        $this->assertSame('+63 917 555 0802', $member->phone);

        $events = MemberProfileEvent::query()->get();
        $this->assertCount(1, $events);
        $this->assertSame(['contact_email', 'phone'], $events->firstOrFail()->changed_fields);
    }
}
