<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\PmaFilingEvidenceMode;
use App\Enums\PmaFilingKind;
use App\Models\ConfirmedPayment;
use App\Models\Member;
use App\Models\Obligation;
use App\Models\PaymentAllocation;
use App\Models\PaymentReviewAttempt;
use App\Models\PaymentSubmission;
use App\Models\PmaRemittanceFiling;
use App\Models\PmaRemittanceFilingCoverage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PmaRemittanceReconciliationAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthorized_users_are_denied_recording_adjustments_and_coverages_with_zero_state_changes(): void
    {
        $recorder = User::factory()->create(['member_id' => null]);
        $recorder->grantPermission(Permission::RecordPmaRemittanceFilings);

        $member = Member::factory()->create();
        $memberUser = User::factory()->forMember($member)->create();
        $obligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
        ]);
        $submission = PaymentSubmission::factory()->confirmed()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_amount' => '2900.00',
        ]);
        $attempt = PaymentReviewAttempt::factory()->approved()->create([
            'payment_submission_id' => $submission->id,
            'submitted_by_user_id' => $memberUser->id,
            'submitted_amount' => '2900.00',
        ]);
        $confirmedPayment = ConfirmedPayment::factory()->create([
            'payment_submission_id' => $submission->id,
            'payment_review_attempt_id' => $attempt->id,
            'member_id' => $member->id,
            'confirmed_amount' => '2900.00',
        ]);
        PaymentAllocation::factory()->create([
            'confirmed_payment_id' => $confirmedPayment->id,
            'obligation_id' => $obligation->id,
            'allocated_amount' => '2900.00',
        ]);

        $filing = PmaRemittanceFiling::factory()->create([
            'recorded_by_user_id' => $recorder->id,
            'report_reference' => 'PMA-AUTH-ORIG-2026',
        ]);

        $adjustmentPayload = [
            'filing_kind' => PmaFilingKind::ExternalAdjustment->value,
            'amends_filing_id' => $filing->id,
            'adjustment_authority_reference' => 'PMA Audit Memo #2026-AUTH',
            'adjustment_reason' => 'Unauthorized adjustment attempt should be blocked.',
            'report_reference' => 'PMA-AUTH-ADJ-2026',
            'evidence_mode' => PmaFilingEvidenceMode::ExternalReference->value,
            'remittance_date_unknown' => true,
            'filing_date_unknown' => true,
            'external_custody_location' => 'Secretariat Cabinet',
            'external_evidence_reference' => 'Binder 1 Tab 1',
            'external_reference_attribution' => 'Chapter Secretary',
        ];

        $coveragePayload = [
            'obligation_id' => $obligation->id,
            'confirmed_payment_id' => $confirmedPayment->id,
            'reported_line_reference' => 'Line 7',
            'reported_remittance_amount' => '1500.00',
        ];

        $this->post('/staff/pma/remittance-filings', $adjustmentPayload)->assertRedirect('/login');
        $this->post("/staff/pma/remittance-filings/{$filing->id}/coverages", $coveragePayload)->assertRedirect('/login');

        $outsider = User::factory()->create(['member_id' => null]);

        $viewerOnly = User::factory()->create(['member_id' => null]);
        $viewerOnly->grantPermission(Permission::ViewPmaRemittanceFilings);

        $linkerOnly = User::factory()->create(['member_id' => null]);
        $linkerOnly->grantPermission(Permission::ViewPmaRemittanceFilings);
        $linkerOnly->grantPermission(Permission::LinkCogsControlNumberRequests);

        $reportsOnly = User::factory()->create(['member_id' => null]);
        $reportsOnly->grantPermission(Permission::ViewFinancialReports);

        foreach ([$memberUser, $outsider, $viewerOnly, $linkerOnly, $reportsOnly] as $deniedUser) {
            $this->actingAs($deniedUser)
                ->post('/staff/pma/remittance-filings', $adjustmentPayload)
                ->assertForbidden();

            $this->actingAs($deniedUser)
                ->post("/staff/pma/remittance-filings/{$filing->id}/coverages", $coveragePayload)
                ->assertForbidden();

            $this->actingAs($deniedUser)
                ->post('/staff/pma/remittance-filings/99999999/coverages', $coveragePayload)
                ->assertForbidden();
        }

        $this->assertSame(1, PmaRemittanceFiling::query()->count());
        $this->assertSame(0, PmaRemittanceFilingCoverage::query()->count());

        $this->actingAs($viewerOnly)
            ->get("/staff/pma/remittance-filings/{$filing->id}")
            ->assertOk();
    }
}
