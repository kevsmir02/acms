<?php

namespace Tests\Feature;

use App\Contracts\Finance\ObligationSettlementGuard;
use App\Enums\ObligationStatus;
use App\Enums\Permission;
use App\Models\BalanceDefinition;
use App\Models\ConfirmedPayment;
use App\Models\Member;
use App\Models\Obligation;
use App\Models\ObligationEvent;
use App\Models\PaymentAllocation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LiveObligationSettlementGuardTest extends TestCase
{
    use RefreshDatabase;

    public function test_live_settlement_guard_detects_confirmed_payment_allocations_and_blocks_revisions_voids_and_competing_submissions(): void
    {
        Storage::fake('payment_proofs');

        $member = Member::factory()->create();
        $memberUser = User::factory()->forMember($member)->create();
        $assessmentsStaff = User::factory()->create(['member_id' => null]);
        $assessmentsStaff->grantPermission(Permission::ManageFinanceAssessments);

        $balanceDefinition = BalanceDefinition::factory()->create();
        $obligation = Obligation::factory()->historicalBalance($balanceDefinition)->create([
            'member_id' => $member->id,
            'original_amount_owed' => '2100.00',
            'amount_owed' => '2100.00',
            'status' => ObligationStatus::Active,
        ]);

        $confirmedPayment = ConfirmedPayment::factory()->approvalDateUnknown()->create([
            'payment_submission_id' => null,
            'payment_review_attempt_id' => null,
            'member_id' => $member->id,
            'confirmed_amount' => '2100.00',
            'approved_by_user_id' => null,
        ]);

        PaymentAllocation::factory()->create([
            'confirmed_payment_id' => $confirmedPayment->id,
            'obligation_id' => $obligation->id,
            'allocated_amount' => '2100.00',
        ]);

        $guard = app(ObligationSettlementGuard::class);
        $status = $guard->inspect($obligation);

        $this->assertTrue($status->hasConfirmedPayments);
        $this->assertTrue($status->hasPaymentAllocations);
        $this->assertTrue($status->hasConfirmedSettlement());
        $this->assertTrue($status->blocksMutation());

        $this->actingAs($assessmentsStaff)
            ->from('/staff/finance/assessments')
            ->patch("/staff/finance/obligations/{$obligation->id}", [
                'amount_owed' => '2000.00',
                'reason' => 'Must be blocked because obligation is allocated.',
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasErrors('obligation');

        $this->actingAs($assessmentsStaff)
            ->from('/staff/finance/assessments')
            ->post("/staff/finance/obligations/{$obligation->id}/void", [
                'reason' => 'Must be blocked because obligation is allocated.',
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasErrors('obligation');

        $obligation->refresh();
        $this->assertSame('2100.00', $obligation->amount_owed->toDecimalString());
        $this->assertSame(ObligationStatus::Active, $obligation->status);
        $this->assertSame(0, ObligationEvent::query()->count());

        $this->actingAs($memberUser)
            ->from('/obligations')
            ->post('/obligations/submissions', [
                'obligation_ids' => [$obligation->id],
                'submitted_amount' => '2100.00',
                'proof_file' => UploadedFile::fake()->createWithContent(
                    'proof.pdf',
                    "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n",
                ),
            ])
            ->assertRedirect('/obligations')
            ->assertSessionHasErrors('obligation_ids');
    }

    public function test_clear_test_roster_command_clears_confirmed_payments_and_allocations(): void
    {
        $member = Member::factory()->create();
        $obligation = Obligation::factory()->create(['member_id' => $member->id]);
        $confirmedPayment = ConfirmedPayment::factory()->create([
            'member_id' => $member->id,
            'confirmed_amount' => $obligation->amount_owed,
        ]);
        PaymentAllocation::factory()->create([
            'confirmed_payment_id' => $confirmedPayment->id,
            'obligation_id' => $obligation->id,
            'allocated_amount' => $obligation->amount_owed,
        ]);

        $this->artisan('acms:clear-test-roster')->assertSuccessful();

        $this->assertSame(0, PaymentAllocation::query()->count());
        $this->assertSame(0, ConfirmedPayment::query()->count());
        $this->assertSame(0, Obligation::query()->count());
        $this->assertSame(0, Member::query()->count());
    }
}
