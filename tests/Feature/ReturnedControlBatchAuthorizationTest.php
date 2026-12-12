<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Models\Member;
use App\Models\ReturnedControlBatch;
use App\Models\ReturnedControlBatchRow;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReturnedControlBatchAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_requests_redirect_to_login(): void
    {
        $batch = ReturnedControlBatch::factory()->create();

        $this->get('/staff/pma/returned-control-batches')->assertRedirect('/login');
        $this->get('/staff/pma/returned-control-batches/create')->assertRedirect('/login');
        $this->post('/staff/pma/returned-control-batches', [])->assertRedirect('/login');
        $this->get("/staff/pma/returned-control-batches/{$batch->id}")->assertRedirect('/login');
    }

    public function test_member_outsider_and_unrelated_staff_are_denied_with_zero_writes(): void
    {
        $batch = ReturnedControlBatch::factory()->create();

        $memberAccount = User::factory()->create(['member_id' => Member::factory()->create()->id]);
        $outsider = User::factory()->create(['member_id' => null]);
        $rosterOnly = User::factory()->create(['member_id' => null]);
        $rosterOnly->grantPermission(Permission::BrowseRoster);
        $pmaFilingsOnly = User::factory()->create(['member_id' => null]);
        $pmaFilingsOnly->grantPermission(Permission::ViewPmaRemittanceFilings);
        $pmaFilingsOnly->grantPermission(Permission::RecordPmaRemittanceFilings);

        $validPayload = $this->validBatchRequestPayload();

        foreach ([$memberAccount, $outsider, $rosterOnly, $pmaFilingsOnly] as $deniedUser) {
            $this->actingAs($deniedUser)->get('/staff/pma/returned-control-batches')->assertForbidden();
            $this->actingAs($deniedUser)->get('/staff/pma/returned-control-batches/create')->assertForbidden();
            $this->actingAs($deniedUser)->get("/staff/pma/returned-control-batches/{$batch->id}")->assertForbidden();
            $this->actingAs($deniedUser)->post('/staff/pma/returned-control-batches', $validPayload)->assertForbidden();
        }

        $this->assertSame(1, ReturnedControlBatch::query()->count());
        $this->assertSame(0, ReturnedControlBatchRow::query()->count());
    }

    public function test_viewer_only_and_recorder_only_permissions_are_enforced(): void
    {
        $batch = ReturnedControlBatch::factory()->create();

        $viewerOnly = User::factory()->create(['member_id' => null]);
        $viewerOnly->grantPermission(Permission::ViewReturnedControlNumbers);

        $this->actingAs($viewerOnly)->get('/staff/pma/returned-control-batches')->assertOk();
        $this->actingAs($viewerOnly)->get("/staff/pma/returned-control-batches/{$batch->id}")->assertOk();
        $this->actingAs($viewerOnly)->get('/staff/pma/returned-control-batches/create')->assertForbidden();
        $this->actingAs($viewerOnly)->post('/staff/pma/returned-control-batches', $this->validBatchRequestPayload())->assertForbidden();

        $this->assertSame(1, ReturnedControlBatch::query()->count());

        $recorderOnly = User::factory()->create(['member_id' => null]);
        $recorderOnly->grantPermission(Permission::RecordReturnedControlNumbers);

        $this->actingAs($recorderOnly)->get('/staff/pma/returned-control-batches')->assertForbidden();
        $this->actingAs($recorderOnly)->get("/staff/pma/returned-control-batches/{$batch->id}")->assertForbidden();
        $this->actingAs($recorderOnly)->get('/staff/pma/returned-control-batches/create')->assertOk();

        $this->actingAs($recorderOnly)
            ->post('/staff/pma/returned-control-batches', $this->validBatchRequestPayload())
            ->assertRedirect('/staff/pma/returned-control-batches/create');

        $this->assertSame(2, ReturnedControlBatch::query()->count());
        $this->assertSame(1, ReturnedControlBatchRow::query()->count());
    }

    /**
     * @return array<string, mixed>
     */
    private function validBatchRequestPayload(): array
    {
        return [
            'batch_label' => 'Synthetic Auth Check Batch',
            'return_source' => 'PMA National Returned Controls Export Auth Check',
            'source_format' => 'json',
            'export_payload' => json_encode([
                'schema_version' => 'pma_returned_controls_export_v1',
                'tabs' => [[
                    'tab_name' => 'FY 2025-2026 Returns',
                    'rows' => [[
                        'row_number' => 2,
                        'control_number' => 'PMA-CN-AUTH-001',
                        'reported_member_name' => 'Synthetic Member',
                        'fiscal_period' => 'FY 2025-2026',
                    ]],
                ]],
            ], JSON_THROW_ON_ERROR),
        ];
    }
}
