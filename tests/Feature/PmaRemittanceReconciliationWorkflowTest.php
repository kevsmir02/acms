<?php

namespace Tests\Feature;

use App\Actions\Finance\ConfirmPaymentSubmission;
use App\Enums\FeeScheduleComponentType;
use App\Enums\ObligationKind;
use App\Enums\Permission;
use App\Enums\PmaFilingEvidenceMode;
use App\Enums\PmaFilingKind;
use App\Enums\PmaRemittanceCoverageHoldReason;
use App\Enums\PmaRemittanceCoverageRole;
use App\Enums\PmaRemittanceCoverageStatus;
use App\Models\ConfirmedPayment;
use App\Models\FiscalYear;
use App\Models\Member;
use App\Models\MembershipClassification;
use App\Models\Obligation;
use App\Models\PaymentAllocation;
use App\Models\PaymentReviewAttempt;
use App\Models\PaymentSubmission;
use App\Models\PaymentSubmissionObligation;
use App\Models\PmaRemittanceFiling;
use App\Models\PmaRemittanceFilingCoverage;
use App\Models\User;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PmaRemittanceReconciliationWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_confirms_multi_transfer_post_september_30_payment_without_inferring_filing_and_preserves_distinct_transfers_when_traced(): void
    {
        Http::preventStrayRequests();
        Storage::fake('pma_remittance_filings');

        $verifier = User::factory()->create(['member_id' => null]);
        $verifier->grantPermission(Permission::VerifyPayments);
        $verifier->grantPermission(Permission::ViewFinancialReports);

        $liaison = User::factory()->create([
            'email' => 'pma.liaison.reconcile@synthetic.acms.test',
            'member_id' => null,
        ]);
        $liaison->grantPermission(Permission::ViewPmaRemittanceFilings);
        $liaison->grantPermission(Permission::RecordPmaRemittanceFilings);
        $liaison->grantPermission(Permission::LinkCogsControlNumberRequests);

        $fiscalYear = FiscalYear::factory()->create([
            'label' => 'FY 2026-2027',
            'starts_on' => '2026-06-01',
            'ends_on' => '2027-05-31',
        ]);

        $member = Member::factory()->create([
            'first_name' => 'Marco',
            'middle_name' => 'Dizon',
            'last_name' => 'Reyes',
            'pma_number' => 'PMA-SYN-3001',
        ]);
        $memberUser = User::factory()->forMember($member)->create();

        $obligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fiscalYear->id,
            'covered_period_label' => 'FY 2026-2027',
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'component_breakdown' => [
                ['componentType' => FeeScheduleComponentType::PmaDues->value, 'label' => 'PMA Dues', 'amount' => '1500.00', 'isExempt' => false, 'sortOrder' => 0],
                ['componentType' => FeeScheduleComponentType::AcmsDues->value, 'label' => 'ACMS Dues', 'amount' => '900.00', 'isExempt' => false, 'sortOrder' => 1],
                ['componentType' => FeeScheduleComponentType::MutualAidDues->value, 'label' => 'Mutual Aid Dues', 'amount' => '500.00', 'isExempt' => false, 'sortOrder' => 2],
            ],
            'original_component_breakdown' => [
                ['componentType' => FeeScheduleComponentType::PmaDues->value, 'label' => 'PMA Dues', 'amount' => '1500.00', 'isExempt' => false, 'sortOrder' => 0],
                ['componentType' => FeeScheduleComponentType::AcmsDues->value, 'label' => 'ACMS Dues', 'amount' => '900.00', 'isExempt' => false, 'sortOrder' => 1],
                ['componentType' => FeeScheduleComponentType::MutualAidDues->value, 'label' => 'Mutual Aid Dues', 'amount' => '500.00', 'isExempt' => false, 'sortOrder' => 2],
            ],
        ]);

        $submissionOne = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_amount' => '2000.00',
            'transfer_date' => '2026-09-15',
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $submissionOne->id,
            'obligation_id' => $obligation->id,
        ]);
        $attemptOne = PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $submissionOne->id,
            'submitted_by_user_id' => $memberUser->id,
            'submitted_amount' => '2000.00',
            'transfer_date' => '2026-09-15',
            'proof_sha256' => hash('sha256', 'transfer-1-sept-15-proof'),
        ]);

        $submissionTwo = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_amount' => '900.00',
            'transfer_date' => '2026-10-05',
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $submissionTwo->id,
            'obligation_id' => $obligation->id,
        ]);
        $attemptTwo = PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $submissionTwo->id,
            'submitted_by_user_id' => $memberUser->id,
            'submitted_amount' => '900.00',
            'transfer_date' => '2026-10-05',
            'proof_sha256' => hash('sha256', 'transfer-2-oct-05-proof'),
        ]);

        $confirmedPayment = app(ConfirmPaymentSubmission::class)->execute(
            actor: $verifier,
            submission: $submissionOne,
            paymentReviewAttemptId: $attemptOne->id,
            allocations: [
                ['obligation_id' => $obligation->id, 'allocated_amount' => Money::fromDecimalString('2900.00')],
            ],
            decisionNotes: 'Combined pre-cutoff partial payment and post-Sept 30 top-up.',
            additionalTransfers: [
                ['payment_submission_id' => $submissionTwo->id, 'payment_review_attempt_id' => $attemptTwo->id],
            ],
        );

        $this->actingAs($verifier)
            ->get('/staff/finance/reports/verified-collections')
            ->assertOk();

        $this->assertSame(0, PmaRemittanceFiling::query()->count());
        $this->assertSame(0, PmaRemittanceFilingCoverage::query()->count());

        $pdfBytes = "%PDF-1.4\n%october-2026-pma-remittance-original\n%%EOF\n";
        $upload = UploadedFile::fake()->createWithContent('pma-oct-2026-original.pdf', $pdfBytes);

        $this->actingAs($liaison)
            ->post('/staff/pma/remittance-filings', [
                'filing_kind' => PmaFilingKind::Original->value,
                'report_reference' => 'PMA-REM-2026-10-001',
                'evidence_mode' => PmaFilingEvidenceMode::PrivateArtifact->value,
                'remittance_date' => '2026-10-10',
                'remittance_date_unknown' => false,
                'filing_date' => '2026-10-12',
                'filing_date_unknown' => false,
                'artifact_file' => $upload,
                'provenance_notes' => 'Original October remittance filing after Sept 30 cutoff.',
                'idempotency_key' => 'p1-orig-filing-1',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $filing = PmaRemittanceFiling::query()->firstOrFail();

        $this->actingAs($liaison)
            ->from("/staff/pma/remittance-filings/{$filing->id}")
            ->post("/staff/pma/remittance-filings/{$filing->id}/coverages", [
                'obligation_id' => $obligation->id,
                'confirmed_payment_id' => $confirmedPayment->id,
                'reported_line_reference' => 'Line 12',
                'reported_remittance_amount' => '1500.00',
                'coverage_notes' => 'Single fully settled remittance line after Sept 30 combining PHP 2,000 + PHP 900.',
                'idempotency_key' => 'p1-cov-line-12',
            ])
            ->assertRedirect("/staff/pma/remittance-filings/{$filing->id}")
            ->assertSessionHasNoErrors();

        $coverage = PmaRemittanceFilingCoverage::query()
            ->with('transfers')
            ->firstOrFail();

        $this->assertSame(PmaRemittanceCoverageStatus::Reconciled, $coverage->reconciliation_status);
        $this->assertSame(PmaRemittanceCoverageRole::InitialCoverage, $coverage->coverage_role);
        $this->assertTrue($coverage->post_cutoff_consolidated_transfers);
        $this->assertSame('1500.00', $coverage->reported_remittance_amount->toDecimalString());
        $this->assertSame('2900.00', $coverage->settled_obligation_amount->toDecimalString());
        $this->assertCount(2, $coverage->transfers);
        $this->assertSame(
            ['2026-09-15|2000.00|2000.00', '2026-10-05|900.00|900.00'],
            $coverage->transfers->map(
                static fn ($transfer): string => sprintf(
                    '%s|%s|%s',
                    $transfer->transfer_date?->toDateString(),
                    $transfer->transfer_amount->toDecimalString(),
                    $transfer->allocated_to_obligation_amount->toDecimalString(),
                ),
            )->all(),
        );

        $this->actingAs($liaison)
            ->get("/staff/pma/remittance-filings/{$filing->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/pma/remittance-filings/show')
                ->where('filing.filingKind', PmaFilingKind::Original->value)
                ->has('coverages', 1)
                ->where('coverages.0.reportedLineReference', 'Line 12')
                ->where('coverages.0.reconciliationStatus', PmaRemittanceCoverageStatus::Reconciled->value)
                ->where('coverages.0.postCutoffConsolidatedTransfers', true)
                ->where('coverages.0.hasPostSeptember30Transfer', true)
                ->has('coverages.0.transfers', 2)
                ->where('coverages.0.transfers.0.transferDate', '2026-09-15')
                ->where('coverages.0.transfers.0.transferAmount', '2000.00')
                ->where('coverages.0.transfers.1.transferDate', '2026-10-05')
                ->where('coverages.0.transfers.1.transferAmount', '900.00')
            );
    }

    public function test_records_evidenced_external_adjustment_preserving_original_filing_rejects_unproven_amendments_and_shows_many_to_many_request_span(): void
    {
        Http::preventStrayRequests();
        Storage::fake('pma_remittance_filings');

        $liaison = User::factory()->create([
            'email' => 'pma.liaison.adj@synthetic.acms.test',
            'member_id' => null,
        ]);
        $liaison->grantPermission(Permission::ViewPmaRemittanceFilings);
        $liaison->grantPermission(Permission::RecordPmaRemittanceFilings);
        $liaison->grantPermission(Permission::LinkCogsControlNumberRequests);

        $fiscalYear = FiscalYear::factory()->create([
            'label' => 'FY 2026-2027',
            'starts_on' => '2026-06-01',
            'ends_on' => '2027-05-31',
        ]);
        $member = Member::factory()->create(['pma_number' => 'PMA-SYN-3010']);
        $memberUser = User::factory()->forMember($member)->create();
        $obligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fiscalYear->id,
            'covered_period_label' => 'FY 2026-2027',
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'component_breakdown' => [
                ['componentType' => FeeScheduleComponentType::PmaDues->value, 'label' => 'PMA Dues', 'amount' => '1500.00', 'isExempt' => false, 'sortOrder' => 0],
                ['componentType' => FeeScheduleComponentType::AcmsDues->value, 'label' => 'ACMS Dues', 'amount' => '900.00', 'isExempt' => false, 'sortOrder' => 1],
                ['componentType' => FeeScheduleComponentType::MutualAidDues->value, 'label' => 'Mutual Aid Dues', 'amount' => '500.00', 'isExempt' => false, 'sortOrder' => 2],
            ],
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

        $originalPdf = "%PDF-1.4\n%original-filing-bytes\n%%EOF\n";
        $this->actingAs($liaison)
            ->post('/staff/pma/remittance-filings', [
                'filing_kind' => PmaFilingKind::Original->value,
                'report_reference' => 'PMA-REM-2026-07-ORIG',
                'evidence_mode' => PmaFilingEvidenceMode::PrivateArtifact->value,
                'remittance_date' => '2026-07-05',
                'remittance_date_unknown' => false,
                'filing_date' => '2026-07-06',
                'filing_date_unknown' => false,
                'artifact_file' => UploadedFile::fake()->createWithContent('original.pdf', $originalPdf),
            ])
            ->assertRedirect();

        $originalFiling = PmaRemittanceFiling::query()->firstOrFail();
        $originalSnapshot = $originalFiling->only([
            'report_reference',
            'evidence_fingerprint',
            'artifact_sha256',
            'filing_kind',
            'amends_filing_id',
        ]);

        $this->actingAs($liaison)
            ->post("/staff/pma/remittance-filings/{$originalFiling->id}/coverages", [
                'obligation_id' => $obligation->id,
                'confirmed_payment_id' => $confirmedPayment->id,
                'reported_line_reference' => 'Line 4',
                'reported_remittance_amount' => '1500.00',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $originalCoverage = PmaRemittanceFilingCoverage::query()->firstOrFail();

        $unprovenPayloads = [
            'missing_parent' => [
                'filing_kind' => PmaFilingKind::ExternalAdjustment->value,
                'amends_filing_id' => null,
                'adjustment_authority_reference' => 'PMA Audit Memo #2026-08-A',
                'adjustment_reason' => 'Supplemental filing requested by PMA National.',
                'report_reference' => 'PMA-ADJ-NO-PARENT',
                'evidence_mode' => PmaFilingEvidenceMode::ExternalReference->value,
                'remittance_date_unknown' => true,
                'filing_date_unknown' => true,
                'external_custody_location' => 'Secretariat Cabinet A',
                'external_evidence_reference' => 'Binder 2026-08 Tab 1',
                'external_reference_attribution' => 'Chapter Secretary',
            ],
            'missing_evidence' => [
                'filing_kind' => PmaFilingKind::ExternalAdjustment->value,
                'amends_filing_id' => $originalFiling->id,
                'adjustment_authority_reference' => 'PMA Audit Memo #2026-08-A',
                'adjustment_reason' => 'Supplemental filing requested by PMA National.',
                'report_reference' => 'PMA-ADJ-NO-EVIDENCE',
                'evidence_mode' => PmaFilingEvidenceMode::PrivateArtifact->value,
                'remittance_date_unknown' => true,
                'filing_date_unknown' => true,
            ],
            'placeholder_authority' => [
                'filing_kind' => PmaFilingKind::ExternalAdjustment->value,
                'amends_filing_id' => $originalFiling->id,
                'adjustment_authority_reference' => 'TBD',
                'adjustment_reason' => 'Supplemental filing requested by PMA National.',
                'report_reference' => 'PMA-ADJ-PLACEHOLDER-AUTH',
                'evidence_mode' => PmaFilingEvidenceMode::ExternalReference->value,
                'remittance_date_unknown' => true,
                'filing_date_unknown' => true,
                'external_custody_location' => 'Secretariat Cabinet A',
                'external_evidence_reference' => 'Binder 2026-08 Tab 2',
                'external_reference_attribution' => 'Chapter Secretary',
            ],
            'bare_url_authority' => [
                'filing_kind' => PmaFilingKind::ExternalAdjustment->value,
                'amends_filing_id' => $originalFiling->id,
                'adjustment_authority_reference' => 'https://example.invalid/memo',
                'adjustment_reason' => 'Supplemental filing requested by PMA National.',
                'report_reference' => 'PMA-ADJ-URL-AUTH',
                'evidence_mode' => PmaFilingEvidenceMode::ExternalReference->value,
                'remittance_date_unknown' => true,
                'filing_date_unknown' => true,
                'external_custody_location' => 'Secretariat Cabinet A',
                'external_evidence_reference' => 'Binder 2026-08 Tab 3',
                'external_reference_attribution' => 'Chapter Secretary',
            ],
            'missing_reason' => [
                'filing_kind' => PmaFilingKind::ExternalAdjustment->value,
                'amends_filing_id' => $originalFiling->id,
                'adjustment_authority_reference' => 'PMA Audit Memo #2026-08-A',
                'adjustment_reason' => 'short',
                'report_reference' => 'PMA-ADJ-SHORT-REASON',
                'evidence_mode' => PmaFilingEvidenceMode::ExternalReference->value,
                'remittance_date_unknown' => true,
                'filing_date_unknown' => true,
                'external_custody_location' => 'Secretariat Cabinet A',
                'external_evidence_reference' => 'Binder 2026-08 Tab 4',
                'external_reference_attribution' => 'Chapter Secretary',
            ],
        ];

        foreach ($unprovenPayloads as $payload) {
            $this->actingAs($liaison)
                ->from('/staff/pma/remittance-filings/create')
                ->post('/staff/pma/remittance-filings', $payload)
                ->assertRedirect('/staff/pma/remittance-filings/create')
                ->assertSessionHasErrors();
        }

        $this->assertSame(1, PmaRemittanceFiling::query()->count());
        $this->assertCount(1, Storage::disk('pma_remittance_filings')->allFiles());

        $adjustmentPdf = "%PDF-1.4\n%adjustment-filing-bytes\n%%EOF\n";
        $this->actingAs($liaison)
            ->post('/staff/pma/remittance-filings', [
                'filing_kind' => PmaFilingKind::ExternalAdjustment->value,
                'amends_filing_id' => $originalFiling->id,
                'adjustment_authority_reference' => 'PMA National Audit Notice #2026-08-14',
                'adjustment_reason' => 'External PMA adjustment correcting member line attribution and posting confirmation.',
                'report_reference' => 'PMA-REM-2026-08-ADJ-01',
                'evidence_mode' => PmaFilingEvidenceMode::PrivateArtifact->value,
                'remittance_date' => '2026-08-14',
                'remittance_date_unknown' => false,
                'filing_date' => '2026-08-15',
                'filing_date_unknown' => false,
                'artifact_file' => UploadedFile::fake()->createWithContent('adjustment-01.pdf', $adjustmentPdf),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $adjustmentFiling = PmaRemittanceFiling::query()
            ->where('filing_kind', PmaFilingKind::ExternalAdjustment->value)
            ->firstOrFail();

        $this->assertSame($originalFiling->id, $adjustmentFiling->amends_filing_id);
        $this->assertSame($originalSnapshot, $originalFiling->fresh()->only([
            'report_reference',
            'evidence_fingerprint',
            'artifact_sha256',
            'filing_kind',
            'amends_filing_id',
        ]));

        $this->actingAs($liaison)
            ->post("/staff/pma/remittance-filings/{$adjustmentFiling->id}/coverages", [
                'obligation_id' => $obligation->id,
                'confirmed_payment_id' => $confirmedPayment->id,
                'reported_line_reference' => 'Adj Line 1',
                'reported_remittance_amount' => '1500.00',
                'coverage_notes' => 'Re-confirmed member line on PMA adjustment report.',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $adjustmentCoverage = PmaRemittanceFilingCoverage::query()
            ->where('pma_remittance_filing_id', $adjustmentFiling->id)
            ->firstOrFail();

        $this->assertSame(PmaRemittanceCoverageRole::AdjustmentCoverage, $adjustmentCoverage->coverage_role);
        $this->assertSame($originalCoverage->id, $adjustmentCoverage->adjusts_coverage_id);
        $this->assertSame(2, PmaRemittanceFilingCoverage::query()->count());

        $this->actingAs($liaison)
            ->post("/staff/pma/remittance-filings/{$originalFiling->id}/cogs-requests", [
                'request_reference' => 'COGS-REQ-2026-08-SHARED',
                'relationship_evidence_source' => 'Secretariat COGS Transmittal Log #101',
                'relationship_evidence_basis' => 'Original filing PMA-REM-2026-07-ORIG covered the initial member cohort for this request.',
                'relationship_confirmed' => true,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($liaison)
            ->post("/staff/pma/remittance-filings/{$originalFiling->id}/cogs-requests", [
                'request_reference' => 'COGS-REQ-2026-08-SECOND',
                'relationship_evidence_source' => 'Secretariat COGS Transmittal Log #102',
                'relationship_evidence_basis' => 'Second request batch also relied on original filing PMA-REM-2026-07-ORIG.',
                'relationship_confirmed' => true,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($liaison)
            ->post("/staff/pma/remittance-filings/{$adjustmentFiling->id}/cogs-requests", [
                'request_reference' => 'COGS-REQ-2026-08-SHARED',
                'relationship_evidence_source' => 'Secretariat COGS Adjustment Log #103',
                'relationship_evidence_basis' => 'Supplemental adjustment filing PMA-REM-2026-08-ADJ-01 completed audit clearance for this request.',
                'relationship_confirmed' => true,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($liaison)
            ->get("/staff/pma/remittance-filings/{$originalFiling->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/pma/remittance-filings/show')
                ->has('adjustments', 1)
                ->where('adjustments.0.reportReference', 'PMA-REM-2026-08-ADJ-01')
                ->has('cogsRequestLinks', 2)
                ->where('cogsRequestLinks.1.requestReference', 'COGS-REQ-2026-08-SHARED')
                ->where('cogsRequestLinks.1.linkedFilingsCount', 2)
            );

        $sharedLink = $adjustmentFiling->cogsRequestLinks()->firstOrFail();

        $this->actingAs($liaison)
            ->get("/staff/pma/remittance-filings/{$adjustmentFiling->id}/cogs-requests/{$sharedLink->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/pma/remittance-filings/cogs-requests/show')
                ->where('filing.filingKind', PmaFilingKind::ExternalAdjustment->value)
                ->where('filing.amendsFiling.reportReference', 'PMA-REM-2026-07-ORIG')
                ->has('allLinkedFilings', 2)
            );
    }

    public function test_holds_conflicting_life_1500_and_exemption_rows_for_pma_finance_and_blocks_duplicate_coverage(): void
    {
        Http::preventStrayRequests();

        $liaison = User::factory()->create(['member_id' => null]);
        $liaison->grantPermission(Permission::ViewPmaRemittanceFilings);
        $liaison->grantPermission(Permission::RecordPmaRemittanceFilings);

        $fiscalYear = FiscalYear::factory()->create([
            'label' => 'FY 2026-2027',
            'starts_on' => '2026-06-01',
            'ends_on' => '2027-05-31',
        ]);

        $lifeClassification = MembershipClassification::query()->create([
            'name' => 'Life Member',
            'description' => 'Synthetic lifetime member.',
            'is_active' => true,
            'is_default' => false,
        ]);

        $lifeMember = Member::factory()->create([
            'first_name' => 'Elena',
            'last_name' => 'Santos',
            'pma_number' => 'PMA-SYN-LIFE-01',
            'membership_classification_id' => $lifeClassification->id,
            'membership_classification' => 'Life Member',
        ]);

        $lifeExemptObligation = Obligation::factory()->create([
            'member_id' => $lifeMember->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fiscalYear->id,
            'covered_period_label' => 'FY 2026-2027',
            'original_amount_owed' => '0.00',
            'amount_owed' => '0.00',
            'component_breakdown' => [
                ['componentType' => FeeScheduleComponentType::PmaDues->value, 'label' => 'PMA Dues', 'amount' => '0.00', 'isExempt' => true, 'sortOrder' => 0],
                ['componentType' => FeeScheduleComponentType::AcmsDues->value, 'label' => 'ACMS Dues', 'amount' => '0.00', 'isExempt' => true, 'sortOrder' => 1],
            ],
            'exemption_basis' => [
                'ruleLabel' => 'Life Member Exemption',
                'notes' => 'Exempt under synthetic Life rule.',
                'exemptComponents' => ['pma_dues', 'acms_dues'],
            ],
            'original_member_classification_snapshot' => [
                'membershipClassificationId' => (string) $lifeClassification->id,
                'membershipClassificationName' => 'Life Member',
                'designations' => [],
                'standing' => 'active',
            ],
        ]);

        $regularMember = Member::factory()->create(['pma_number' => 'PMA-SYN-REG-01']);
        $regularUser = User::factory()->forMember($regularMember)->create();
        $regularObligation = Obligation::factory()->create([
            'member_id' => $regularMember->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fiscalYear->id,
            'covered_period_label' => 'FY 2026-2027',
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'component_breakdown' => [
                ['componentType' => FeeScheduleComponentType::PmaDues->value, 'label' => 'PMA Dues', 'amount' => '1500.00', 'isExempt' => false, 'sortOrder' => 0],
                ['componentType' => FeeScheduleComponentType::AcmsDues->value, 'label' => 'ACMS Dues', 'amount' => '900.00', 'isExempt' => false, 'sortOrder' => 1],
                ['componentType' => FeeScheduleComponentType::MutualAidDues->value, 'label' => 'Mutual Aid Dues', 'amount' => '500.00', 'isExempt' => false, 'sortOrder' => 2],
            ],
        ]);
        $submission = PaymentSubmission::factory()->confirmed()->create([
            'member_id' => $regularMember->id,
            'created_by_user_id' => $regularUser->id,
            'submitted_amount' => '2900.00',
        ]);
        $attempt = PaymentReviewAttempt::factory()->approved()->create([
            'payment_submission_id' => $submission->id,
            'submitted_by_user_id' => $regularUser->id,
            'submitted_amount' => '2900.00',
        ]);
        $confirmedPayment = ConfirmedPayment::factory()->create([
            'payment_submission_id' => $submission->id,
            'payment_review_attempt_id' => $attempt->id,
            'member_id' => $regularMember->id,
            'confirmed_amount' => '2900.00',
        ]);
        PaymentAllocation::factory()->create([
            'confirmed_payment_id' => $confirmedPayment->id,
            'obligation_id' => $regularObligation->id,
            'allocated_amount' => '2900.00',
        ]);

        $filingOne = PmaRemittanceFiling::factory()->create([
            'recorded_by_user_id' => $liaison->id,
            'report_reference' => 'PMA-REM-2026-09-A',
        ]);
        $filingTwo = PmaRemittanceFiling::factory()->create([
            'recorded_by_user_id' => $liaison->id,
            'report_reference' => 'PMA-REM-2026-09-B',
        ]);

        $this->actingAs($liaison)
            ->post("/staff/pma/remittance-filings/{$filingOne->id}/coverages", [
                'obligation_id' => $lifeExemptObligation->id,
                'confirmed_payment_id' => null,
                'reported_line_reference' => 'Line 88',
                'reported_remittance_amount' => '1500.00',
                'coverage_notes' => 'External sheet listed Life Member at PHP 1,500.00.',
            ])
            ->assertRedirect("/staff/pma/remittance-filings/{$filingOne->id}")
            ->assertSessionHasNoErrors();

        $heldLifeRow = PmaRemittanceFilingCoverage::query()->firstOrFail();

        $this->assertSame(PmaRemittanceCoverageStatus::HeldForPmaFinance, $heldLifeRow->reconciliation_status);
        $this->assertSame(PmaRemittanceCoverageHoldReason::ConflictingLifeRemittance, $heldLifeRow->hold_reason);
        $this->assertStringContainsString('GATE-04', (string) $heldLifeRow->hold_details);
        $this->assertSame('0.00', $lifeExemptObligation->fresh()->amount_owed->toDecimalString());

        $this->actingAs($liaison)
            ->post("/staff/pma/remittance-filings/{$filingOne->id}/coverages", [
                'obligation_id' => $regularObligation->id,
                'confirmed_payment_id' => $confirmedPayment->id,
                'reported_line_reference' => 'Line 10',
                'reported_remittance_amount' => '1500.00',
                'idempotency_key' => 'dup-check-1',
            ])
            ->assertRedirect("/staff/pma/remittance-filings/{$filingOne->id}")
            ->assertSessionHasNoErrors();

        $this->actingAs($liaison)
            ->from("/staff/pma/remittance-filings/{$filingTwo->id}")
            ->post("/staff/pma/remittance-filings/{$filingTwo->id}/coverages", [
                'obligation_id' => $regularObligation->id,
                'confirmed_payment_id' => $confirmedPayment->id,
                'reported_line_reference' => 'Line 5',
                'reported_remittance_amount' => '1500.00',
            ])
            ->assertRedirect("/staff/pma/remittance-filings/{$filingTwo->id}")
            ->assertSessionHasErrors('obligation_id');

        $this->assertSame(
            1,
            PmaRemittanceFilingCoverage::query()
                ->where('obligation_id', $regularObligation->id)
                ->where('reconciliation_status', PmaRemittanceCoverageStatus::Reconciled->value)
                ->count(),
        );

        $this->actingAs($liaison)
            ->from("/staff/pma/remittance-filings/{$filingOne->id}")
            ->post("/staff/pma/remittance-filings/{$filingOne->id}/coverages", [
                'obligation_id' => $regularObligation->id,
                'confirmed_payment_id' => $confirmedPayment->id,
                'reported_line_reference' => 'Line 10',
                'reported_remittance_amount' => '1500.00',
                'idempotency_key' => 'dup-check-1',
            ])
            ->assertRedirect("/staff/pma/remittance-filings/{$filingOne->id}")
            ->assertSessionHas('status', 'Matching remittance coverage record was already recorded.');

        $this->actingAs($liaison)
            ->from("/staff/pma/remittance-filings/{$filingOne->id}")
            ->post("/staff/pma/remittance-filings/{$filingOne->id}/coverages", [
                'obligation_id' => $regularObligation->id,
                'confirmed_payment_id' => $confirmedPayment->id,
                'reported_line_reference' => 'Line 11-different',
                'reported_remittance_amount' => '1500.00',
            ])
            ->assertRedirect("/staff/pma/remittance-filings/{$filingOne->id}")
            ->assertSessionHasErrors('obligation_id');

        $exemptRegularObligation = Obligation::factory()->create([
            'member_id' => $regularMember->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fiscalYear->id,
            'covered_period_label' => 'FY 2026-2027 Exempt',
            'original_amount_owed' => '0.00',
            'amount_owed' => '0.00',
            'component_breakdown' => [
                ['componentType' => FeeScheduleComponentType::PmaDues->value, 'label' => 'PMA Dues', 'amount' => '0.00', 'isExempt' => true, 'sortOrder' => 0],
            ],
            'exemption_basis' => [
                'ruleLabel' => 'Approved PMA Exemption',
                'notes' => 'PMA dues exempt under synthetic rule.',
                'exemptComponents' => ['pma_dues'],
            ],
        ]);

        $this->actingAs($liaison)
            ->post("/staff/pma/remittance-filings/{$filingTwo->id}/coverages", [
                'obligation_id' => $exemptRegularObligation->id,
                'confirmed_payment_id' => null,
                'reported_line_reference' => 'Line 50',
                'reported_remittance_amount' => '1500.00',
            ])
            ->assertRedirect("/staff/pma/remittance-filings/{$filingTwo->id}")
            ->assertSessionHasNoErrors();

        $heldExemptRow = PmaRemittanceFilingCoverage::query()
            ->where('obligation_id', $exemptRegularObligation->id)
            ->firstOrFail();

        $this->assertSame(PmaRemittanceCoverageStatus::HeldForPmaFinance, $heldExemptRow->reconciliation_status);
        $this->assertSame(PmaRemittanceCoverageHoldReason::ConflictingExemptionRemittance, $heldExemptRow->hold_reason);

        $unpaidRegularObligation = Obligation::factory()->create([
            'member_id' => $regularMember->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fiscalYear->id,
            'covered_period_label' => 'FY 2026-2027 Unpaid',
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'component_breakdown' => [
                ['componentType' => FeeScheduleComponentType::PmaDues->value, 'label' => 'PMA Dues', 'amount' => '1500.00', 'isExempt' => false, 'sortOrder' => 0],
            ],
        ]);

        $this->actingAs($liaison)
            ->from("/staff/pma/remittance-filings/{$filingTwo->id}")
            ->post("/staff/pma/remittance-filings/{$filingTwo->id}/coverages", [
                'obligation_id' => $unpaidRegularObligation->id,
                'confirmed_payment_id' => null,
                'reported_line_reference' => 'Line 51',
                'reported_remittance_amount' => '1500.00',
            ])
            ->assertRedirect("/staff/pma/remittance-filings/{$filingTwo->id}")
            ->assertSessionHasErrors('confirmed_payment_id');

        $this->assertSame(0, PmaRemittanceFilingCoverage::query()->where('obligation_id', $unpaidRegularObligation->id)->count());
    }

    public function test_missing_or_corrupted_private_artifact_fails_safely_without_serving_tampered_bytes(): void
    {
        config()->set('app.debug', false);
        Storage::fake('pma_remittance_filings');

        $loggedMessages = [];
        Log::listen(static function (MessageLogged $event) use (&$loggedMessages): void {
            $loggedMessages[] = $event->message;
        });

        $viewer = User::factory()->create(['member_id' => null]);
        $viewer->grantPermission(Permission::ViewPmaRemittanceFilings);

        $originalBytes = "%PDF-1.4\n%authentic-filed-pma-report\n%%EOF\n";
        $storageKey = 'committed/11111111-2222-4333-8444-555555555555.pdf';
        Storage::disk('pma_remittance_filings')->put($storageKey, $originalBytes);

        $filing = PmaRemittanceFiling::factory()->create([
            'evidence_mode' => PmaFilingEvidenceMode::PrivateArtifact,
            'report_reference' => 'PMA-REM-2026-INTEGRITY',
            'artifact_disk' => 'pma_remittance_filings',
            'artifact_storage_key' => $storageKey,
            'artifact_original_filename' => 'authentic.pdf',
            'artifact_mime_type' => 'application/pdf',
            'artifact_size_bytes' => strlen($originalBytes),
            'artifact_sha256' => hash('sha256', $originalBytes),
            'external_custody_location' => null,
            'external_evidence_reference' => null,
            'external_reference_attribution' => null,
            'recorded_by_user_id' => $viewer->id,
            'recorded_at' => CarbonImmutable::now('UTC'),
        ]);

        Storage::disk('pma_remittance_filings')->put($storageKey, "%PDF-1.4\n%TAMPERED-CONTENT-BYTES\n%%EOF\n");

        $corruptedResponse = $this->actingAs($viewer)
            ->get("/staff/pma/remittance-filings/{$filing->id}/artifact");

        $corruptedResponse->assertStatus(409);
        $corruptedResponse->assertDontSee('TAMPERED-CONTENT-BYTES');
        $corruptedResponse->assertDontSee($storageKey);
        $this->assertNotEmpty($loggedMessages);

        Storage::disk('pma_remittance_filings')->delete($storageKey);

        $missingResponse = $this->actingAs($viewer)
            ->get("/staff/pma/remittance-filings/{$filing->id}/artifact");

        $missingResponse->assertNotFound();
        $missingResponse->assertDontSee($storageKey);
    }
}
