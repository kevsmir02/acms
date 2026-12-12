<?php

namespace Tests\Feature;

use App\Enums\FeeScheduleComponentType;
use App\Enums\FeeScheduleKind;
use App\Enums\Permission;
use App\Models\FeeSchedule;
use App\Models\FiscalYear;
use App\Models\Member;
use App\Models\MembershipClassification;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FeeScheduleManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_postgresql_schema_uses_numeric_12_2_and_enforces_schedule_and_component_constraints(): void
    {
        $nominalTotalColumn = DB::selectOne(<<<'SQL'
            SELECT data_type, numeric_precision, numeric_scale
            FROM information_schema.columns
            WHERE table_schema = 'public'
              AND table_name = 'fee_schedules'
              AND column_name = 'nominal_total'
        SQL);

        $componentAmountColumn = DB::selectOne(<<<'SQL'
            SELECT data_type, numeric_precision, numeric_scale
            FROM information_schema.columns
            WHERE table_schema = 'public'
              AND table_name = 'fee_schedule_components'
              AND column_name = 'amount'
        SQL);

        $this->assertNotNull($nominalTotalColumn);
        $this->assertSame('numeric', $nominalTotalColumn->data_type);
        $this->assertSame(12, (int) $nominalTotalColumn->numeric_precision);
        $this->assertSame(2, (int) $nominalTotalColumn->numeric_scale);

        $this->assertNotNull($componentAmountColumn);
        $this->assertSame('numeric', $componentAmountColumn->data_type);
        $this->assertSame(12, (int) $componentAmountColumn->numeric_precision);
        $this->assertSame(2, (int) $componentAmountColumn->numeric_scale);

        $fiscalYear = FiscalYear::factory()->forStartYear(2025)->create();
        $schedule = FeeSchedule::factory()->create([
            'name' => 'Regular Annual Dues',
            'kind' => FeeScheduleKind::AnnualDues,
            'fiscal_year_id' => $fiscalYear->id,
            'nominal_total' => '2900.00',
        ]);

        $invalidSchedules = [
            [
                'data' => [
                    'name' => '   ',
                    'kind' => 'annual_dues',
                    'fiscal_year_id' => $fiscalYear->id,
                    'nominal_total' => '0.00',
                    'is_active' => true,
                    'deactivated_at' => null,
                ],
                'code' => '23514',
            ],
            [
                'data' => [
                    'name' => 'Bad Kind',
                    'kind' => 'invalid_kind',
                    'fiscal_year_id' => $fiscalYear->id,
                    'nominal_total' => '0.00',
                    'is_active' => true,
                    'deactivated_at' => null,
                ],
                'code' => '23514',
            ],
            [
                'data' => [
                    'name' => 'Negative Total',
                    'kind' => 'annual_dues',
                    'fiscal_year_id' => $fiscalYear->id,
                    'nominal_total' => '-1.00',
                    'is_active' => true,
                    'deactivated_at' => null,
                ],
                'code' => '23514',
            ],
            [
                'data' => [
                    'name' => '  regular annual dues  ',
                    'kind' => 'annual_dues',
                    'fiscal_year_id' => $fiscalYear->id,
                    'nominal_total' => '100.00',
                    'is_active' => true,
                    'deactivated_at' => null,
                ],
                'code' => '23505',
            ],
        ];

        foreach ($invalidSchedules as $case) {
            try {
                DB::transaction(static function () use ($case): void {
                    DB::table('fee_schedules')->insert(array_merge($case['data'], [
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]));
                });

                $this->fail(sprintf('Expected SQLSTATE %s for invalid fee schedule.', $case['code']));
            } catch (QueryException $exception) {
                $this->assertSame($case['code'], $exception->getCode());
            }
        }

        DB::table('fee_schedule_components')->insert([
            'fee_schedule_id' => $schedule->id,
            'component_type' => FeeScheduleComponentType::PmaDues->value,
            'label' => 'PMA Dues',
            'amount' => '1500.00',
            'is_exempt' => false,
            'sort_order' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $invalidComponents = [
            [
                'data' => [
                    'component_type' => 'acms_dues',
                    'label' => 'ACMS Dues',
                    'amount' => '-0.01',
                    'is_exempt' => false,
                ],
                'code' => '23514',
            ],
            [
                'data' => [
                    'component_type' => 'acms_dues',
                    'label' => 'ACMS Dues',
                    'amount' => '500.00',
                    'is_exempt' => true,
                ],
                'code' => '23514',
            ],
            [
                'data' => [
                    'component_type' => 'additional_fee',
                    'label' => 'Exempt Induction',
                    'amount' => '0.00',
                    'is_exempt' => true,
                ],
                'code' => '23514',
            ],
            [
                'data' => [
                    'component_type' => 'pma_dues',
                    'label' => 'Duplicate PMA Dues',
                    'amount' => '1500.00',
                    'is_exempt' => false,
                ],
                'code' => '23505',
            ],
        ];

        foreach ($invalidComponents as $case) {
            try {
                DB::transaction(static function () use ($schedule, $case): void {
                    DB::table('fee_schedule_components')->insert(array_merge($case['data'], [
                        'fee_schedule_id' => $schedule->id,
                        'sort_order' => 1,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]));
                });

                $this->fail(sprintf('Expected SQLSTATE %s for invalid fee schedule component.', $case['code']));
            } catch (QueryException $exception) {
                $this->assertSame($case['code'], $exception->getCode());
            }
        }
    }

    public function test_fee_schedule_routes_deny_guests_members_outsiders_and_staff_without_finance_schedule_permission(): void
    {
        $existing = FeeSchedule::factory()->create([
            'name' => 'Existing Schedule',
            'nominal_total' => '2900.00',
        ]);

        $designatedMember = Member::factory()->create([
            'membership_classification' => 'Life Member - Past President',
            'designations' => ['Past President', 'Officer'],
        ]);
        $memberAccount = User::factory()->forMember($designatedMember)->create();
        $outsider = User::factory()->create(['member_id' => null]);

        $otherStaff = User::factory()->create(['member_id' => null]);
        $otherStaff->grantPermission(Permission::BrowseRoster);
        $otherStaff->grantPermission(Permission::ManageClassifications);

        $validPayload = [
            'name' => 'Unauthorized Schedule',
            'kind' => 'annual_dues',
            'components' => [
                ['component_type' => 'pma_dues', 'label' => 'PMA Dues', 'amount' => '1500.00', 'is_exempt' => false],
                ['component_type' => 'acms_dues', 'label' => 'ACMS Dues', 'amount' => '900.00', 'is_exempt' => false],
                ['component_type' => 'mutual_aid_dues', 'label' => 'Mutual Aid Dues', 'amount' => '500.00', 'is_exempt' => false],
            ],
        ];

        $this->get('/staff/finance/fee-schedules')->assertRedirect('/login');
        $this->post('/staff/finance/fee-schedules', $validPayload)->assertRedirect('/login');
        $this->patch("/staff/finance/fee-schedules/{$existing->id}", $validPayload)->assertRedirect('/login');
        $this->post("/staff/finance/fee-schedules/{$existing->id}/deactivate")->assertRedirect('/login');

        foreach ([$memberAccount, $outsider, $otherStaff] as $unauthorized) {
            $this->actingAs($unauthorized)
                ->get('/staff/finance/fee-schedules')
                ->assertForbidden();

            $this->actingAs($unauthorized)
                ->post('/staff/finance/fee-schedules', $validPayload)
                ->assertForbidden();

            $this->actingAs($unauthorized)
                ->patch("/staff/finance/fee-schedules/{$existing->id}", $validPayload)
                ->assertForbidden();

            $this->actingAs($unauthorized)
                ->patch('/staff/finance/fee-schedules/99999999', $validPayload)
                ->assertForbidden();

            $this->actingAs($unauthorized)
                ->post("/staff/finance/fee-schedules/{$existing->id}/deactivate")
                ->assertForbidden();

            $this->actingAs($unauthorized)
                ->post('/staff/finance/fee-schedules/99999999/deactivate')
                ->assertForbidden();
        }

        $this->assertSame(1, FeeSchedule::query()->count());
        $existing->refresh();
        $this->assertSame('Existing Schedule', $existing->name);
        $this->assertTrue($existing->is_active);
    }

    public function test_authorized_operator_creates_lists_edits_and_deactivates_fee_schedules_with_exact_centavo_arithmetic(): void
    {
        $regular = MembershipClassification::activeDefault();
        $activeLife = MembershipClassification::factory()->create([
            'name' => 'Life Member',
            'is_active' => true,
            'is_default' => false,
        ]);
        $inactiveLegacy = MembershipClassification::factory()->inactive()->create([
            'name' => 'Retired Legacy Classification',
            'is_default' => false,
        ]);
        $fy2025 = FiscalYear::factory()->forStartYear(2025)->create(['label' => 'FY 2025-2026']);

        $operator = User::factory()->create(['member_id' => null]);
        $operator->grantPermission(Permission::ManageFinanceSchedules);

        $this->actingAs($operator)
            ->from('/staff/finance/fee-schedules')
            ->post('/staff/finance/fee-schedules', [
                'name' => '  New Member Exact Centavo Schedule  ',
                'description' => '  Annual dues plus configurable induction component.  ',
                'kind' => 'new_member',
                'fiscal_year_id' => (string) $fy2025->id,
                'membership_classification_id' => (string) $regular->id,
                'nominal_total' => '1.00',
                'is_active' => false,
                'components' => [
                    ['component_type' => 'pma_dues', 'label' => 'PMA Dues', 'amount' => '1500.10', 'is_exempt' => false],
                    ['component_type' => 'acms_dues', 'label' => 'ACMS Dues', 'amount' => '900.20', 'is_exempt' => false],
                    ['component_type' => 'mutual_aid_dues', 'label' => 'Mutual Aid Dues', 'amount' => '500.05', 'is_exempt' => false],
                    ['component_type' => 'additional_fee', 'label' => 'Induction Fee', 'amount' => '349.65', 'is_exempt' => false],
                ],
            ])
            ->assertRedirect('/staff/finance/fee-schedules')
            ->assertSessionHas('status', 'Fee schedule "New Member Exact Centavo Schedule" has been created.');

        $created = FeeSchedule::query()
            ->with('components')
            ->where('name', 'New Member Exact Centavo Schedule')
            ->firstOrFail();

        $this->assertSame('3250.00', $created->nominal_total->toDecimalString());
        $this->assertTrue($created->is_active);
        $this->assertSame(4, $created->components->count());
        $this->assertSame('1500.10', $created->components[0]->amount->toDecimalString());
        $this->assertSame('900.20', $created->components[1]->amount->toDecimalString());
        $this->assertSame('500.05', $created->components[2]->amount->toDecimalString());
        $this->assertSame('349.65', $created->components[3]->amount->toDecimalString());

        $this->actingAs($operator)
            ->from('/staff/finance/fee-schedules')
            ->post('/staff/finance/fee-schedules', [
                'name' => 'Life Member Partial Exempt Dues',
                'kind' => 'annual_dues',
                'fiscal_year_id' => (string) $fy2025->id,
                'membership_classification_id' => (string) $activeLife->id,
                'exemption_rule_label' => 'Life Member ACMS Dues Exemption',
                'exemption_notes' => 'ACMS dues exempt; centavo check on PMA + Mutual Aid.',
                'components' => [
                    ['component_type' => 'pma_dues', 'label' => 'PMA Dues', 'amount' => '0.10', 'is_exempt' => false],
                    ['component_type' => 'acms_dues', 'label' => 'ACMS Dues', 'amount' => '0.00', 'is_exempt' => true],
                    ['component_type' => 'mutual_aid_dues', 'label' => 'Mutual Aid Dues', 'amount' => '0.20', 'is_exempt' => false],
                ],
            ])
            ->assertRedirect('/staff/finance/fee-schedules')
            ->assertSessionHasNoErrors();

        $exemptSchedule = FeeSchedule::query()
            ->where('name', 'Life Member Partial Exempt Dues')
            ->firstOrFail();

        $this->assertSame('0.30', $exemptSchedule->nominal_total->toDecimalString());
        $this->assertNotNull($exemptSchedule->exemption_metadata);
        $this->assertSame('Life Member ACMS Dues Exemption', $exemptSchedule->exemption_metadata['ruleLabel']);
        $this->assertSame('ACMS dues exempt; centavo check on PMA + Mutual Aid.', $exemptSchedule->exemption_metadata['notes']);
        $this->assertSame(['acms_dues'], $exemptSchedule->exemption_metadata['exemptComponents']);

        $this->actingAs($operator)
            ->from('/staff/finance/fee-schedules')
            ->post('/staff/finance/fee-schedules', [
                'name' => 'Special Building Levy',
                'kind' => 'special_assessment',
                'fiscal_year_id' => null,
                'membership_classification_id' => null,
                'components' => [
                    ['component_type' => 'additional_fee', 'label' => 'Facility Improvement Levy', 'amount' => '250.50', 'is_exempt' => false],
                ],
            ])
            ->assertRedirect('/staff/finance/fee-schedules')
            ->assertSessionHasNoErrors();

        $this->actingAs($operator)
            ->get('/staff/finance/fee-schedules')
            ->assertOk()
            ->assertInertia(function (Assert $page) use ($inactiveLegacy, $regular, $activeLife, $fy2025): Assert {
                return $page
                    ->component('staff/finance/fee-schedules/index')
                    ->has('feeSchedules', 3)
                    ->has('fiscalYearOptions', 1)
                    ->where('fiscalYearOptions.0.id', (string) $fy2025->id)
                    ->has('classificationOptions', 2)
                    ->where('classificationOptions', function ($options) use ($inactiveLegacy, $regular, $activeLife): bool {
                        $ids = collect($options)->pluck('id')->all();

                        return in_array((string) $regular->id, $ids, true)
                            && in_array((string) $activeLife->id, $ids, true)
                            && ! in_array((string) $inactiveLegacy->id, $ids, true);
                    })
                    ->where('feeSchedules', function ($schedules): bool {
                        $byName = collect($schedules)->keyBy('name');
                        $centavo = $byName->get('Life Member Partial Exempt Dues');
                        $newMember = $byName->get('New Member Exact Centavo Schedule');

                        return is_array($centavo)
                            && $centavo['nominalTotal'] === '0.30'
                            && $centavo['components'][0]['amount'] === '0.10'
                            && $centavo['components'][1]['amount'] === '0.00'
                            && $centavo['components'][1]['isExempt'] === true
                            && $centavo['components'][2]['amount'] === '0.20'
                            && is_array($newMember)
                            && $newMember['nominalTotal'] === '3250.00';
                    });
            });

        $this->actingAs($operator)
            ->from('/staff/finance/fee-schedules')
            ->post('/staff/finance/fee-schedules', [
                'name' => 'Schedule Targeting Inactive Classification',
                'kind' => 'annual_dues',
                'fiscal_year_id' => (string) $fy2025->id,
                'membership_classification_id' => (string) $inactiveLegacy->id,
                'components' => [
                    ['component_type' => 'pma_dues', 'label' => 'PMA Dues', 'amount' => '1500.00', 'is_exempt' => false],
                    ['component_type' => 'acms_dues', 'label' => 'ACMS Dues', 'amount' => '900.00', 'is_exempt' => false],
                    ['component_type' => 'mutual_aid_dues', 'label' => 'Mutual Aid Dues', 'amount' => '500.00', 'is_exempt' => false],
                ],
            ])
            ->assertRedirect('/staff/finance/fee-schedules')
            ->assertSessionHasErrors('membership_classification_id');

        $this->actingAs($operator)
            ->from('/staff/finance/fee-schedules')
            ->patch("/staff/finance/fee-schedules/{$created->id}", [
                'name' => 'Updated New Member Schedule',
                'description' => 'Updated component amounts.',
                'kind' => 'new_member',
                'fiscal_year_id' => (string) $fy2025->id,
                'membership_classification_id' => (string) $regular->id,
                'nominal_total' => '999999.00',
                'is_active' => false,
                'components' => [
                    ['component_type' => 'pma_dues', 'label' => 'PMA Dues', 'amount' => '1600.00', 'is_exempt' => false],
                    ['component_type' => 'acms_dues', 'label' => 'ACMS Dues', 'amount' => '950.50', 'is_exempt' => false],
                    ['component_type' => 'mutual_aid_dues', 'label' => 'Mutual Aid Dues', 'amount' => '500.25', 'is_exempt' => false],
                    ['component_type' => 'additional_fee', 'label' => 'Orientation Fee', 'amount' => '200.25', 'is_exempt' => false],
                ],
            ])
            ->assertRedirect('/staff/finance/fee-schedules')
            ->assertSessionHas('status', 'Fee schedule "Updated New Member Schedule" has been updated.');

        $created->refresh();
        $this->assertSame('Updated New Member Schedule', $created->name);
        $this->assertSame('3251.00', $created->nominal_total->toDecimalString());
        $this->assertTrue($created->is_active);

        $this->actingAs($operator)
            ->from('/staff/finance/fee-schedules')
            ->patch("/staff/finance/fee-schedules/{$created->id}", [
                'name' => 'Updated New Member Schedule',
                'kind' => 'new_member',
                'fiscal_year_id' => (string) $fy2025->id,
                'membership_classification_id' => (string) $inactiveLegacy->id,
                'components' => [
                    ['component_type' => 'pma_dues', 'label' => 'PMA Dues', 'amount' => '1600.00', 'is_exempt' => false],
                    ['component_type' => 'acms_dues', 'label' => 'ACMS Dues', 'amount' => '950.50', 'is_exempt' => false],
                    ['component_type' => 'mutual_aid_dues', 'label' => 'Mutual Aid Dues', 'amount' => '500.25', 'is_exempt' => false],
                    ['component_type' => 'additional_fee', 'label' => 'Orientation Fee', 'amount' => '200.25', 'is_exempt' => false],
                ],
            ])
            ->assertRedirect('/staff/finance/fee-schedules')
            ->assertSessionHasErrors('membership_classification_id');

        $this->actingAs($operator)
            ->from('/staff/finance/fee-schedules')
            ->post("/staff/finance/fee-schedules/{$created->id}/deactivate")
            ->assertRedirect('/staff/finance/fee-schedules')
            ->assertSessionHas('status', 'Fee schedule "Updated New Member Schedule" has been deactivated.');

        $created->refresh();
        $this->assertFalse($created->is_active);
        $this->assertNotNull($created->deactivated_at);

        $this->actingAs($operator)
            ->from('/staff/finance/fee-schedules')
            ->post("/staff/finance/fee-schedules/{$created->id}/deactivate")
            ->assertRedirect('/staff/finance/fee-schedules')
            ->assertSessionHas('status', 'Fee schedule "Updated New Member Schedule" is already inactive.');

        $this->actingAs($operator)
            ->delete("/staff/finance/fee-schedules/{$created->id}")
            ->assertStatus(405);

        $this->assertDatabaseHas('fee_schedules', ['id' => $created->id]);
    }

    public function test_fee_schedule_validation_rejects_malformed_amounts_non_zero_exempt_components_and_missing_required_components(): void
    {
        $operator = User::factory()->create(['member_id' => null]);
        $operator->grantPermission(Permission::ManageFinanceSchedules);

        $this->actingAs($operator)
            ->from('/staff/finance/fee-schedules')
            ->post('/staff/finance/fee-schedules', [
                'name' => 'Non Zero Exempt',
                'kind' => 'annual_dues',
                'components' => [
                    ['component_type' => 'pma_dues', 'label' => 'PMA Dues', 'amount' => '1500.00', 'is_exempt' => true],
                    ['component_type' => 'acms_dues', 'label' => 'ACMS Dues', 'amount' => '900.00', 'is_exempt' => false],
                    ['component_type' => 'mutual_aid_dues', 'label' => 'Mutual Aid Dues', 'amount' => '500.00', 'is_exempt' => false],
                ],
            ])
            ->assertRedirect('/staff/finance/fee-schedules')
            ->assertSessionHasErrors('components.0.amount');

        $this->actingAs($operator)
            ->from('/staff/finance/fee-schedules')
            ->post('/staff/finance/fee-schedules', [
                'name' => 'Three Decimal Amount',
                'kind' => 'annual_dues',
                'components' => [
                    ['component_type' => 'pma_dues', 'label' => 'PMA Dues', 'amount' => '1500.005', 'is_exempt' => false],
                    ['component_type' => 'acms_dues', 'label' => 'ACMS Dues', 'amount' => '900.00', 'is_exempt' => false],
                    ['component_type' => 'mutual_aid_dues', 'label' => 'Mutual Aid Dues', 'amount' => '500.00', 'is_exempt' => false],
                ],
            ])
            ->assertRedirect('/staff/finance/fee-schedules')
            ->assertSessionHasErrors('components.0.amount');

        $this->actingAs($operator)
            ->from('/staff/finance/fee-schedules')
            ->post('/staff/finance/fee-schedules', [
                'name' => 'New Member Missing Additional Fee',
                'kind' => 'new_member',
                'components' => [
                    ['component_type' => 'pma_dues', 'label' => 'PMA Dues', 'amount' => '1500.00', 'is_exempt' => false],
                    ['component_type' => 'acms_dues', 'label' => 'ACMS Dues', 'amount' => '900.00', 'is_exempt' => false],
                    ['component_type' => 'mutual_aid_dues', 'label' => 'Mutual Aid Dues', 'amount' => '500.00', 'is_exempt' => false],
                ],
            ])
            ->assertRedirect('/staff/finance/fee-schedules')
            ->assertSessionHasErrors('components');

        $this->assertSame(0, FeeSchedule::query()->count());
    }

    public function test_annual_dues_and_new_member_schedules_require_fiscal_year_while_special_assessments_may_omit_it(): void
    {
        $operator = User::factory()->create(['member_id' => null]);
        $operator->grantPermission(Permission::ManageFinanceSchedules);

        $this->actingAs($operator)
            ->from('/staff/finance/fee-schedules')
            ->post('/staff/finance/fee-schedules', [
                'name' => 'Yearless Annual Dues',
                'kind' => 'annual_dues',
                'fiscal_year_id' => null,
                'components' => [
                    ['component_type' => 'pma_dues', 'label' => 'PMA Dues', 'amount' => '1500.00', 'is_exempt' => false],
                    ['component_type' => 'acms_dues', 'label' => 'ACMS Dues', 'amount' => '900.00', 'is_exempt' => false],
                    ['component_type' => 'mutual_aid_dues', 'label' => 'Mutual Aid Dues', 'amount' => '500.00', 'is_exempt' => false],
                ],
            ])
            ->assertRedirect('/staff/finance/fee-schedules')
            ->assertSessionHasErrors('fiscal_year_id');

        $this->actingAs($operator)
            ->from('/staff/finance/fee-schedules')
            ->post('/staff/finance/fee-schedules', [
                'name' => 'Yearless New Member',
                'kind' => 'new_member',
                'fiscal_year_id' => null,
                'components' => [
                    ['component_type' => 'pma_dues', 'label' => 'PMA Dues', 'amount' => '1500.00', 'is_exempt' => false],
                    ['component_type' => 'acms_dues', 'label' => 'ACMS Dues', 'amount' => '900.00', 'is_exempt' => false],
                    ['component_type' => 'mutual_aid_dues', 'label' => 'Mutual Aid Dues', 'amount' => '500.00', 'is_exempt' => false],
                    ['component_type' => 'additional_fee', 'label' => 'Induction Fee', 'amount' => '350.00', 'is_exempt' => false],
                ],
            ])
            ->assertRedirect('/staff/finance/fee-schedules')
            ->assertSessionHasErrors('fiscal_year_id');

        $this->actingAs($operator)
            ->from('/staff/finance/fee-schedules')
            ->post('/staff/finance/fee-schedules', [
                'name' => 'Non-Annual Special Levy',
                'kind' => 'special_assessment',
                'fiscal_year_id' => null,
                'components' => [
                    ['component_type' => 'additional_fee', 'label' => 'Levy', 'amount' => '300.00', 'is_exempt' => false],
                ],
            ])
            ->assertRedirect('/staff/finance/fee-schedules')
            ->assertSessionHasNoErrors();

        $this->assertSame(1, FeeSchedule::query()->count());
        $this->assertNull(FeeSchedule::query()->sole()->fiscal_year_id);
    }

    public function test_mixed_special_assessment_with_annual_dues_components_requires_fiscal_year_on_create_and_revision(): void
    {
        $operator = User::factory()->create(['member_id' => null]);
        $operator->grantPermission(Permission::ManageFinanceSchedules);
        $fy = FiscalYear::factory()->forStartYear(2025)->create(['label' => 'FY 2025-2026']);

        $this->actingAs($operator)
            ->from('/staff/finance/fee-schedules')
            ->post('/staff/finance/fee-schedules', [
                'name' => 'Yearless Mixed Special Assessment',
                'kind' => 'special_assessment',
                'fiscal_year_id' => null,
                'components' => [
                    ['component_type' => 'pma_dues', 'label' => 'PMA Dues', 'amount' => '1500.00', 'is_exempt' => false],
                    ['component_type' => 'additional_fee', 'label' => 'Convention Levy', 'amount' => '300.00', 'is_exempt' => false],
                ],
            ])
            ->assertRedirect('/staff/finance/fee-schedules')
            ->assertSessionHasErrors('fiscal_year_id');

        $this->actingAs($operator)
            ->from('/staff/finance/fee-schedules')
            ->post('/staff/finance/fee-schedules', [
                'name' => 'Mixed Special Assessment FY 2025-2026',
                'kind' => 'special_assessment',
                'fiscal_year_id' => (string) $fy->id,
                'components' => [
                    ['component_type' => 'pma_dues', 'label' => 'PMA Dues', 'amount' => '1500.00', 'is_exempt' => false],
                    ['component_type' => 'additional_fee', 'label' => 'Convention Levy', 'amount' => '300.00', 'is_exempt' => false],
                ],
            ])
            ->assertRedirect('/staff/finance/fee-schedules')
            ->assertSessionHasNoErrors();

        $mixed = FeeSchedule::query()->where('name', 'Mixed Special Assessment FY 2025-2026')->sole();
        $this->assertSame($fy->id, $mixed->fiscal_year_id);

        $this->actingAs($operator)
            ->from('/staff/finance/fee-schedules')
            ->patch("/staff/finance/fee-schedules/{$mixed->id}", [
                'name' => $mixed->name,
                'kind' => 'special_assessment',
                'fiscal_year_id' => null,
                'components' => [
                    ['component_type' => 'pma_dues', 'label' => 'PMA Dues', 'amount' => '1500.00', 'is_exempt' => false],
                    ['component_type' => 'additional_fee', 'label' => 'Convention Levy', 'amount' => '300.00', 'is_exempt' => false],
                ],
            ])
            ->assertRedirect('/staff/finance/fee-schedules')
            ->assertSessionHasErrors('fiscal_year_id');

        $this->actingAs($operator)
            ->from('/staff/finance/fee-schedules')
            ->post('/staff/finance/fee-schedules', [
                'name' => 'Standalone Building Levy',
                'kind' => 'special_assessment',
                'fiscal_year_id' => null,
                'components' => [
                    ['component_type' => 'additional_fee', 'label' => 'Building Levy', 'amount' => '450.00', 'is_exempt' => false],
                ],
            ])
            ->assertRedirect('/staff/finance/fee-schedules')
            ->assertSessionHasNoErrors();

        $standalone = FeeSchedule::query()->where('name', 'Standalone Building Levy')->sole();
        $this->assertNull($standalone->fiscal_year_id);

        $this->actingAs($operator)
            ->from('/staff/finance/fee-schedules')
            ->patch("/staff/finance/fee-schedules/{$standalone->id}", [
                'name' => $standalone->name,
                'kind' => 'special_assessment',
                'fiscal_year_id' => null,
                'components' => [
                    ['component_type' => 'acms_dues', 'label' => 'ACMS Dues', 'amount' => '0.00', 'is_exempt' => true],
                    ['component_type' => 'additional_fee', 'label' => 'Building Levy', 'amount' => '450.00', 'is_exempt' => false],
                ],
            ])
            ->assertRedirect('/staff/finance/fee-schedules')
            ->assertSessionHasErrors('fiscal_year_id');

        $standalone->update([
            'is_active' => false,
            'deactivated_at' => now(),
        ]);

        $this->actingAs($operator)
            ->from('/staff/finance/fee-schedules')
            ->patch("/staff/finance/fee-schedules/{$standalone->id}", [
                'name' => $standalone->name,
                'kind' => 'special_assessment',
                'fiscal_year_id' => null,
                'components' => [
                    ['component_type' => 'mutual_aid_dues', 'label' => 'Mutual Aid Dues', 'amount' => '200.00', 'is_exempt' => false],
                    ['component_type' => 'additional_fee', 'label' => 'Building Levy', 'amount' => '450.00', 'is_exempt' => false],
                ],
            ])
            ->assertRedirect('/staff/finance/fee-schedules')
            ->assertSessionHasErrors('fiscal_year_id');
    }

    public function test_finance_schedules_only_operator_lands_on_fee_schedules_after_login_and_home(): void
    {
        $operator = User::factory()->create([
            'email' => 'finance.only@synthetic.acms.test',
            'password' => 'FreshSecret!2026',
            'member_id' => null,
        ]);
        $operator->grantPermission(Permission::ManageFinanceSchedules);

        $this->post('/login', [
            'email' => 'finance.only@synthetic.acms.test',
            'password' => 'FreshSecret!2026',
        ])->assertRedirect('/staff/finance/fee-schedules');

        $this->actingAs($operator)
            ->get('/')
            ->assertRedirect('/staff/finance/fee-schedules');
    }
}
