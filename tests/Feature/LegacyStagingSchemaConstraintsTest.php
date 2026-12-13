<?php

namespace Tests\Feature;

use App\Enums\LegacyConversionState;
use App\Enums\LegacyDiscrepancyClassification;
use App\Enums\LegacyDiscrepancyCode;
use App\Enums\LegacyDiscrepancyDispositionStatus;
use App\Enums\LegacyImportBatchStatus;
use App\Enums\LegacySourceCollection;
use App\Models\LegacyImportBatch;
use App\Models\LegacyReconciliationDiscrepancy;
use App\Models\LegacyStagedRecord;
use App\Support\Money\Money;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LegacyStagingSchemaConstraintsTest extends TestCase
{
    use RefreshDatabase;

    public function test_staged_records_separate_collection_namespaces_and_preserve_signed_exact_amounts(): void
    {
        $batch = LegacyImportBatch::factory()->create([
            'dataset_id' => 'synthetic-schema-check',
            'status' => LegacyImportBatchStatus::Staged,
            'source_record_count' => 3,
            'staged_record_count' => 3,
            'converted_record_count' => 0,
        ]);

        $current = LegacyStagedRecord::factory()->create([
            'batch_id' => $batch->id,
            'legacy_source_dataset' => $batch->dataset_id,
            'legacy_source_collection' => LegacySourceCollection::Payments,
            'legacy_source_record_ref' => '1001',
            'recorded_amount' => Money::fromDecimalString('2500.00'),
        ]);

        $archiveNegative = LegacyStagedRecord::factory()->create([
            'batch_id' => $batch->id,
            'legacy_source_dataset' => $batch->dataset_id,
            'legacy_source_collection' => LegacySourceCollection::PaymentsArchive2024,
            'legacy_source_record_ref' => '1001',
            'recorded_amount' => Money::fromDecimalString('-350.25'),
        ]);

        $archiveZero = LegacyStagedRecord::factory()->create([
            'batch_id' => $batch->id,
            'legacy_source_dataset' => $batch->dataset_id,
            'legacy_source_collection' => LegacySourceCollection::PaymentsArchive2024,
            'legacy_source_record_ref' => '1002',
            'recorded_amount' => Money::fromDecimalString('0.00'),
        ]);

        $this->assertSame('2500.00', $current->fresh()->recorded_amount?->toDecimalString());
        $this->assertSame('-350.25', $archiveNegative->fresh()->recorded_amount?->toDecimalString());
        $this->assertSame('0.00', $archiveZero->fresh()->recorded_amount?->toDecimalString());

        $this->expectException(UniqueConstraintViolationException::class);

        LegacyStagedRecord::factory()->create([
            'batch_id' => $batch->id,
            'legacy_source_dataset' => $batch->dataset_id,
            'legacy_source_collection' => LegacySourceCollection::Payments,
            'legacy_source_record_ref' => '1001',
        ]);
    }

    public function test_discrepancies_enforce_nulls_not_distinct_uniqueness_for_nullable_record_refs(): void
    {
        $batch = LegacyImportBatch::factory()->create();

        LegacyReconciliationDiscrepancy::factory()->create([
            'batch_id' => $batch->id,
            'staged_record_id' => null,
            'legacy_source_collection' => LegacySourceCollection::PaymentsArchive2024,
            'legacy_source_record_ref' => null,
            'discrepancy_code' => LegacyDiscrepancyCode::ArchiveIdNamespaceCollision,
        ]);

        $this->expectException(UniqueConstraintViolationException::class);

        LegacyReconciliationDiscrepancy::factory()->create([
            'batch_id' => $batch->id,
            'staged_record_id' => null,
            'legacy_source_collection' => LegacySourceCollection::PaymentsArchive2024,
            'legacy_source_record_ref' => null,
            'discrepancy_code' => LegacyDiscrepancyCode::ArchiveIdNamespaceCollision,
        ]);
    }

    public function test_database_constraints_reject_conversion_defect_as_accepted_source_gap_or_explicitly_excluded(): void
    {
        $batch = LegacyImportBatch::factory()->create();

        foreach ([
            LegacyDiscrepancyDispositionStatus::AcceptedSourceGap,
            LegacyDiscrepancyDispositionStatus::ExplicitlyExcluded,
        ] as $forbiddenStatus) {
            try {
                DB::transaction(static function () use ($batch, $forbiddenStatus): void {
                    LegacyReconciliationDiscrepancy::factory()->create([
                        'batch_id' => $batch->id,
                        'classification' => LegacyDiscrepancyClassification::ConversionDefect,
                        'disposition_status' => $forbiddenStatus,
                    ]);
                });
                $this->fail(sprintf('Expected QueryException when marking conversion_defect as %s.', $forbiddenStatus->value));
            } catch (QueryException $exception) {
                $this->assertSame('23514', (string) $exception->getCode());
            }
        }

        $excludedSourceGap = LegacyReconciliationDiscrepancy::factory()->create([
            'batch_id' => $batch->id,
            'classification' => LegacyDiscrepancyClassification::SourceGap,
            'disposition_status' => LegacyDiscrepancyDispositionStatus::ExplicitlyExcluded,
        ]);

        $this->assertSame(LegacyDiscrepancyDispositionStatus::ExplicitlyExcluded, $excludedSourceGap->fresh()?->disposition_status);
    }

    public function test_database_constraints_reject_unconverted_staged_record_with_conversion_target(): void
    {
        $batch = LegacyImportBatch::factory()->create();

        try {
            LegacyStagedRecord::factory()->create([
                'batch_id' => $batch->id,
                'conversion_state' => LegacyConversionState::Unconverted,
                'converted_target_type' => 'member',
                'converted_target_id' => 42,
            ]);
            $this->fail('Expected QueryException when unconverted staged record has conversion target.');
        } catch (QueryException $exception) {
            $this->assertSame('23514', (string) $exception->getCode());
        }
    }

    public function test_database_constraints_reject_converted_count_exceeding_staged_count(): void
    {
        try {
            LegacyImportBatch::factory()->create([
                'source_record_count' => 2,
                'staged_record_count' => 2,
                'converted_record_count' => 3,
            ]);
            $this->fail('Expected QueryException when converted_record_count exceeds staged_record_count.');
        } catch (QueryException $exception) {
            $this->assertSame('23514', (string) $exception->getCode());
        }
    }

    public function test_database_constraints_reject_non_object_source_collection_counts(): void
    {
        $batch = LegacyImportBatch::factory()->create();

        try {
            DB::statement(
                "UPDATE legacy_import_batches SET source_collection_counts = '[]'::jsonb WHERE id = ?",
                [$batch->id],
            );
            $this->fail('Expected QueryException when source_collection_counts is not a JSON object.');
        } catch (QueryException $exception) {
            $this->assertSame('23514', (string) $exception->getCode());
        }
    }

    public function test_database_constraints_reject_non_array_source_control_totals(): void
    {
        $batch = LegacyImportBatch::factory()->create();

        try {
            DB::statement(
                "UPDATE legacy_import_batches SET source_control_totals = '{}'::jsonb WHERE id = ?",
                [$batch->id],
            );
            $this->fail('Expected QueryException when source_control_totals is not a JSON array.');
        } catch (QueryException $exception) {
            $this->assertSame('23514', (string) $exception->getCode());
        }
    }

    public function test_database_constraints_accept_all_21_discrepancy_codes_and_reject_unknown_codes(): void
    {
        $batch = LegacyImportBatch::factory()->create();
        $this->assertCount(21, LegacyDiscrepancyCode::cases());

        foreach (LegacyDiscrepancyCode::cases() as $index => $code) {
            $record = LegacyReconciliationDiscrepancy::factory()->create([
                'batch_id' => $batch->id,
                'legacy_source_collection' => LegacySourceCollection::UserPayments,
                'legacy_source_record_ref' => (string) (9000 + $index),
                'discrepancy_code' => $code,
            ]);
            $this->assertSame($code, $record->fresh()?->discrepancy_code);
        }

        try {
            DB::table('legacy_reconciliation_discrepancies')->insert([
                'batch_id' => $batch->id,
                'staged_record_id' => null,
                'legacy_source_collection' => LegacySourceCollection::UserPayments->value,
                'legacy_source_record_ref' => '9999',
                'discrepancy_code' => 'unknown_unapproved_code',
                'classification' => LegacyDiscrepancyClassification::Unclassified->value,
                'disposition_status' => LegacyDiscrepancyDispositionStatus::Open->value,
                'summary' => 'Invalid code check.',
                'details' => json_encode([], JSON_FORCE_OBJECT | JSON_THROW_ON_ERROR),
                'detected_at' => now()->utc(),
                'created_at' => now()->utc(),
                'updated_at' => now()->utc(),
            ]);
            $this->fail('Expected QueryException for unknown discrepancy_code.');
        } catch (QueryException $exception) {
            $this->assertSame('23514', (string) $exception->getCode());
        }
    }
}
