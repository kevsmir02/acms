<?php

namespace Tests\Feature;

use App\Actions\Finance\DatabaseObligationSettlementGuard;
use App\Actions\Finance\FlagMemberAssessmentsForReview;
use App\Contracts\Finance\ObligationSettlementGuard;
use App\Contracts\Members\MemberClassificationChangeHook;
use App\Enums\FeeScheduleComponentType;
use App\Enums\FeeScheduleKind;
use App\Enums\LegacyConversionState;
use App\Enums\LegacyDiscrepancyClassification;
use App\Enums\LegacyDiscrepancyCode;
use App\Enums\LegacyDiscrepancyDispositionStatus;
use App\Enums\LegacySourceCollection;
use App\Enums\MemberStanding;
use App\Enums\ObligationEventType;
use App\Enums\ObligationKind;
use App\Enums\ObligationProvenanceSource;
use App\Enums\ObligationStatus;
use App\Enums\PaymentDeclineReason;
use App\Enums\PaymentReviewDecision;
use App\Enums\PaymentSubmissionStatus;
use App\Enums\PaymentSubmitterRole;
use App\Enums\Permission;
use App\Enums\ProductionMigrationReadiness;
use App\Enums\SocietyDesignation;
use App\Models\BalanceDefinition;
use App\Models\ConfirmedPayment;
use App\Models\FeeSchedule;
use App\Models\FiscalYear;
use App\Models\LegacyDiscrepancyDisposition;
use App\Models\LegacyIdentityCandidate;
use App\Models\LegacyImportBatch;
use App\Models\LegacyReconciliationDiscrepancy;
use App\Models\LegacyStagedRecord;
use App\Models\Member;
use App\Models\MemberAdminEvent;
use App\Models\MembershipClassification;
use App\Models\Obligation;
use App\Models\ObligationEvent;
use App\Models\PaymentAllocation;
use App\Models\PaymentReviewAttempt;
use App\Models\PaymentSubmission;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class Batch2IntegratedWorkflowAcceptanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_complete_batch_2_lifecycle_across_membership_assessments_live_guards_payments_monthly_reports_and_legacy_staging(): void
    {
        Storage::fake('payment_proofs');

        $this->assertInstanceOf(
            FlagMemberAssessmentsForReview::class,
            app(MemberClassificationChangeHook::class),
        );
        $this->assertInstanceOf(
            DatabaseObligationSettlementGuard::class,
            app(ObligationSettlementGuard::class),
        );

        $regularClassification = MembershipClassification::activeDefault();
        $associateClassification = MembershipClassification::factory()->create([
            'name' => 'Associate Member',
            'is_active' => true,
            'is_default' => false,
        ]);

        $memberAdmin = User::factory()->create(['email' => 'batch2.members@synthetic.acms.test', 'member_id' => null]);
        $memberAdmin->grantPermission(Permission::BrowseRoster);
        $memberAdmin->grantPermission(Permission::ManageMembers);
        $memberAdmin->grantPermission(Permission::ProvisionAccounts);

        $financeSetup = User::factory()->create(['email' => 'batch2.setup@synthetic.acms.test', 'member_id' => null]);
        $financeSetup->grantPermission(Permission::ManageFinanceSchedules);

        $assessmentsStaff = User::factory()->create(['email' => 'batch2.assessments@synthetic.acms.test', 'member_id' => null]);
        $assessmentsStaff->grantPermission(Permission::BrowseRoster);
        $assessmentsStaff->grantPermission(Permission::ManageFinanceAssessments);

        $verifier = User::factory()->create(['email' => 'batch2.verifier@synthetic.acms.test', 'member_id' => null]);
        $verifier->grantPermission(Permission::VerifyPayments);

        $reportsStaff = User::factory()->create(['email' => 'batch2.reports@synthetic.acms.test', 'member_id' => null]);
        $reportsStaff->grantPermission(Permission::ViewFinancialReports);

        $reconciliationStaff = User::factory()->create(['email' => 'batch2.reconciliation@synthetic.acms.test', 'member_id' => null]);
        $reconciliationStaff->grantPermission(Permission::ViewMigrationReconciliation);
        $reconciliationStaff->grantPermission(Permission::RecordMigrationDispositions);

        $this->actingAs($financeSetup)
            ->post('/staff/finance/fiscal-years', [
                'label' => 'FY 2025-2026',
                'starts_on' => '2025-06-01',
                'ends_on' => '2026-05-31',
            ])
            ->assertRedirect('/staff/finance/fiscal-years')
            ->assertSessionHasNoErrors();

        $this->actingAs($financeSetup)
            ->post('/staff/finance/fiscal-years', [
                'label' => 'FY 2026-2027',
                'starts_on' => '2026-06-01',
                'ends_on' => '2027-05-31',
            ])
            ->assertRedirect('/staff/finance/fiscal-years')
            ->assertSessionHasNoErrors();

        $fy2025 = FiscalYear::query()->where('starts_on', '2025-06-01')->firstOrFail();
        $fy2026 = FiscalYear::query()->where('starts_on', '2026-06-01')->firstOrFail();

        $this->actingAs($financeSetup)
            ->post('/staff/finance/fee-schedules', [
                'name' => 'Regular Annual Dues FY 2025-2026',
                'description' => 'Batch 2 integrated annual dues schedule.',
                'kind' => FeeScheduleKind::AnnualDues->value,
                'fiscal_year_id' => $fy2025->id,
                'membership_classification_id' => $regularClassification->id,
                'components' => [
                    ['component_type' => FeeScheduleComponentType::PmaDues->value, 'label' => 'PMA Dues', 'amount' => '1500.00', 'is_exempt' => false],
                    ['component_type' => FeeScheduleComponentType::AcmsDues->value, 'label' => 'ACMS Dues', 'amount' => '900.00', 'is_exempt' => false],
                    ['component_type' => FeeScheduleComponentType::MutualAidDues->value, 'label' => 'Mutual Aid Dues', 'amount' => '500.00', 'is_exempt' => false],
                ],
            ])
            ->assertRedirect('/staff/finance/fee-schedules')
            ->assertSessionHasNoErrors();

        $this->actingAs($financeSetup)
            ->post('/staff/finance/fee-schedules', [
                'name' => 'Regular Annual Dues FY 2026-2027',
                'description' => 'Next fiscal year regular dues schedule.',
                'kind' => FeeScheduleKind::AnnualDues->value,
                'fiscal_year_id' => $fy2026->id,
                'membership_classification_id' => $regularClassification->id,
                'components' => [
                    ['component_type' => FeeScheduleComponentType::PmaDues->value, 'label' => 'PMA Dues', 'amount' => '1500.00', 'is_exempt' => false],
                    ['component_type' => FeeScheduleComponentType::AcmsDues->value, 'label' => 'ACMS Dues', 'amount' => '900.00', 'is_exempt' => false],
                    ['component_type' => FeeScheduleComponentType::MutualAidDues->value, 'label' => 'Mutual Aid Dues', 'amount' => '500.00', 'is_exempt' => false],
                ],
            ])
            ->assertRedirect('/staff/finance/fee-schedules')
            ->assertSessionHasNoErrors();

        $this->actingAs($financeSetup)
            ->post('/staff/finance/fee-schedules', [
                'name' => 'Associate Annual Dues FY 2026-2027',
                'description' => 'Associate member dues schedule.',
                'kind' => FeeScheduleKind::AnnualDues->value,
                'fiscal_year_id' => $fy2026->id,
                'membership_classification_id' => $associateClassification->id,
                'components' => [
                    ['component_type' => FeeScheduleComponentType::PmaDues->value, 'label' => 'PMA Dues', 'amount' => '1000.00', 'is_exempt' => false],
                    ['component_type' => FeeScheduleComponentType::AcmsDues->value, 'label' => 'ACMS Dues', 'amount' => '500.00', 'is_exempt' => false],
                    ['component_type' => FeeScheduleComponentType::MutualAidDues->value, 'label' => 'Mutual Aid Dues', 'amount' => '300.00', 'is_exempt' => false],
                ],
            ])
            ->assertRedirect('/staff/finance/fee-schedules')
            ->assertSessionHasNoErrors();

        $this->actingAs($financeSetup)
            ->post('/staff/finance/balance-definitions', [
                'title' => 'Historical Dues Arrears',
                'description' => 'Paper-derived pre-cutover arrears.',
            ])
            ->assertRedirect('/staff/finance/balance-definitions')
            ->assertSessionHasNoErrors();

        $scheduleFy2025 = FeeSchedule::query()->where('name', 'Regular Annual Dues FY 2025-2026')->firstOrFail();
        $scheduleFy2026 = FeeSchedule::query()->where('name', 'Regular Annual Dues FY 2026-2027')->firstOrFail();
        $scheduleAssociate = FeeSchedule::query()->where('name', 'Associate Annual Dues FY 2026-2027')->firstOrFail();
        $balanceDefinition = BalanceDefinition::query()->where('title', 'Historical Dues Arrears')->firstOrFail();

        $this->actingAs($memberAdmin)
            ->post('/staff/members', [
                'first_name' => 'Marco',
                'middle_name' => 'Dizon',
                'last_name' => 'Reyes',
                'pma_number' => 'PMA-B2-1001',
                'prc_number' => '0081001',
                'contact_email' => 'marco.b2@synthetic.acms.test',
                'phone' => '+63 917 555 2001',
                'designations' => [],
            ])
            ->assertSessionHasNoErrors();

        $memberA = Member::query()->where('pma_number', 'PMA-B2-1001')->firstOrFail();
        $this->assertSame($regularClassification->id, $memberA->membership_classification_id);
        $this->assertSame('Regular Member', $memberA->membership_classification);

        $this->actingAs($memberAdmin)
            ->post("/staff/members/{$memberA->id}/sign-in-account", [
                'email' => 'marco.login.b2@synthetic.acms.test',
                'password' => 'Batch2Synthetic!2026',
                'password_confirmation' => 'Batch2Synthetic!2026',
            ])
            ->assertRedirect("/staff/members/{$memberA->id}")
            ->assertSessionHasNoErrors();

        $memberAUser = User::query()->where('member_id', $memberA->id)->firstOrFail();

        $this->actingAs($memberAdmin)
            ->post('/staff/members', [
                'first_name' => 'Clara',
                'middle_name' => 'Vega',
                'last_name' => 'Navarro',
                'pma_number' => 'PMA-B2-1002',
                'prc_number' => '0081002',
                'contact_email' => 'clara.b2@synthetic.acms.test',
                'membership_classification_id' => $associateClassification->id,
                'designations' => [SocietyDesignation::PastPresident->value, SocietyDesignation::Officer->value],
                'external_approval_reference' => 'Q27-ENROLL-2026-02',
            ])
            ->assertSessionHasNoErrors();

        $memberB = Member::query()->where('pma_number', 'PMA-B2-1002')->firstOrFail();
        $this->assertSame($associateClassification->id, $memberB->membership_classification_id);
        $this->assertSame(['Past President', 'Officer'], $memberB->designations);

        try {
            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-05-05 03:00:00', 'UTC'));

            $this->actingAs($assessmentsStaff)
                ->post('/staff/finance/assessments', [
                    'fee_schedule_id' => $scheduleFy2025->id,
                    'target_mode' => 'individual',
                    'member_id' => $memberA->id,
                ])
                ->assertRedirect('/staff/finance/assessments')
                ->assertSessionHasNoErrors();

            $this->actingAs($assessmentsStaff)
                ->post('/staff/finance/balances', [
                    'member_id' => $memberA->id,
                    'balance_definition_id' => $balanceDefinition->id,
                    'amount_owed' => '1250.35',
                    'covered_period_label' => 'Pre-2024 Paper Ledger',
                    'provenance_source' => ObligationProvenanceSource::PaperRecord->value,
                    'provenance_notes' => 'Ledger Book 4, page 18.',
                    'assigned_at' => '2026-05-05T03:30:00Z',
                    'assigned_date_unknown' => false,
                ])
                ->assertRedirect('/staff/finance/assessments')
                ->assertSessionHasNoErrors();

            $duesFy2025 = Obligation::query()
                ->where('member_id', $memberA->id)
                ->where('fee_schedule_id', $scheduleFy2025->id)
                ->sole();
            $historicalBalance = Obligation::query()
                ->where('member_id', $memberA->id)
                ->where('obligation_kind', ObligationKind::HistoricalBalance)
                ->sole();

            $this->assertFalse($duesFy2025->needs_review);
            $this->assertSame('2900.00', $duesFy2025->original_amount_owed->toDecimalString());
            $this->assertSame('2900.00', $duesFy2025->amount_owed->toDecimalString());

            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-05-06 03:00:00', 'UTC'));

            $this->actingAs($memberAdmin)
                ->patch("/staff/members/{$memberA->id}", [
                    'first_name' => $memberA->first_name,
                    'middle_name' => $memberA->middle_name,
                    'last_name' => $memberA->last_name,
                    'pma_number' => $memberA->pma_number,
                    'prc_number' => $memberA->prc_number,
                    'contact_email' => $memberA->contact_email,
                    'phone' => $memberA->phone,
                    'membership_classification_id' => $regularClassification->id,
                    'designations' => [SocietyDesignation::Officer->value],
                    'standing' => MemberStanding::Active->value,
                    'external_approval_reference' => 'Q27-OFFICER-2026-01',
                    'change_reason' => 'Approved officer designation assignment.',
                ])
                ->assertRedirect("/staff/members/{$memberA->id}")
                ->assertSessionHasNoErrors();

            $duesFy2025->refresh();
            $historicalBalance->refresh();

            $this->assertTrue($duesFy2025->needs_review);
            $this->assertNotNull($duesFy2025->review_flagged_at);
            $this->assertSame('2900.00', $duesFy2025->original_amount_owed->toDecimalString());
            $this->assertSame('2900.00', $duesFy2025->amount_owed->toDecimalString());
            $this->assertFalse($historicalBalance->needs_review);

            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-05-07 03:00:00', 'UTC'));

            $this->actingAs($assessmentsStaff)
                ->patch("/staff/finance/obligations/{$duesFy2025->id}", [
                    'components' => [
                        ['component_type' => FeeScheduleComponentType::PmaDues->value, 'label' => 'PMA Dues', 'amount' => '1500.00', 'is_exempt' => false],
                        ['component_type' => FeeScheduleComponentType::AcmsDues->value, 'label' => 'ACMS Dues', 'amount' => '0.00', 'is_exempt' => true],
                        ['component_type' => FeeScheduleComponentType::MutualAidDues->value, 'label' => 'Mutual Aid Dues', 'amount' => '500.00', 'is_exempt' => false],
                    ],
                    'reason' => 'Applied authorized officer ACMS dues exemption after Q17 review.',
                    'external_approval_reference' => 'Q27-EXEMPT-2026-01',
                ])
                ->assertRedirect('/staff/finance/assessments')
                ->assertSessionHasNoErrors();

            $duesFy2025->refresh();
            $this->assertFalse($duesFy2025->needs_review);
            $this->assertSame('2900.00', $duesFy2025->original_amount_owed->toDecimalString());
            $this->assertSame('2000.00', $duesFy2025->amount_owed->toDecimalString());

            $revisionEvent = ObligationEvent::query()
                ->where('obligation_id', $duesFy2025->id)
                ->where('event_type', ObligationEventType::Revised)
                ->sole();
            $this->assertSame(ObligationEventType::Revised, $revisionEvent->event_type);
            $this->assertSame($assessmentsStaff->id, $revisionEvent->actor_user_id);
            $this->assertSame('2900.00', $revisionEvent->before_amount_owed->toDecimalString());
            $this->assertSame('2000.00', $revisionEvent->after_amount_owed->toDecimalString());
            $this->assertSame('Q27-EXEMPT-2026-01', $revisionEvent->external_approval_reference);
            $eventCountBeforePaymentLifecycle = ObligationEvent::query()->count();
            $this->assertSame(2, $eventCountBeforePaymentLifecycle);

            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-05-12 04:00:00', 'UTC'));

            $attempt1PdfBytes = "%PDF-1.4\n%integrated-attempt-1-shortfall\n%%EOF\n";

            $this->actingAs($memberAUser)
                ->from('/obligations')
                ->post('/obligations/submissions', [
                    'obligation_ids' => [$duesFy2025->id, $historicalBalance->id],
                    'submitted_amount' => '3000.00',
                    'transfer_date' => '2026-05-12',
                    'proof_file' => UploadedFile::fake()->createWithContent('attempt-1-shortfall.pdf', $attempt1PdfBytes),
                ])
                ->assertRedirect('/obligations')
                ->assertSessionHasNoErrors();

            $submission = PaymentSubmission::query()->sole();
            $attempt1 = $submission->currentAttempt()->firstOrFail();
            $attempt1StorageKey = (string) $attempt1->proof_storage_key;
            $attempt1Snapshot = $attempt1->claimed_obligations_snapshot;

            $this->assertSame('3000.00', $attempt1->submitted_amount->toDecimalString());
            $this->assertCount(2, $attempt1Snapshot);
            Storage::disk('payment_proofs')->assertExists($attempt1StorageKey);

            foreach ([$duesFy2025, $historicalBalance] as $coveredObligation) {
                $guardStatus = app(ObligationSettlementGuard::class)->inspect($coveredObligation);
                $this->assertTrue($guardStatus->hasActiveAwaitingReviewSubmissions);
                $this->assertFalse($guardStatus->hasConfirmedSettlement());
                $this->assertTrue($guardStatus->blocksMutation());

                $revisePayload = $coveredObligation->component_breakdown !== null
                    ? [
                        'components' => [
                            ['component_type' => FeeScheduleComponentType::PmaDues->value, 'label' => 'PMA Dues', 'amount' => '1400.00', 'is_exempt' => false],
                            ['component_type' => FeeScheduleComponentType::AcmsDues->value, 'label' => 'ACMS Dues', 'amount' => '0.00', 'is_exempt' => true],
                            ['component_type' => FeeScheduleComponentType::MutualAidDues->value, 'label' => 'Mutual Aid Dues', 'amount' => '500.00', 'is_exempt' => false],
                        ],
                        'reason' => 'Must be blocked during active review.',
                    ]
                    : [
                        'amount_owed' => '1100.00',
                        'reason' => 'Must be blocked during active review.',
                    ];

                $this->actingAs($assessmentsStaff)
                    ->from('/staff/finance/assessments')
                    ->patch("/staff/finance/obligations/{$coveredObligation->id}", $revisePayload)
                    ->assertRedirect('/staff/finance/assessments')
                    ->assertSessionHasErrors('obligation');

                $this->actingAs($assessmentsStaff)
                    ->from('/staff/finance/assessments')
                    ->post("/staff/finance/obligations/{$coveredObligation->id}/void", [
                        'reason' => 'Must be blocked during active review.',
                    ])
                    ->assertRedirect('/staff/finance/assessments')
                    ->assertSessionHasErrors('obligation');
            }

            $this->assertSame($eventCountBeforePaymentLifecycle, ObligationEvent::query()->count());
            $this->assertSame('2000.00', $duesFy2025->fresh()?->amount_owed->toDecimalString());
            $this->assertSame('1250.35', $historicalBalance->fresh()?->amount_owed->toDecimalString());

            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-05-14 04:00:00', 'UTC'));

            $this->actingAs($verifier)
                ->from("/staff/finance/verifications/{$submission->id}")
                ->post("/staff/finance/verifications/{$submission->id}/decline", [
                    'payment_review_attempt_id' => $attempt1->id,
                    'decline_reason' => PaymentDeclineReason::InsufficientAmount->value,
                    'decision_notes' => 'Shortfall of PHP 250.35 against selected dues and balance.',
                ])
                ->assertRedirect("/staff/finance/verifications/{$submission->id}")
                ->assertSessionHasNoErrors();

            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-05-18 02:00:00', 'UTC'));

            $this->actingAs($assessmentsStaff)
                ->from('/staff/finance/assessments')
                ->post('/staff/finance/assessments', [
                    'fee_schedule_id' => $scheduleFy2026->id,
                    'target_mode' => 'individual',
                    'member_id' => $memberA->id,
                ])
                ->assertRedirect('/staff/finance/assessments')
                ->assertSessionHasNoErrors();

            $duesFy2026Unpaid = Obligation::query()
                ->where('member_id', $memberA->id)
                ->where('fee_schedule_id', $scheduleFy2026->id)
                ->sole();

            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-05-25 04:00:00', 'UTC'));

            $attempt2PdfBytes = "%PDF-1.4\n%integrated-attempt-2-exact-full-payment\n%%EOF\n";

            $this->actingAs($memberAUser)
                ->from('/obligations')
                ->post("/obligations/submissions/{$submission->id}/replace", [
                    'submitted_amount' => '3250.35',
                    'transfer_date' => '2026-05-25',
                    'proof_file' => UploadedFile::fake()->createWithContent('attempt-2-exact.pdf', $attempt2PdfBytes),
                ])
                ->assertRedirect('/obligations')
                ->assertSessionHasNoErrors();

            $attempt1->refresh();
            $attempt2 = $submission->fresh()?->currentAttempt()->firstOrFail();
            $this->assertNotNull($attempt2);

            $this->assertFalse($attempt1->is_current);
            $this->assertSame('3000.00', $attempt1->submitted_amount->toDecimalString());
            $this->assertSame($attempt1Snapshot, $attempt1->claimed_obligations_snapshot);
            $this->assertSame($attempt1PdfBytes, Storage::disk('payment_proofs')->get($attempt1StorageKey));
            $this->assertTrue($attempt2->is_current);
            $this->assertSame(2, $attempt2->attempt_number);
            $this->assertSame($attempt1->id, $attempt2->previous_attempt_id);
            $this->assertSame('3250.35', $attempt2->submitted_amount->toDecimalString());
            $this->assertSame(PaymentReviewDecision::Pending, $attempt2->decision);

            $this->actingAs($verifier)
                ->postJson("/staff/finance/verifications/{$submission->id}/confirm", [
                    'payment_review_attempt_id' => $attempt1->id,
                    'allocations' => [
                        ['obligation_id' => $duesFy2025->id, 'allocated_amount' => '2000.00'],
                        ['obligation_id' => $historicalBalance->id, 'allocated_amount' => '1250.35'],
                    ],
                ])
                ->assertStatus(409)
                ->assertJsonValidationErrors('payment_review_attempt_id');

            $this->actingAs($verifier)
                ->postJson("/staff/finance/verifications/{$submission->id}/decline", [
                    'payment_review_attempt_id' => $attempt1->id,
                    'decline_reason' => PaymentDeclineReason::MismatchOrOther->value,
                    'decision_notes' => 'Stale attempt decline must fail.',
                ])
                ->assertStatus(409)
                ->assertJsonValidationErrors('payment_review_attempt_id');

            $attempt2->refresh();
            $this->assertTrue($attempt2->is_current);
            $this->assertSame(PaymentReviewDecision::Pending, $attempt2->decision);
            $this->assertSame(0, ConfirmedPayment::query()->count());

            $this->actingAs($verifier)
                ->get("/staff/finance/verifications/{$submission->id}")
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->component('staff/finance/verifications/show')
                    ->where('submission.currentAttempt.id', (string) $attempt2->id)
                    ->where('submission.currentAttempt.attemptNumber', 2)
                    ->has('submission.attempts', 2)
                    ->where('reviewAid.summary.hasMultipleUnpaidYears', true)
                    ->where('reviewAid.summary.otherUnpaidObligationsCount', 1)
                    ->where('reviewAid.summary.otherUnpaidAmount', '2900.00'),
                );

            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-05-31 16:00:00', 'UTC'));

            $this->actingAs($verifier)
                ->from("/staff/finance/verifications/{$submission->id}")
                ->post("/staff/finance/verifications/{$submission->id}/confirm", [
                    'payment_review_attempt_id' => $attempt2->id,
                    'allocations' => [
                        ['obligation_id' => $duesFy2025->id, 'allocated_amount' => '2000.00'],
                        ['obligation_id' => $historicalBalance->id, 'allocated_amount' => '1250.35'],
                    ],
                    'decision_notes' => 'Confirmed exact transfer on June 1 Manila rollover.',
                ])
                ->assertRedirect("/staff/finance/verifications/{$submission->id}")
                ->assertSessionHasNoErrors();

            $confirmedPayment = ConfirmedPayment::query()->sole();
            $this->assertSame($submission->id, $confirmedPayment->payment_submission_id);
            $this->assertSame($attempt2->id, $confirmedPayment->payment_review_attempt_id);
            $this->assertSame('3250.35', $confirmedPayment->confirmed_amount->toDecimalString());
            $this->assertSame(2, PaymentAllocation::query()->where('confirmed_payment_id', $confirmedPayment->id)->count());

            foreach ([$duesFy2025, $historicalBalance] as $settledObligation) {
                $guardStatus = app(ObligationSettlementGuard::class)->inspect($settledObligation);
                $this->assertTrue($guardStatus->hasConfirmedPayments);
                $this->assertTrue($guardStatus->hasPaymentAllocations);
                $this->assertTrue($guardStatus->hasConfirmedSettlement());
                $this->assertTrue($guardStatus->blocksMutation());

                $this->actingAs($assessmentsStaff)
                    ->from('/staff/finance/assessments')
                    ->patch("/staff/finance/obligations/{$settledObligation->id}", $settledObligation->component_breakdown !== null
                        ? [
                            'components' => [
                                ['component_type' => FeeScheduleComponentType::PmaDues->value, 'label' => 'PMA Dues', 'amount' => '1000.00', 'is_exempt' => false],
                                ['component_type' => FeeScheduleComponentType::AcmsDues->value, 'label' => 'ACMS Dues', 'amount' => '0.00', 'is_exempt' => true],
                                ['component_type' => FeeScheduleComponentType::MutualAidDues->value, 'label' => 'Mutual Aid Dues', 'amount' => '500.00', 'is_exempt' => false],
                            ],
                            'reason' => 'Must be permanently blocked after confirmation.',
                        ]
                        : [
                            'amount_owed' => '900.00',
                            'reason' => 'Must be permanently blocked after confirmation.',
                        ])
                    ->assertRedirect('/staff/finance/assessments')
                    ->assertSessionHasErrors('obligation');

                $this->actingAs($assessmentsStaff)
                    ->from('/staff/finance/assessments')
                    ->post("/staff/finance/obligations/{$settledObligation->id}/void", [
                        'reason' => 'Must be permanently blocked after confirmation.',
                    ])
                    ->assertRedirect('/staff/finance/assessments')
                    ->assertSessionHasErrors('obligation');
            }

            $this->assertSame($eventCountBeforePaymentLifecycle, ObligationEvent::query()->count());

            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-02 02:00:00', 'UTC'));

            $this->actingAs($financeSetup)
                ->patch("/staff/finance/fee-schedules/{$scheduleFy2025->id}", [
                    'name' => 'Regular Annual Dues FY 2025-2026 (Edited Post-Assignment)',
                    'description' => 'Updated fee rate after assignment and settlement.',
                    'kind' => FeeScheduleKind::AnnualDues->value,
                    'fiscal_year_id' => $fy2025->id,
                    'membership_classification_id' => $regularClassification->id,
                    'components' => [
                        ['component_type' => FeeScheduleComponentType::PmaDues->value, 'label' => 'PMA Dues', 'amount' => '2500.00', 'is_exempt' => false],
                        ['component_type' => FeeScheduleComponentType::AcmsDues->value, 'label' => 'ACMS Dues', 'amount' => '1500.00', 'is_exempt' => false],
                        ['component_type' => FeeScheduleComponentType::MutualAidDues->value, 'label' => 'Mutual Aid Dues', 'amount' => '500.00', 'is_exempt' => false],
                    ],
                ])
                ->assertRedirect('/staff/finance/fee-schedules')
                ->assertSessionHasNoErrors();

            $this->actingAs($assessmentsStaff)
                ->from('/staff/finance/assessments')
                ->post('/staff/finance/assessments', [
                    'fee_schedule_id' => $scheduleAssociate->id,
                    'target_mode' => 'individual',
                    'member_id' => $memberB->id,
                ])
                ->assertRedirect('/staff/finance/assessments')
                ->assertSessionHasNoErrors();

            $memberBJuneObligation = Obligation::query()
                ->where('member_id', $memberB->id)
                ->where('fee_schedule_id', $scheduleAssociate->id)
                ->sole();

            $this->actingAs($assessmentsStaff)
                ->from('/staff/finance/assessments')
                ->post('/staff/finance/balances', [
                    'member_id' => $memberB->id,
                    'balance_definition_id' => $balanceDefinition->id,
                    'amount_owed' => '625.80',
                    'covered_period_label' => 'Undated Archive Arrears',
                    'provenance_source' => ObligationProvenanceSource::LegacyArchive->value,
                    'provenance_notes' => 'Original assignment date unavailable in archive.',
                    'assigned_at' => null,
                    'assigned_date_unknown' => true,
                ])
                ->assertRedirect('/staff/finance/assessments')
                ->assertSessionHasNoErrors();

            $undatedSettledObligation = Obligation::factory()->historicalBalance($balanceDefinition)->create([
                'member_id' => $memberB->id,
                'covered_period_label' => 'Undated Archive Settled',
                'original_amount_owed' => '775.40',
                'amount_owed' => '775.40',
                'status' => ObligationStatus::Active,
                'assigned_at' => null,
                'assigned_date_unknown' => true,
            ]);
            $undatedConfirmedPayment = ConfirmedPayment::factory()->approvalDateUnknown()->create([
                'member_id' => $memberB->id,
                'approved_by_user_id' => $verifier->id,
                'confirmed_amount' => '775.40',
            ]);
            PaymentAllocation::factory()->create([
                'confirmed_payment_id' => $undatedConfirmedPayment->id,
                'obligation_id' => $undatedSettledObligation->id,
                'allocated_amount' => '775.40',
            ]);

            $undatedSubmission = PaymentSubmission::factory()->create([
                'member_id' => $memberB->id,
                'created_by_user_id' => $verifier->id,
                'submitted_by_role' => PaymentSubmitterRole::StaffOnBehalf,
                'submitted_amount' => '410.15',
                'status' => PaymentSubmissionStatus::AwaitingReview,
            ]);
            PaymentReviewAttempt::factory()->create([
                'payment_submission_id' => $undatedSubmission->id,
                'attempt_number' => 1,
                'previous_attempt_id' => null,
                'is_current' => true,
                'submitted_by_user_id' => $verifier->id,
                'submitted_by_role' => PaymentSubmitterRole::StaffOnBehalf,
                'submitted_amount' => '410.15',
                'submitted_at' => null,
                'submitted_date_unknown' => true,
                'proof_file_missing' => true,
                'decision' => PaymentReviewDecision::Pending,
            ]);
        } finally {
            CarbonImmutable::setTestNow();
        }

        $this->actingAs($reportsStaff)
            ->get('/staff/finance/reports/recorded-activity?month=2026-05')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/finance/reports/recorded-activity')
                ->where('reportCode', 'FR-01')
                ->where('period.month', '2026-05')
                ->where('period.timezone', 'Asia/Manila')
                ->where('summary.distinctSubmissionsCount', 1)
                ->where('summary.totalAttemptsCount', 2)
                ->where('summary.replacementAttemptsCount', 1)
                ->where('summary.recordedAttemptAmountTotal', '6250.35')
                ->where('summary.isRecognizedCollections', false)
                ->where('reconciliation.hasUndatedRecords', true)
                ->where('reconciliation.recordCount', 1)
                ->where('reconciliation.monetaryTotal', '410.15')
                ->where('reconciliation.dateFieldLabel', 'submitted_at'),
            );

        $this->actingAs($reportsStaff)
            ->get('/staff/finance/reports/verified-collections?month=2026-05')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/finance/reports/verified-collections')
                ->where('reportCode', 'FR-02')
                ->where('period.month', '2026-05')
                ->has('rows', 0)
                ->where('summary.confirmedPaymentsCount', 0)
                ->where('summary.confirmedAmountTotal', '0.00')
                ->where('summary.allocatedAmountTotal', '0.00'),
            );

        $this->actingAs($reportsStaff)
            ->get('/staff/finance/reports/verified-collections?month=2026-06')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/finance/reports/verified-collections')
                ->where('reportCode', 'FR-02')
                ->where('period.month', '2026-06')
                ->where('period.timezone', 'Asia/Manila')
                ->has('rows', 1)
                ->where('summary.confirmedPaymentsCount', 1)
                ->where('summary.allocationsCount', 2)
                ->where('summary.confirmedAmountTotal', '3250.35')
                ->where('summary.allocatedAmountTotal', '3250.35')
                ->where('summary.duesAssessmentsCount', 1)
                ->where('summary.duesAssessmentsAllocatedTotal', '2000.00')
                ->where('summary.historicalBalancesCount', 1)
                ->where('summary.historicalBalancesAllocatedTotal', '1250.35')
                ->where('rows.0.confirmedPaymentId', (string) $confirmedPayment->id)
                ->where('rows.0.allocations.0.title', 'Regular Annual Dues FY 2025-2026')
                ->where('rows.0.allocations.0.amountOwed', '2000.00')
                ->where('rows.0.allocations.1.title', 'Historical Dues Arrears')
                ->where('rows.0.allocations.1.allocatedAmount', '1250.35')
                ->where('reconciliation.hasUndatedRecords', true)
                ->where('reconciliation.recordCount', 1)
                ->where('reconciliation.monetaryTotal', '775.40')
                ->where('reconciliation.dateFieldLabel', 'approved_at'),
            );

        $this->actingAs($reportsStaff)
            ->get('/staff/finance/reports/outstanding?month=2026-05')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/finance/reports/outstanding')
                ->where('reportCode', 'FR-03')
                ->where('period.month', '2026-05')
                ->where('period.timezone', 'Asia/Manila')
                ->where('summary.isHistoricalMonthEndBalance', false)
                ->where('summary.isRecognizedCollections', false)
                ->has('rows', 1)
                ->where('rows.0.obligationId', (string) $duesFy2026Unpaid->id)
                ->where('summary.totalUnsettledCount', 1)
                ->where('summary.unpaidCount', 1)
                ->where('summary.awaitingReviewCount', 0)
                ->where('summary.totalUnsettledAmountTotal', '2900.00')
                ->where('reconciliation.hasUndatedRecords', true)
                ->where('reconciliation.recordCount', 1)
                ->where('reconciliation.monetaryTotal', '625.80')
                ->where('reconciliation.dateFieldLabel', 'assigned_at'),
            );

        $this->actingAs($reportsStaff)
            ->get('/staff/finance/reports/outstanding?month=2026-06')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/finance/reports/outstanding')
                ->where('reportCode', 'FR-03')
                ->where('period.month', '2026-06')
                ->where('summary.isHistoricalMonthEndBalance', false)
                ->has('rows', 1)
                ->where('rows.0.obligationId', (string) $memberBJuneObligation->id)
                ->where('summary.totalUnsettledCount', 1)
                ->where('summary.totalUnsettledAmountTotal', '1800.00'),
            );

        $operationalSnapshotBeforeStaging = $this->operationalTableCounts();

        $this->artisan('acms:stage-legacy-dataset', ['--synthetic' => true])
            ->expectsOutputToContain('Staging completeness: 35 / 35')
            ->expectsOutputToContain('Converted: 0 / 35 (Stage-only — no operational conversion executed)')
            ->expectsOutputToContain('Production migration readiness: not_ready')
            ->assertSuccessful();

        $this->assertSame($operationalSnapshotBeforeStaging, $this->operationalTableCounts());

        $batch = LegacyImportBatch::query()->sole();
        $this->assertSame(35, $batch->source_record_count);
        $this->assertSame(35, $batch->staged_record_count);
        $this->assertSame(0, $batch->converted_record_count);
        $this->assertSame(
            0,
            LegacyStagedRecord::query()
                ->where('batch_id', $batch->id)
                ->where('conversion_state', LegacyConversionState::Converted)
                ->count(),
        );

        $this->actingAs($reconciliationStaff)
            ->get("/staff/migration/reconciliation/{$batch->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/migration/reconciliation/show')
                ->where('batch.id', (string) $batch->id)
                ->where('batch.isSynthetic', true)
                ->where('stagingCompleteness.isComplete', true)
                ->where('stagingCompleteness.allMonetaryTotalsMatch', true)
                ->where('stagingCompleteness.sourceRecordCount', 35)
                ->where('stagingCompleteness.stagedRecordCount', 35)
                ->where('conversionCompleteness.isStageOnly', true)
                ->where('conversionCompleteness.convertedCount', 0)
                ->where('conversionCompleteness.operationalProvenance.totalMatchedOperationalRows', 0)
                ->where('productionMigrationReadiness.status', ProductionMigrationReadiness::NotReady->value),
            );

        $discrepancy = LegacyReconciliationDiscrepancy::query()
            ->where('batch_id', $batch->id)
            ->where('legacy_source_collection', LegacySourceCollection::UserPaymentsArchive2024)
            ->where('discrepancy_code', LegacyDiscrepancyCode::NegativeOrZeroArchiveAmount)
            ->where('legacy_source_record_ref', '5001')
            ->sole();

        $this->actingAs($reconciliationStaff)
            ->from("/staff/migration/reconciliation/{$batch->id}")
            ->post("/staff/migration/reconciliation/{$batch->id}/discrepancies/{$discrepancy->id}/dispositions", [
                'classification' => LegacyDiscrepancyClassification::ConversionDefect->value,
                'disposition_status' => LegacyDiscrepancyDispositionStatus::AcceptedSourceGap->value,
                'rationale' => 'Must reject classifying conversion_defect as accepted_source_gap.',
            ])
            ->assertRedirect("/staff/migration/reconciliation/{$batch->id}")
            ->assertSessionHasErrors('disposition_status');

        $this->actingAs($reconciliationStaff)
            ->from("/staff/migration/reconciliation/{$batch->id}")
            ->post("/staff/migration/reconciliation/{$batch->id}/discrepancies/{$discrepancy->id}/dispositions", [
                'classification' => LegacyDiscrepancyClassification::SourceGap->value,
                'disposition_status' => LegacyDiscrepancyDispositionStatus::AcceptedSourceGap->value,
                'rationale' => 'Legacy 2024 archive recorded negative reversal adjustment verbatim.',
                'external_authority_reference' => 'Q27-ARCHIVE-2026-23',
            ])
            ->assertRedirect("/staff/migration/reconciliation/{$batch->id}")
            ->assertSessionHasNoErrors();

        $stagedCountBeforeRerun = LegacyStagedRecord::query()->count();
        $discrepancyCountBeforeRerun = LegacyReconciliationDiscrepancy::query()->count();
        $candidateCountBeforeRerun = LegacyIdentityCandidate::query()->count();

        $this->artisan('acms:stage-legacy-dataset', ['--synthetic' => true])
            ->assertSuccessful();

        $this->assertSame($operationalSnapshotBeforeStaging, $this->operationalTableCounts());
        $this->assertSame(1, LegacyImportBatch::query()->count());
        $this->assertSame($stagedCountBeforeRerun, LegacyStagedRecord::query()->count());
        $this->assertSame($discrepancyCountBeforeRerun, LegacyReconciliationDiscrepancy::query()->count());
        $this->assertSame($candidateCountBeforeRerun, LegacyIdentityCandidate::query()->count());

        $discrepancyAfterRerun = $discrepancy->fresh();
        $this->assertNotNull($discrepancyAfterRerun);
        $this->assertSame(LegacyDiscrepancyClassification::SourceGap, $discrepancyAfterRerun->classification);
        $this->assertSame(LegacyDiscrepancyDispositionStatus::AcceptedSourceGap, $discrepancyAfterRerun->disposition_status);

        $dispositionEvent = LegacyDiscrepancyDisposition::query()->where('discrepancy_id', $discrepancy->id)->sole();
        $this->assertSame($reconciliationStaff->id, $dispositionEvent->actor_user_id);
        $this->assertSame('Q27-ARCHIVE-2026-23', $dispositionEvent->external_authority_reference);
    }

    public function test_fail_closed_server_guards_refuse_synthetic_account_provisioning_and_legacy_staging_when_production_or_unapproved(): void
    {
        $unlinkedMember = Member::factory()->create();
        $provisioner = User::factory()->create(['member_id' => null]);
        $provisioner->grantPermission(Permission::ProvisionAccounts);

        $userCountBefore = User::query()->count();
        $approvedDatabase = (string) config('database.connections.pgsql.database');

        try {
            config()->set('acms.synthetic_fixtures.enabled', false);

            $this->actingAs($provisioner)
                ->post("/staff/members/{$unlinkedMember->id}/sign-in-account", [
                    'email' => 'guard.disabled@synthetic.acms.test',
                    'password' => 'Batch2GuardSecret!2026',
                    'password_confirmation' => 'Batch2GuardSecret!2026',
                    'synthetic' => true,
                ])
                ->assertForbidden();

            $this->artisan('acms:stage-legacy-dataset', ['--synthetic' => true])
                ->assertFailed();

            config()->set('acms.synthetic_fixtures.enabled', true);
            config()->set('acms.synthetic_fixtures.allowed_databases', ['unmatched_approved_db']);

            $this->actingAs($provisioner)
                ->post("/staff/members/{$unlinkedMember->id}/sign-in-account", [
                    'email' => 'guard.unapproved@synthetic.acms.test',
                    'password' => 'Batch2GuardSecret!2026',
                    'password_confirmation' => 'Batch2GuardSecret!2026',
                    'synthetic' => true,
                ])
                ->assertForbidden();

            $this->artisan('acms:stage-legacy-dataset', ['--synthetic' => true])
                ->assertFailed();

            config()->set('acms.synthetic_fixtures.allowed_databases', [$approvedDatabase]);
            $this->app->detectEnvironment(static fn (): string => 'production');
            config()->set('app.env', 'production');

            $this->actingAs($provisioner)
                ->withSession(['_token' => 'batch2-prod-csrf'])
                ->post("/staff/members/{$unlinkedMember->id}/sign-in-account", [
                    '_token' => 'batch2-prod-csrf',
                    'email' => 'guard.production@synthetic.acms.test',
                    'password' => 'Batch2GuardSecret!2026',
                    'password_confirmation' => 'Batch2GuardSecret!2026',
                    'synthetic' => true,
                ])
                ->assertForbidden();

            $this->artisan('acms:stage-legacy-dataset', ['--synthetic' => true])
                ->assertFailed();
        } finally {
            $this->app->detectEnvironment(static fn (): string => 'testing');
            config()->set('app.env', 'testing');
            config()->set('acms.synthetic_fixtures.enabled', true);
            config()->set('acms.synthetic_fixtures.allowed_databases', [$approvedDatabase]);
        }

        $this->assertSame($userCountBefore, User::query()->count());
        $this->assertNull($unlinkedMember->fresh()?->signInAccount);
        $this->assertSame(0, MemberAdminEvent::query()->count());
        $this->assertSame(0, LegacyImportBatch::query()->count());
        $this->assertSame(0, LegacyStagedRecord::query()->count());
        $this->assertSame(0, LegacyReconciliationDiscrepancy::query()->count());
    }

    /** @return array<string, int> */
    private function operationalTableCounts(): array
    {
        return [
            'members' => Member::query()->count(),
            'users' => User::query()->count(),
            'membership_classifications' => MembershipClassification::query()->count(),
            'member_admin_events' => MemberAdminEvent::query()->count(),
            'fiscal_years' => FiscalYear::query()->count(),
            'fee_schedules' => FeeSchedule::query()->count(),
            'balance_definitions' => BalanceDefinition::query()->count(),
            'obligations' => Obligation::query()->count(),
            'obligation_events' => ObligationEvent::query()->count(),
            'payment_submissions' => PaymentSubmission::query()->count(),
            'payment_review_attempts' => PaymentReviewAttempt::query()->count(),
            'confirmed_payments' => ConfirmedPayment::query()->count(),
            'payment_allocations' => PaymentAllocation::query()->count(),
        ];
    }
}
