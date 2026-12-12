<?php

namespace Tests\Feature;

use App\Actions\Certificates\IssueCogsCertificate;
use App\Actions\Certificates\RecordPrcLicenceVerification;
use App\Actions\Pma\ReturnedControlBatchApplyInterruptedException;
use App\Contracts\Pma\ReturnedControlBatchApplyHook;
use App\Enums\MemberStanding;
use App\Enums\ObligationKind;
use App\Enums\ObligationStatus;
use App\Enums\PaymentSubmissionStatus;
use App\Enums\Permission;
use App\Enums\PmaNoRemittanceReason;
use App\Enums\PmaReturnedControlLinkageMode;
use App\Enums\PrcLicenceVerificationStatus;
use App\Enums\ReturnedControlBatchApplyOutcome;
use App\Enums\ReturnedControlBatchApplyRunStatus;
use App\Enums\ReturnedControlBatchRowEligibility;
use App\Enums\ReturnedControlStagingStatus;
use App\Models\CogsCertificate;
use App\Models\CogsCertificateRelease;
use App\Models\ConfirmedPayment;
use App\Models\FeeSchedule;
use App\Models\FiscalYear;
use App\Models\Member;
use App\Models\Obligation;
use App\Models\PaymentAllocation;
use App\Models\PaymentReviewAttempt;
use App\Models\PaymentSubmission;
use App\Models\PaymentSubmissionObligation;
use App\Models\PmaRemittanceFiling;
use App\Models\ReturnedControlBatch;
use App\Models\ReturnedControlBatchApplyItem;
use App\Models\ReturnedControlBatchApplyRun;
use App\Models\ReturnedControlBatchRow;
use App\Models\ReturnedControlNumber;
use App\Models\User;
use App\Support\Certificates\CogsCertificateArtifactStorage;
use App\Support\Certificates\CogsCertificateStorageException;
use App\Support\Certificates\StoredCogsCertificateArtifact;
use App\Support\Finance\ManilaReportMonth;
use App\Support\Pma\NullReturnedControlBatchApplyHook;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ReturnedControlBatchApplyWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cleanPrivateCertificateDisk();
    }

    protected function tearDown(): void
    {
        try {
            $this->cleanPrivateCertificateDisk();
        } finally {
            parent::tearDown();
        }
    }

    public function test_applies_only_selected_ready_rows_through_individual_issuance_without_releasing_or_deriving_import_date(): void
    {
        $issuer = $this->createBatchIssuer(withReleasePermission: true);
        $fiscalYear = $this->createFiscalYear();
        $filing = PmaRemittanceFiling::factory()->create(['recorded_by_user_id' => $issuer->id]);

        $memberOne = $this->createEligibleMember($issuer, $fiscalYear, 'Elena', 'Santos', 'PMA-SYN-P6-101', '0096101');
        $memberTwo = $this->createEligibleMember($issuer, $fiscalYear, 'Marco', 'Reyes', 'PMA-SYN-P6-102', '0096102');
        $memberThree = $this->createEligibleMember($issuer, $fiscalYear, 'Clara', 'Mendoza', 'PMA-SYN-P6-103', '0096103');

        $batch = ReturnedControlBatch::factory()->create([
            'batch_label' => 'Synthetic Q3 Reviewed Batch',
            'return_source' => 'PMA National Export #P6-01',
            'staged_by_user_id' => $issuer->id,
            'staged_at' => CarbonImmutable::parse('2025-11-10 08:00:00', 'UTC'),
            'total_row_count' => 5,
            'ready_for_review_count' => 3,
            'held_count' => 1,
            'unsupported_count' => 1,
        ]);

        $readyRowOne = $this->createReadyRow($batch, 1, $memberOne, $fiscalYear, 'PMA-CN-P6-001', $filing, '2025-11-05');
        $readyRowTwo = $this->createReadyRow($batch, 2, $memberTwo, $fiscalYear, 'PMA-CN-P6-002', $filing, '2025-11-05');
        $unselectedReadyRow = $this->createReadyRow($batch, 3, $memberThree, $fiscalYear, 'PMA-CN-P6-003', $filing, '2025-11-05');
        $heldRow = ReturnedControlBatchRow::factory()->held()->create([
            'batch_id' => $batch->id,
            'row_sequence' => 4,
            'source_tab' => 'FY 2025-2026 Returns',
            'source_row_number' => 5,
            'control_number_literal' => 'PMA-CN-P6-HELD-004',
            'control_number_normalized' => 'pma-cn-p6-held-004',
        ]);
        $unsupportedRow = ReturnedControlBatchRow::factory()->unsupported()->create([
            'batch_id' => $batch->id,
            'row_sequence' => 5,
            'source_tab' => 'FY 2025-2026 Returns',
            'source_row_number' => 6,
        ]);

        $response = $this->actingAs($issuer)
            ->post(route('staff.pma.returned-control-batches.apply', ['batch' => $batch->id]), [
                'selected_row_ids' => [$readyRowOne->id, $readyRowTwo->id],
                'idempotency_key' => 'p6-apply-run-001',
                'authorize_release' => true,
                'release_reason' => 'Must be ignored by batch apply',
            ]);

        $run = ReturnedControlBatchApplyRun::query()->firstOrFail();

        $response->assertRedirect(route('staff.pma.returned-control-batches.show', [
            'batch' => $batch->id,
            'apply_run' => $run->id,
        ]));

        $this->assertSame(ReturnedControlBatchApplyRunStatus::Completed, $run->status);
        $this->assertSame($issuer->id, $run->applied_by_user_id);
        $this->assertSame([$readyRowOne->id, $readyRowTwo->id], $run->selected_row_ids);
        $this->assertSame(2, $run->selected_row_count);
        $this->assertSame(2, $run->processed_row_count);
        $this->assertSame(2, $run->applied_count);
        $this->assertSame(0, $run->unchanged_count);
        $this->assertSame(0, $run->conflicted_count);
        $this->assertSame(0, $run->failed_count);

        $this->assertSame(2, ReturnedControlNumber::query()->count());
        $this->assertSame(2, CogsCertificate::query()->count());
        $this->assertSame(0, CogsCertificateRelease::query()->count());

        $this->assertFalse(ReturnedControlNumber::query()->where('control_number_normalized', $unselectedReadyRow->control_number_normalized)->exists());
        $this->assertFalse(ReturnedControlNumber::query()->where('control_number_normalized', $heldRow->control_number_normalized)->exists());
        $this->assertSame(2, ReturnedControlBatchApplyItem::query()->count());

        $todayManila = CarbonImmutable::now(ManilaReportMonth::TIMEZONE)->toDateString();
        $disk = Storage::disk('cogs_certificates');
        $certificates = CogsCertificate::query()->orderBy('id')->get();
        $storedFiles = $disk->allFiles();
        sort($storedFiles);

        $expectedKeys = $certificates->pluck('artifact_storage_key')->sort()->values()->all();
        $this->assertSame($expectedKeys, $storedFiles);

        foreach ($certificates as $certificate) {
            $this->assertSame($todayManila, $certificate->certificate_date->toDateString());
            $this->assertNotSame('2025-11-10', $certificate->certificate_date->toDateString());
            $this->assertNotSame('2025-11-05', $certificate->certificate_date->toDateString());
            $this->assertSame($certificate->artifact_sha256, hash('sha256', (string) $disk->get($certificate->artifact_storage_key)));
            $this->assertFalse($certificate->isReleased());
        }

        $this->assertNull($unsupportedRow->latestApplyItem);

        $this->actingAs($issuer)
            ->get(route('staff.pma.returned-control-batches.show', ['batch' => $batch->id, 'apply_run' => $run->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('staff/pma/returned-control-batches/show')
                ->where('canApplyBatchRows', true)
                ->where('selectedApplyRun.id', (string) $run->id)
                ->where('selectedApplyRun.appliedCount', 2)
                ->where('selectedApplyRun.unchangedCount', 0)
                ->where('selectedApplyRun.conflictedCount', 0)
                ->where('selectedApplyRun.failedCount', 0)
                ->has('selectedApplyRun.items', 2)
                ->has('applyRuns', 1)
            );
    }

    public function test_rejects_selection_containing_held_unsupported_or_foreign_batch_rows_with_zero_writes(): void
    {
        $issuer = $this->createBatchIssuer();
        $fiscalYear = $this->createFiscalYear();
        $filing = PmaRemittanceFiling::factory()->create(['recorded_by_user_id' => $issuer->id]);
        $member = $this->createEligibleMember($issuer, $fiscalYear, 'Elena', 'Santos', 'PMA-SYN-P6-201', '0096201');

        $batch = ReturnedControlBatch::factory()->create([
            'staged_by_user_id' => $issuer->id,
            'total_row_count' => 3,
            'ready_for_review_count' => 1,
            'held_count' => 1,
            'unsupported_count' => 1,
        ]);
        $readyRow = $this->createReadyRow($batch, 1, $member, $fiscalYear, 'PMA-CN-P6-201', $filing);
        $heldRow = ReturnedControlBatchRow::factory()->held()->create([
            'batch_id' => $batch->id,
            'row_sequence' => 2,
            'source_tab' => 'Tab A',
            'source_row_number' => 3,
        ]);
        $unsupportedRow = ReturnedControlBatchRow::factory()->unsupported()->create([
            'batch_id' => $batch->id,
            'row_sequence' => 3,
            'source_tab' => 'Tab A',
            'source_row_number' => 4,
        ]);

        $otherBatch = ReturnedControlBatch::factory()->create([
            'staged_by_user_id' => $issuer->id,
            'total_row_count' => 1,
            'ready_for_review_count' => 1,
            'held_count' => 0,
            'unsupported_count' => 0,
        ]);
        $foreignRow = $this->createReadyRow($otherBatch, 1, $member, $fiscalYear, 'PMA-CN-P6-FOREIGN', $filing);

        foreach ([[$readyRow->id, $heldRow->id], [$unsupportedRow->id], [$foreignRow->id]] as $badSelection) {
            $this->actingAs($issuer)
                ->from(route('staff.pma.returned-control-batches.show', ['batch' => $batch->id]))
                ->post(route('staff.pma.returned-control-batches.apply', ['batch' => $batch->id]), [
                    'selected_row_ids' => $badSelection,
                ])
                ->assertSessionHasErrors('selected_row_ids');
        }

        $this->assertSame(0, ReturnedControlBatchApplyRun::query()->count());
        $this->assertSame(0, ReturnedControlNumber::query()->count());
        $this->assertSame(0, CogsCertificate::query()->count());
        $this->assertSame([], Storage::disk('cogs_certificates')->allFiles());
    }

    public function test_retries_report_previously_applied_rows_as_unchanged_without_reissuing_and_replays_idempotency_key(): void
    {
        $issuer = $this->createBatchIssuer();
        $fiscalYear = $this->createFiscalYear();
        $filing = PmaRemittanceFiling::factory()->create(['recorded_by_user_id' => $issuer->id]);

        $memberOne = $this->createEligibleMember($issuer, $fiscalYear, 'Elena', 'Santos', 'PMA-SYN-P6-301', '0096301');
        $memberTwo = $this->createEligibleMember($issuer, $fiscalYear, 'Marco', 'Reyes', 'PMA-SYN-P6-302', '0096302');

        $batch = ReturnedControlBatch::factory()->create([
            'staged_by_user_id' => $issuer->id,
            'total_row_count' => 2,
            'ready_for_review_count' => 2,
            'held_count' => 0,
            'unsupported_count' => 0,
        ]);
        $rowOne = $this->createReadyRow($batch, 1, $memberOne, $fiscalYear, 'PMA-CN-P6-301', $filing);
        $rowTwo = $this->createReadyRow($batch, 2, $memberTwo, $fiscalYear, 'PMA-CN-P6-302', $filing);

        $this->actingAs($issuer)
            ->post(route('staff.pma.returned-control-batches.apply', ['batch' => $batch->id]), [
                'selected_row_ids' => [$rowOne->id],
                'idempotency_key' => 'p6-replay-run-1',
            ])
            ->assertRedirect();

        $firstRun = ReturnedControlBatchApplyRun::query()->firstOrFail();
        $firstCert = CogsCertificate::query()->firstOrFail();
        $originalSha = $firstCert->artifact_sha256;
        $originalKey = $firstCert->artifact_storage_key;

        $this->actingAs($issuer)
            ->post(route('staff.pma.returned-control-batches.apply', ['batch' => $batch->id]), [
                'selected_row_ids' => [$rowOne->id],
                'idempotency_key' => 'p6-replay-run-1',
            ])
            ->assertRedirect(route('staff.pma.returned-control-batches.show', [
                'batch' => $batch->id,
                'apply_run' => $firstRun->id,
            ]));

        $this->assertSame(1, ReturnedControlBatchApplyRun::query()->count());

        $this->actingAs($issuer)
            ->from(route('staff.pma.returned-control-batches.show', ['batch' => $batch->id]))
            ->post(route('staff.pma.returned-control-batches.apply', ['batch' => $batch->id]), [
                'selected_row_ids' => [$rowOne->id, $rowTwo->id],
                'idempotency_key' => 'p6-replay-run-1',
            ])
            ->assertSessionHasErrors('idempotency_key');

        $this->actingAs($issuer)
            ->post(route('staff.pma.returned-control-batches.apply', ['batch' => $batch->id]), [
                'selected_row_ids' => [$rowOne->id, $rowTwo->id],
                'idempotency_key' => 'p6-replay-run-2',
            ])
            ->assertRedirect();

        $secondRun = ReturnedControlBatchApplyRun::query()->orderByDesc('id')->firstOrFail();
        $this->assertNotSame($firstRun->id, $secondRun->id);
        $this->assertSame(1, $secondRun->applied_count);
        $this->assertSame(1, $secondRun->unchanged_count);
        $this->assertSame(0, $secondRun->conflicted_count);
        $this->assertSame(0, $secondRun->failed_count);

        $itemOne = $secondRun->items()->where('batch_row_id', $rowOne->id)->firstOrFail();
        $itemTwo = $secondRun->items()->where('batch_row_id', $rowTwo->id)->firstOrFail();

        $this->assertSame(ReturnedControlBatchApplyOutcome::Unchanged, $itemOne->outcome);
        $this->assertSame($firstCert->id, $itemOne->cogs_certificate_id);
        $this->assertSame(ReturnedControlBatchApplyOutcome::Applied, $itemTwo->outcome);

        $this->assertSame(2, CogsCertificate::query()->count());
        $this->assertSame(0, CogsCertificateRelease::query()->count());
        $this->assertCount(2, Storage::disk('cogs_certificates')->allFiles());
        $this->assertSame($originalSha, CogsCertificate::query()->findOrFail($firstCert->id)->artifact_sha256);
        $this->assertSame($originalKey, CogsCertificate::query()->findOrFail($firstCert->id)->artifact_storage_key);
    }

    public function test_fresh_eligibility_edits_and_competing_individual_issuance_report_conflicted_with_zero_orphan_artifacts(): void
    {
        $issuer = $this->createBatchIssuer();
        $fiscalYear = $this->createFiscalYear();
        $filing = PmaRemittanceFiling::factory()->create(['recorded_by_user_id' => $issuer->id]);

        $memberDeceased = $this->createEligibleMember($issuer, $fiscalYear, 'Dante', 'Navarro', 'PMA-SYN-P6-401', '0096401');
        $memberArrears = $this->createEligibleMember($issuer, $fiscalYear, 'Lina', 'Castillo', 'PMA-SYN-P6-402', '0096402');
        $memberCompeting = $this->createEligibleMember($issuer, $fiscalYear, 'Paolo', 'Villanueva', 'PMA-SYN-P6-403', '0096403');
        $memberClean = $this->createEligibleMember($issuer, $fiscalYear, 'Tessa', 'Soriano', 'PMA-SYN-P6-404', '0096404');

        $batch = ReturnedControlBatch::factory()->create([
            'staged_by_user_id' => $issuer->id,
            'total_row_count' => 5,
            'ready_for_review_count' => 5,
            'held_count' => 0,
            'unsupported_count' => 0,
        ]);

        $rowDeceased = $this->createReadyRow($batch, 1, $memberDeceased, $fiscalYear, 'PMA-CN-P6-401', $filing);
        $rowArrears = $this->createReadyRow($batch, 2, $memberArrears, $fiscalYear, 'PMA-CN-P6-402', $filing);
        $rowCompeting = $this->createReadyRow($batch, 3, $memberCompeting, $fiscalYear, 'PMA-CN-P6-403', $filing);
        $rowCleanFirst = $this->createReadyRow($batch, 4, $memberClean, $fiscalYear, 'PMA-CN-P6-404A', $filing);
        $rowCleanDuplicateFy = $this->createReadyRow($batch, 5, $memberClean, $fiscalYear, 'PMA-CN-P6-404B', $filing);

        $memberDeceased->update([
            'standing' => MemberStanding::Deceased,
            'closed_at' => CarbonImmutable::now('UTC'),
            'closed_by_user_id' => $issuer->id,
            'closure_reason' => 'Synthetic deceased closure for COGS conflict verification.',
            'closure_approval_reference' => 'SYN-DECEASED-AUTH-401',
        ]);

        Obligation::factory()->historicalBalance()->create([
            'member_id' => $memberArrears->id,
            'assigned_by_user_id' => $issuer->id,
            'original_amount_owed' => '1200.00',
            'amount_owed' => '1200.00',
            'status' => ObligationStatus::Active,
        ]);

        $competingControl = ReturnedControlNumber::factory()->create([
            'control_number_literal' => 'PMA-CN-INDIV-403',
            'control_number_normalized' => 'pma-cn-indiv-403',
            'member_id' => $memberCompeting->id,
            'fiscal_year_id' => $fiscalYear->id,
            'remittance_linkage_mode' => PmaReturnedControlLinkageMode::EvidencedRemittance,
            'pma_remittance_filing_id' => $filing->id,
            'staging_status' => ReturnedControlStagingStatus::StagedForReview,
            'hold_reasons' => [],
            'encoded_by_user_id' => $issuer->id,
        ]);

        $competingCert = app(IssueCogsCertificate::class)->execute(
            actor: $issuer,
            returnedControl: $competingControl,
            idempotencyKey: 'p6-competing-indiv-403',
        )->certificate;

        $this->actingAs($issuer)
            ->post(route('staff.pma.returned-control-batches.apply', ['batch' => $batch->id]), [
                'selected_row_ids' => [
                    $rowDeceased->id,
                    $rowArrears->id,
                    $rowCompeting->id,
                    $rowCleanFirst->id,
                    $rowCleanDuplicateFy->id,
                ],
                'idempotency_key' => 'p6-conflicts-run-1',
            ])
            ->assertRedirect();

        $run = ReturnedControlBatchApplyRun::query()->firstOrFail();
        $this->assertSame(ReturnedControlBatchApplyRunStatus::Completed, $run->status);
        $this->assertSame(1, $run->applied_count);
        $this->assertSame(0, $run->unchanged_count);
        $this->assertSame(4, $run->conflicted_count);
        $this->assertSame(0, $run->failed_count);

        $itemsByRow = $run->items()->get()->keyBy('batch_row_id');

        $this->assertSame(ReturnedControlBatchApplyOutcome::Conflicted, $itemsByRow[$rowDeceased->id]->outcome);
        $this->assertSame('eligibility_blocked', $itemsByRow[$rowDeceased->id]->reason_code);

        $this->assertSame(ReturnedControlBatchApplyOutcome::Conflicted, $itemsByRow[$rowArrears->id]->outcome);
        $this->assertSame('eligibility_blocked', $itemsByRow[$rowArrears->id]->reason_code);

        $this->assertSame(ReturnedControlBatchApplyOutcome::Conflicted, $itemsByRow[$rowCompeting->id]->outcome);
        $this->assertSame('member_fiscal_year_already_issued', $itemsByRow[$rowCompeting->id]->reason_code);
        $this->assertSame($competingCert->id, $itemsByRow[$rowCompeting->id]->details['conflicting_cogs_certificate_id']);

        $this->assertSame(ReturnedControlBatchApplyOutcome::Applied, $itemsByRow[$rowCleanFirst->id]->outcome);

        $this->assertSame(ReturnedControlBatchApplyOutcome::Conflicted, $itemsByRow[$rowCleanDuplicateFy->id]->outcome);
        $this->assertSame('member_fiscal_year_already_issued', $itemsByRow[$rowCleanDuplicateFy->id]->reason_code);

        $this->assertSame(2, ReturnedControlNumber::query()->count());
        $this->assertSame(2, CogsCertificate::query()->count());
        $this->assertSame(0, CogsCertificateRelease::query()->count());

        $diskFiles = Storage::disk('cogs_certificates')->allFiles();
        sort($diskFiles);
        $dbKeys = CogsCertificate::query()->pluck('artifact_storage_key')->sort()->values()->all();
        $this->assertSame($dbKeys, $diskFiles);
    }

    public function test_storage_failure_is_isolated_to_failed_row_with_zero_orphan_pdfs_and_safe_retry(): void
    {
        $issuer = $this->createBatchIssuer();
        $fiscalYear = $this->createFiscalYear();
        $filing = PmaRemittanceFiling::factory()->create(['recorded_by_user_id' => $issuer->id]);

        $memberOne = $this->createEligibleMember($issuer, $fiscalYear, 'Elena', 'Santos', 'PMA-SYN-P6-501', '0096501');
        $memberTwo = $this->createEligibleMember($issuer, $fiscalYear, 'Marco', 'Reyes', 'PMA-SYN-P6-502', '0096502');
        $memberThree = $this->createEligibleMember($issuer, $fiscalYear, 'Clara', 'Mendoza', 'PMA-SYN-P6-503', '0096503');

        $batch = ReturnedControlBatch::factory()->create([
            'staged_by_user_id' => $issuer->id,
            'total_row_count' => 3,
            'ready_for_review_count' => 3,
            'held_count' => 0,
            'unsupported_count' => 0,
        ]);

        $rowOne = $this->createReadyRow($batch, 1, $memberOne, $fiscalYear, 'PMA-CN-P6-501', $filing);
        $rowTwo = $this->createReadyRow($batch, 2, $memberTwo, $fiscalYear, 'PMA-CN-P6-502', $filing);
        $rowThree = $this->createReadyRow($batch, 3, $memberThree, $fiscalYear, 'PMA-CN-P6-503', $filing);

        $this->app->instance(CogsCertificateArtifactStorage::class, new class extends CogsCertificateArtifactStorage
        {
            public function stagePdf(string $pdfBytes, string $filename): StoredCogsCertificateArtifact
            {
                if (str_contains($filename, 'pma-cn-p6-502')) {
                    throw new CogsCertificateStorageException('Simulated private storage failure for row 2.');
                }

                return parent::stagePdf($pdfBytes, $filename);
            }
        });

        $this->actingAs($issuer)
            ->post(route('staff.pma.returned-control-batches.apply', ['batch' => $batch->id]), [
                'selected_row_ids' => [$rowOne->id, $rowTwo->id, $rowThree->id],
                'idempotency_key' => 'p6-storage-fail-run-1',
            ])
            ->assertRedirect();

        $runOne = ReturnedControlBatchApplyRun::query()->firstOrFail();
        $this->assertSame(ReturnedControlBatchApplyRunStatus::Completed, $runOne->status);
        $this->assertSame(2, $runOne->applied_count);
        $this->assertSame(0, $runOne->unchanged_count);
        $this->assertSame(0, $runOne->conflicted_count);
        $this->assertSame(1, $runOne->failed_count);

        $itemTwo = $runOne->items()->where('batch_row_id', $rowTwo->id)->firstOrFail();
        $this->assertSame(ReturnedControlBatchApplyOutcome::Failed, $itemTwo->outcome);
        $this->assertSame('artifact_storage_failed', $itemTwo->reason_code);
        $this->assertNull($itemTwo->cogs_certificate_id);

        $this->assertSame(2, ReturnedControlNumber::query()->count());
        $this->assertSame(2, CogsCertificate::query()->count());
        $this->assertSame(0, CogsCertificateRelease::query()->count());
        $this->assertCount(2, Storage::disk('cogs_certificates')->allFiles());

        $this->app->instance(CogsCertificateArtifactStorage::class, new CogsCertificateArtifactStorage);

        $this->actingAs($issuer)
            ->post(route('staff.pma.returned-control-batches.apply', ['batch' => $batch->id]), [
                'selected_row_ids' => [$rowOne->id, $rowTwo->id, $rowThree->id],
                'idempotency_key' => 'p6-storage-fail-run-2',
            ])
            ->assertRedirect();

        $runTwo = ReturnedControlBatchApplyRun::query()->orderByDesc('id')->firstOrFail();
        $this->assertSame(1, $runTwo->applied_count);
        $this->assertSame(2, $runTwo->unchanged_count);
        $this->assertSame(0, $runTwo->conflicted_count);
        $this->assertSame(0, $runTwo->failed_count);

        $this->assertSame(3, ReturnedControlNumber::query()->count());
        $this->assertSame(3, CogsCertificate::query()->count());
        $this->assertSame(0, CogsCertificateRelease::query()->count());

        $diskFiles = Storage::disk('cogs_certificates')->allFiles();
        sort($diskFiles);
        $dbKeys = CogsCertificate::query()->pluck('artifact_storage_key')->sort()->values()->all();
        $this->assertSame($dbKeys, $diskFiles);
    }

    public function test_mid_run_interruption_edit_eligibility_and_retry_preserves_one_artifact_per_issuance_with_no_silent_releases(): void
    {
        $issuer = $this->createBatchIssuer();
        $fiscalYear = $this->createFiscalYear();
        $filing = PmaRemittanceFiling::factory()->create(['recorded_by_user_id' => $issuer->id]);

        $memberOne = $this->createEligibleMember($issuer, $fiscalYear, 'Elena', 'Santos', 'PMA-SYN-P6-601', '0096601');
        $memberTwo = $this->createEligibleMember($issuer, $fiscalYear, 'Marco', 'Reyes', 'PMA-SYN-P6-602', '0096602');
        $memberThree = $this->createEligibleMember($issuer, $fiscalYear, 'Clara', 'Mendoza', 'PMA-SYN-P6-603', '0096603', exemptNoRemittance: true);

        $batch = ReturnedControlBatch::factory()->create([
            'staged_by_user_id' => $issuer->id,
            'total_row_count' => 3,
            'ready_for_review_count' => 3,
            'held_count' => 0,
            'unsupported_count' => 0,
        ]);

        $rowOne = $this->createReadyRow($batch, 1, $memberOne, $fiscalYear, 'PMA-CN-P6-601', $filing);
        $rowTwo = $this->createReadyRow($batch, 2, $memberTwo, $fiscalYear, 'PMA-CN-P6-602', $filing);
        $rowThree = $this->createReadyNoRemittanceRow($batch, 3, $memberThree, $fiscalYear, 'PMA-CN-P6-603');

        $this->app->instance(ReturnedControlBatchApplyHook::class, new class implements ReturnedControlBatchApplyHook
        {
            public function beforeRow(
                ReturnedControlBatchApplyRun $run,
                ReturnedControlBatchRow $row,
                int $index,
            ): void {
                if ($index === 1) {
                    throw new ReturnedControlBatchApplyInterruptedException('Simulated mid-run operator or worker interruption before row 2.');
                }
            }

            public function afterRow(
                ReturnedControlBatchApplyRun $run,
                ReturnedControlBatchRow $row,
                ReturnedControlBatchApplyItem $item,
                int $index,
            ): void {}
        });

        $this->actingAs($issuer)
            ->post(route('staff.pma.returned-control-batches.apply', ['batch' => $batch->id]), [
                'selected_row_ids' => [$rowOne->id, $rowTwo->id, $rowThree->id],
                'idempotency_key' => 'p6-interrupt-run-1',
            ])
            ->assertRedirect();

        $interruptedRun = ReturnedControlBatchApplyRun::query()->firstOrFail();
        $this->assertSame(ReturnedControlBatchApplyRunStatus::Interrupted, $interruptedRun->status);
        $this->assertSame(3, $interruptedRun->selected_row_count);
        $this->assertSame(1, $interruptedRun->processed_row_count);
        $this->assertSame(1, $interruptedRun->applied_count);
        $this->assertSame($rowOne->id, $interruptedRun->last_processed_row_id);
        $this->assertNotNull($interruptedRun->finished_at);
        $this->assertSame('Simulated mid-run operator or worker interruption before row 2.', $interruptedRun->interruption_reason);

        $this->assertSame(1, CogsCertificate::query()->count());
        $rowOneCert = CogsCertificate::query()->firstOrFail();

        app(RecordPrcLicenceVerification::class)->execute(
            actor: $issuer,
            member: $memberTwo,
            status: PrcLicenceVerificationStatus::Rejected,
            verifiedExpiryDate: null,
            verifiedPrcNumber: $memberTwo->prc_number,
            evidenceSource: 'PRC LERIS Recheck',
            externalEvidenceReference: 'LERIS-P6-REJECT-602',
        );

        $this->app->instance(ReturnedControlBatchApplyHook::class, new NullReturnedControlBatchApplyHook);

        $this->actingAs($issuer)
            ->post(route('staff.pma.returned-control-batches.apply', ['batch' => $batch->id]), [
                'selected_row_ids' => [$rowOne->id, $rowTwo->id, $rowThree->id],
                'idempotency_key' => 'p6-interrupt-run-2',
            ])
            ->assertRedirect();

        $retryRun = ReturnedControlBatchApplyRun::query()->orderByDesc('id')->firstOrFail();
        $this->assertSame(ReturnedControlBatchApplyRunStatus::Completed, $retryRun->status);
        $this->assertSame(1, $retryRun->applied_count);
        $this->assertSame(1, $retryRun->unchanged_count);
        $this->assertSame(1, $retryRun->conflicted_count);
        $this->assertSame(0, $retryRun->failed_count);

        $retryItems = $retryRun->items()->get()->keyBy('batch_row_id');
        $this->assertSame(ReturnedControlBatchApplyOutcome::Unchanged, $retryItems[$rowOne->id]->outcome);
        $this->assertSame($rowOneCert->id, $retryItems[$rowOne->id]->cogs_certificate_id);
        $this->assertSame(ReturnedControlBatchApplyOutcome::Conflicted, $retryItems[$rowTwo->id]->outcome);
        $this->assertSame('eligibility_blocked', $retryItems[$rowTwo->id]->reason_code);
        $this->assertSame(ReturnedControlBatchApplyOutcome::Applied, $retryItems[$rowThree->id]->outcome);

        $this->assertSame(2, ReturnedControlNumber::query()->count());
        $this->assertSame(2, CogsCertificate::query()->count());
        $this->assertSame(0, CogsCertificateRelease::query()->count());

        $diskFiles = Storage::disk('cogs_certificates')->allFiles();
        sort($diskFiles);
        $dbKeys = CogsCertificate::query()->pluck('artifact_storage_key')->sort()->values()->all();
        $this->assertSame($dbKeys, $diskFiles);
    }

    private function createBatchIssuer(bool $withReleasePermission = false): User
    {
        $issuer = User::factory()->create(['member_id' => null]);
        $issuer->grantPermission(Permission::ViewReturnedControlNumbers);
        $issuer->grantPermission(Permission::RecordReturnedControlNumbers);
        $issuer->grantPermission(Permission::ViewCogsCertificates);
        $issuer->grantPermission(Permission::IssueCogsCertificates);
        $issuer->grantPermission(Permission::ViewCogsEligibility);
        $issuer->grantPermission(Permission::VerifyPrcLicenceEvidence);

        if ($withReleasePermission) {
            $issuer->grantPermission(Permission::ReleaseCogsCertificates);
        }

        return $issuer;
    }

    private function createFiscalYear(): FiscalYear
    {
        return FiscalYear::factory()->create([
            'label' => 'FY 2025-2026',
            'starts_on' => '2025-06-01',
            'ends_on' => '2026-05-31',
        ]);
    }

    private function createEligibleMember(
        User $actor,
        FiscalYear $fiscalYear,
        string $firstName,
        string $lastName,
        string $pmaNumber,
        string $prcNumber,
        bool $exemptNoRemittance = false,
    ): Member {
        $member = Member::factory()->create([
            'first_name' => $firstName,
            'middle_name' => 'Synthetic',
            'last_name' => $lastName,
            'pma_number' => $pmaNumber,
            'prc_number' => $prcNumber,
            'standing' => MemberStanding::Active,
        ]);

        if ($exemptNoRemittance) {
            $exemptionBasis = [
                'ruleLabel' => 'Approved Life Member exemption',
                'notes' => 'Approved synthetic Life Member dues exemption.',
                'exemptComponents' => ['pma_dues', 'acms_dues', 'mutual_aid_dues'],
            ];

            Obligation::factory()->create([
                'member_id' => $member->id,
                'obligation_kind' => ObligationKind::AnnualDues,
                'fiscal_year_id' => $fiscalYear->id,
                'assigned_by_user_id' => $actor->id,
                'original_amount_owed' => '0.00',
                'amount_owed' => '0.00',
                'exemption_basis' => $exemptionBasis,
                'original_exemption_basis' => $exemptionBasis,
                'status' => ObligationStatus::Active,
            ]);
        } else {
            $schedule = FeeSchedule::factory()->create([
                'fiscal_year_id' => $fiscalYear->id,
                'name' => 'Annual Dues '.$pmaNumber,
                'nominal_total' => '2900.00',
            ]);

            $obligation = Obligation::factory()->create([
                'member_id' => $member->id,
                'obligation_kind' => ObligationKind::AnnualDues,
                'fiscal_year_id' => $fiscalYear->id,
                'fee_schedule_id' => $schedule->id,
                'assigned_by_user_id' => $actor->id,
                'original_amount_owed' => '2900.00',
                'amount_owed' => '2900.00',
                'status' => ObligationStatus::Active,
            ]);

            $submission = PaymentSubmission::factory()->create([
                'member_id' => $member->id,
                'created_by_user_id' => $actor->id,
                'submitted_amount' => '2900.00',
                'status' => PaymentSubmissionStatus::Confirmed,
            ]);

            PaymentSubmissionObligation::create([
                'payment_submission_id' => $submission->id,
                'obligation_id' => $obligation->id,
            ]);

            $attempt = PaymentReviewAttempt::factory()->approved()->create([
                'payment_submission_id' => $submission->id,
                'submitted_by_user_id' => $actor->id,
                'decided_by_user_id' => $actor->id,
                'submitted_amount' => '2900.00',
            ]);

            $confirmedPayment = ConfirmedPayment::factory()->create([
                'payment_submission_id' => $submission->id,
                'payment_review_attempt_id' => $attempt->id,
                'member_id' => $member->id,
                'confirmed_amount' => '2900.00',
                'approved_by_user_id' => $actor->id,
            ]);

            PaymentAllocation::factory()->create([
                'confirmed_payment_id' => $confirmedPayment->id,
                'obligation_id' => $obligation->id,
                'allocated_amount' => '2900.00',
            ]);
        }

        app(RecordPrcLicenceVerification::class)->execute(
            actor: $actor,
            member: $member,
            status: PrcLicenceVerificationStatus::Verified,
            verifiedExpiryDate: '2029-05-31',
            verifiedPrcNumber: $prcNumber,
            evidenceSource: 'PRC LERIS Online Verification',
            externalEvidenceReference: 'LERIS-'.$prcNumber,
        );

        return $member;
    }

    private function createReadyRow(
        ReturnedControlBatch $batch,
        int $sequence,
        Member $member,
        FiscalYear $fiscalYear,
        string $controlLiteral,
        PmaRemittanceFiling $filing,
        string $returnDate = '2026-07-14',
    ): ReturnedControlBatchRow {
        return ReturnedControlBatchRow::factory()->create([
            'batch_id' => $batch->id,
            'row_sequence' => $sequence,
            'source_tab' => 'FY 2025-2026 Returns',
            'source_row_number' => $sequence + 1,
            'control_number_literal' => $controlLiteral,
            'control_number_normalized' => strtolower($controlLiteral),
            'member_id' => $member->id,
            'reported_member_name' => $member->fullName(),
            'reported_pma_number' => $member->pma_number,
            'fiscal_year_id' => $fiscalYear->id,
            'reported_fiscal_period' => $fiscalYear->label,
            'external_return_date' => $returnDate,
            'external_return_date_unknown' => false,
            'remittance_linkage_mode' => PmaReturnedControlLinkageMode::EvidencedRemittance,
            'matched_filing_ids' => [$filing->id],
            'review_eligibility' => ReturnedControlBatchRowEligibility::ReadyForReview,
            'conflict_reasons' => [],
        ]);
    }

    private function createReadyNoRemittanceRow(
        ReturnedControlBatch $batch,
        int $sequence,
        Member $member,
        FiscalYear $fiscalYear,
        string $controlLiteral,
    ): ReturnedControlBatchRow {
        return ReturnedControlBatchRow::factory()->create([
            'batch_id' => $batch->id,
            'row_sequence' => $sequence,
            'source_tab' => 'FY 2025-2026 Returns',
            'source_row_number' => $sequence + 1,
            'control_number_literal' => $controlLiteral,
            'control_number_normalized' => strtolower($controlLiteral),
            'member_id' => $member->id,
            'reported_member_name' => $member->fullName(),
            'reported_pma_number' => $member->pma_number,
            'fiscal_year_id' => $fiscalYear->id,
            'reported_fiscal_period' => $fiscalYear->label,
            'external_return_date' => '2026-07-14',
            'external_return_date_unknown' => false,
            'remittance_linkage_mode' => PmaReturnedControlLinkageMode::EvidencedNoRemittance,
            'matched_filing_ids' => [],
            'no_remittance_reason' => PmaNoRemittanceReason::ExemptMembershipClassification,
            'no_remittance_evidence_source' => 'ACMS Secretariat Life Member Roster #P6',
            'no_remittance_evidence_basis' => 'Approved Life Member exempt from annual PMA dues remittance.',
            'no_remittance_confirmed' => true,
            'review_eligibility' => ReturnedControlBatchRowEligibility::ReadyForReview,
            'conflict_reasons' => [],
        ]);
    }

    private function cleanPrivateCertificateDisk(): void
    {
        $disk = Storage::disk('cogs_certificates');

        foreach ($disk->allFiles() as $file) {
            $disk->delete($file);
        }
    }
}
