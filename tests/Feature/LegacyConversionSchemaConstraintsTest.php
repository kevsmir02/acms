<?php

namespace Tests\Feature;

use App\Enums\LegacyConversionRunStatus;
use App\Enums\LegacyConversionScope;
use App\Enums\LegacyConversionUnitStatus;
use App\Models\LegacyConversionRun;
use App\Models\LegacyConversionUnit;
use App\Models\LegacyImportBatch;
use App\Models\LegacyStagedRecord;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LegacyConversionSchemaConstraintsTest extends TestCase
{
    use RefreshDatabase;

    public function test_enforces_conversion_run_snapshot_hash_status_and_active_scope_uniqueness_constraints(): void
    {
        $batch = LegacyImportBatch::factory()->create();

        $activeRun = LegacyConversionRun::factory()->create([
            'batch_id' => $batch->id,
            'conversion_scope' => LegacyConversionScope::Members,
            'status' => LegacyConversionRunStatus::Running,
        ]);

        $this->assertSame(LegacyConversionRunStatus::Running, $activeRun->status);

        $activeObligationsRun = LegacyConversionRun::factory()->create([
            'batch_id' => $batch->id,
            'conversion_scope' => LegacyConversionScope::Obligations,
            'mapping_version' => 'obligations-v1',
            'status' => LegacyConversionRunStatus::Running,
        ]);

        $this->assertSame(LegacyConversionScope::Obligations, $activeObligationsRun->conversion_scope);

        $activePaymentsRun = LegacyConversionRun::factory()->create([
            'batch_id' => $batch->id,
            'conversion_scope' => LegacyConversionScope::Payments,
            'mapping_version' => 'payments-v1',
            'status' => LegacyConversionRunStatus::Running,
        ]);

        $this->assertSame(LegacyConversionScope::Payments, $activePaymentsRun->conversion_scope);

        $this->expectException(QueryException::class);
        LegacyConversionRun::factory()->create([
            'batch_id' => $batch->id,
            'conversion_scope' => LegacyConversionScope::Members,
            'status' => LegacyConversionRunStatus::Running,
        ]);
    }

    public function test_rejects_invalid_hashes_and_inconsistent_timestamps_on_conversion_runs(): void
    {
        $batch = LegacyImportBatch::factory()->create();

        try {
            DB::transaction(static function () use ($batch): void {
                LegacyConversionRun::factory()->create([
                    'batch_id' => $batch->id,
                    'input_snapshot_sha256' => 'not-a-sha256',
                ]);
            });
            $this->fail('Expected QueryException for invalid input_snapshot_sha256.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        try {
            DB::transaction(static function () use ($batch): void {
                LegacyConversionRun::factory()->create([
                    'batch_id' => $batch->id,
                    'status' => LegacyConversionRunStatus::Completed,
                    'completed_at' => null,
                ]);
            });
            $this->fail('Expected QueryException for completed run without completed_at.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        try {
            DB::transaction(static function () use ($batch): void {
                LegacyConversionRun::factory()->create([
                    'batch_id' => $batch->id,
                    'authorization_reference' => '   ',
                ]);
            });
            $this->fail('Expected QueryException for blank authorization_reference.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_enforces_conversion_unit_target_linkage_and_uniqueness_constraints(): void
    {
        $batch = LegacyImportBatch::factory()->create();
        $staged = LegacyStagedRecord::factory()->create([
            'batch_id' => $batch->id,
            'legacy_source_dataset' => $batch->dataset_id,
            'legacy_source_record_ref' => '101',
        ]);
        $run = LegacyConversionRun::factory()->create([
            'batch_id' => $batch->id,
            'source_dataset_id' => $batch->dataset_id,
            'source_sha256' => $batch->source_sha256,
        ]);

        try {
            DB::transaction(static function () use ($run, $batch, $staged): void {
                LegacyConversionUnit::factory()->create([
                    'conversion_run_id' => $run->id,
                    'batch_id' => $batch->id,
                    'staged_record_id' => $staged->id,
                    'status' => LegacyConversionUnitStatus::Converted,
                    'converted_target_type' => null,
                    'converted_target_id' => null,
                ]);
            });
            $this->fail('Expected QueryException for converted unit missing target linkage.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        try {
            DB::transaction(static function () use ($run, $batch, $staged): void {
                LegacyConversionUnit::factory()->create([
                    'conversion_run_id' => $run->id,
                    'batch_id' => $batch->id,
                    'staged_record_id' => $staged->id,
                    'status' => LegacyConversionUnitStatus::Held,
                    'converted_target_type' => 'member',
                    'converted_target_id' => 123,
                ]);
            });
            $this->fail('Expected QueryException for held unit carrying target linkage.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        LegacyConversionUnit::factory()->create([
            'conversion_run_id' => $run->id,
            'batch_id' => $batch->id,
            'staged_record_id' => $staged->id,
            'legacy_source_dataset' => $batch->dataset_id,
            'legacy_source_collection' => $staged->legacy_source_collection,
            'legacy_source_record_ref' => $staged->legacy_source_record_ref,
            'status' => LegacyConversionUnitStatus::Converted,
            'converted_target_type' => 'member',
            'converted_target_id' => 55,
        ]);

        $this->expectException(QueryException::class);
        LegacyConversionUnit::factory()->create([
            'conversion_run_id' => $run->id,
            'batch_id' => $batch->id,
            'staged_record_id' => $staged->id,
            'legacy_source_dataset' => $batch->dataset_id,
            'legacy_source_collection' => $staged->legacy_source_collection,
            'legacy_source_record_ref' => $staged->legacy_source_record_ref,
            'status' => LegacyConversionUnitStatus::Pending,
            'converted_target_type' => null,
            'converted_target_id' => null,
        ]);
    }
}
