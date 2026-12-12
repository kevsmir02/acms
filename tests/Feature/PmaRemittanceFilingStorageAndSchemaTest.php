<?php

namespace Tests\Feature;

use App\Actions\Pma\PmaRemittanceFilingPersistenceException;
use App\Actions\Pma\RecordPmaRemittanceFiling;
use App\Enums\Permission;
use App\Enums\PmaFilingEvidenceMode;
use App\Models\PmaRemittanceFiling;
use App\Models\User;
use App\Support\Pma\PmaRemittanceFilingArtifactStorage;
use App\Support\Pma\StoredPmaFilingArtifact;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use League\Flysystem\UnableToSetVisibility;
use RuntimeException;
use Tests\TestCase;

class PmaRemittanceFilingStorageAndSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_pma_remittance_filings_disk_is_configured_outside_public_paths_as_non_served_throwing_private_storage(): void
    {
        $diskConfig = config('filesystems.disks.pma_remittance_filings');

        $this->assertIsArray($diskConfig);
        $this->assertSame('local', $diskConfig['driver'] ?? null);
        $this->assertSame(storage_path('app/private/pma-remittance-filings'), $diskConfig['root'] ?? null);
        $this->assertFalse($diskConfig['serve'] ?? true);
        $this->assertTrue($diskConfig['throw'] ?? false);
        $this->assertFalse($diskConfig['report'] ?? true);
        $this->assertStringNotContainsString(public_path(), (string) ($diskConfig['root'] ?? ''));
        $this->assertStringNotContainsString(storage_path('app/public'), (string) ($diskConfig['root'] ?? ''));

        $this->assertSame('pma_remittance_filings', config('acms.pma_remittance_filings.disk'));
        $this->assertSame(15 * 1024 * 1024, config('acms.pma_remittance_filings.max_size_bytes'));
    }

    public function test_artifact_storage_validates_supported_types_verifies_stored_sha256_and_rejects_invalid_files(): void
    {
        Storage::fake('pma_remittance_filings');

        $storage = app(PmaRemittanceFilingArtifactStorage::class);

        $pdfBytes = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n";
        $pdfUpload = UploadedFile::fake()->createWithContent('pma-june-report.pdf', $pdfBytes);
        $validatedPdf = $storage->validate($pdfUpload);
        $this->assertSame('application/pdf', $validatedPdf->mimeType);
        $this->assertSame('pdf', $validatedPdf->canonicalExtension);
        $this->assertSame(strlen($pdfBytes), $validatedPdf->sizeBytes);
        $this->assertSame(hash('sha256', $pdfBytes), $validatedPdf->sha256);

        $storedPdf = $storage->store($validatedPdf);
        $this->assertMatchesRegularExpression('/^committed\/[0-9a-f-]{36}\.pdf$/', $storedPdf->storageKey);
        $this->assertSame(hash('sha256', $pdfBytes), $storedPdf->sha256);
        $this->assertSame($pdfBytes, Storage::disk('pma_remittance_filings')->get($storedPdf->storageKey));

        $csvBytes = "member_pma,amount\nPMA-SYN-1001,1500.00\n";
        $csvUpload = UploadedFile::fake()->createWithContent('remittance-schedule.csv', $csvBytes);
        $validatedCsv = $storage->validate($csvUpload);
        $this->assertSame('text/csv', $validatedCsv->mimeType);
        $this->assertSame('csv', $validatedCsv->canonicalExtension);
        $storedCsv = $storage->store($validatedCsv);
        $this->assertSame($csvBytes, Storage::disk('pma_remittance_filings')->get($storedCsv->storageKey));

        $invalidUploads = [
            UploadedFile::fake()->createWithContent('spoofed.pdf', 'Not actually a PDF'),
            UploadedFile::fake()->createWithContent('notes.txt', 'Plain text not allowed'),
            UploadedFile::fake()->createWithContent('nul.csv', "a,b\n1,\0\n"),
            UploadedFile::fake()->createWithContent('bad-utf8.csv', "\xFF\xFE\x00\x00invalid"),
            UploadedFile::fake()->createWithContent('empty.pdf', ''),
        ];

        foreach ($invalidUploads as $invalidUpload) {
            try {
                $storage->validate($invalidUpload);
                $this->fail('Expected ValidationException for '.$invalidUpload->getClientOriginalName());
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('artifact_file', $exception->errors());
            }
        }

        config()->set('acms.pma_remittance_filings.max_size_bytes', 32);

        try {
            $storage->validate($pdfUpload);
            $this->fail('Expected ValidationException for oversized file.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('artifact_file', $exception->errors());
        }
    }

    public function test_artifact_storage_delete_quietly_logs_only_sanitized_message_without_sensitive_values(): void
    {
        $loggedMessages = [];
        Log::listen(static function (MessageLogged $event) use (&$loggedMessages): void {
            $loggedMessages[] = $event->message;
        });

        Storage::shouldReceive('disk')
            ->with('pma_remittance_filings')
            ->andThrow(new RuntimeException('Simulated storage error.'));

        app(PmaRemittanceFilingArtifactStorage::class)->deleteQuietly(new StoredPmaFilingArtifact(
            disk: 'pma_remittance_filings',
            storageKey: 'secret-filing-2026-06.pdf',
            originalFilename: 'PMA-Secret-June-2026.pdf',
            mimeType: 'application/pdf',
            sizeBytes: 64,
            sha256: str_repeat('b', 64),
        ));

        $this->assertCount(1, $loggedMessages);
        $this->assertStringNotContainsString('secret-filing', $loggedMessages[0]);
        $this->assertStringNotContainsString('PMA-Secret', $loggedMessages[0]);
    }

    public function test_database_constraints_enforce_evidence_modes_date_unknown_exclusivity_and_allow_reused_report_reference(): void
    {
        $user = User::factory()->create(['member_id' => null]);

        $filingOne = PmaRemittanceFiling::query()->create([
            'evidence_mode' => PmaFilingEvidenceMode::PrivateArtifact,
            'report_reference' => 'PMA-REM-2026-06',
            'remittance_date' => '2026-06-15',
            'remittance_date_unknown' => false,
            'filing_date' => null,
            'filing_date_unknown' => true,
            'artifact_disk' => 'pma_remittance_filings',
            'artifact_storage_key' => '11111111-1111-4111-8111-111111111111.pdf',
            'artifact_original_filename' => 'june-filing.pdf',
            'artifact_mime_type' => 'application/pdf',
            'artifact_size_bytes' => 128,
            'artifact_sha256' => str_repeat('a', 64),
            'external_custody_location' => null,
            'external_evidence_reference' => null,
            'external_reference_attribution' => null,
            'provenance_notes' => null,
            'recorded_by_user_id' => $user->id,
            'recorded_at' => CarbonImmutable::now('UTC'),
            'idempotency_key' => null,
            'evidence_fingerprint' => str_repeat('1', 64),
        ]);

        $filingTwo = PmaRemittanceFiling::query()->create([
            'evidence_mode' => PmaFilingEvidenceMode::ExternalReference,
            'report_reference' => 'PMA-REM-2026-06',
            'remittance_date' => null,
            'remittance_date_unknown' => true,
            'filing_date' => '2026-06-20',
            'filing_date_unknown' => false,
            'artifact_disk' => null,
            'artifact_storage_key' => null,
            'artifact_original_filename' => null,
            'artifact_mime_type' => null,
            'artifact_size_bytes' => null,
            'artifact_sha256' => null,
            'external_custody_location' => 'ACMS Secretariat Filing Cabinet B',
            'external_evidence_reference' => 'Binder 2026-06 Tab 4',
            'external_reference_attribution' => 'Dr. Elena Santos, Treasurer',
            'provenance_notes' => 'Reused report reference with distinct external custody evidence.',
            'recorded_by_user_id' => $user->id,
            'recorded_at' => CarbonImmutable::now('UTC'),
            'idempotency_key' => 'idem-key-1',
            'evidence_fingerprint' => str_repeat('2', 64),
        ]);

        $this->assertNotSame($filingOne->id, $filingTwo->id);
        $this->assertSame(2, PmaRemittanceFiling::query()->where('report_reference', 'PMA-REM-2026-06')->count());

        $baseRow = [
            'evidence_mode' => 'external_reference',
            'report_reference' => 'PMA-REM-BAD',
            'remittance_date' => null,
            'remittance_date_unknown' => true,
            'filing_date' => null,
            'filing_date_unknown' => true,
            'artifact_disk' => null,
            'artifact_storage_key' => null,
            'artifact_original_filename' => null,
            'artifact_mime_type' => null,
            'artifact_size_bytes' => null,
            'artifact_sha256' => null,
            'external_custody_location' => 'Cabinet A',
            'external_evidence_reference' => 'Folder 1',
            'external_reference_attribution' => 'Treasurer',
            'provenance_notes' => null,
            'recorded_by_user_id' => $user->id,
            'recorded_at' => now('UTC')->toDateTimeString(),
            'idempotency_key' => null,
            'evidence_fingerprint' => str_repeat('3', 64),
            'created_at' => now('UTC')->toDateTimeString(),
            'updated_at' => now('UTC')->toDateTimeString(),
        ];

        $invalidRows = [
            array_merge($baseRow, ['report_reference' => '   ', 'evidence_fingerprint' => str_repeat('4', 64)]),
            array_merge($baseRow, ['remittance_date' => '2026-06-01', 'remittance_date_unknown' => true, 'evidence_fingerprint' => str_repeat('5', 64)]),
            array_merge($baseRow, ['filing_date' => null, 'filing_date_unknown' => false, 'evidence_fingerprint' => str_repeat('6', 64)]),
            array_merge($baseRow, ['external_reference_attribution' => null, 'evidence_fingerprint' => str_repeat('7', 64)]),
            array_merge($baseRow, ['artifact_disk' => 'pma_remittance_filings', 'evidence_fingerprint' => str_repeat('8', 64)]),
            array_merge($baseRow, ['evidence_fingerprint' => str_repeat('1', 64)]),
            array_merge($baseRow, ['idempotency_key' => 'idem-key-1', 'evidence_fingerprint' => str_repeat('9', 64)]),
        ];

        foreach ($invalidRows as $invalidRow) {
            try {
                DB::table('pma_remittance_filings')->insert($invalidRow);
                $this->fail('Expected QueryException for invalid pma_remittance_filings row.');
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_post_write_visibility_failure_cleans_up_written_staging_file_and_logs_no_sensitive_values(): void
    {
        $tempRoot = storage_path('framework/testing/pma-post-write-failure-'.uniqid('', true));
        File::ensureDirectoryExists($tempRoot);
        config()->set('filesystems.disks.pma_remittance_filings.root', $tempRoot);
        Storage::forgetDisk('pma_remittance_filings');

        $loggedMessages = [];
        Log::listen(static function (MessageLogged $event) use (&$loggedMessages): void {
            $loggedMessages[] = $event->message.' '.json_encode($event->context);
        });

        try {
            $realDisk = Storage::disk('pma_remittance_filings');
            $mockDisk = \Mockery::mock(FilesystemAdapter::class);

            $mockDisk->shouldReceive('put')
                ->once()
                ->andReturnUsing(static function (string $key, mixed $contents, array $options) use ($realDisk): bool {
                    $realDisk->put($key, $contents);

                    throw UnableToSetVisibility::atLocation($key, 'Simulated visibility error');
                });

            $mockDisk->shouldReceive('delete')
                ->once()
                ->andReturnUsing(static fn (string $key): bool => $realDisk->delete($key));

            Storage::shouldReceive('disk')
                ->with('pma_remittance_filings')
                ->andReturn($mockDisk);

            $storage = app(PmaRemittanceFilingArtifactStorage::class);
            $pdfBytes = "%PDF-1.4\n%post-write-visibility-failure\n%%EOF\n";
            $upload = UploadedFile::fake()->createWithContent('confidential-june-2026-visibility.pdf', $pdfBytes);
            $validated = $storage->validate($upload);

            try {
                $storage->stage($validated);
                $this->fail('Expected RuntimeException when setting private visibility fails after bytes are written.');
            } catch (RuntimeException $exception) {
                $this->assertSame('Unable to write PMA remittance filing artifact to private storage.', $exception->getMessage());
                $this->assertNull($exception->getPrevious());
                $this->assertStringNotContainsString('confidential-june-2026-visibility', $exception->getMessage());
            }

            $this->assertSame([], File::allFiles($tempRoot));
            $this->assertSame(0, PmaRemittanceFiling::query()->count());

            $combinedLogs = implode("\n", $loggedMessages);
            $this->assertStringNotContainsString('confidential-june-2026-visibility', $combinedLogs);
            $this->assertStringNotContainsString('Simulated visibility error', $combinedLogs);
        } finally {
            Storage::clearResolvedInstances();
            if (File::isDirectory($tempRoot)) {
                File::deleteDirectory($tempRoot);
            }
        }
    }

    public function test_http_recording_database_failure_reports_sanitized_exception_without_leaking_filing_evidence_to_logs(): void
    {
        $tempRoot = storage_path('framework/testing/pma-sanitized-log-'.uniqid('', true));
        File::ensureDirectoryExists($tempRoot);
        config()->set('filesystems.disks.pma_remittance_filings.root', $tempRoot);
        Storage::forgetDisk('pma_remittance_filings');

        $actor = User::factory()->create(['member_id' => null]);
        $actor->grantPermission(Permission::RecordPmaRemittanceFilings);

        $loggedMessages = [];
        Log::listen(static function (MessageLogged $event) use (&$loggedMessages): void {
            $loggedMessages[] = $event->message.' '.json_encode($event->context);
        });

        PmaRemittanceFiling::creating(static function (PmaRemittanceFiling $model): never {
            throw new RuntimeException(sprintf(
                'SQLSTATE[XX000]: Insert failed for values (%s, %s, %s)',
                $model->report_reference,
                $model->artifact_original_filename,
                $model->provenance_notes,
            ));
        });

        try {
            $pdfBytes = "%PDF-1.4\n%db-failure-sanitized-log-check\n%%EOF\n";
            $upload = UploadedFile::fake()->createWithContent('secret-remittance-july-2026.pdf', $pdfBytes);

            $response = $this->actingAs($actor)->post('/staff/pma/remittance-filings', [
                'report_reference' => 'PMA-SENSITIVE-REF-991',
                'evidence_mode' => 'private_artifact',
                'remittance_date' => '2026-07-01',
                'remittance_date_unknown' => false,
                'filing_date' => '2026-07-02',
                'filing_date_unknown' => false,
                'artifact_file' => $upload,
                'provenance_notes' => 'Confidential PMA note sentinel 8821',
            ]);

            $response->assertStatus(500);
            $this->assertInstanceOf(PmaRemittanceFilingPersistenceException::class, $response->exception);
            $this->assertNull($response->exception?->getPrevious());
            $this->assertSame([], File::allFiles($tempRoot));
            $this->assertSame(0, PmaRemittanceFiling::query()->count());

            $combinedLogs = implode("\n", $loggedMessages);
            $this->assertStringNotContainsString('PMA-SENSITIVE-REF-991', $combinedLogs);
            $this->assertStringNotContainsString('secret-remittance-july-2026.pdf', $combinedLogs);
            $this->assertStringNotContainsString('Confidential PMA note sentinel 8821', $combinedLogs);
        } finally {
            PmaRemittanceFiling::flushEventListeners();
            Storage::clearResolvedInstances();
            if (File::isDirectory($tempRoot)) {
                File::deleteDirectory($tempRoot);
            }
        }
    }

    public function test_reconciliation_command_prunes_abandoned_staging_and_orphaned_files_while_preserving_committed_and_recent_files(): void
    {
        $tempRoot = storage_path('framework/testing/pma-reconcile-'.uniqid('', true));
        File::ensureDirectoryExists($tempRoot);
        config()->set('filesystems.disks.pma_remittance_filings.root', $tempRoot);
        Storage::forgetDisk('pma_remittance_filings');

        try {
            $actor = User::factory()->create(['member_id' => null]);
            $disk = Storage::disk('pma_remittance_filings');

            $committedBytes = "%PDF-1.4\n%committed\n%%EOF\n";
            $committedKey = 'committed/11111111-2222-4333-8444-555555555555.pdf';
            $disk->put($committedKey, $committedBytes);
            touch($tempRoot.'/'.$committedKey, now()->subHours(2)->getTimestamp());

            PmaRemittanceFiling::factory()->create([
                'evidence_mode' => PmaFilingEvidenceMode::PrivateArtifact,
                'report_reference' => 'PMA-RECONCILE-SENSITIVE-REF',
                'artifact_disk' => 'pma_remittance_filings',
                'artifact_storage_key' => $committedKey,
                'artifact_original_filename' => 'confidential-committed-file.pdf',
                'artifact_mime_type' => 'application/pdf',
                'artifact_size_bytes' => strlen($committedBytes),
                'artifact_sha256' => hash('sha256', $committedBytes),
                'external_custody_location' => null,
                'external_evidence_reference' => null,
                'external_reference_attribution' => null,
                'recorded_by_user_id' => $actor->id,
            ]);

            $staleStagingKey = 'staging/22222222-3333-4444-8555-666666666666.pdf';
            $disk->put($staleStagingKey, "%PDF-1.4\n%abandoned-staging\n%%EOF\n");
            touch($tempRoot.'/'.$staleStagingKey, now()->subMinutes(45)->getTimestamp());

            $freshStagingKey = 'staging/33333333-4444-4555-8666-777777777777.pdf';
            $disk->put($freshStagingKey, "%PDF-1.4\n%active-upload\n%%EOF\n");

            $staleOrphanKey = 'committed/44444444-5555-4666-8777-888888888888.pdf';
            $disk->put($staleOrphanKey, "%PDF-1.4\n%orphaned-committed\n%%EOF\n");
            touch($tempRoot.'/'.$staleOrphanKey, now()->subMinutes(30)->getTimestamp());

            $rootDotfile = '.gitignore';
            $stagingDotfile = 'staging/.gitignore';
            $committedDotfile = 'committed/.gitignore';
            $disk->put($rootDotfile, "*\n");
            $disk->put($stagingDotfile, "*\n");
            $disk->put($committedDotfile, "*\n");
            touch($tempRoot.'/'.$rootDotfile, now()->subHours(2)->getTimestamp());
            touch($tempRoot.'/'.$stagingDotfile, now()->subHours(2)->getTimestamp());
            touch($tempRoot.'/'.$committedDotfile, now()->subHours(2)->getTimestamp());

            $this->artisan('acms:pma-reconcile-artifacts', ['--dry-run' => true, '--min-age-minutes' => 15])
                ->expectsOutputToContain('committed=1, missing_committed=0, abandoned_staging=1, orphaned_unreferenced=1, deleted=0, failed_deletes=0, skipped_recent=1, dry_run=true')
                ->assertSuccessful();

            $this->assertTrue($disk->exists($committedKey));
            $this->assertTrue($disk->exists($staleStagingKey));
            $this->assertTrue($disk->exists($freshStagingKey));
            $this->assertTrue($disk->exists($staleOrphanKey));

            $this->artisan('acms:pma-reconcile-artifacts', ['--min-age-minutes' => 15])
                ->expectsOutputToContain('committed=1, missing_committed=0, abandoned_staging=1, orphaned_unreferenced=1, deleted=2, failed_deletes=0, skipped_recent=1, dry_run=false')
                ->doesntExpectOutputToContain('PMA-RECONCILE-SENSITIVE-REF')
                ->doesntExpectOutputToContain('confidential-committed-file.pdf')
                ->doesntExpectOutputToContain($staleStagingKey)
                ->assertSuccessful();

            $this->assertTrue($disk->exists($committedKey));
            $this->assertFalse($disk->exists($staleStagingKey));
            $this->assertTrue($disk->exists($freshStagingKey));
            $this->assertFalse($disk->exists($staleOrphanKey));
            $this->assertTrue($disk->exists($rootDotfile));
            $this->assertTrue($disk->exists($stagingDotfile));
            $this->assertTrue($disk->exists($committedDotfile));

            $disk->delete($committedKey);

            $this->artisan('acms:pma-reconcile-artifacts', ['--dry-run' => true, '--min-age-minutes' => 15])
                ->expectsOutputToContain('committed=1, missing_committed=1, abandoned_staging=0, orphaned_unreferenced=0, deleted=0, failed_deletes=0, skipped_recent=1, dry_run=true')
                ->assertExitCode(1);
        } finally {
            Storage::clearResolvedInstances();
            if (File::isDirectory($tempRoot)) {
                File::deleteDirectory($tempRoot);
            }
        }
    }

    public function test_commit_staged_verifies_final_promoted_artifact_integrity_and_cleans_up_on_corruption_or_visibility_failure(): void
    {
        $tempRoot = storage_path('framework/testing/pma-commit-integrity-'.uniqid('', true));
        File::ensureDirectoryExists($tempRoot);
        config()->set('filesystems.disks.pma_remittance_filings.root', $tempRoot);
        Storage::forgetDisk('pma_remittance_filings');

        $loggedMessages = [];
        Log::listen(static function (MessageLogged $event) use (&$loggedMessages): void {
            $loggedMessages[] = $event->message.' '.json_encode($event->context);
        });

        try {
            $realDisk = Storage::disk('pma_remittance_filings');
            $storage = app(PmaRemittanceFilingArtifactStorage::class);
            $pdfBytes = "%PDF-1.4\n%integrity-check-source-bytes\n%%EOF\n";
            $upload = UploadedFile::fake()->createWithContent('confidential-promoted-check.pdf', $pdfBytes);
            $validated = $storage->validate($upload);
            $staged = $storage->stage($validated);
            $committedKey = $storage->committedStorageKey($staged);

            $corruptingDisk = \Mockery::mock(FilesystemAdapter::class);
            $corruptingDisk->shouldReceive('move')
                ->once()
                ->with($staged->storageKey, $committedKey)
                ->andReturnUsing(static function (string $from, string $to) use ($realDisk): bool {
                    $realDisk->delete($from);
                    $realDisk->put($to, "%PDF-1.4\n%corrupted-after-move\n%%EOF\n");

                    return true;
                });
            $corruptingDisk->shouldReceive('setVisibility')
                ->once()
                ->with($committedKey, 'private')
                ->andReturn(true);
            $corruptingDisk->shouldReceive('readStream')
                ->once()
                ->with($committedKey)
                ->andReturnUsing(static fn (string $key) => $realDisk->readStream($key));
            $corruptingDisk->shouldReceive('delete')
                ->twice()
                ->andReturnUsing(static fn (string $key): bool => $realDisk->delete($key));

            Storage::set('pma_remittance_filings', $corruptingDisk);

            try {
                $storage->commitStaged($staged, $committedKey);
                $this->fail('Expected RuntimeException when promoted artifact fails SHA-256 verification.');
            } catch (RuntimeException $exception) {
                $this->assertSame('Unable to finalize PMA remittance filing artifact in private storage.', $exception->getMessage());
                $this->assertNull($exception->getPrevious());
            }

            $this->assertSame([], File::allFiles($tempRoot));

            Storage::forgetDisk('pma_remittance_filings');
            $realDisk = Storage::disk('pma_remittance_filings');
            $stagedTwo = $storage->stage($validated);
            $committedKeyTwo = $storage->committedStorageKey($stagedTwo);

            $visibilityFailingDisk = \Mockery::mock(FilesystemAdapter::class);
            $visibilityFailingDisk->shouldReceive('move')
                ->once()
                ->with($stagedTwo->storageKey, $committedKeyTwo)
                ->andReturnUsing(static fn (string $from, string $to): bool => $realDisk->move($from, $to));
            $visibilityFailingDisk->shouldReceive('setVisibility')
                ->once()
                ->with($committedKeyTwo, 'private')
                ->andReturn(false);
            $visibilityFailingDisk->shouldReceive('delete')
                ->twice()
                ->andReturnUsing(static fn (string $key): bool => $realDisk->delete($key));

            Storage::set('pma_remittance_filings', $visibilityFailingDisk);

            try {
                $storage->commitStaged($stagedTwo, $committedKeyTwo);
                $this->fail('Expected RuntimeException when setting private visibility fails on promoted artifact.');
            } catch (RuntimeException $exception) {
                $this->assertSame('Unable to finalize PMA remittance filing artifact in private storage.', $exception->getMessage());
                $this->assertNull($exception->getPrevious());
            }

            $this->assertSame([], File::allFiles($tempRoot));

            $combinedLogs = implode("\n", $loggedMessages);
            $this->assertStringNotContainsString('confidential-promoted-check', $combinedLogs);
            $this->assertStringNotContainsString($committedKey, $combinedLogs);
            $this->assertStringNotContainsString($committedKeyTwo, $combinedLogs);
        } finally {
            Storage::forgetDisk('pma_remittance_filings');
            if (File::isDirectory($tempRoot)) {
                File::deleteDirectory($tempRoot);
            }
        }
    }

    public function test_delete_key_quietly_reports_false_and_logs_sanitized_error_when_delete_returns_false_for_existing_file(): void
    {
        $loggedMessages = [];
        Log::listen(static function (MessageLogged $event) use (&$loggedMessages): void {
            $loggedMessages[] = $event->message.' '.json_encode($event->context);
        });

        try {
            $mockDisk = \Mockery::mock(FilesystemAdapter::class);
            $mockDisk->shouldReceive('delete')
                ->once()
                ->with('committed/secret-undeletable-key.pdf')
                ->andReturn(false);
            $mockDisk->shouldReceive('exists')
                ->once()
                ->with('committed/secret-undeletable-key.pdf')
                ->andReturn(true);

            $mockDisk->shouldReceive('delete')
                ->once()
                ->with('staging/already-gone-key.pdf')
                ->andReturn(false);
            $mockDisk->shouldReceive('exists')
                ->once()
                ->with('staging/already-gone-key.pdf')
                ->andReturn(false);

            Storage::shouldReceive('disk')
                ->with('pma_remittance_filings')
                ->andReturn($mockDisk);

            $storage = app(PmaRemittanceFilingArtifactStorage::class);

            $this->assertFalse($storage->deleteKeyQuietly('pma_remittance_filings', 'committed/secret-undeletable-key.pdf'));
            $this->assertTrue($storage->deleteKeyQuietly('pma_remittance_filings', 'staging/already-gone-key.pdf'));

            $this->assertCount(1, $loggedMessages);
            $this->assertStringContainsString('Failed to clean up private PMA remittance filing artifact.', $loggedMessages[0]);
            $this->assertStringNotContainsString('secret-undeletable-key', $loggedMessages[0]);
        } finally {
            Storage::clearResolvedInstances();
        }
    }

    public function test_reconciliation_command_reports_failed_deletes_and_exits_with_failure_without_leaking_paths(): void
    {
        $loggedMessages = [];
        Log::listen(static function (MessageLogged $event) use (&$loggedMessages): void {
            $loggedMessages[] = $event->message.' '.json_encode($event->context);
        });

        try {
            $orphanKey = 'committed/aaaa1111-2222-4333-8444-555555555555.pdf';
            $stagingKey = 'staging/bbbb1111-2222-4333-8444-555555555555.pdf';

            $mockDisk = \Mockery::mock(FilesystemAdapter::class);
            $mockDisk->shouldReceive('allFiles')
                ->once()
                ->andReturn([$orphanKey, $stagingKey]);
            $mockDisk->shouldReceive('lastModified')
                ->with($orphanKey)
                ->andReturn(now()->subHours(2)->getTimestamp());
            $mockDisk->shouldReceive('lastModified')
                ->with($stagingKey)
                ->andReturn(now()->subHours(2)->getTimestamp());
            $mockDisk->shouldReceive('delete')
                ->once()
                ->with($orphanKey)
                ->andReturn(false);
            $mockDisk->shouldReceive('exists')
                ->once()
                ->with($orphanKey)
                ->andReturn(true);
            $mockDisk->shouldReceive('delete')
                ->once()
                ->with($stagingKey)
                ->andThrow(new RuntimeException('unlink(/private/secret/bbbb1111.pdf): Permission denied'));

            Storage::shouldReceive('disk')
                ->with('pma_remittance_filings')
                ->andReturn($mockDisk);

            $this->artisan('acms:pma-reconcile-artifacts', ['--min-age-minutes' => 15])
                ->expectsOutputToContain('committed=0, missing_committed=0, abandoned_staging=1, orphaned_unreferenced=1, deleted=0, failed_deletes=2, skipped_recent=0, dry_run=false')
                ->doesntExpectOutputToContain($orphanKey)
                ->doesntExpectOutputToContain($stagingKey)
                ->assertExitCode(1);

            $combinedLogs = implode("\n", $loggedMessages);
            $this->assertCount(2, $loggedMessages);
            $this->assertStringNotContainsString($orphanKey, $combinedLogs);
            $this->assertStringNotContainsString($stagingKey, $combinedLogs);
            $this->assertStringNotContainsString('/private/secret/', $combinedLogs);
        } finally {
            Storage::clearResolvedInstances();
        }
    }

    public function test_reconciliation_command_skips_when_active_upload_holds_shared_artifact_lifecycle_lock(): void
    {
        $tempRoot = storage_path('framework/testing/pma-reconcile-lock-'.uniqid('', true));
        File::ensureDirectoryExists($tempRoot);
        config()->set('filesystems.disks.pma_remittance_filings.root', $tempRoot);
        Storage::forgetDisk('pma_remittance_filings');
        config()->set('database.connections.pgsql_lock_holder', config('database.connections.pgsql'));

        $lockHeld = false;

        try {
            $disk = Storage::disk('pma_remittance_filings');
            $staleStagingKey = 'staging/77777777-8888-4999-8aaa-bbbbbbbbbbbb.pdf';
            $disk->put($staleStagingKey, "%PDF-1.4\n%active-upload-under-lock\n%%EOF\n");
            touch($tempRoot.'/'.$staleStagingKey, now()->subHours(2)->getTimestamp());

            DB::connection('pgsql_lock_holder')->statement(
                'SELECT pg_advisory_lock_shared(hashtextextended(?, 0))',
                [PmaRemittanceFilingArtifactStorage::ARTIFACT_LIFECYCLE_LOCK_KEY],
            );
            $lockHeld = true;

            $this->artisan('acms:pma-reconcile-artifacts', ['--min-age-minutes' => 0])
                ->expectsOutputToContain('active upload or reconciliation holds the artifact lifecycle lock')
                ->assertExitCode(1);

            $this->assertTrue($disk->exists($staleStagingKey));

            DB::connection('pgsql_lock_holder')->statement(
                'SELECT pg_advisory_unlock_shared(hashtextextended(?, 0))',
                [PmaRemittanceFilingArtifactStorage::ARTIFACT_LIFECYCLE_LOCK_KEY],
            );
            $lockHeld = false;

            $this->artisan('acms:pma-reconcile-artifacts', ['--min-age-minutes' => 0])
                ->expectsOutputToContain('abandoned_staging=1, orphaned_unreferenced=0, deleted=1, failed_deletes=0, skipped_recent=0, dry_run=false')
                ->assertSuccessful();

            $this->assertFalse($disk->exists($staleStagingKey));
        } finally {
            if ($lockHeld) {
                DB::connection('pgsql_lock_holder')->statement(
                    'SELECT pg_advisory_unlock_shared(hashtextextended(?, 0))',
                    [PmaRemittanceFilingArtifactStorage::ARTIFACT_LIFECYCLE_LOCK_KEY],
                );
            }

            DB::purge('pgsql_lock_holder');
            Storage::clearResolvedInstances();

            if (File::isDirectory($tempRoot)) {
                File::deleteDirectory($tempRoot);
            }
        }
    }

    public function test_ambiguous_commit_outcome_preserves_promoted_artifact_when_row_is_committed_or_probe_fails(): void
    {
        $tempRoot = storage_path('framework/testing/pma-ambiguous-commit-'.uniqid('', true));
        File::ensureDirectoryExists($tempRoot);
        config()->set('filesystems.disks.pma_remittance_filings.root', $tempRoot);
        Storage::forgetDisk('pma_remittance_filings');

        $actor = User::factory()->create(['member_id' => null]);

        $loggedMessages = [];
        Log::listen(static function (MessageLogged $event) use (&$loggedMessages): void {
            $loggedMessages[] = $event->message.' '.json_encode($event->context);
        });

        $throwOnCommitProbe = false;
        $realDb = app('db');
        $realDb->connection()->beforeExecuting(static function (string $query) use (&$throwOnCommitProbe): void {
            if ($throwOnCommitProbe && str_contains($query, 'artifact_storage_key')) {
                throw new RuntimeException('SQLSTATE[08006]: Connection lost during commit probe for PMA-AMBIGUOUS-PROBE');
            }
        });

        try {
            $disk = Storage::disk('pma_remittance_filings');
            $transactionCall = 0;

            DB::shouldReceive('getDriverName')
                ->andReturnUsing(static fn (): string => $realDb->getDriverName());
            DB::shouldReceive('statement')
                ->andReturnUsing(static fn (string $query, array $bindings = []): bool => $realDb->statement($query, $bindings));
            DB::shouldReceive('transaction')
                ->twice()
                ->andReturnUsing(static function (callable $callback) use (&$transactionCall, &$throwOnCommitProbe): never {
                    $transactionCall++;
                    $callback();

                    if ($transactionCall === 2) {
                        $throwOnCommitProbe = true;
                    }

                    throw new RuntimeException('SQLSTATE[08006]: server closed the connection unexpectedly after COMMIT');
                });

            $pdfOne = UploadedFile::fake()->createWithContent(
                'ambiguous-committed-one.pdf',
                "%PDF-1.4\n%ambiguous-committed-one\n%%EOF\n",
            );

            try {
                app(RecordPmaRemittanceFiling::class)->execute(
                    actor: $actor,
                    reportReference: 'PMA-AMBIGUOUS-COMMIT-1',
                    evidenceMode: PmaFilingEvidenceMode::PrivateArtifact,
                    remittanceDate: CarbonImmutable::parse('2026-07-01', 'UTC'),
                    remittanceDateUnknown: false,
                    filingDate: CarbonImmutable::parse('2026-07-02', 'UTC'),
                    filingDateUnknown: false,
                    artifactFile: $pdfOne,
                    externalCustodyLocation: null,
                    externalEvidenceReference: null,
                    externalReferenceAttribution: null,
                    provenanceNotes: 'Ambiguous commit sentinel 1',
                );
                $this->fail('Expected PmaRemittanceFilingPersistenceException after ambiguous commit.');
            } catch (PmaRemittanceFilingPersistenceException $exception) {
                $this->assertNull($exception->getPrevious());
            }

            $committedFiling = PmaRemittanceFiling::query()
                ->where('report_reference', 'PMA-AMBIGUOUS-COMMIT-1')
                ->firstOrFail();
            $this->assertNotNull($committedFiling->artifact_storage_key);
            $this->assertTrue($disk->exists($committedFiling->artifact_storage_key));

            $pdfTwo = UploadedFile::fake()->createWithContent(
                'ambiguous-probe-two.pdf',
                "%PDF-1.4\n%ambiguous-probe-two\n%%EOF\n",
            );

            try {
                app(RecordPmaRemittanceFiling::class)->execute(
                    actor: $actor,
                    reportReference: 'PMA-AMBIGUOUS-PROBE-2',
                    evidenceMode: PmaFilingEvidenceMode::PrivateArtifact,
                    remittanceDate: CarbonImmutable::parse('2026-07-03', 'UTC'),
                    remittanceDateUnknown: false,
                    filingDate: CarbonImmutable::parse('2026-07-04', 'UTC'),
                    filingDateUnknown: false,
                    artifactFile: $pdfTwo,
                    externalCustodyLocation: null,
                    externalEvidenceReference: null,
                    externalReferenceAttribution: null,
                    provenanceNotes: 'Ambiguous commit sentinel 2',
                );
                $this->fail('Expected PmaRemittanceFilingPersistenceException when commit probe fails.');
            } catch (PmaRemittanceFilingPersistenceException $exception) {
                $this->assertNull($exception->getPrevious());
            }

            $throwOnCommitProbe = false;

            $committedFilingTwo = PmaRemittanceFiling::query()
                ->where('report_reference', 'PMA-AMBIGUOUS-PROBE-2')
                ->firstOrFail();
            $this->assertNotNull($committedFilingTwo->artifact_storage_key);
            $this->assertTrue($disk->exists($committedFilingTwo->artifact_storage_key));

            $combinedLogs = implode("\n", $loggedMessages);
            $this->assertStringContainsString('Preserved promoted PMA remittance filing artifact because the database filing record is committed.', $combinedLogs);
            $this->assertStringContainsString('Preserved promoted PMA remittance filing artifact after ambiguous database commit outcome.', $combinedLogs);
            $this->assertStringNotContainsString('PMA-AMBIGUOUS-COMMIT-1', $combinedLogs);
            $this->assertStringNotContainsString('PMA-AMBIGUOUS-PROBE-2', $combinedLogs);
            $this->assertStringNotContainsString($committedFiling->artifact_storage_key, $combinedLogs);
            $this->assertStringNotContainsString($committedFilingTwo->artifact_storage_key, $combinedLogs);
        } finally {
            $throwOnCommitProbe = false;
            DB::swap($realDb);
            Storage::forgetDisk('pma_remittance_filings');
            if (File::isDirectory($tempRoot)) {
                File::deleteDirectory($tempRoot);
            }
        }
    }

    public function test_filing_conflict_recovery_database_failure_reports_sanitized_exception_and_cleans_up_staged_artifact(): void
    {
        $tempRoot = storage_path('framework/testing/pma-conflict-recovery-fail-'.uniqid('', true));
        File::ensureDirectoryExists($tempRoot);
        config()->set('filesystems.disks.pma_remittance_filings.root', $tempRoot);
        Storage::forgetDisk('pma_remittance_filings');

        $actor = User::factory()->create(['member_id' => null]);
        $actor->grantPermission(Permission::RecordPmaRemittanceFilings);

        PmaRemittanceFiling::factory()->create([
            'report_reference' => 'PMA-EXISTING-RECOVERY-ROW',
            'idempotency_key' => 'pma-recovery-fail-idem',
            'recorded_by_user_id' => $actor->id,
        ]);

        $loggedMessages = [];
        Log::listen(static function (MessageLogged $event) use (&$loggedMessages): void {
            $loggedMessages[] = $event->message.' '.json_encode($event->context);
        });

        $inRecovery = false;

        PmaRemittanceFiling::creating(static function () use (&$inRecovery): never {
            $inRecovery = true;

            throw new UniqueConstraintViolationException(
                'pgsql',
                'insert into pma_remittance_filings (PMA-CONFLICT-RECOVERY-SENSITIVE)',
                [],
                new RuntimeException('SQLSTATE[23505] duplicate key PMA-CONFLICT-RECOVERY-SENSITIVE'),
            );
        });

        PmaRemittanceFiling::retrieved(static function () use (&$inRecovery): void {
            if ($inRecovery) {
                throw new RuntimeException('SQLSTATE[08006]: Connection dropped during recovery for PMA-CONFLICT-RECOVERY-SENSITIVE');
            }
        });

        try {
            $pdfBytes = "%PDF-1.4\n%conflict-recovery-fail-check\n%%EOF\n";
            $upload = UploadedFile::fake()->createWithContent('secret-recovery-fail.pdf', $pdfBytes);

            $response = $this->actingAs($actor)->post('/staff/pma/remittance-filings', [
                'report_reference' => 'PMA-CONFLICT-RECOVERY-SENSITIVE',
                'evidence_mode' => 'private_artifact',
                'remittance_date' => '2026-07-08',
                'remittance_date_unknown' => false,
                'filing_date' => '2026-07-09',
                'filing_date_unknown' => false,
                'artifact_file' => $upload,
                'provenance_notes' => 'Confidential recovery sentinel 909',
            ]);

            $response->assertStatus(500);
            $this->assertInstanceOf(PmaRemittanceFilingPersistenceException::class, $response->exception);
            $this->assertNull($response->exception?->getPrevious());
            $this->assertSame([], File::allFiles($tempRoot));

            $combinedLogs = implode("\n", $loggedMessages);
            $this->assertStringNotContainsString('PMA-CONFLICT-RECOVERY-SENSITIVE', $combinedLogs);
            $this->assertStringNotContainsString('secret-recovery-fail.pdf', $combinedLogs);
            $this->assertStringNotContainsString('Confidential recovery sentinel 909', $combinedLogs);
        } finally {
            PmaRemittanceFiling::flushEventListeners();
            Storage::clearResolvedInstances();
            if (File::isDirectory($tempRoot)) {
                File::deleteDirectory($tempRoot);
            }
        }
    }
}
