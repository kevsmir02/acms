<?php

namespace Tests\Feature;

use App\Enums\HistoricalCogsConflictReason;
use App\Enums\HistoricalCogsEvidenceClassification;
use App\Enums\HistoricalCogsImportRunStatus;
use App\Enums\Permission;
use App\Models\CogsCertificate;
use App\Models\HistoricalCogsImportRun;
use App\Models\HistoricalCogsRecord;
use App\Models\Member;
use App\Models\User;
use App\Support\SyntheticFixtures\SyntheticFixtureSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class HistoricalCogsImportCliTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('historical_cogs_artifacts');
    }

    public function test_imports_all_four_historical_evidence_classifications_and_repeats_idempotently(): void
    {
        $this->seedSyntheticFixtures();

        $exitCode = Artisan::call('acms:import-historical-cogs', [
            '--synthetic' => true,
            '--operator' => SyntheticFixtureSeeder::STAFF_RECONCILIATION_REVIEWER_EMAIL,
            '--authorization-ref' => 'SYN-H6-DEMO-001',
        ]);
        $output = Artisan::output();

        $this->assertSame(0, $exitCode, $output);
        $this->assertStringContainsString('imported=6', $output);
        $this->assertStringContainsString('unchanged=0', $output);
        $this->assertStringContainsString('GATE-06', $output);

        $firstRun = HistoricalCogsImportRun::query()->sole();
        $this->assertSame(HistoricalCogsImportRunStatus::Completed, $firstRun->status);
        $this->assertSame(6, $firstRun->total_records_count);
        $this->assertSame(6, $firstRun->imported_count);
        $this->assertSame(0, $firstRun->unchanged_count);
        $this->assertSame(1, $firstRun->issued_original_count);
        $this->assertSame(1, $firstRun->missing_document_count);
        $this->assertSame(3, $firstRun->conflicting_number_count);
        $this->assertSame(1, $firstRun->communication_only_count);

        $santos = Member::query()->where('pma_number', 'PMA-SYN-1001')->sole();
        $reyes = Member::query()->where('pma_number', 'PMA-SYN-1002')->sole();

        $issued = HistoricalCogsRecord::query()->where('legacy_source_record_ref', 'hist-cogs-1001')->sole();
        $this->assertSame(HistoricalCogsEvidenceClassification::IssuedOriginal, $issued->evidence_classification);
        $this->assertFalse($issued->is_held);
        $this->assertSame($santos->id, $issued->member_id);
        $this->assertSame('PMA-HIST-2024-0001', $issued->control_number_literal);
        $this->assertSame('39bd6e6637116fa494065b3bb7faa516fbaac6f260492ba971acaae531907259', $issued->artifact_sha256);
        $this->assertNotNull($issued->artifact_storage_key);
        $this->assertTrue(Storage::disk('historical_cogs_artifacts')->exists($issued->artifact_storage_key));

        $missing = HistoricalCogsRecord::query()->where('legacy_source_record_ref', 'hist-cogs-1002')->sole();
        $this->assertSame(HistoricalCogsEvidenceClassification::MissingDocument, $missing->evidence_classification);
        $this->assertFalse($missing->is_held);
        $this->assertSame($reyes->id, $missing->member_id);
        $this->assertNull($missing->artifact_storage_key);
        $this->assertNull($missing->artifact_sha256);

        $dupA = HistoricalCogsRecord::query()->where('legacy_source_record_ref', 'hist-cogs-1003')->sole();
        $dupB = HistoricalCogsRecord::query()->where('legacy_source_record_ref', 'hist-cogs-1004')->sole();
        $this->assertSame(HistoricalCogsEvidenceClassification::ConflictingNumber, $dupA->evidence_classification);
        $this->assertSame(HistoricalCogsEvidenceClassification::ConflictingNumber, $dupB->evidence_classification);
        $this->assertTrue($dupA->is_held);
        $this->assertTrue($dupB->is_held);
        $this->assertSame(HistoricalCogsConflictReason::DuplicateControlInManifest, $dupA->conflict_reason);
        $this->assertSame(HistoricalCogsConflictReason::DuplicateControlInManifest, $dupB->conflict_reason);
        $this->assertNull($dupA->artifact_storage_key);
        $this->assertNull($dupB->artifact_storage_key);

        $blank = HistoricalCogsRecord::query()->where('legacy_source_record_ref', 'hist-cogs-1005')->sole();
        $this->assertSame(HistoricalCogsEvidenceClassification::ConflictingNumber, $blank->evidence_classification);
        $this->assertTrue($blank->is_held);
        $this->assertSame(HistoricalCogsConflictReason::BlankControlNumber, $blank->conflict_reason);
        $this->assertNull($blank->control_number_literal);
        $this->assertNull($blank->artifact_storage_key);

        $commOnly = HistoricalCogsRecord::query()->where('legacy_source_record_ref', 'hist-cogs-1006')->sole();
        $this->assertSame(HistoricalCogsEvidenceClassification::CommunicationOnly, $commOnly->evidence_classification);
        $this->assertFalse($commOnly->is_held);
        $this->assertSame($reyes->id, $commOnly->member_id);
        $this->assertSame('email', $commOnly->send_channel);
        $this->assertSame('SYN-MAIL-2023-0912-004', $commOnly->send_reference);
        $this->assertNull($commOnly->artifact_storage_key);

        $filesAfterFirstRun = Storage::disk('historical_cogs_artifacts')->allFiles();
        $this->assertCount(1, $filesAfterFirstRun);
        $this->assertSame(0, CogsCertificate::query()->count());

        $secondExitCode = Artisan::call('acms:import-historical-cogs', [
            '--synthetic' => true,
            '--operator' => SyntheticFixtureSeeder::STAFF_RECONCILIATION_REVIEWER_EMAIL,
            '--authorization-ref' => 'SYN-H6-DEMO-002',
        ]);
        $secondOutput = Artisan::output();

        $this->assertSame(0, $secondExitCode, $secondOutput);
        $this->assertStringContainsString('imported=0', $secondOutput);
        $this->assertStringContainsString('unchanged=6', $secondOutput);
        $this->assertSame(6, HistoricalCogsRecord::query()->count());
        $this->assertSame($filesAfterFirstRun, Storage::disk('historical_cogs_artifacts')->allFiles());
    }

    public function test_supports_resumable_max_records_interruption_and_completes_without_duplicates(): void
    {
        $this->seedSyntheticFixtures();

        $interruptedCode = Artisan::call('acms:import-historical-cogs', [
            '--synthetic' => true,
            '--operator' => SyntheticFixtureSeeder::STAFF_RECONCILIATION_REVIEWER_EMAIL,
            '--authorization-ref' => 'SYN-H6-RESUME-01',
            '--max-records' => '2',
        ]);

        $this->assertSame(2, $interruptedCode);
        $this->assertSame(2, HistoricalCogsRecord::query()->count());
        $firstRun = HistoricalCogsImportRun::query()->latest('id')->firstOrFail();
        $this->assertSame(HistoricalCogsImportRunStatus::Interrupted, $firstRun->status);

        $completedCode = Artisan::call('acms:import-historical-cogs', [
            '--synthetic' => true,
            '--operator' => SyntheticFixtureSeeder::STAFF_RECONCILIATION_REVIEWER_EMAIL,
            '--authorization-ref' => 'SYN-H6-RESUME-02',
        ]);

        $this->assertSame(0, $completedCode);
        $this->assertSame(6, HistoricalCogsRecord::query()->count());
        $secondRun = HistoricalCogsImportRun::query()->latest('id')->firstOrFail();
        $this->assertSame(HistoricalCogsImportRunStatus::Completed, $secondRun->status);
        $this->assertSame(4, $secondRun->imported_count);
        $this->assertSame(2, $secondRun->unchanged_count);
        $this->assertCount(1, Storage::disk('historical_cogs_artifacts')->allFiles());
    }

    public function test_holds_historical_record_that_collides_with_existing_operational_cogs_certificate(): void
    {
        $this->seedSyntheticFixtures();
        $santos = Member::query()->where('pma_number', 'PMA-SYN-1001')->sole();

        $existingCertificate = CogsCertificate::factory()->create([
            'member_id' => $santos->id,
            'control_number_literal' => 'PMA-OP-COLLIDE-2025',
            'control_number_normalized' => 'PMA-OP-COLLIDE-2025',
        ]);

        $tempDir = $this->createTempManifestDir();
        $manifestPath = $tempDir.'/collide-operational.json';
        file_put_contents($manifestPath, json_encode([
            'dataset_id' => 'synthetic-h6-op-collide-v1',
            'source_label' => 'Synthetic Operational Collision Fixture',
            'is_synthetic' => true,
            'records' => [
                [
                    'collection' => 'legacy_cogs_history',
                    'record_ref' => 'hist-op-collide-1',
                    'evidence_type' => 'missing_document',
                    'member_pma_number' => 'PMA-SYN-1001',
                    'historical_member_name' => 'Elena Cruz Santos',
                    'covered_period_label' => 'FY 2025-2026',
                    'control_number' => 'pma-op-collide-2025',
                    'original_file' => null,
                ],
            ],
        ], JSON_THROW_ON_ERROR));

        $originalRoot = config('acms.historical_cogs.approved_synthetic_root');
        config()->set('acms.historical_cogs.approved_synthetic_root', $tempDir);

        try {
            $exitCode = Artisan::call('acms:import-historical-cogs', [
                'manifest' => $manifestPath,
                '--synthetic' => true,
                '--operator' => SyntheticFixtureSeeder::STAFF_RECONCILIATION_REVIEWER_EMAIL,
                '--authorization-ref' => 'SYN-H6-OP-COLLIDE',
            ]);

            $this->assertSame(0, $exitCode, Artisan::output());
            $held = HistoricalCogsRecord::query()->where('legacy_source_record_ref', 'hist-op-collide-1')->sole();
            $this->assertSame(HistoricalCogsEvidenceClassification::ConflictingNumber, $held->evidence_classification);
            $this->assertTrue($held->is_held);
            $this->assertSame(HistoricalCogsConflictReason::DuplicateControlOperationalCogs, $held->conflict_reason);
            $this->assertNull($held->artifact_storage_key);
            $this->assertDatabaseHas('cogs_certificates', [
                'id' => $existingCertificate->id,
                'control_number_normalized' => 'PMA-OP-COLLIDE-2025',
            ]);
        } finally {
            config()->set('acms.historical_cogs.approved_synthetic_root', $originalRoot);
            @unlink($manifestPath);
            @rmdir($tempDir);
        }
    }

    public function test_refuses_unauthorized_operator_missing_synthetic_flag_tampered_sha256_and_drifted_replay_with_zero_orphan_files(): void
    {
        $this->seedSyntheticFixtures();

        $unauthorized = User::factory()->create(['email' => 'unauth.hist@synthetic.acms.test']);
        $unauthorized->grantPermission(Permission::ViewCogsCertificates);

        $this->artisan('acms:import-historical-cogs', [
            '--operator' => SyntheticFixtureSeeder::STAFF_RECONCILIATION_REVIEWER_EMAIL,
            '--authorization-ref' => 'SYN-H6-NO-FLAG',
        ])->assertFailed();

        $this->artisan('acms:import-historical-cogs', [
            '--synthetic' => true,
            '--operator' => $unauthorized->email,
            '--authorization-ref' => 'SYN-H6-UNAUTH',
        ])->assertFailed();

        $this->assertSame(0, HistoricalCogsRecord::query()->count());
        $this->assertCount(0, Storage::disk('historical_cogs_artifacts')->allFiles());

        $tempDir = $this->createTempManifestDir();
        $pdfPath = $tempDir.'/tampered.pdf';
        file_put_contents($pdfPath, "%PDF-1.4\nsynthetic tampered bytes\n%%EOF\n");
        $badShaManifest = $tempDir.'/bad-sha.json';
        file_put_contents($badShaManifest, json_encode([
            'dataset_id' => 'synthetic-h6-bad-sha-v1',
            'source_label' => 'Synthetic Bad SHA Fixture',
            'is_synthetic' => true,
            'records' => [
                [
                    'collection' => 'legacy_cogs_history',
                    'record_ref' => 'hist-bad-sha-1',
                    'evidence_type' => 'issued_original',
                    'member_pma_number' => 'PMA-SYN-1001',
                    'historical_member_name' => 'Elena Cruz Santos',
                    'covered_period_label' => 'FY 2024-2025',
                    'control_number' => 'PMA-HIST-BADSHA-01',
                    'original_file' => 'tampered.pdf',
                    'original_filename' => 'tampered.pdf',
                    'original_sha256' => str_repeat('a', 64),
                ],
            ],
        ], JSON_THROW_ON_ERROR));

        $originalRoot = config('acms.historical_cogs.approved_synthetic_root');
        config()->set('acms.historical_cogs.approved_synthetic_root', $tempDir);

        try {
            $this->artisan('acms:import-historical-cogs', [
                'manifest' => $badShaManifest,
                '--synthetic' => true,
                '--operator' => SyntheticFixtureSeeder::STAFF_RECONCILIATION_REVIEWER_EMAIL,
                '--authorization-ref' => 'SYN-H6-BAD-SHA',
            ])->assertFailed();

            $this->assertSame(0, HistoricalCogsRecord::query()->count());
            $this->assertCount(0, Storage::disk('historical_cogs_artifacts')->allFiles());

            $validManifest = $tempDir.'/drift-test.json';
            file_put_contents($validManifest, json_encode([
                'dataset_id' => 'synthetic-h6-drift-v1',
                'source_label' => 'Synthetic Drift Fixture',
                'is_synthetic' => true,
                'records' => [
                    [
                        'collection' => 'legacy_cogs_history',
                        'record_ref' => 'hist-drift-1',
                        'evidence_type' => 'missing_document',
                        'member_pma_number' => 'PMA-SYN-1001',
                        'historical_member_name' => 'Elena Cruz Santos',
                        'covered_period_label' => 'FY 2024-2025',
                        'control_number' => 'PMA-HIST-DRIFT-01',
                        'original_file' => null,
                    ],
                ],
            ], JSON_THROW_ON_ERROR));

            $this->artisan('acms:import-historical-cogs', [
                'manifest' => $validManifest,
                '--synthetic' => true,
                '--operator' => SyntheticFixtureSeeder::STAFF_RECONCILIATION_REVIEWER_EMAIL,
                '--authorization-ref' => 'SYN-H6-DRIFT-1',
            ])->assertSuccessful();

            file_put_contents($validManifest, json_encode([
                'dataset_id' => 'synthetic-h6-drift-v1',
                'source_label' => 'Synthetic Drift Fixture',
                'is_synthetic' => true,
                'records' => [
                    [
                        'collection' => 'legacy_cogs_history',
                        'record_ref' => 'hist-drift-1',
                        'evidence_type' => 'missing_document',
                        'member_pma_number' => 'PMA-SYN-1001',
                        'historical_member_name' => 'Elena Cruz Santos',
                        'covered_period_label' => 'FY 2024-2025',
                        'control_number' => 'PMA-HIST-DRIFT-CHANGED',
                        'original_file' => null,
                    ],
                ],
            ], JSON_THROW_ON_ERROR));

            $this->artisan('acms:import-historical-cogs', [
                'manifest' => $validManifest,
                '--synthetic' => true,
                '--operator' => SyntheticFixtureSeeder::STAFF_RECONCILIATION_REVIEWER_EMAIL,
                '--authorization-ref' => 'SYN-H6-DRIFT-2',
            ])->assertFailed();

            $preserved = HistoricalCogsRecord::query()->where('legacy_source_record_ref', 'hist-drift-1')->sole();
            $this->assertSame('PMA-HIST-DRIFT-01', $preserved->control_number_literal);
        } finally {
            config()->set('acms.historical_cogs.approved_synthetic_root', $originalRoot);
            @unlink($pdfPath);
            @unlink($badShaManifest);
            @unlink($tempDir.'/drift-test.json');
            @rmdir($tempDir);
        }
    }

    private function seedSyntheticFixtures(): void
    {
        config()->set('acms.synthetic_fixtures.enabled', true);
        config()->set('acms.synthetic_fixtures.allowed_databases', [
            (string) config('database.connections.pgsql.database'),
        ]);
        app(SyntheticFixtureSeeder::class)->seed();
    }

    private function createTempManifestDir(): string
    {
        $dir = sys_get_temp_dir().'/acms-h6-manifest-'.uniqid('', true);
        mkdir($dir, 0755, true);

        return $dir;
    }
}
