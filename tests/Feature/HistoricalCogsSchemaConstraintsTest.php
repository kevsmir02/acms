<?php

namespace Tests\Feature;

use App\Enums\HistoricalCogsConflictReason;
use App\Enums\HistoricalCogsEvidenceClassification;
use App\Enums\HistoricalCogsImportRunStatus;
use App\Models\HistoricalCogsImportRun;
use App\Models\HistoricalCogsRecord;
use App\Models\Member;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

class HistoricalCogsSchemaConstraintsTest extends TestCase
{
    use RefreshDatabase;

    public function test_enforces_import_run_status_timestamps_hashes_and_single_active_dataset_constraints(): void
    {
        $activeRun = HistoricalCogsImportRun::factory()->create([
            'dataset_id' => 'synthetic-historical-cogs-schema-v1',
            'status' => HistoricalCogsImportRunStatus::Running,
            'completed_at' => null,
            'failed_at' => null,
        ]);

        $this->assertSame(HistoricalCogsImportRunStatus::Running, $activeRun->status);

        try {
            DB::transaction(static function (): void {
                HistoricalCogsImportRun::factory()->create([
                    'dataset_id' => 'synthetic-historical-cogs-schema-v1',
                    'status' => HistoricalCogsImportRunStatus::Running,
                    'completed_at' => null,
                    'failed_at' => null,
                ]);
            });
            $this->fail('Expected QueryException for second active run on same dataset.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        try {
            DB::transaction(static function (): void {
                HistoricalCogsImportRun::factory()->create([
                    'dataset_id' => 'synthetic-historical-cogs-bad-sha',
                    'manifest_sha256' => 'short-hash',
                ]);
            });
            $this->fail('Expected QueryException for invalid manifest_sha256.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        try {
            DB::transaction(static function (): void {
                HistoricalCogsImportRun::factory()->create([
                    'dataset_id' => 'synthetic-historical-cogs-bad-status',
                    'status' => HistoricalCogsImportRunStatus::Completed,
                    'completed_at' => null,
                ]);
            });
            $this->fail('Expected QueryException for completed run without completed_at.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_enforces_four_evidence_classifications_artifact_integrity_and_zero_fabricated_pdf_constraints(): void
    {
        $run = HistoricalCogsImportRun::factory()->completed()->create();
        $member = Member::factory()->create();

        $issued = HistoricalCogsRecord::factory()->issuedOriginal()->create([
            'import_run_id' => $run->id,
            'member_id' => $member->id,
            'legacy_source_record_ref' => 'hist-schema-001',
            'control_number_literal' => 'PMA-HIST-SCHEMA-001',
            'control_number_normalized' => 'PMA-HIST-SCHEMA-001',
        ]);
        $this->assertSame(HistoricalCogsEvidenceClassification::IssuedOriginal, $issued->evidence_classification);
        $this->assertFalse($issued->is_held);
        $this->assertNotNull($issued->artifact_sha256);

        $missing = HistoricalCogsRecord::factory()->missingDocument()->create([
            'import_run_id' => $run->id,
            'member_id' => $member->id,
            'legacy_source_record_ref' => 'hist-schema-002',
            'control_number_literal' => 'PMA-HIST-SCHEMA-002',
            'control_number_normalized' => 'PMA-HIST-SCHEMA-002',
        ]);
        $this->assertSame(HistoricalCogsEvidenceClassification::MissingDocument, $missing->evidence_classification);
        $this->assertNull($missing->artifact_storage_key);

        $conflicting = HistoricalCogsRecord::factory()->conflictingNumber(HistoricalCogsConflictReason::BlankControlNumber)->create([
            'import_run_id' => $run->id,
            'member_id' => $member->id,
            'legacy_source_record_ref' => 'hist-schema-003',
        ]);
        $this->assertSame(HistoricalCogsEvidenceClassification::ConflictingNumber, $conflicting->evidence_classification);
        $this->assertTrue($conflicting->is_held);
        $this->assertNull($conflicting->artifact_storage_key);

        $communicationOnly = HistoricalCogsRecord::factory()->communicationOnly()->create([
            'import_run_id' => $run->id,
            'member_id' => $member->id,
            'legacy_source_record_ref' => 'hist-schema-004',
        ]);
        $this->assertSame(HistoricalCogsEvidenceClassification::CommunicationOnly, $communicationOnly->evidence_classification);
        $this->assertNull($communicationOnly->artifact_storage_key);

        try {
            DB::transaction(static function () use ($run, $member): void {
                HistoricalCogsRecord::factory()->issuedOriginal()->create([
                    'import_run_id' => $run->id,
                    'member_id' => $member->id,
                    'legacy_source_record_ref' => 'hist-schema-bad-issued',
                    'artifact_sha256' => null,
                ]);
            });
            $this->fail('Expected QueryException for issued_original without artifact_sha256.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        try {
            DB::transaction(static function () use ($run, $member): void {
                HistoricalCogsRecord::factory()->missingDocument()->create([
                    'import_run_id' => $run->id,
                    'member_id' => $member->id,
                    'legacy_source_record_ref' => 'hist-schema-bad-missing',
                    'artifact_disk' => 'historical_cogs_artifacts',
                    'artifact_storage_key' => 'preserved/fabricated.pdf',
                ]);
            });
            $this->fail('Expected QueryException for missing_document carrying fabricated artifact.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        try {
            DB::transaction(static function () use ($run, $member): void {
                HistoricalCogsRecord::factory()->communicationOnly()->create([
                    'import_run_id' => $run->id,
                    'member_id' => $member->id,
                    'legacy_source_record_ref' => 'hist-schema-bad-comm-pdf',
                    'artifact_disk' => 'historical_cogs_artifacts',
                    'artifact_storage_key' => 'preserved/fabricated-comm.pdf',
                ]);
            });
            $this->fail('Expected QueryException for communication_only carrying fabricated artifact.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        try {
            DB::transaction(static function () use ($run, $member): void {
                HistoricalCogsRecord::factory()->conflictingNumber()->create([
                    'import_run_id' => $run->id,
                    'member_id' => $member->id,
                    'legacy_source_record_ref' => 'hist-schema-bad-conflict-unheld',
                    'is_held' => false,
                ]);
            });
            $this->fail('Expected QueryException for conflicting_number not held.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        try {
            DB::transaction(static function () use ($run, $member): void {
                HistoricalCogsRecord::factory()->issuedOriginal()->create([
                    'import_run_id' => $run->id,
                    'member_id' => $member->id,
                    'legacy_source_record_ref' => 'hist-schema-dup-clean-control',
                    'control_number_literal' => 'PMA-HIST-SCHEMA-001',
                    'control_number_normalized' => 'PMA-HIST-SCHEMA-001',
                ]);
            });
            $this->fail('Expected QueryException for duplicate clean control number.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        $heldDuplicateA = HistoricalCogsRecord::factory()->conflictingNumber(HistoricalCogsConflictReason::DuplicateControlInManifest)->create([
            'import_run_id' => $run->id,
            'member_id' => $member->id,
            'legacy_source_record_ref' => 'hist-schema-held-dup-a',
            'control_number_literal' => 'PMA-HIST-DUP-77',
            'control_number_normalized' => 'PMA-HIST-DUP-77',
        ]);
        $heldDuplicateB = HistoricalCogsRecord::factory()->conflictingNumber(HistoricalCogsConflictReason::DuplicateControlInManifest)->create([
            'import_run_id' => $run->id,
            'member_id' => $member->id,
            'legacy_source_record_ref' => 'hist-schema-held-dup-b',
            'control_number_literal' => 'PMA-HIST-DUP-77',
            'control_number_normalized' => 'PMA-HIST-DUP-77',
        ]);
        $this->assertTrue($heldDuplicateA->is_held);
        $this->assertTrue($heldDuplicateB->is_held);

        try {
            DB::transaction(static function () use ($run, $member, $issued): void {
                HistoricalCogsRecord::factory()->missingDocument()->create([
                    'import_run_id' => $run->id,
                    'member_id' => $member->id,
                    'legacy_source_dataset' => $issued->legacy_source_dataset,
                    'legacy_source_collection' => $issued->legacy_source_collection,
                    'legacy_source_record_ref' => $issued->legacy_source_record_ref,
                    'control_number_literal' => 'PMA-HIST-SCHEMA-999',
                    'control_number_normalized' => 'PMA-HIST-SCHEMA-999',
                ]);
            });
            $this->fail('Expected QueryException for duplicate provenance key.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_historical_cogs_records_are_immutable_after_creation(): void
    {
        $record = HistoricalCogsRecord::factory()->issuedOriginal()->create();

        try {
            $record->update(['covered_period_label' => 'FY 2099-2100']);
            $this->fail('Expected LogicException when updating HistoricalCogsRecord.');
        } catch (LogicException) {
            $this->addToAssertionCount(1);
        }

        try {
            $record->delete();
            $this->fail('Expected LogicException when deleting HistoricalCogsRecord.');
        } catch (LogicException) {
            $this->addToAssertionCount(1);
        }
    }
}
