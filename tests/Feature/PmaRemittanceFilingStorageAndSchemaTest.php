<?php

namespace Tests\Feature;

use App\Enums\PmaFilingEvidenceMode;
use App\Models\PmaRemittanceFiling;
use App\Models\User;
use App\Support\Pma\PmaRemittanceFilingArtifactStorage;
use App\Support\Pma\StoredPmaFilingArtifact;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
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
        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}\.pdf$/', $storedPdf->storageKey);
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
}
