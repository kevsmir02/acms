<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\PmaReturnedControlLinkageMode;
use App\Enums\ReturnedControlBatchRowEligibility;
use App\Models\CogsCertificate;
use App\Models\CogsCertificateRelease;
use App\Models\FiscalYear;
use App\Models\Member;
use App\Models\PmaRemittanceFiling;
use App\Models\ReturnedControlBatch;
use App\Models\ReturnedControlBatchApplyItem;
use App\Models\ReturnedControlBatchApplyRun;
use App\Models\ReturnedControlBatchRow;
use App\Models\ReturnedControlNumber;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReturnedControlBatchApplyAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_apply_request_redirects_to_login(): void
    {
        [$batch, $readyRow] = $this->seedBatchWithReadyRow();

        $this->post("/staff/pma/returned-control-batches/{$batch->id}/apply", [
            'selected_row_ids' => [$readyRow->id],
        ])->assertRedirect('/login');

        $this->assertSame(0, ReturnedControlBatchApplyRun::query()->count());
        $this->assertSame(0, ReturnedControlBatchApplyItem::query()->count());
        $this->assertSame(0, ReturnedControlNumber::query()->count());
        $this->assertSame(0, CogsCertificate::query()->count());
        $this->assertSame(0, CogsCertificateRelease::query()->count());
    }

    public function test_member_outsider_viewer_staging_only_and_issuer_only_users_are_denied_with_zero_writes(): void
    {
        [$batch, $readyRow] = $this->seedBatchWithReadyRow();

        $memberUser = User::factory()->create(['member_id' => Member::factory()->create()->id]);
        $outsider = User::factory()->create(['member_id' => null]);

        $viewerOnly = User::factory()->create(['member_id' => null]);
        $viewerOnly->grantPermission(Permission::ViewReturnedControlNumbers);

        $stagingOnly = User::factory()->create(['member_id' => null]);
        $stagingOnly->grantPermission(Permission::ViewReturnedControlNumbers);
        $stagingOnly->grantPermission(Permission::RecordReturnedControlNumbers);

        $issuerOnly = User::factory()->create(['member_id' => null]);
        $issuerOnly->grantPermission(Permission::ViewReturnedControlNumbers);
        $issuerOnly->grantPermission(Permission::ViewCogsCertificates);
        $issuerOnly->grantPermission(Permission::IssueCogsCertificates);
        $issuerOnly->grantPermission(Permission::ReleaseCogsCertificates);

        $payload = [
            'selected_row_ids' => [$readyRow->id],
            'idempotency_key' => 'p6-auth-denied-test',
        ];

        foreach ([$memberUser, $outsider, $viewerOnly, $stagingOnly, $issuerOnly] as $deniedUser) {
            $this->actingAs($deniedUser)
                ->post("/staff/pma/returned-control-batches/{$batch->id}/apply", $payload)
                ->assertForbidden();
        }

        $this->assertSame(0, ReturnedControlBatchApplyRun::query()->count());
        $this->assertSame(0, ReturnedControlBatchApplyItem::query()->count());
        $this->assertSame(0, ReturnedControlNumber::query()->count());
        $this->assertSame(0, CogsCertificate::query()->count());
        $this->assertSame(0, CogsCertificateRelease::query()->count());
    }

    /** @return array{0: ReturnedControlBatch, 1: ReturnedControlBatchRow} */
    private function seedBatchWithReadyRow(): array
    {
        $stager = User::factory()->create(['member_id' => null]);
        $member = Member::factory()->create(['pma_number' => 'PMA-SYN-AUTH-1']);
        $fiscalYear = FiscalYear::factory()->create([
            'label' => 'FY 2025-2026',
            'starts_on' => '2025-06-01',
            'ends_on' => '2026-05-31',
        ]);
        $filing = PmaRemittanceFiling::factory()->create([
            'recorded_by_user_id' => $stager->id,
        ]);

        $batch = ReturnedControlBatch::factory()->create([
            'staged_by_user_id' => $stager->id,
            'total_row_count' => 1,
            'ready_for_review_count' => 1,
            'held_count' => 0,
            'unsupported_count' => 0,
        ]);

        $readyRow = ReturnedControlBatchRow::factory()->create([
            'batch_id' => $batch->id,
            'row_sequence' => 1,
            'source_tab' => 'FY 2025-2026 Returns',
            'source_row_number' => 2,
            'control_number_literal' => 'PMA-CN-P6-AUTH-01',
            'control_number_normalized' => 'pma-cn-p6-auth-01',
            'member_id' => $member->id,
            'reported_member_name' => $member->fullName(),
            'reported_pma_number' => $member->pma_number,
            'fiscal_year_id' => $fiscalYear->id,
            'reported_fiscal_period' => $fiscalYear->label,
            'external_return_date' => '2026-07-14',
            'external_return_date_unknown' => false,
            'remittance_linkage_mode' => PmaReturnedControlLinkageMode::EvidencedRemittance,
            'matched_filing_ids' => [$filing->id],
            'review_eligibility' => ReturnedControlBatchRowEligibility::ReadyForReview,
            'conflict_reasons' => [],
        ]);

        return [$batch, $readyRow];
    }
}
