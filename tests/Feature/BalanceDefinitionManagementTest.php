<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Models\BalanceDefinition;
use App\Models\Member;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BalanceDefinitionManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_constraints_enforce_unique_non_blank_titles_and_deactivation_timestamp_consistency(): void
    {
        BalanceDefinition::factory()->create([
            'title' => 'Prior Year Unpaid Dues',
        ]);

        $invalidRows = [
            ['title' => '   ', 'is_active' => true, 'deactivated_at' => null, 'code' => '23514'],
            ['title' => '  prior year unpaid dues  ', 'is_active' => true, 'deactivated_at' => null, 'code' => '23505'],
            ['title' => 'Active With Timestamp', 'is_active' => true, 'deactivated_at' => now(), 'code' => '23514'],
            ['title' => 'Inactive Without Timestamp', 'is_active' => false, 'deactivated_at' => null, 'code' => '23514'],
        ];

        foreach ($invalidRows as $row) {
            try {
                DB::transaction(static function () use ($row): void {
                    DB::table('balance_definitions')->insert([
                        'title' => $row['title'],
                        'description' => null,
                        'is_active' => $row['is_active'],
                        'deactivated_at' => $row['deactivated_at'],
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                });

                $this->fail(sprintf('Expected constraint error %s for "%s".', $row['code'], $row['title']));
            } catch (QueryException $exception) {
                $this->assertSame($row['code'], $exception->getCode());
            }
        }

        $this->assertSame(1, BalanceDefinition::query()->count());
    }

    public function test_balance_definition_routes_deny_guests_members_outsiders_and_staff_without_finance_schedule_permission(): void
    {
        $existing = BalanceDefinition::factory()->create([
            'title' => 'Historical Arrears',
            'description' => 'Initial description',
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

        $this->get('/staff/finance/balance-definitions')->assertRedirect('/login');
        $this->post('/staff/finance/balance-definitions', ['title' => 'Guest Created'])->assertRedirect('/login');
        $this->patch("/staff/finance/balance-definitions/{$existing->id}", ['title' => 'Guest Edited'])->assertRedirect('/login');
        $this->post("/staff/finance/balance-definitions/{$existing->id}/deactivate")->assertRedirect('/login');

        foreach ([$memberAccount, $outsider, $otherStaff] as $unauthorized) {
            $this->actingAs($unauthorized)
                ->get('/staff/finance/balance-definitions')
                ->assertForbidden();

            $this->actingAs($unauthorized)
                ->post('/staff/finance/balance-definitions', [
                    'title' => 'Unauthorized Balance',
                    'description' => 'Should never persist',
                ])
                ->assertForbidden();

            $this->actingAs($unauthorized)
                ->patch("/staff/finance/balance-definitions/{$existing->id}", [
                    'title' => 'Tampered Balance',
                ])
                ->assertForbidden();

            $this->actingAs($unauthorized)
                ->patch('/staff/finance/balance-definitions/99999999', [
                    'title' => 'Probe Missing Balance',
                ])
                ->assertForbidden();

            $this->actingAs($unauthorized)
                ->post("/staff/finance/balance-definitions/{$existing->id}/deactivate")
                ->assertForbidden();

            $this->actingAs($unauthorized)
                ->post('/staff/finance/balance-definitions/99999999/deactivate')
                ->assertForbidden();
        }

        $this->assertSame(1, BalanceDefinition::query()->count());
        $existing->refresh();
        $this->assertSame('Historical Arrears', $existing->title);
        $this->assertSame('Initial description', $existing->description);
        $this->assertTrue($existing->is_active);
    }

    public function test_authorized_operator_lists_creates_edits_and_non_destructively_deactivates_balance_definitions(): void
    {
        $inactive = BalanceDefinition::factory()->inactive()->create([
            'title' => 'Archived Ledger Entry',
            'description' => 'Retired category.',
        ]);
        $activeBeta = BalanceDefinition::factory()->create([
            'title' => 'Prior Convention Balance',
            'description' => 'Unpaid convention registration balance.',
        ]);
        $activeAlpha = BalanceDefinition::factory()->create([
            'title' => 'Annual Dues Arrears',
            'description' => null,
        ]);

        $operator = User::factory()->create(['member_id' => null]);
        $operator->grantPermission(Permission::ManageFinanceSchedules);

        $this->actingAs($operator)
            ->get('/staff/finance/balance-definitions')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/finance/balance-definitions/index')
                ->has('balanceDefinitions', 3)
                ->where('balanceDefinitions.0.id', (string) $activeAlpha->id)
                ->where('balanceDefinitions.0.title', 'Annual Dues Arrears')
                ->where('balanceDefinitions.0.isActive', true)
                ->where('balanceDefinitions.1.id', (string) $activeBeta->id)
                ->where('balanceDefinitions.2.id', (string) $inactive->id)
                ->where('balanceDefinitions.2.isActive', false)
            );

        $this->actingAs($operator)
            ->from('/staff/finance/balance-definitions')
            ->post('/staff/finance/balance-definitions', [
                'title' => '  Paper Ledger Arrears  ',
                'description' => '  Balances transcribed from paper society books.  ',
                'is_active' => false,
            ])
            ->assertRedirect('/staff/finance/balance-definitions')
            ->assertSessionHas('status', 'Balance definition "Paper Ledger Arrears" has been created.');

        $created = BalanceDefinition::query()->where('title', 'Paper Ledger Arrears')->firstOrFail();
        $this->assertSame('Balances transcribed from paper society books.', $created->description);
        $this->assertTrue($created->is_active);
        $this->assertNull($created->deactivated_at);

        $this->actingAs($operator)
            ->from('/staff/finance/balance-definitions')
            ->post('/staff/finance/balance-definitions', [
                'title' => '  paper ledger arrears  ',
            ])
            ->assertRedirect('/staff/finance/balance-definitions')
            ->assertSessionHasErrors('title');

        $this->actingAs($operator)
            ->from('/staff/finance/balance-definitions')
            ->patch("/staff/finance/balance-definitions/{$created->id}", [
                'title' => '  Historical Paper Arrears  ',
                'description' => '  Updated provenance guidance.  ',
                'is_active' => false,
            ])
            ->assertRedirect('/staff/finance/balance-definitions')
            ->assertSessionHas('status', 'Balance definition "Historical Paper Arrears" has been updated.');

        $created->refresh();
        $this->assertSame('Historical Paper Arrears', $created->title);
        $this->assertSame('Updated provenance guidance.', $created->description);
        $this->assertTrue($created->is_active);

        $this->actingAs($operator)
            ->from('/staff/finance/balance-definitions')
            ->patch("/staff/finance/balance-definitions/{$created->id}", [
                'title' => 'annual dues arrears',
            ])
            ->assertRedirect('/staff/finance/balance-definitions')
            ->assertSessionHasErrors('title');

        $this->actingAs($operator)
            ->from('/staff/finance/balance-definitions')
            ->post("/staff/finance/balance-definitions/{$created->id}/deactivate")
            ->assertRedirect('/staff/finance/balance-definitions')
            ->assertSessionHas('status', 'Balance definition "Historical Paper Arrears" has been deactivated.');

        $created->refresh();
        $this->assertFalse($created->is_active);
        $this->assertNotNull($created->deactivated_at);
        $this->assertNotContains($created->id, BalanceDefinition::selectableOptions()->pluck('id')->all());

        $this->actingAs($operator)
            ->from('/staff/finance/balance-definitions')
            ->post("/staff/finance/balance-definitions/{$created->id}/deactivate")
            ->assertRedirect('/staff/finance/balance-definitions')
            ->assertSessionHas('status', 'Balance definition "Historical Paper Arrears" is already inactive.');

        $this->actingAs($operator)
            ->delete("/staff/finance/balance-definitions/{$created->id}")
            ->assertStatus(405);

        $this->assertDatabaseHas('balance_definitions', ['id' => $created->id]);
    }
}
