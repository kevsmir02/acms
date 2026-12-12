<?php

namespace Tests\Feature;

use App\Contracts\Members\MemberClassificationChangeHook;
use App\Enums\MemberStanding;
use App\Enums\Permission;
use App\Events\MemberClassificationOrDesignationChanged;
use App\Models\Member;
use App\Models\MemberAdminEvent;
use App\Models\MembershipClassification;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use RuntimeException;
use Tests\TestCase;

class MemberClassificationChangeHookTest extends TestCase
{
    use RefreshDatabase;

    public function test_classification_and_designation_updates_lock_member_row_for_update_and_invoke_hook_and_event_inside_transaction(): void
    {
        $regular = MembershipClassification::activeDefault();
        $lifeMember = MembershipClassification::factory()->create([
            'name' => 'Life Member',
            'is_active' => true,
            'is_default' => false,
        ]);

        $member = Member::factory()
            ->forClassification($regular)
            ->withHistoricalProvenance(
                'synthetic-legacy-2026-12',
                'legacy_members',
                'syn-hook-1001',
                'Regular Member - Original',
            )
            ->create([
                'first_name' => 'Elena',
                'last_name' => 'Santos',
                'designations' => [],
            ]);

        $staffManager = User::factory()->create(['member_id' => null]);
        $staffManager->grantPermission(Permission::ManageMembers);

        $lockObservedBeforeHook = false;
        $queries = [];

        DB::listen(static function (QueryExecuted $query) use (&$queries): void {
            $queries[] = strtolower($query->sql);
        });

        $capturedHookCalls = [];
        $hookSpy = new class($capturedHookCalls, $queries, $lockObservedBeforeHook) implements MemberClassificationChangeHook
        {
            /**
             * @param  list<array{event: MemberClassificationOrDesignationChanged, transactionLevel: int, persistedClassificationId: int}>  $calls
             * @param  list<string>  $queries
             */
            public function __construct(
                private array &$calls,
                private array &$queries,
                private bool &$lockObservedBeforeHook,
            ) {}

            public function handle(MemberClassificationOrDesignationChanged $event): void
            {
                foreach ($this->queries as $sql) {
                    if (str_contains($sql, 'from "members"') && str_contains($sql, 'for update')) {
                        $this->lockObservedBeforeHook = true;
                        break;
                    }
                }

                $persisted = Member::query()->findOrFail($event->memberId);

                $this->calls[] = [
                    'event' => $event,
                    'transactionLevel' => DB::transactionLevel(),
                    'persistedClassificationId' => (int) $persisted->membership_classification_id,
                ];
            }
        };

        $this->app->instance(MemberClassificationChangeHook::class, $hookSpy);

        $capturedLaravelEvents = [];
        Event::listen(
            MemberClassificationOrDesignationChanged::class,
            static function (MemberClassificationOrDesignationChanged $event) use (&$capturedLaravelEvents): void {
                $capturedLaravelEvents[] = [
                    'event' => $event,
                    'transactionLevel' => DB::transactionLevel(),
                ];
            },
        );

        $this->actingAs($staffManager)
            ->patch("/staff/members/{$member->id}", [
                'first_name' => $member->first_name,
                'last_name' => $member->last_name,
                'membership_classification_id' => $lifeMember->id,
                'designations' => ['Past President'],
                'standing' => MemberStanding::Active->value,
                'external_approval_reference' => 'BOARD-Q17-01',
                'change_reason' => 'Approved classification and designation update.',
            ])
            ->assertRedirect("/staff/members/{$member->id}/edit");

        $this->assertTrue($lockObservedBeforeHook);
        $this->assertCount(1, $capturedHookCalls);
        $this->assertGreaterThan(0, $capturedHookCalls[0]['transactionLevel']);
        $this->assertSame($lifeMember->id, $capturedHookCalls[0]['persistedClassificationId']);

        $hookEvent = $capturedHookCalls[0]['event'];
        $this->assertSame($member->id, $hookEvent->memberId);
        $this->assertSame($staffManager->id, $hookEvent->actorUserId);
        $this->assertSame($regular->id, $hookEvent->previousClassificationId);
        $this->assertSame($lifeMember->id, $hookEvent->newClassificationId);
        $this->assertSame([], $hookEvent->previousDesignations);
        $this->assertSame(['Past President'], $hookEvent->newDesignations);
        $this->assertTrue($hookEvent->classificationChanged);
        $this->assertTrue($hookEvent->designationsChanged);
        $this->assertSame('BOARD-Q17-01', $hookEvent->externalApprovalReference);

        $this->assertCount(1, $capturedLaravelEvents);
        $this->assertGreaterThan(0, $capturedLaravelEvents[0]['transactionLevel']);
        $this->assertSame($member->id, $capturedLaravelEvents[0]['event']->memberId);

        $member->refresh();
        $this->assertSame('Regular Member - Original', $member->historical_classification);
        $this->assertSame('syn-hook-1001', $member->legacy_source_record_ref);
    }

    public function test_hook_does_not_fire_when_only_non_classification_fields_change_or_designation_order_is_equivalent(): void
    {
        $regular = MembershipClassification::activeDefault();
        $member = Member::factory()
            ->forClassification($regular)
            ->create([
                'first_name' => 'Marco',
                'last_name' => 'Reyes',
                'phone' => '+63 918 555 0001',
                'designations' => ['Past President', 'Officer'],
            ]);

        $staffManager = User::factory()->create(['member_id' => null]);
        $staffManager->grantPermission(Permission::ManageMembers);

        $callCount = 0;
        $this->app->instance(MemberClassificationChangeHook::class, new class($callCount) implements MemberClassificationChangeHook
        {
            public function __construct(private int &$callCount) {}

            public function handle(MemberClassificationOrDesignationChanged $event): void
            {
                $this->callCount++;
            }
        });

        $this->actingAs($staffManager)
            ->patch("/staff/members/{$member->id}", [
                'first_name' => 'Marco',
                'last_name' => 'Reyes',
                'phone' => '+63 918 555 0002',
                'membership_classification_id' => $regular->id,
                'designations' => ['Officer', 'Past President'],
                'standing' => MemberStanding::Resigned->value,
                'external_approval_reference' => 'BOARD-RESIGN-01',
                'change_reason' => 'Approved member resignation.',
            ])
            ->assertRedirect("/staff/members/{$member->id}/edit");

        $this->assertSame(0, $callCount);
        $this->assertSame(MemberStanding::Resigned, $member->fresh()?->standing);
        $this->assertSame(1, MemberAdminEvent::query()->where('member_id', $member->id)->count());
    }

    public function test_hook_failure_rolls_back_member_update_and_audit_event_atomically(): void
    {
        $regular = MembershipClassification::activeDefault();
        $lifeMember = MembershipClassification::factory()->create([
            'name' => 'Life Member',
            'is_active' => true,
            'is_default' => false,
        ]);

        $member = Member::factory()
            ->forClassification($regular)
            ->create([
                'first_name' => 'Clara',
                'last_name' => 'Bautista',
                'designations' => [],
            ]);

        $staffManager = User::factory()->create(['member_id' => null]);
        $staffManager->grantPermission(Permission::ManageMembers);

        $this->app->instance(MemberClassificationChangeHook::class, new class implements MemberClassificationChangeHook
        {
            public function handle(MemberClassificationOrDesignationChanged $event): void
            {
                throw new RuntimeException('Downstream review hook failed.');
            }
        });

        $this->actingAs($staffManager)
            ->patch("/staff/members/{$member->id}", [
                'first_name' => 'Clara',
                'last_name' => 'Bautista',
                'membership_classification_id' => $lifeMember->id,
                'designations' => ['Officer'],
                'standing' => MemberStanding::Active->value,
                'external_approval_reference' => 'BOARD-HOOK-ROLLBACK-01',
                'change_reason' => 'Approved update testing atomic hook rollback.',
            ])
            ->assertRedirect("/staff/members/{$member->id}/edit")
            ->assertSessionHasErrors('member');

        $member->refresh();
        $this->assertSame($regular->id, $member->membership_classification_id);
        $this->assertSame([], $member->designations);
        $this->assertSame(0, MemberAdminEvent::query()->where('member_id', $member->id)->count());
    }
}
