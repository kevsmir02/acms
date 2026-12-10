<?php

namespace Database\Factories;

use App\Enums\LegacyConversionState;
use App\Enums\LegacySourceCollection;
use App\Models\LegacyImportBatch;
use App\Models\LegacyStagedRecord;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<LegacyStagedRecord> */
class LegacyStagedRecordFactory extends Factory
{
    protected $model = LegacyStagedRecord::class;

    public function definition(): array
    {
        $recordRef = (string) fake()->unique()->numberBetween(1000, 99999);

        return [
            'batch_id' => LegacyImportBatch::factory(),
            'legacy_source_dataset' => 'synthetic-dataset-factory',
            'legacy_source_collection' => LegacySourceCollection::Users,
            'legacy_source_record_ref' => $recordRef,
            'raw_payload' => ['id' => $recordRef],
            'recorded_status' => 'ACTIVE',
            'recorded_amount' => null,
            'conversion_state' => LegacyConversionState::Unconverted,
            'converted_target_type' => null,
            'converted_target_id' => null,
        ];
    }
}
