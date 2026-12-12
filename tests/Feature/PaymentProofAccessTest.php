<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Models\Member;
use App\Models\Obligation;
use App\Models\PaymentReviewAttempt;
use App\Models\PaymentSubmission;
use App\Models\PaymentSubmissionObligation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PaymentProofAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_proof_streams_exclusively_to_authorized_actors_with_security_headers_and_denies_unauthorized_access(): void
    {
        Storage::fake('payment_proofs');

        $member = Member::factory()->create([
            'first_name' => 'Elena',
            'last_name' => 'Santos',
        ]);
        $ownerUser = User::factory()->forMember($member)->create();

        $peerMember = Member::factory()->create();
        $peerUser = User::factory()->forMember($peerMember)->create();

        $outsider = User::factory()->create(['member_id' => null]);

        $unrelatedStaff = User::factory()->create(['member_id' => null]);
        $unrelatedStaff->grantPermission(Permission::BrowseRoster);
        $unrelatedStaff->grantPermission(Permission::ManageFinanceAssessments);

        $verifier = User::factory()->create(['member_id' => null]);
        $verifier->grantPermission(Permission::VerifyPayments);

        $onBehalfStaff = User::factory()->create(['member_id' => null]);
        $onBehalfStaff->grantPermission(Permission::SubmitPaymentsOnBehalf);

        $obligation = Obligation::factory()->create(['member_id' => $member->id]);

        $submission = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $ownerUser->id,
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $submission->id,
            'obligation_id' => $obligation->id,
        ]);

        $supersededBytes = "%PDF-1.4\n%superseded-secret-content\n%%EOF\n";
        $supersededKey = '11111111-1111-4111-8111-111111111111.pdf';
        Storage::disk('payment_proofs')->put($supersededKey, $supersededBytes);

        $currentBytes = "%PDF-1.4\n%current-secret-proof-bytes\n%%EOF\n";
        $currentKey = '22222222-2222-4222-8222-222222222222.pdf';
        Storage::disk('payment_proofs')->put($currentKey, $currentBytes);

        $supersededAttempt = PaymentReviewAttempt::factory()->declined()->create([
            'payment_submission_id' => $submission->id,
            'attempt_number' => 1,
            'previous_attempt_id' => null,
            'is_current' => false,
            'submitted_by_user_id' => $ownerUser->id,
            'proof_disk' => 'payment_proofs',
            'proof_storage_key' => $supersededKey,
            'proof_mime_type' => 'application/pdf',
            'proof_size_bytes' => strlen($supersededBytes),
            'proof_sha256' => hash('sha256', $supersededBytes),
        ]);

        $currentAttempt = PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $submission->id,
            'attempt_number' => 2,
            'previous_attempt_id' => $supersededAttempt->id,
            'is_current' => true,
            'submitted_by_user_id' => $ownerUser->id,
            'proof_disk' => 'payment_proofs',
            'proof_storage_key' => $currentKey,
            'proof_mime_type' => 'application/pdf',
            'proof_size_bytes' => strlen($currentBytes),
            'proof_sha256' => hash('sha256', $currentBytes),
        ]);

        $this->get("/payment-proofs/{$currentAttempt->id}")
            ->assertRedirect('/login');

        foreach ([$peerUser, $outsider, $unrelatedStaff] as $unauthorized) {
            $denied = $this->actingAs($unauthorized)
                ->get("/payment-proofs/{$currentAttempt->id}");
            $denied->assertForbidden();
            $denied->assertDontSee('current-secret-proof-bytes');

            $this->actingAs($unauthorized)
                ->get('/payment-proofs/99999999')
                ->assertForbidden();
        }

        $supersededDenied = $this->actingAs($ownerUser)
            ->get("/payment-proofs/{$supersededAttempt->id}");
        $supersededDenied->assertForbidden();
        $supersededDenied->assertDontSee('superseded-secret-content');

        $ownerResponse = $this->actingAs($ownerUser)
            ->get("/payment-proofs/{$currentAttempt->id}");
        $ownerResponse->assertOk();
        $ownerResponse->assertHeader('Content-Type', 'application/pdf');
        $ownerResponse->assertHeader('X-Content-Type-Options', 'nosniff');
        $cacheControl = (string) $ownerResponse->headers->get('Cache-Control');
        $this->assertStringContainsString('private', $cacheControl);
        $this->assertStringContainsString('no-store', $cacheControl);
        $disposition = (string) $ownerResponse->headers->get('Content-Disposition');
        $this->assertStringContainsString(
            sprintf('payment-proof-sub-%d-attempt-%d.pdf', $submission->id, $currentAttempt->attempt_number),
            $disposition,
        );
        $this->assertStringNotContainsString('Elena', $disposition);
        $this->assertStringNotContainsString('Santos', $disposition);
        $this->assertSame($currentBytes, $ownerResponse->streamedContent());

        foreach ([$verifier, $onBehalfStaff] as $authorizedStaff) {
            $staffCurrent = $this->actingAs($authorizedStaff)
                ->get("/payment-proofs/{$currentAttempt->id}");
            $staffCurrent->assertOk();
            $staffCurrent->assertHeader('X-Content-Type-Options', 'nosniff');
            $this->assertStringContainsString(
                sprintf('payment-proof-sub-%d-attempt-%d.pdf', $submission->id, $currentAttempt->attempt_number),
                (string) $staffCurrent->headers->get('Content-Disposition'),
            );
            $this->assertSame($currentBytes, $staffCurrent->streamedContent());

            $staffSuperseded = $this->actingAs($authorizedStaff)
                ->get("/payment-proofs/{$supersededAttempt->id}");
            $staffSuperseded->assertOk();
            $this->assertStringContainsString(
                sprintf('payment-proof-sub-%d-attempt-%d.pdf', $submission->id, $supersededAttempt->attempt_number),
                (string) $staffSuperseded->headers->get('Content-Disposition'),
            );
            $this->assertSame($supersededBytes, $staffSuperseded->streamedContent());
        }
    }
}
