<?php

namespace Tests\Feature;

use App\Actions\Pma\PmaRemittanceFilingPersistenceException;
use App\Enums\Permission;
use App\Enums\PmaFilingEvidenceMode;
use App\Models\ConfirmedPayment;
use App\Models\Member;
use App\Models\Obligation;
use App\Models\PaymentAllocation;
use App\Models\PaymentReviewAttempt;
use App\Models\PaymentSubmission;
use App\Models\PaymentSubmissionObligation;
use App\Models\PmaRemittanceFiling;
use App\Models\User;
use App\Support\Pma\PmaRemittanceFilingArtifactStorage;
use App\Support\Pma\StoredPmaFilingArtifact;
use App\Support\Pma\ValidatedPmaFilingArtifact;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class PmaRemittanceFilingWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_authorized_staff_records_private_artifact_filing_with_distinct_dates_and_retrieves_exact_bytes_and_sha256(): void
    {
        Storage::fake('pma_remittance_filings');

        $actor = User::factory()->create([
            'email' => 'filings.operator@synthetic.acms.test',
            'member_id' => null,
        ]);
        $actor->grantPermission(Permission::ViewPmaRemittanceFilings);
        $actor->grantPermission(Permission::RecordPmaRemittanceFilings);

        $sourceBytes = "%PDF-1.4\n1 0 obj<<>>endobj\n%synthetic-filed-remittance-report-june-2026\ntrailer<<>>\n%%EOF\n";
        $expectedSha256 = hash('sha256', $sourceBytes);
        $upload = UploadedFile::fake()->createWithContent('PMA-Remittance-June-2026.pdf', $sourceBytes);

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-07-02 09:15:30', 'UTC'));

        try {
            $response = $this->actingAs($actor)
                ->from('/staff/pma/remittance-filings/create')
                ->post('/staff/pma/remittance-filings', [
                    'report_reference' => 'PMA-REM-2026-06-001',
                    'evidence_mode' => PmaFilingEvidenceMode::PrivateArtifact->value,
                    'remittance_date' => '2026-06-25',
                    'remittance_date_unknown' => false,
                    'filing_date' => '2026-06-28',
                    'filing_date_unknown' => false,
                    'artifact_file' => $upload,
                    'provenance_notes' => 'Submitted via PMA National portal with stamped acknowledgment.',
                    'idempotency_key' => 'filing-op-001',
                ]);
        } finally {
            CarbonImmutable::setTestNow();
        }

        $filing = PmaRemittanceFiling::query()->firstOrFail();

        $response
            ->assertRedirect("/staff/pma/remittance-filings/{$filing->id}")
            ->assertSessionHasNoErrors();

        $this->assertSame(PmaFilingEvidenceMode::PrivateArtifact, $filing->evidence_mode);
        $this->assertSame('PMA-REM-2026-06-001', $filing->report_reference);
        $this->assertSame('2026-06-25', $filing->remittance_date?->toDateString());
        $this->assertFalse($filing->remittance_date_unknown);
        $this->assertSame('2026-06-28', $filing->filing_date?->toDateString());
        $this->assertFalse($filing->filing_date_unknown);
        $this->assertSame('2026-07-02T09:15:30+00:00', $filing->recorded_at->utc()->toIso8601String());
        $this->assertSame($actor->id, $filing->recorded_by_user_id);
        $this->assertSame('pma_remittance_filings', $filing->artifact_disk);
        $this->assertSame('PMA-Remittance-June-2026.pdf', $filing->artifact_original_filename);
        $this->assertSame('application/pdf', $filing->artifact_mime_type);
        $this->assertSame(strlen($sourceBytes), $filing->artifact_size_bytes);
        $this->assertSame($expectedSha256, $filing->artifact_sha256);

        $downloadResponse = $this->actingAs($actor)
            ->get("/staff/pma/remittance-filings/{$filing->id}/artifact");

        $downloadResponse->assertOk();
        $downloadResponse->assertHeader('Content-Type', 'application/pdf');
        $downloadResponse->assertHeader('X-Content-Type-Options', 'nosniff');
        $cacheControl = (string) $downloadResponse->headers->get('Cache-Control');
        $this->assertStringContainsString('private', $cacheControl);
        $this->assertStringContainsString('no-store', $cacheControl);
        $this->assertSame(
            sprintf('attachment; filename="pma-remittance-filing-%d.pdf"', $filing->id),
            $downloadResponse->headers->get('Content-Disposition'),
        );

        $downloadedBytes = $downloadResponse->streamedContent();
        $this->assertSame($sourceBytes, $downloadedBytes);
        $this->assertSame($expectedSha256, hash('sha256', $downloadedBytes));
    }

    public function test_authorized_staff_records_external_reference_with_unknown_dates_without_external_http_fetches(): void
    {
        Http::preventStrayRequests();

        $actor = User::factory()->create(['member_id' => null]);
        $actor->grantPermission(Permission::ViewPmaRemittanceFilings);
        $actor->grantPermission(Permission::RecordPmaRemittanceFilings);

        $externalUrlLikeRef = 'https://external.invalid/archive/PMA-2025-12-scan.pdf';

        $response = $this->actingAs($actor)
            ->from('/staff/pma/remittance-filings/create')
            ->post('/staff/pma/remittance-filings', [
                'report_reference' => 'PMA-REM-2025-12-HIST',
                'evidence_mode' => PmaFilingEvidenceMode::ExternalReference->value,
                'remittance_date' => null,
                'remittance_date_unknown' => true,
                'filing_date' => null,
                'filing_date_unknown' => true,
                'external_custody_location' => 'ACMS Treasurer Archive Cabinet 2',
                'external_evidence_reference' => $externalUrlLikeRef,
                'external_reference_attribution' => 'Dr. Marco Reyes, Immediate Past Treasurer',
                'provenance_notes' => 'Historical paper binder; submission date unconfirmed.',
            ]);

        $filing = PmaRemittanceFiling::query()->firstOrFail();

        $response
            ->assertRedirect("/staff/pma/remittance-filings/{$filing->id}")
            ->assertSessionHasNoErrors();

        $this->assertSame(PmaFilingEvidenceMode::ExternalReference, $filing->evidence_mode);
        $this->assertNull($filing->remittance_date);
        $this->assertTrue($filing->remittance_date_unknown);
        $this->assertNull($filing->filing_date);
        $this->assertTrue($filing->filing_date_unknown);
        $this->assertSame('ACMS Treasurer Archive Cabinet 2', $filing->external_custody_location);
        $this->assertSame($externalUrlLikeRef, $filing->external_evidence_reference);
        $this->assertSame('Dr. Marco Reyes, Immediate Past Treasurer', $filing->external_reference_attribution);
        $this->assertNull($filing->artifact_storage_key);

        $this->actingAs($actor)
            ->get("/staff/pma/remittance-filings/{$filing->id}/artifact")
            ->assertNotFound();

        Http::assertNothingSent();
    }

    public function test_invalid_evidence_missing_fields_and_conflicting_dates_are_rejected_without_orphan_files(): void
    {
        Storage::fake('pma_remittance_filings');

        $actor = User::factory()->create(['member_id' => null]);
        $actor->grantPermission(Permission::RecordPmaRemittanceFilings);

        $validPdf = UploadedFile::fake()->createWithContent('valid.pdf', "%PDF-1.4\n%%EOF\n");
        $invalidFile = UploadedFile::fake()->createWithContent('bad.txt', 'Not supported');

        $invalidCases = [
            [
                'payload' => [
                    'report_reference' => '   ',
                    'evidence_mode' => 'external_reference',
                    'remittance_date_unknown' => true,
                    'filing_date_unknown' => true,
                    'external_custody_location' => 'Cabinet',
                    'external_evidence_reference' => 'Binder 1',
                    'external_reference_attribution' => 'Treasurer',
                ],
                'errorKey' => 'report_reference',
            ],
            [
                'payload' => [
                    'report_reference' => 'PMA-REM-MISSING-EVIDENCE',
                    'evidence_mode' => 'private_artifact',
                    'remittance_date_unknown' => true,
                    'filing_date_unknown' => true,
                ],
                'errorKey' => 'artifact_file',
            ],
            [
                'payload' => [
                    'report_reference' => 'PMA-REM-BAD-FILE',
                    'evidence_mode' => 'private_artifact',
                    'remittance_date_unknown' => true,
                    'filing_date_unknown' => true,
                    'artifact_file' => $invalidFile,
                ],
                'errorKey' => 'artifact_file',
            ],
            [
                'payload' => [
                    'report_reference' => 'PMA-REM-MISSING-ATTRIBUTION',
                    'evidence_mode' => 'external_reference',
                    'remittance_date_unknown' => true,
                    'filing_date_unknown' => true,
                    'external_custody_location' => 'Cabinet',
                    'external_evidence_reference' => 'Binder 1',
                    'external_reference_attribution' => '',
                ],
                'errorKey' => 'external_reference_attribution',
            ],
            [
                'payload' => [
                    'report_reference' => 'PMA-REM-DATE-CONFLICT',
                    'evidence_mode' => 'private_artifact',
                    'remittance_date' => '2026-06-15',
                    'remittance_date_unknown' => true,
                    'filing_date_unknown' => true,
                    'artifact_file' => $validPdf,
                ],
                'errorKey' => 'remittance_date',
            ],
            [
                'payload' => [
                    'report_reference' => 'PMA-REM-MISSING-FILING-DATE',
                    'evidence_mode' => 'private_artifact',
                    'remittance_date_unknown' => true,
                    'filing_date' => null,
                    'filing_date_unknown' => false,
                    'artifact_file' => $validPdf,
                ],
                'errorKey' => 'filing_date',
            ],
        ];

        foreach ($invalidCases as $case) {
            $this->actingAs($actor)
                ->from('/staff/pma/remittance-filings/create')
                ->post('/staff/pma/remittance-filings', $case['payload'])
                ->assertRedirect('/staff/pma/remittance-filings/create')
                ->assertSessionHasErrors($case['errorKey']);
        }

        $this->assertSame(0, PmaRemittanceFiling::query()->count());
        $this->assertSame([], Storage::disk('pma_remittance_filings')->allFiles());
    }

    public function test_reused_report_reference_with_different_evidence_creates_distinct_record_without_overwriting(): void
    {
        Storage::fake('pma_remittance_filings');

        $actor = User::factory()->create(['member_id' => null]);
        $actor->grantPermission(Permission::ViewPmaRemittanceFilings);
        $actor->grantPermission(Permission::RecordPmaRemittanceFilings);

        $firstBytes = "%PDF-1.4\n%first-submission-evidence\n%%EOF\n";
        $secondBytes = "%PDF-1.4\n%amended-submission-evidence\n%%EOF\n";

        $this->actingAs($actor)
            ->post('/staff/pma/remittance-filings', [
                'report_reference' => 'PMA-REM-2026-SHARED',
                'evidence_mode' => 'private_artifact',
                'remittance_date' => '2026-06-15',
                'remittance_date_unknown' => false,
                'filing_date' => '2026-06-16',
                'filing_date_unknown' => false,
                'artifact_file' => UploadedFile::fake()->createWithContent('first.pdf', $firstBytes),
            ])
            ->assertRedirect();

        $this->actingAs($actor)
            ->post('/staff/pma/remittance-filings', [
                'report_reference' => 'PMA-REM-2026-SHARED',
                'evidence_mode' => 'private_artifact',
                'remittance_date' => '2026-06-15',
                'remittance_date_unknown' => false,
                'filing_date' => '2026-06-16',
                'filing_date_unknown' => false,
                'artifact_file' => UploadedFile::fake()->createWithContent('second.pdf', $secondBytes),
            ])
            ->assertRedirect();

        $filings = PmaRemittanceFiling::query()
            ->where('report_reference', 'PMA-REM-2026-SHARED')
            ->orderBy('id')
            ->get();

        $this->assertCount(2, $filings);
        $this->assertSame(hash('sha256', $firstBytes), $filings[0]->artifact_sha256);
        $this->assertSame(hash('sha256', $secondBytes), $filings[1]->artifact_sha256);
        $this->assertCount(2, Storage::disk('pma_remittance_filings')->allFiles());
    }

    public function test_sequential_replay_deduplicates_cleanly_while_idempotency_key_conflict_is_rejected(): void
    {
        Storage::fake('pma_remittance_filings');

        $actor = User::factory()->create(['member_id' => null]);
        $actor->grantPermission(Permission::ViewPmaRemittanceFilings);
        $actor->grantPermission(Permission::RecordPmaRemittanceFilings);

        $bytes = "%PDF-1.4\n%idempotent-submission\n%%EOF\n";

        $firstResponse = $this->actingAs($actor)
            ->post('/staff/pma/remittance-filings', [
                'report_reference' => 'PMA-REM-REPLAY-1',
                'evidence_mode' => 'private_artifact',
                'remittance_date' => '2026-06-10',
                'remittance_date_unknown' => false,
                'filing_date' => '2026-06-12',
                'filing_date_unknown' => false,
                'artifact_file' => UploadedFile::fake()->createWithContent('remit.pdf', $bytes),
                'idempotency_key' => 'idem-replay-100',
            ]);

        $filing = PmaRemittanceFiling::query()->firstOrFail();
        $firstResponse->assertRedirect("/staff/pma/remittance-filings/{$filing->id}");

        $replayResponse = $this->actingAs($actor)
            ->post('/staff/pma/remittance-filings', [
                'report_reference' => 'PMA-REM-REPLAY-1',
                'evidence_mode' => 'private_artifact',
                'remittance_date' => '2026-06-10',
                'remittance_date_unknown' => false,
                'filing_date' => '2026-06-12',
                'filing_date_unknown' => false,
                'artifact_file' => UploadedFile::fake()->createWithContent('remit.pdf', $bytes),
                'idempotency_key' => 'idem-replay-100',
            ]);

        $replayResponse->assertRedirect("/staff/pma/remittance-filings/{$filing->id}");
        $this->assertSame(1, PmaRemittanceFiling::query()->count());
        $this->assertCount(1, Storage::disk('pma_remittance_filings')->allFiles());

        $this->actingAs($actor)
            ->from('/staff/pma/remittance-filings/create')
            ->post('/staff/pma/remittance-filings', [
                'report_reference' => 'PMA-REM-DIFFERENT-PAYLOAD',
                'evidence_mode' => 'private_artifact',
                'remittance_date' => '2026-06-10',
                'remittance_date_unknown' => false,
                'filing_date' => '2026-06-12',
                'filing_date_unknown' => false,
                'artifact_file' => UploadedFile::fake()->createWithContent('other.pdf', "%PDF-1.4\n%other\n%%EOF\n"),
                'idempotency_key' => 'idem-replay-100',
            ])
            ->assertRedirect('/staff/pma/remittance-filings/create')
            ->assertSessionHasErrors('idempotency_key');

        $this->assertSame(1, PmaRemittanceFiling::query()->count());
        $this->assertCount(1, Storage::disk('pma_remittance_filings')->allFiles());
    }

    public function test_simulated_database_or_storage_failure_leaves_zero_rows_and_zero_orphaned_artifacts(): void
    {
        Storage::fake('pma_remittance_filings');

        $actor = User::factory()->create(['member_id' => null]);
        $actor->grantPermission(Permission::RecordPmaRemittanceFilings);

        $fileWrittenBeforeDbFailure = false;

        PmaRemittanceFiling::creating(static function () use (&$fileWrittenBeforeDbFailure): never {
            $fileWrittenBeforeDbFailure = count(Storage::disk('pma_remittance_filings')->allFiles()) === 1;

            throw new RuntimeException('Simulated PostgreSQL failure after storing artifact.');
        });

        try {
            $this->actingAs($actor)
                ->withoutExceptionHandling()
                ->post('/staff/pma/remittance-filings', [
                    'report_reference' => 'PMA-REM-DB-FAIL',
                    'evidence_mode' => 'private_artifact',
                    'remittance_date_unknown' => true,
                    'filing_date_unknown' => true,
                    'artifact_file' => UploadedFile::fake()->createWithContent('fail.pdf', "%PDF-1.4\n%%EOF\n"),
                ]);

            $this->fail('Expected simulated DB failure exception to propagate.');
        } catch (PmaRemittanceFilingPersistenceException $exception) {
            $this->assertSame('Failed to persist PMA remittance filing evidence.', $exception->getMessage());
            $this->assertNull($exception->getPrevious());
        } finally {
            PmaRemittanceFiling::flushEventListeners();
        }

        $this->assertTrue($fileWrittenBeforeDbFailure);
        $this->assertSame(0, PmaRemittanceFiling::query()->count());
        $this->assertSame([], Storage::disk('pma_remittance_filings')->allFiles());

        $this->app->instance(
            PmaRemittanceFilingArtifactStorage::class,
            new class extends PmaRemittanceFilingArtifactStorage
            {
                public function stage(ValidatedPmaFilingArtifact $artifact): StoredPmaFilingArtifact
                {
                    throw new RuntimeException('Simulated private storage failure.');
                }
            },
        );

        try {
            $this->actingAs($actor)
                ->withoutExceptionHandling()
                ->post('/staff/pma/remittance-filings', [
                    'report_reference' => 'PMA-REM-STORAGE-FAIL',
                    'evidence_mode' => 'private_artifact',
                    'remittance_date_unknown' => true,
                    'filing_date_unknown' => true,
                    'artifact_file' => UploadedFile::fake()->createWithContent('storage-fail.pdf', "%PDF-1.4\n%%EOF\n"),
                ]);

            $this->fail('Expected simulated storage failure exception to propagate.');
        } catch (PmaRemittanceFilingPersistenceException $exception) {
            $this->assertSame('Failed to persist PMA remittance filing evidence.', $exception->getMessage());
            $this->assertNull($exception->getPrevious());
        }

        $this->assertSame(0, PmaRemittanceFiling::query()->count());
        $this->assertSame([], Storage::disk('pma_remittance_filings')->allFiles());
    }

    public function test_recording_filing_leaves_financial_ledger_unchanged_and_operational_reports_create_no_filings(): void
    {
        Storage::fake('pma_remittance_filings');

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
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $submission->id,
            'obligation_id' => $obligation->id,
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

        $reportsStaff = User::factory()->create(['member_id' => null]);
        $reportsStaff->grantPermission(Permission::ViewFinancialReports);

        $this->actingAs($reportsStaff)->get('/staff/finance/reports/recorded-activity?month=2026-06')->assertOk();
        $this->actingAs($reportsStaff)->get('/staff/finance/reports/verified-collections?month=2026-06')->assertOk();
        $this->actingAs($reportsStaff)->get('/staff/finance/reports/outstanding?month=2026-06')->assertOk();

        $this->assertSame(0, PmaRemittanceFiling::query()->count());

        $filingStaff = User::factory()->create(['member_id' => null]);
        $filingStaff->grantPermission(Permission::RecordPmaRemittanceFilings);

        $this->actingAs($filingStaff)
            ->post('/staff/pma/remittance-filings', [
                'report_reference' => 'PMA-REM-LEDGER-CHECK',
                'evidence_mode' => 'external_reference',
                'remittance_date' => '2026-06-20',
                'remittance_date_unknown' => false,
                'filing_date' => '2026-06-22',
                'filing_date_unknown' => false,
                'external_custody_location' => 'Secretariat Vault',
                'external_evidence_reference' => 'Vault-2026-06',
                'external_reference_attribution' => 'Treasurer',
            ])
            ->assertRedirect();

        $this->assertSame(1, PmaRemittanceFiling::query()->count());
        $this->assertSame('2900.00', $obligation->fresh()->amount_owed->toDecimalString());
        $this->assertSame('2900.00', $confirmedPayment->fresh()->confirmed_amount->toDecimalString());
        $this->assertSame(1, PaymentAllocation::query()->count());
        $this->assertSame(1, PaymentSubmission::query()->count());
    }

    public function test_authorized_staff_can_upload_and_retrieve_jpeg_png_webp_and_csv_artifacts(): void
    {
        Storage::fake('pma_remittance_filings');

        $actor = User::factory()->create(['member_id' => null]);
        $actor->grantPermission(Permission::ViewPmaRemittanceFilings);
        $actor->grantPermission(Permission::RecordPmaRemittanceFilings);

        $cases = [
            ['file' => UploadedFile::fake()->image('scan.jpg', 24, 24), 'mime' => 'image/jpeg', 'ext' => 'jpg'],
            ['file' => UploadedFile::fake()->image('scan.png', 24, 24), 'mime' => 'image/png', 'ext' => 'png'],
            ['file' => $this->validWebpUpload('scan.webp'), 'mime' => 'image/webp', 'ext' => 'webp'],
            ['file' => UploadedFile::fake()->createWithContent('schedule.csv', "pma_number,dues\nPMA-SYN-1001,1500.00\n"), 'mime' => 'text/csv', 'ext' => 'csv'],
        ];

        foreach ($cases as $index => $case) {
            $sourcePath = (string) $case['file']->getRealPath();
            $expectedBytes = (string) file_get_contents($sourcePath);
            $expectedSha256 = hash('sha256', $expectedBytes);

            $this->actingAs($actor)
                ->post('/staff/pma/remittance-filings', [
                    'report_reference' => 'PMA-FORMAT-'.$index,
                    'evidence_mode' => PmaFilingEvidenceMode::PrivateArtifact->value,
                    'remittance_date_unknown' => true,
                    'filing_date_unknown' => true,
                    'artifact_file' => $case['file'],
                ])
                ->assertRedirect();

            $filing = PmaRemittanceFiling::query()->latest('id')->firstOrFail();
            $this->assertSame($case['mime'], $filing->artifact_mime_type);
            $this->assertStringEndsWith('.'.$case['ext'], (string) $filing->artifact_storage_key);
            $this->assertSame($expectedSha256, $filing->artifact_sha256);

            $download = $this->actingAs($actor)
                ->get("/staff/pma/remittance-filings/{$filing->id}/artifact");

            $download->assertOk();
            $this->assertTrue(str_starts_with((string) $download->headers->get('Content-Type'), $case['mime']));
            $this->assertSame($expectedBytes, $download->streamedContent());
        }
    }

    private function validWebpUpload(string $filename): UploadedFile
    {
        $image = imagecreatetruecolor(8, 8);
        $this->assertNotFalse($image);

        ob_start();
        imagewebp($image);
        $contents = (string) ob_get_clean();

        return UploadedFile::fake()->createWithContent($filename, $contents);
    }
}
