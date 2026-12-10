<?php

namespace Tests\Feature;

use App\Contracts\Finance\ObligationSettlementGuard;
use App\Enums\ObligationEventType;
use App\Enums\ObligationKind;
use App\Enums\ObligationProvenanceSource;
use App\Enums\ObligationStatus;
use App\Enums\Permission;
use App\Models\BalanceDefinition;
use App\Models\FeeSchedule;
use App\Models\FiscalYear;
use App\Models\Member;
use App\Models\Obligation;
use App\Models\ObligationEvent;
use App\Models\User;
use App\Support\Finance\ObligationSettlementStatus;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ObligationRevisionAndVoidTest extends TestCase
{
    use RefreshDatabase;

    public function test_review_dismiss_revise_and_void_routes_deny_unauthorized_users_and_expose_no_hard_delete_endpoint(): void
    {
        $member = Member::factory()->create();
        $obligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'needs_review' => true,
            'review_flagged_at' => now()->utc(),
            'review_flag_reason' => 'Member classification changed; review assessment.',
        ]);

        $memberUser = User::factory()->forMember($member)->create();
        $outsider = User::factory()->create(['member_id' => null]);
        $rosterStaff = User::factory()->create(['member_id' => null]);
        $rosterStaff->grantPermission(Permission::BrowseRoster);
        $rosterStaff->grantPermission(Permission::ManageFinanceSchedules);

        $dismissPayload = ['reason' => 'Verified classification change does not affect current year.'];
        $revisePayload = [
            'components' => [
                ['component_type' => 'pma_dues', 'label' => 'PMA Dues', 'amount' => '1500.00', 'is_exempt' => false],
                ['component_type' => 'acms_dues', 'label' => 'ACMS Dues', 'amount' => '0.00', 'is_exempt' => true],
                ['component_type' => 'mutual_aid_dues', 'label' => 'Mutual Aid Dues', 'amount' => '500.00', 'is_exempt' => false],
            ],
            'reason' => 'Applied approved Life Member exemption.',
        ];
        $voidPayload = ['reason' => 'Assigned in error.'];

        $this->post("/staff/finance/obligations/{$obligation->id}/dismiss-review", $dismissPayload)->assertRedirect('/login');
        $this->patch("/staff/finance/obligations/{$obligation->id}", $revisePayload)->assertRedirect('/login');
        $this->post("/staff/finance/obligations/{$obligation->id}/void", $voidPayload)->assertRedirect('/login');

        foreach ([$memberUser, $outsider, $rosterStaff] as $unauthorized) {
            $this->actingAs($unauthorized)
                ->post("/staff/finance/obligations/{$obligation->id}/dismiss-review", $dismissPayload)
                ->assertForbidden();

            $this->actingAs($unauthorized)
                ->post('/staff/finance/obligations/99999999/dismiss-review', $dismissPayload)
                ->assertForbidden();

            $this->actingAs($unauthorized)
                ->patch("/staff/finance/obligations/{$obligation->id}", $revisePayload)
                ->assertForbidden();

            $this->actingAs($unauthorized)
                ->patch('/staff/finance/obligations/99999999', $revisePayload)
                ->assertForbidden();

            $this->actingAs($unauthorized)
                ->post("/staff/finance/obligations/{$obligation->id}/void", $voidPayload)
                ->assertForbidden();

            $this->actingAs($unauthorized)
                ->post('/staff/finance/obligations/99999999/void', $voidPayload)
                ->assertForbidden();
        }

        $operator = User::factory()->create(['member_id' => null]);
        $operator->grantPermission(Permission::ManageFinanceAssessments);

        $this->actingAs($operator)
            ->delete("/staff/finance/obligations/{$obligation->id}")
            ->assertStatus(405);

        $this->assertDatabaseHas('obligations', ['id' => $obligation->id]);
        $this->assertSame(0, ObligationEvent::query()->count());
    }

    public function test_authorized_staff_can_dismiss_review_revise_unpaid_obligations_and_void_non_destructively_with_immutable_audit_events(): void
    {
        $member = Member::factory()->create();
        $fy = FiscalYear::factory()->forStartYear(2025)->create();
        $schedule = FeeSchedule::factory()->create([
            'fiscal_year_id' => $fy->id,
            'nominal_total' => '2900.00',
        ]);

        $dues = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy->id,
            'fee_schedule_id' => $schedule->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'needs_review' => true,
            'review_flagged_at' => now()->utc(),
            'review_flag_reason' => 'Member classification changed; review assessment.',
        ]);

        $dues->refresh();
        $originalBreakdown = $dues->original_component_breakdown;

        $balanceDefinition = BalanceDefinition::factory()->create();
        $balance = Obligation::factory()->historicalBalance($balanceDefinition)->create([
            'member_id' => $member->id,
            'original_amount_owed' => '1500.00',
            'amount_owed' => '1500.00',
        ]);

        $operator = User::factory()->create(['member_id' => null]);
        $operator->grantPermission(Permission::ManageFinanceAssessments);

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post("/staff/finance/obligations/{$dues->id}/dismiss-review", [
                'reason' => '  Confirmed member remained Regular at assessment cut-off.  ',
                'external_approval_reference' => '  TREAS-2026-01  ',
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHas('status', 'Review flag has been dismissed.');

        $dues->refresh();
        $this->assertFalse($dues->needs_review);
        $this->assertNull($dues->review_flagged_at);
        $this->assertNull($dues->review_flag_reason);
        $this->assertSame('2900.00', $dues->amount_owed->toDecimalString());
        $this->assertSame('2900.00', $dues->original_amount_owed->toDecimalString());

        $dismissEvent = ObligationEvent::query()
            ->where('obligation_id', $dues->id)
            ->where('event_type', ObligationEventType::ReviewDismissed->value)
            ->firstOrFail();

        $this->assertSame($operator->id, $dismissEvent->actor_user_id);
        $this->assertSame('2900.00', $dismissEvent->before_amount_owed->toDecimalString());
        $this->assertSame('2900.00', $dismissEvent->after_amount_owed->toDecimalString());
        $this->assertSame('Confirmed member remained Regular at assessment cut-off.', $dismissEvent->reason);
        $this->assertSame('TREAS-2026-01', $dismissEvent->external_approval_reference);

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->patch("/staff/finance/obligations/{$dues->id}", [
                'components' => [
                    ['component_type' => 'pma_dues', 'label' => 'PMA Dues', 'amount' => '1500.10', 'is_exempt' => false],
                    ['component_type' => 'acms_dues', 'label' => 'ACMS Dues', 'amount' => '0.00', 'is_exempt' => true],
                    ['component_type' => 'mutual_aid_dues', 'label' => 'Mutual Aid Dues', 'amount' => '500.20', 'is_exempt' => false],
                ],
                'reason' => 'Applied approved ACMS dues exemption.',
                'external_approval_reference' => 'BOARD-2026-07',
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHas('status', 'Obligation has been revised.');

        $dues->refresh();
        $this->assertSame('2000.30', $dues->amount_owed->toDecimalString());
        $this->assertSame('2900.00', $dues->original_amount_owed->toDecimalString());
        $this->assertSame($originalBreakdown, $dues->original_component_breakdown);
        $this->assertSame('0.00', $dues->component_breakdown[1]['amount'] ?? null);
        $this->assertTrue($dues->component_breakdown[1]['isExempt'] ?? false);

        $reviseEvent = ObligationEvent::query()
            ->where('obligation_id', $dues->id)
            ->where('event_type', ObligationEventType::Revised->value)
            ->firstOrFail();

        $this->assertSame('2900.00', $reviseEvent->before_amount_owed->toDecimalString());
        $this->assertSame('2000.30', $reviseEvent->after_amount_owed->toDecimalString());
        $this->assertSame('Applied approved ACMS dues exemption.', $reviseEvent->reason);
        $this->assertSame('BOARD-2026-07', $reviseEvent->external_approval_reference);

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->patch("/staff/finance/obligations/{$balance->id}", [
                'amount_owed' => '1425.75',
                'reason' => 'Corrected paper transcription typo.',
                'external_approval_reference' => 'LEDGER-ERR-12',
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHas('status', 'Obligation has been revised.');

        $balance->refresh();
        $this->assertSame('1425.75', $balance->amount_owed->toDecimalString());
        $this->assertSame('1500.00', $balance->original_amount_owed->toDecimalString());
        $this->assertNull($balance->component_breakdown);
        $this->assertNull($balance->original_component_breakdown);

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post("/staff/finance/obligations/{$dues->id}/void", [
                'reason' => 'Duplicate schedule assignment superseded.',
                'external_approval_reference' => 'TREAS-VOID-03',
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHas('status', 'Obligation has been voided.');

        $dues->refresh();
        $this->assertSame(ObligationStatus::Voided, $dues->status);
        $this->assertNotNull($dues->voided_at);
        $this->assertSame('2000.30', $dues->amount_owed->toDecimalString());
        $this->assertSame('2900.00', $dues->original_amount_owed->toDecimalString());
        $this->assertSame($originalBreakdown, $dues->original_component_breakdown);

        $voidEvent = ObligationEvent::query()
            ->where('obligation_id', $dues->id)
            ->where('event_type', ObligationEventType::Voided->value)
            ->firstOrFail();

        $this->assertSame(ObligationStatus::Active, $voidEvent->before_status);
        $this->assertSame(ObligationStatus::Voided, $voidEvent->after_status);
        $this->assertSame('TREAS-VOID-03', $voidEvent->external_approval_reference);

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->patch("/staff/finance/obligations/{$dues->id}", [
                'components' => [
                    ['component_type' => 'pma_dues', 'label' => 'PMA Dues', 'amount' => '1000.00', 'is_exempt' => false],
                ],
                'reason' => 'Should fail on voided obligation.',
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasErrors('obligation');

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->post("/staff/finance/obligations/{$dues->id}/void", [
                'reason' => 'Should fail when already voided.',
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasErrors('obligation');
    }

    public function test_settlement_guard_blocks_revising_and_voiding_after_acquiring_obligation_for_update_lock(): void
    {
        $member = Member::factory()->create();
        $obligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'status' => ObligationStatus::Active,
        ]);

        $operator = User::factory()->create(['member_id' => null]);
        $operator->grantPermission(Permission::ManageFinanceAssessments);

        $blockingStatuses = [
            new ObligationSettlementStatus(hasConfirmedPayments: true),
            new ObligationSettlementStatus(hasPaymentAllocations: true),
            new ObligationSettlementStatus(hasActiveAwaitingReviewSubmissions: true),
        ];

        foreach ($blockingStatuses as $status) {
            $queries = [];
            $lockSeenBeforeGuard = false;

            DB::listen(static function (QueryExecuted $query) use (&$queries): void {
                $queries[] = strtolower($query->sql);
            });

            $this->app->instance(
                ObligationSettlementGuard::class,
                new class($status, $queries, $lockSeenBeforeGuard) implements ObligationSettlementGuard
                {
                    /**
                     * @param  list<string>  $queries
                     */
                    public function __construct(
                        private readonly ObligationSettlementStatus $status,
                        private array &$queries,
                        private bool &$lockSeenBeforeGuard,
                    ) {}

                    public function inspect(Obligation $obligation): ObligationSettlementStatus
                    {
                        foreach ($this->queries as $sql) {
                            if (
                                str_contains($sql, 'from "obligations"')
                                && str_contains($sql, 'order by "id" asc')
                                && str_contains($sql, 'for update')
                            ) {
                                $this->lockSeenBeforeGuard = true;
                                break;
                            }
                        }

                        return $this->status;
                    }
                },
            );

            $this->actingAs($operator)
                ->from('/staff/finance/assessments')
                ->patch("/staff/finance/obligations/{$obligation->id}", [
                    'components' => [
                        ['component_type' => 'pma_dues', 'label' => 'PMA Dues', 'amount' => '1000.00', 'is_exempt' => false],
                        ['component_type' => 'acms_dues', 'label' => 'ACMS Dues', 'amount' => '500.00', 'is_exempt' => false],
                        ['component_type' => 'mutual_aid_dues', 'label' => 'Mutual Aid Dues', 'amount' => '200.00', 'is_exempt' => false],
                    ],
                    'reason' => 'Attempted revision on settled obligation.',
                ])
                ->assertRedirect('/staff/finance/assessments')
                ->assertSessionHasErrors('obligation');

            $this->assertTrue($lockSeenBeforeGuard);

            $lockSeenBeforeGuard = false;
            $queries = [];

            $this->actingAs($operator)
                ->from('/staff/finance/assessments')
                ->post("/staff/finance/obligations/{$obligation->id}/void", [
                    'reason' => 'Attempted void on settled obligation.',
                ])
                ->assertRedirect('/staff/finance/assessments')
                ->assertSessionHasErrors('obligation');

            $this->assertTrue($lockSeenBeforeGuard);
        }

        $obligation->refresh();
        $this->assertSame(ObligationStatus::Active, $obligation->status);
        $this->assertNull($obligation->voided_at);
        $this->assertSame('2900.00', $obligation->amount_owed->toDecimalString());
        $this->assertSame(0, ObligationEvent::query()->count());
    }

    public function test_staff_member_detail_screen_displays_obligations_original_vs_current_review_flags_provenance_and_revision_history(): void
    {
        $member = Member::factory()->create([
            'first_name' => 'Elena',
            'last_name' => 'Santos',
        ]);
        $balanceDefinition = BalanceDefinition::factory()->create([
            'title' => 'Pre-2024 Dues Arrears',
            'is_active' => true,
        ]);

        $operator = User::factory()->create([
            'email' => 'finance.auditor@synthetic.acms.test',
            'member_id' => null,
        ]);
        $operator->grantPermission(Permission::BrowseRoster);
        $operator->grantPermission(Permission::ManageFinanceAssessments);

        $balance = Obligation::factory()->historicalBalance($balanceDefinition)->create([
            'member_id' => $member->id,
            'assigned_by_user_id' => $operator->id,
            'original_amount_owed' => '1500.00',
            'amount_owed' => '1350.50',
            'covered_period_label' => 'Pre-2024 Paper Ledger',
            'provenance_source' => ObligationProvenanceSource::PaperRecord,
            'provenance_notes' => 'Treasurer ledger page 7.',
        ]);

        ObligationEvent::query()->create([
            'obligation_id' => $balance->id,
            'actor_user_id' => $operator->id,
            'event_type' => ObligationEventType::Revised,
            'occurred_at' => now()->utc(),
            'before_amount_owed' => '1500.00',
            'after_amount_owed' => '1350.50',
            'before_component_breakdown' => null,
            'after_component_breakdown' => null,
            'before_status' => ObligationStatus::Active,
            'after_status' => ObligationStatus::Active,
            'reason' => 'Adjusted per audited ledger.',
            'external_approval_reference' => 'AUDIT-2026-02',
        ]);

        $readOnlyRosterStaff = User::factory()->create(['member_id' => null]);
        $readOnlyRosterStaff->grantPermission(Permission::BrowseRoster);

        $this->actingAs($readOnlyRosterStaff)
            ->get("/staff/members/{$member->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/members/show')
                ->has('obligations', 1)
                ->where('obligations.0.id', (string) $balance->id)
                ->where('obligations.0.originalAmountOwed', '1500.00')
                ->where('obligations.0.amountOwed', '1350.50')
                ->where('obligations.0.provenanceSource', 'paper_record')
                ->where('obligations.0.coveredPeriodLabel', 'Pre-2024 Paper Ledger')
                ->has('obligations.0.events', 1)
                ->where('obligations.0.events.0.reason', 'Adjusted per audited ledger.')
                ->where('obligations.0.events.0.externalApprovalReference', 'AUDIT-2026-02')
                ->where('obligationManagement', null)
            );

        $this->actingAs($operator)
            ->get("/staff/members/{$member->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/members/show')
                ->has('obligations', 1)
                ->has('obligationManagement.balanceDefinitionOptions', 1)
                ->has('obligationManagement.provenanceSources', 3)
            );
    }

    public function test_adding_component_exemption_updates_exemption_basis_preserves_original_and_records_event_snapshots(): void
    {
        $member = Member::factory()->create();
        $fy = FiscalYear::factory()->forStartYear(2025)->create();
        $schedule = FeeSchedule::factory()->create([
            'fiscal_year_id' => $fy->id,
            'nominal_total' => '2900.00',
        ]);

        $obligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy->id,
            'fee_schedule_id' => $schedule->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'original_exemption_basis' => null,
            'exemption_basis' => null,
        ]);

        $operator = User::factory()->create(['member_id' => null]);
        $operator->grantPermission(Permission::BrowseRoster);
        $operator->grantPermission(Permission::ManageFinanceAssessments);

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->patch("/staff/finance/obligations/{$obligation->id}", [
                'components' => [
                    ['component_type' => 'pma_dues', 'label' => 'PMA Dues', 'amount' => '1500.00', 'is_exempt' => false],
                    ['component_type' => 'acms_dues', 'label' => 'ACMS Dues', 'amount' => '0.00', 'is_exempt' => true],
                    ['component_type' => 'mutual_aid_dues', 'label' => 'Mutual Aid Dues', 'amount' => '500.00', 'is_exempt' => false],
                ],
                'exemption_rule_label' => '  Board ACMS Exemption  ',
                'exemption_notes' => '  Approved by executive board.  ',
                'reason' => 'Applied approved ACMS component exemption.',
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHas('status', 'Obligation has been revised.');

        $expectedAfterBasis = [
            'ruleLabel' => 'Board ACMS Exemption',
            'notes' => 'Approved by executive board.',
            'exemptComponents' => ['acms_dues'],
        ];

        $obligation->refresh();
        $this->assertSame('2000.00', $obligation->amount_owed->toDecimalString());
        $this->assertSame('2900.00', $obligation->original_amount_owed->toDecimalString());
        $this->assertNull($obligation->original_exemption_basis);
        $this->assertEquals($expectedAfterBasis, $obligation->exemption_basis);

        $event = ObligationEvent::query()
            ->where('obligation_id', $obligation->id)
            ->where('event_type', ObligationEventType::Revised->value)
            ->firstOrFail();

        $this->assertNull($event->before_exemption_basis);
        $this->assertEquals($expectedAfterBasis, $event->after_exemption_basis);

        $this->actingAs($operator)
            ->get("/staff/members/{$member->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/members/show')
                ->where('obligations.0.originalExemptionBasis', null)
                ->where('obligations.0.exemptionBasis.ruleLabel', 'Board ACMS Exemption')
                ->where('obligations.0.exemptionBasis.notes', 'Approved by executive board.')
                ->where('obligations.0.exemptionBasis.exemptComponents', ['acms_dues'])
                ->where('obligations.0.events.0.beforeExemptionBasis', null)
                ->where('obligations.0.events.0.afterExemptionBasis.ruleLabel', 'Board ACMS Exemption')
                ->where('obligations.0.events.0.afterExemptionBasis.exemptComponents', ['acms_dues'])
            );
    }

    public function test_removing_all_component_exemptions_clears_stale_exemption_basis_preserves_original_and_records_event_snapshots(): void
    {
        $member = Member::factory()->create();
        $fy = FiscalYear::factory()->forStartYear(2025)->create();
        $schedule = FeeSchedule::factory()->create([
            'fiscal_year_id' => $fy->id,
            'nominal_total' => '2000.00',
        ]);

        $initialBreakdown = [
            ['componentType' => 'pma_dues', 'label' => 'PMA Dues', 'amount' => '1500.00', 'isExempt' => false, 'sortOrder' => 0],
            ['componentType' => 'acms_dues', 'label' => 'ACMS Dues', 'amount' => '0.00', 'isExempt' => true, 'sortOrder' => 1],
            ['componentType' => 'mutual_aid_dues', 'label' => 'Mutual Aid Dues', 'amount' => '500.00', 'isExempt' => false, 'sortOrder' => 2],
        ];
        $initialBasis = [
            'ruleLabel' => 'Life Member ACMS Exemption',
            'notes' => 'Original schedule basis.',
            'exemptComponents' => ['acms_dues'],
        ];

        $obligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy->id,
            'fee_schedule_id' => $schedule->id,
            'original_amount_owed' => '2000.00',
            'amount_owed' => '2000.00',
            'original_component_breakdown' => $initialBreakdown,
            'component_breakdown' => $initialBreakdown,
            'original_exemption_basis' => $initialBasis,
            'exemption_basis' => $initialBasis,
        ]);

        $operator = User::factory()->create(['member_id' => null]);
        $operator->grantPermission(Permission::ManageFinanceAssessments);

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->patch("/staff/finance/obligations/{$obligation->id}", [
                'components' => [
                    ['component_type' => 'pma_dues', 'label' => 'PMA Dues', 'amount' => '1500.00', 'is_exempt' => false],
                    ['component_type' => 'acms_dues', 'label' => 'ACMS Dues', 'amount' => '900.00', 'is_exempt' => false],
                    ['component_type' => 'mutual_aid_dues', 'label' => 'Mutual Aid Dues', 'amount' => '500.00', 'is_exempt' => false],
                ],
                'reason' => 'Removed exemption after eligibility audit.',
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHas('status', 'Obligation has been revised.');

        $obligation->refresh();
        $this->assertSame('2900.00', $obligation->amount_owed->toDecimalString());
        $this->assertSame('2000.00', $obligation->original_amount_owed->toDecimalString());
        $this->assertNull($obligation->exemption_basis);
        $this->assertEquals($initialBasis, $obligation->original_exemption_basis);

        $event = ObligationEvent::query()
            ->where('obligation_id', $obligation->id)
            ->where('event_type', ObligationEventType::Revised->value)
            ->firstOrFail();

        $this->assertEquals($initialBasis, $event->before_exemption_basis);
        $this->assertNull($event->after_exemption_basis);
    }

    public function test_updating_exemption_label_and_notes_on_exempt_assessment_persists_and_records_event_snapshots(): void
    {
        $member = Member::factory()->create();
        $fy = FiscalYear::factory()->forStartYear(2025)->create();
        $schedule = FeeSchedule::factory()->create([
            'fiscal_year_id' => $fy->id,
            'nominal_total' => '2000.00',
        ]);

        $initialBreakdown = [
            ['componentType' => 'pma_dues', 'label' => 'PMA Dues', 'amount' => '1500.00', 'isExempt' => false, 'sortOrder' => 0],
            ['componentType' => 'acms_dues', 'label' => 'ACMS Dues', 'amount' => '0.00', 'isExempt' => true, 'sortOrder' => 1],
            ['componentType' => 'mutual_aid_dues', 'label' => 'Mutual Aid Dues', 'amount' => '500.00', 'isExempt' => false, 'sortOrder' => 2],
        ];
        $initialBasis = [
            'ruleLabel' => 'Life Member',
            'notes' => 'Initial note.',
            'exemptComponents' => ['acms_dues'],
        ];

        $obligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy->id,
            'fee_schedule_id' => $schedule->id,
            'original_amount_owed' => '2000.00',
            'amount_owed' => '2000.00',
            'original_component_breakdown' => $initialBreakdown,
            'component_breakdown' => $initialBreakdown,
            'original_exemption_basis' => $initialBasis,
            'exemption_basis' => $initialBasis,
        ]);

        $operator = User::factory()->create(['member_id' => null]);
        $operator->grantPermission(Permission::ManageFinanceAssessments);

        $updatedBasis = [
            'ruleLabel' => 'Senior Life Member',
            'notes' => 'Updated per board resolution.',
            'exemptComponents' => ['acms_dues'],
        ];

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->patch("/staff/finance/obligations/{$obligation->id}", [
                'components' => [
                    ['component_type' => 'pma_dues', 'label' => 'PMA Dues', 'amount' => '1500.00', 'is_exempt' => false],
                    ['component_type' => 'acms_dues', 'label' => 'ACMS Dues', 'amount' => '0.00', 'is_exempt' => true],
                    ['component_type' => 'mutual_aid_dues', 'label' => 'Mutual Aid Dues', 'amount' => '500.00', 'is_exempt' => false],
                ],
                'exemption_rule_label' => 'Senior Life Member',
                'exemption_notes' => 'Updated per board resolution.',
                'reason' => 'Clarified exemption label and board citation.',
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHas('status', 'Obligation has been revised.');

        $obligation->refresh();
        $this->assertEquals($updatedBasis, $obligation->exemption_basis);
        $this->assertEquals($initialBasis, $obligation->original_exemption_basis);

        $event = ObligationEvent::query()
            ->where('obligation_id', $obligation->id)
            ->where('event_type', ObligationEventType::Revised->value)
            ->firstOrFail();

        $this->assertEquals($initialBasis, $event->before_exemption_basis);
        $this->assertEquals($updatedBasis, $event->after_exemption_basis);

        $this->actingAs($operator)
            ->from('/staff/finance/assessments')
            ->patch("/staff/finance/obligations/{$obligation->id}", [
                'components' => [
                    ['component_type' => 'pma_dues', 'label' => 'PMA Dues', 'amount' => '1500.00', 'is_exempt' => false],
                    ['component_type' => 'acms_dues', 'label' => 'ACMS Dues', 'amount' => '0.00', 'is_exempt' => true],
                    ['component_type' => 'mutual_aid_dues', 'label' => 'Mutual Aid Dues', 'amount' => '500.00', 'is_exempt' => false],
                ],
                'exemption_rule_label' => 'Senior Life Member',
                'exemption_notes' => 'Updated per board resolution.',
                'reason' => 'No-op retry.',
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasErrors('obligation');
    }
}
