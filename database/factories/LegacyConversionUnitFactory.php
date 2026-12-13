<?php

namespace Database\Factories;

use App\Enums\LegacyConversionUnitStatus;
use App\Enums\LegacySourceCollection;
use App\Models\LegacyConversionRun;
use App\Models\LegacyConversionUnit;
use App\Models\LegacyImportBatch;
use App\Models\LegacyStagedRecord;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<LegacyConversionUnit> */
class LegacyConversionUnitFactory extends Factory
{
    protected $model = LegacyConversionUnit::class;

    public function definition(): array
    {
        $recordRef = (string) fake()->unique()->numberBetween(1000, 99999);

        return [
            'conversion_run_id' => LegacyConversionRun::factory(),
            'batch_id' => LegacyImportBatch::factory(),
            'staged_record_id' => LegacyStagedRecord::factory(),
            'legacy_source_dataset' => 'synthetic-dataset-factory',
            'legacy_source_collection' => LegacySourceCollection::Users,
            'legacy_source_record_ref' => $recordRef,
            'unit_key' => 'users::'.$recordRef,
            'input_payload_sha256' => hash('sha256', 'users::'.$recordRef),
            'mapping_version' => 'members-v1',
            'status' => LegacyConversionUnitStatus::Pending,
            'converted_target_type' => null,
            'converted_target_id' => null,
            'hold_or_failure_code' => null,
            'hold_or_failure_reason' => null,
            'mapping_metadata' => [],
            'processed_at' => null,
        ];
    }
}
