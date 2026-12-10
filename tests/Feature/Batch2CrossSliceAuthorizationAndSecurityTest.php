<?php

namespace Tests\Feature;

use App\Enums\LegacyDiscrepancyClassification;
use App\Enums\LegacyDiscrepancyDispositionStatus;
use App\Enums\PaymentDeclineReason;
use App\Enums\Permission;
use App\Enums\SocietyDesignation;
use App\Models\BalanceDefinition;
use App\Models\FeeSchedule;
use App\Models\FiscalYear;
use App\Models\LegacyImportBatch;
use App\Models\LegacyReconciliationDiscrepancy;
use App\Models\Member;
use App\Models\MembershipClassification;
use App\Models\Obligation;
use App\Models\PaymentReviewAttempt;
use App\Models\PaymentSubmission;
use App\Models\PaymentSubmissionObligation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Batch2CrossSliceAuthorizationAndSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_designated_members_and_unlinked_outsiders_are_denied_across_all_batch_2_endpoints(): void
    {
        Storage::fake('payment_proofs');

        $classification = MembershipClassification::factory()->create([
            'name' => 'Associate Member',
            'is_active' => true,
            'is_default' => false,
        ]);
        $targetMember = Member::factory()->create();
        $targetMemberUser = User::factory()->forMember($targetMember)->create();
        $fiscalYear = FiscalYear::factory()->forStartYear(2025)->create();
        $feeSchedule = FeeSchedule::factory()->create([
            'fiscal_year_id' => $fiscalYear->id,
            'membership_classification_id' => $classification->id,
        ]);
        $balanceDefinition = BalanceDefinition::factory()->create();
        $obligation = Obligation::factory()->historicalBalance($balanceDefinition)->create([
            'member_id' => $targetMember->id,
            'original_amount_owed' => '1500.00',
            'amount_owed' => '1500.00',
        ]);

        $submission = PaymentSubmission::factory()->create([
            'member_id' => $targetMember->id,
            'created_by_user_id' => $targetMemberUser->id,
            'submitted_amount' => '1500.00',
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $submission->id,
            'obligation_id' => $obligation->id,
        ]);

        $proofBytes = "%PDF-1.4\n%cross-slice-auth-proof\n%%EOF\n";
        $proofKey = 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee.pdf';
        Storage::disk('payment_proofs')->put($proofKey, $proofBytes);

        $attempt = PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $submission->id,
            'attempt_number' => 1,
            'is_current' => true,
            'submitted_by_user_id' => $targetMemberUser->id,
            'proof_disk' => 'payment_proofs',
            'proof_storage_key' => $proofKey,
            'proof_mime_type' => 'application/pdf',
            'proof_size_bytes' => strlen($proofBytes),
            'proof_sha256' => hash('sha256', $proofBytes),
        ]);

        $legacyBatch = LegacyImportBatch::factory()->create();
        $discrepancy = LegacyReconciliationDiscrepancy::factory()->create([
            'batch_id' => $legacyBatch->id,
        ]);

        $staffEndpoints = [
            ['GET', '/staff/members'],
            ['GET', '/staff/members/create'],
            ['POST', '/staff/members'],
            ['GET', "/staff/members/{$targetMember->id}"],
            ['GET', "/staff/members/{$targetMember->id}/edit"],
            ['PATCH', "/staff/members/{$targetMember->id}"],
            ['POST', "/staff/members/{$targetMember->id}/sign-in-account"],
            ['GET', '/staff/classifications'],
            ['POST', '/staff/classifications'],
            ['PATCH', "/staff/classifications/{$classification->id}"],
            ['POST', "/staff/classifications/{$classification->id}/deactivate"],
            ['GET', '/staff/finance/fiscal-years'],
            ['POST', '/staff/finance/fiscal-years'],
            ['GET', '/staff/finance/fee-schedules'],
            ['POST', '/staff/finance/fee-schedules'],
            ['PATCH', "/staff/finance/fee-schedules/{$feeSchedule->id}"],
            ['POST', "/staff/finance/fee-schedules/{$feeSchedule->id}/deactivate"],
            ['GET', '/staff/finance/balance-definitions'],
            ['POST', '/staff/finance/balance-definitions'],
            ['PATCH', "/staff/finance/balance-definitions/{$balanceDefinition->id}"],
            ['POST', "/staff/finance/balance-definitions/{$balanceDefinition->id}/deactivate"],
            ['GET', '/staff/finance/assessments'],
            ['POST', '/staff/finance/assessments'],
            ['POST', '/staff/finance/balances'],
            ['POST', "/staff/finance/obligations/{$obligation->id}/dismiss-review"],
            ['PATCH', "/staff/finance/obligations/{$obligation->id}"],
            ['POST', "/staff/finance/obligations/{$obligation->id}/void"],
            ['GET', '/staff/finance/payment-submissions'],
            ['POST', "/staff/finance/members/{$targetMember->id}/payment-submissions"],
            ['POST', "/staff/finance/payment-submissions/{$submission->id}/replace"],
            ['GET', '/staff/finance/verifications'],
            ['GET', "/staff/finance/verifications/{$submission->id}"],
            ['POST', "/staff/finance/verifications/{$submission->id}/confirm"],
            ['POST', "/staff/finance/verifications/{$submission->id}/decline"],
            ['GET', '/staff/finance/reports'],
            ['GET', '/staff/finance/reports/recorded-activity?month=2026-06'],
            ['GET', '/staff/finance/reports/verified-collections?month=2026-06'],
            ['GET', '/staff/finance/reports/outstanding?month=2026-06'],
            ['GET', '/staff/migration/reconciliation'],
            ['GET', "/staff/migration/reconciliation/{$legacyBatch->id}"],
            ['POST', "/staff/migration/reconciliation/{$legacyBatch->id}/discrepancies/{$discrepancy->id}/dispositions"],
        ];

        $memberEndpoints = [
            ['GET', '/profile'],
            ['PATCH', '/profile'],
            ['GET', '/obligations'],
            ['POST', '/obligations/submissions'],
            ['POST', "/obligations/submissions/{$submission->id}/replace"],
            ['GET', "/payment-proofs/{$attempt->id}"],
        ];

        foreach (array_merge($memberEndpoints, $staffEndpoints) as [$method, $uri]) {
            $this->call($method, $uri)->assertRedirect('/login');
        }

        $designatedMember = Member::factory()->create([
            'membership_classification' => 'Life Member - Past President',
            'designations' => [
                SocietyDesignation::PastPresident->value,
                SocietyDesignation::Officer->value,
            ],
        ]);
        $designatedMemberUser = User::factory()->forMember($designatedMember)->create();

        foreach ($staffEndpoints as [$method, $uri]) {
            $this->actingAs($designatedMemberUser)
                ->call($method, $uri)
                ->assertForbidden();
        }

        $this->actingAs($designatedMemberUser)
            ->get("/payment-proofs/{$attempt->id}")
            ->assertForbidden()
            ->assertDontSee('cross-slice-auth-proof');

        $outsider = User::factory()->create(['member_id' => null]);

        foreach (array_merge($memberEndpoints, $staffEndpoints) as [$method, $uri]) {
            $this->actingAs($outsider)
                ->call($method, $uri)
                ->assertForbidden();
        }
    }

    public function test_single_permission_staff_cannot_cross_slice_boundaries_and_private_proof_disk_stays_non_servable(): void
    {
        Storage::fake('payment_proofs');

        $this->assertFalse((bool) config('filesystems.disks.payment_proofs.serve'));
        $this->assertTrue((bool) config('filesystems.disks.payment_proofs.throw'));

        $member = Member::factory()->create();
        $memberUser = User::factory()->forMember($member)->create();
        $balanceDefinition = BalanceDefinition::factory()->create();
        $obligation = Obligation::factory()->historicalBalance($balanceDefinition)->create([
            'member_id' => $member->id,
            'original_amount_owed' => '1800.00',
            'amount_owed' => '1800.00',
        ]);
        $submission = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_amount' => '1800.00',
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $submission->id,
            'obligation_id' => $obligation->id,
        ]);

        $attempt1Bytes = "%PDF-1.4\n%superseded-attempt-1-private\n%%EOF\n";
        $attempt2Bytes = "%PDF-1.4\n%current-attempt-2-private\n%%EOF\n";
        $attempt1Key = '11111111-2222-4333-8444-555555555555.pdf';
        $attempt2Key = '66666666-7777-4888-8999-aaaaaaaaaaaa.pdf';
        Storage::disk('payment_proofs')->put($attempt1Key, $attempt1Bytes);
        Storage::disk('payment_proofs')->put($attempt2Key, $attempt2Bytes);

        $attempt1 = PaymentReviewAttempt::factory()
            ->declined(PaymentDeclineReason::UnreadableOrWrongProof)
            ->create([
                'payment_submission_id' => $submission->id,
                'attempt_number' => 1,
                'previous_attempt_id' => null,
                'is_current' => false,
                'submitted_by_user_id' => $memberUser->id,
                'proof_disk' => 'payment_proofs',
                'proof_storage_key' => $attempt1Key,
                'proof_mime_type' => 'application/pdf',
                'proof_size_bytes' => strlen($attempt1Bytes),
                'proof_sha256' => hash('sha256', $attempt1Bytes),
            ]);

        $attempt2 = PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $submission->id,
            'attempt_number' => 2,
            'previous_attempt_id' => $attempt1->id,
            'is_current' => true,
            'submitted_by_user_id' => $memberUser->id,
            'proof_disk' => 'payment_proofs',
            'proof_storage_key' => $attempt2Key,
            'proof_mime_type' => 'application/pdf',
            'proof_size_bytes' => strlen($attempt2Bytes),
            'proof_sha256' => hash('sha256', $attempt2Bytes),
        ]);

        $batch = LegacyImportBatch::factory()->create();
        $discrepancy = LegacyReconciliationDiscrepancy::factory()->create([
            'batch_id' => $batch->id,
        ]);

        $rosterOnly = User::factory()->create(['member_id' => null]);
        $rosterOnly->grantPermission(Permission::BrowseRoster);

        $onBehalfOnly = User::factory()->create(['member_id' => null]);
        $onBehalfOnly->grantPermission(Permission::SubmitPaymentsOnBehalf);

        $verifierOnly = User::factory()->create(['member_id' => null]);
        $verifierOnly->grantPermission(Permission::VerifyPayments);

        $reportsOnly = User::factory()->create(['member_id' => null]);
        $reportsOnly->grantPermission(Permission::ViewFinancialReports);

        $reconciliationViewerOnly = User::factory()->create(['member_id' => null]);
        $reconciliationViewerOnly->grantPermission(Permission::ViewMigrationReconciliation);

        $this->actingAs($rosterOnly)->get('/staff/members')->assertOk();
        $this->actingAs($rosterOnly)->get('/staff/members/create')->assertForbidden();
        $this->actingAs($rosterOnly)->get('/staff/classifications')->assertForbidden();
        $this->actingAs($rosterOnly)->get('/staff/finance/assessments')->assertForbidden();
        $this->actingAs($rosterOnly)->get('/staff/finance/verifications')->assertForbidden();
        $this->actingAs($rosterOnly)->get('/staff/finance/reports/verified-collections')->assertForbidden();
        $this->actingAs($rosterOnly)->get('/staff/migration/reconciliation')->assertForbidden();
        $this->actingAs($rosterOnly)->get("/payment-proofs/{$attempt2->id}")->assertForbidden();

        $this->actingAs($onBehalfOnly)->get('/staff/finance/payment-submissions')->assertOk();
        $this->actingAs($onBehalfOnly)->get('/staff/finance/verifications')->assertForbidden();
        $this->actingAs($onBehalfOnly)->post("/staff/finance/verifications/{$submission->id}/confirm", [])->assertForbidden();
        $this->actingAs($onBehalfOnly)->get('/staff/finance/reports/verified-collections')->assertForbidden();

        $this->actingAs($verifierOnly)->get('/staff/finance/verifications')->assertOk();
        $this->actingAs($verifierOnly)->get('/staff/finance/payment-submissions')->assertForbidden();
        $this->actingAs($verifierOnly)->post("/staff/finance/obligations/{$obligation->id}/void", ['reason' => 'Unauthorized'])->assertForbidden();
        $this->actingAs($verifierOnly)->get('/staff/finance/reports/verified-collections')->assertForbidden();
        $this->actingAs($verifierOnly)->get('/staff/migration/reconciliation')->assertForbidden();

        $this->actingAs($reportsOnly)->get('/staff/finance/reports/verified-collections?month=2026-06')->assertOk();
        $this->actingAs($reportsOnly)->get('/staff/finance/reports/recorded-activity?month=2026-06')->assertOk();
        $this->actingAs($reportsOnly)->get('/staff/finance/reports/outstanding?month=2026-06')->assertOk();
        $this->actingAs($reportsOnly)->get('/staff/finance/verifications')->assertForbidden();
        $this->actingAs($reportsOnly)->get('/staff/finance/assessments')->assertForbidden();
        $this->actingAs($reportsOnly)->get("/payment-proofs/{$attempt2->id}")->assertForbidden();

        $this->actingAs($reconciliationViewerOnly)->get("/staff/migration/reconciliation/{$batch->id}")->assertOk();
        $this->actingAs($reconciliationViewerOnly)
            ->post("/staff/migration/reconciliation/{$batch->id}/discrepancies/{$discrepancy->id}/dispositions", [
                'classification' => LegacyDiscrepancyClassification::SourceGap->value,
                'disposition_status' => LegacyDiscrepancyDispositionStatus::AcceptedSourceGap->value,
                'rationale' => 'Viewer without disposition permission must be denied.',
            ])
            ->assertForbidden();
        $this->actingAs($reconciliationViewerOnly)->get('/staff/finance/reports/verified-collections')->assertForbidden();
        $this->actingAs($reconciliationViewerOnly)->get("/payment-proofs/{$attempt2->id}")->assertForbidden();

        $this->actingAs($memberUser)
            ->get("/payment-proofs/{$attempt1->id}")
            ->assertForbidden()
            ->assertDontSee('superseded-attempt-1-private');

        $ownerCurrent = $this->actingAs($memberUser)->get("/payment-proofs/{$attempt2->id}");
        $ownerCurrent->assertOk();
        $ownerCurrent->assertHeader('Content-Type', 'application/pdf');
        $ownerCurrent->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('private', (string) $ownerCurrent->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', (string) $ownerCurrent->headers->get('Cache-Control'));
        $this->assertSame($attempt2Bytes, $ownerCurrent->streamedContent());

        $verifierAttempt1 = $this->actingAs($verifierOnly)->get("/payment-proofs/{$attempt1->id}");
        $verifierAttempt1->assertOk();
        $verifierAttempt1->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertSame($attempt1Bytes, $verifierAttempt1->streamedContent());

        $verifierAttempt2 = $this->actingAs($verifierOnly)->get("/payment-proofs/{$attempt2->id}");
        $verifierAttempt2->assertOk();
        $verifierAttempt2->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertSame($attempt2Bytes, $verifierAttempt2->streamedContent());
    }
}
