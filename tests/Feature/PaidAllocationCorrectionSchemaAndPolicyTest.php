<?php

namespace Tests\Feature;

use App\Enums\ObligationEventType;
use App\Enums\PaidAllocationCorrectionDisposition;
use App\Enums\PaidAllocationCorrectionScope;
use App\Enums\Permission;
use App\Models\ConfirmedPayment;
use App\Models\Member;
use App\Models\Obligation;
use App\Models\ObligationEvent;
use App\Models\PaidAllocationCorrection;
use App\Models\PaymentAllocation;
use App\Models\PaymentReviewAttempt;
use App\Models\PaymentSubmission;
use App\Models\User;
use App\Policies\PaymentReviewAttemptPolicy;
use App\Policies\PaymentSubmissionPolicy;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

class PaidAllocationCorrectionSchemaAndPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_permission_policies_and_home_destination_enforce_separate_paid_allocation_correction_authority(): void
    {
        $submissionPolicy = new PaymentSubmissionPolicy;
        $attemptPolicy = new PaymentReviewAttemptPolicy;

        $member = Member::factory()->create([
            'designations' => ['Past President', 'Officer'],
        ]);
        $memberUser = User::factory()->forMember($member)->create();
        $outsider = User::factory()->create(['member_id' => null]);

        $verifierOnly = User::factory()->create(['member_id' => null]);
        $verifierOnly->grantPermission(Permission::VerifyPayments);

        $assessmentsOnly = User::factory()->create(['member_id' => null]);
        $assessmentsOnly->grantPermission(Permission::ManageFinanceAssessments);

        $correctionsOfficer = User::factory()->create(['member_id' => null]);
        $correctionsOfficer->grantPermission(Permission::CorrectPaidAllocations);

        $submission = PaymentSubmission::factory()->create(['member_id' => $member->id]);
        $attempt = PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $submission->id,
            'submitted_by_user_id' => $memberUser->id,
        ]);

        foreach ([$memberUser, $outsider, $verifierOnly, $assessmentsOnly] as $unauthorized) {
            $this->assertFalse($submissionPolicy->correctPaidAllocation($unauthorized, $submission));
        }

        $this->assertTrue($submissionPolicy->correctPaidAllocation($correctionsOfficer, $submission));
        $this->assertTrue($submissionPolicy->viewVerificationQueue($correctionsOfficer));
        $this->assertTrue($submissionPolicy->viewForVerification($correctionsOfficer, $submission));
        $this->assertFalse($submissionPolicy->confirm($correctionsOfficer, $submission));
        $this->assertFalse($submissionPolicy->decline($correctionsOfficer, $submission));
        $this->assertTrue($attemptPolicy->viewProof($correctionsOfficer, $attempt));
        $this->assertSame('staff.finance.verifications.index', $correctionsOfficer->permittedHomeRouteName());
    }

    public function test_paid_allocation_corrections_table_enforces_immutability_dispositions_scopes_totals_and_version_uniqueness(): void
    {
        $actor = User::factory()->create(['member_id' => null]);
        $member = Member::factory()->create();
        $sourceObligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
        ]);
        $targetObligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
        ]);

        $confirmedPayment = ConfirmedPayment::factory()->create([
            'member_id' => $member->id,
            'confirmed_amount' => '2900.00',
            'approved_by_user_id' => $actor->id,
        ]);
        $this->assertSame(1, $confirmedPayment->fresh()?->allocation_version);

        PaymentAllocation::factory()->create([
            'confirmed_payment_id' => $confirmedPayment->id,
            'obligation_id' => $sourceObligation->id,
            'allocated_amount' => '2900.00',
        ]);

        $beforeSnapshot = [[
            'obligationId' => (string) $sourceObligation->id,
            'title' => 'Synthetic Dues',
            'obligationKind' => $sourceObligation->obligation_kind->value,
            'fiscalYearLabel' => 'FY 2025-2026',
            'coveredPeriodLabel' => null,
            'allocatedAmount' => '2900.00',
        ]];
        $afterSnapshot = [[
            'obligationId' => (string) $targetObligation->id,
            'title' => 'Synthetic Dues',
            'obligationKind' => $targetObligation->obligation_kind->value,
            'fiscalYearLabel' => 'FY 2024-2025',
            'coveredPeriodLabel' => null,
            'allocatedAmount' => '2900.00',
        ]];

        $correction = PaidAllocationCorrection::query()->create([
            'confirmed_payment_id' => $confirmedPayment->id,
            'actor_user_id' => $actor->id,
            'correction_disposition' => PaidAllocationCorrectionDisposition::ReallocateWrongYearObligation,
            'correction_scope' => PaidAllocationCorrectionScope::MemberAllocationError,
            'external_authority_reference' => 'SYN-FIN-AUTH-2026-001',
            'reason' => 'Reallocated wrong-year coverage from FY 2025-2026 to FY 2024-2025.',
            'effective_date_local' => '2026-12-12',
            'occurred_at' => now('UTC'),
            'expected_allocation_version' => 1,
            'resulting_allocation_version' => 2,
            'before_allocations_snapshot' => $beforeSnapshot,
            'after_allocations_snapshot' => $afterSnapshot,
            'before_allocated_total' => '2900.00',
            'after_allocated_total' => '2900.00',
            'idempotency_key' => 'corr-key-001',
        ]);

        $this->assertSame(2, $correction->resulting_allocation_version);

        $updateBlocked = false;
        try {
            $correction->update(['reason' => 'Tampered reason']);
        } catch (LogicException) {
            $updateBlocked = true;
        }
        $this->assertTrue($updateBlocked);

        $deleteBlocked = false;
        try {
            $correction->delete();
        } catch (LogicException) {
            $deleteBlocked = true;
        }
        $this->assertTrue($deleteBlocked);

        $this->assertDatabaseConstraintRejected(function () use ($confirmedPayment, $actor, $beforeSnapshot, $afterSnapshot): void {
            DB::table('paid_allocation_corrections')->insert([
                'confirmed_payment_id' => $confirmedPayment->id,
                'actor_user_id' => $actor->id,
                'correction_disposition' => 'reverse_payment',
                'correction_scope' => PaidAllocationCorrectionScope::MemberAllocationError->value,
                'external_authority_reference' => 'SYN-FIN-AUTH-2026-002',
                'reason' => 'Unspecified reversal must be rejected by DB check.',
                'effective_date_local' => '2026-12-12',
                'occurred_at' => now('UTC'),
                'expected_allocation_version' => 2,
                'resulting_allocation_version' => 3,
                'before_allocations_snapshot' => json_encode($beforeSnapshot, JSON_THROW_ON_ERROR),
                'after_allocations_snapshot' => json_encode($afterSnapshot, JSON_THROW_ON_ERROR),
                'before_allocated_total' => '2900.00',
                'after_allocated_total' => '2900.00',
                'idempotency_key' => 'corr-key-bad-disposition',
            ]);
        });

        $this->assertDatabaseConstraintRejected(function () use ($confirmedPayment, $actor, $beforeSnapshot, $afterSnapshot): void {
            DB::table('paid_allocation_corrections')->insert([
                'confirmed_payment_id' => $confirmedPayment->id,
                'actor_user_id' => $actor->id,
                'correction_disposition' => PaidAllocationCorrectionDisposition::ReallocateWrongYearObligation->value,
                'correction_scope' => PaidAllocationCorrectionScope::MemberAllocationError->value,
                'external_authority_reference' => '   ',
                'reason' => 'Blank authority must be rejected.',
                'effective_date_local' => '2026-12-12',
                'occurred_at' => now('UTC'),
                'expected_allocation_version' => 2,
                'resulting_allocation_version' => 3,
                'before_allocations_snapshot' => json_encode($beforeSnapshot, JSON_THROW_ON_ERROR),
                'after_allocations_snapshot' => json_encode($afterSnapshot, JSON_THROW_ON_ERROR),
                'before_allocated_total' => '2900.00',
                'after_allocated_total' => '2900.00',
                'idempotency_key' => 'corr-key-blank-auth',
            ]);
        });

        $this->assertDatabaseConstraintRejected(function () use ($confirmedPayment, $actor, $beforeSnapshot, $afterSnapshot): void {
            DB::table('paid_allocation_corrections')->insert([
                'confirmed_payment_id' => $confirmedPayment->id,
                'actor_user_id' => $actor->id,
                'correction_disposition' => PaidAllocationCorrectionDisposition::ReallocateWrongYearObligation->value,
                'correction_scope' => PaidAllocationCorrectionScope::PmaRemittanceAdjustment->value,
                'external_authority_reference' => 'SYN-FIN-AUTH-2026-003',
                'reason' => 'Mismatched totals must be rejected.',
                'effective_date_local' => '2026-12-12',
                'occurred_at' => now('UTC'),
                'expected_allocation_version' => 2,
                'resulting_allocation_version' => 3,
                'before_allocations_snapshot' => json_encode($beforeSnapshot, JSON_THROW_ON_ERROR),
                'after_allocations_snapshot' => json_encode($afterSnapshot, JSON_THROW_ON_ERROR),
                'before_allocated_total' => '2900.00',
                'after_allocated_total' => '3000.00',
                'idempotency_key' => 'corr-key-bad-total',
            ]);
        });

        $this->assertDatabaseConstraintRejected(function () use ($confirmedPayment, $actor, $beforeSnapshot, $afterSnapshot): void {
            DB::table('paid_allocation_corrections')->insert([
                'confirmed_payment_id' => $confirmedPayment->id,
                'actor_user_id' => $actor->id,
                'correction_disposition' => PaidAllocationCorrectionDisposition::ReallocateWrongYearObligation->value,
                'correction_scope' => PaidAllocationCorrectionScope::MemberAllocationError->value,
                'external_authority_reference' => 'SYN-FIN-AUTH-2026-004',
                'reason' => 'Duplicate resulting version must fail.',
                'effective_date_local' => '2026-12-12',
                'occurred_at' => now('UTC'),
                'expected_allocation_version' => 1,
                'resulting_allocation_version' => 2,
                'before_allocations_snapshot' => json_encode($beforeSnapshot, JSON_THROW_ON_ERROR),
                'after_allocations_snapshot' => json_encode($afterSnapshot, JSON_THROW_ON_ERROR),
                'before_allocated_total' => '2900.00',
                'after_allocated_total' => '2900.00',
                'idempotency_key' => 'corr-key-dup-version',
            ]);
        });

        $eventOut = ObligationEvent::query()->create([
            'obligation_id' => $sourceObligation->id,
            'actor_user_id' => $actor->id,
            'event_type' => ObligationEventType::AllocationReallocatedOut,
            'occurred_at' => now('UTC'),
            'before_amount_owed' => '2900.00',
            'after_amount_owed' => '2900.00',
            'before_status' => 'active',
            'after_status' => 'active',
            'reason' => 'Moved out under synthetic authority.',
            'external_approval_reference' => 'SYN-FIN-AUTH-2026-001',
        ]);
        $this->assertSame(ObligationEventType::AllocationReallocatedOut, $eventOut->event_type);

        $eventIn = ObligationEvent::query()->create([
            'obligation_id' => $targetObligation->id,
            'actor_user_id' => $actor->id,
            'event_type' => ObligationEventType::AllocationReallocatedIn,
            'occurred_at' => now('UTC'),
            'before_amount_owed' => '2900.00',
            'after_amount_owed' => '2900.00',
            'before_status' => 'active',
            'after_status' => 'active',
            'reason' => 'Moved in under synthetic authority.',
            'external_approval_reference' => 'SYN-FIN-AUTH-2026-001',
        ]);
        $this->assertSame(ObligationEventType::AllocationReallocatedIn, $eventIn->event_type);

        $this->artisan('acms:clear-test-roster')->assertSuccessful();
        $this->assertSame(0, DB::table('paid_allocation_corrections')->count());
        $this->assertSame(0, ConfirmedPayment::query()->count());
    }

    private function assertDatabaseConstraintRejected(callable $callback): void
    {
        $rejected = false;

        try {
            DB::transaction(static function () use ($callback): void {
                $callback();
            });
        } catch (QueryException) {
            $rejected = true;
        }

        $this->assertTrue($rejected, 'Expected PostgreSQL constraint violation.');
    }
}
