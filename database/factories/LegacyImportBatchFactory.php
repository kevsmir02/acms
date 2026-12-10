<?php

namespace Database\Factories;

use App\Enums\LegacyImportBatchStatus;
use App\Models\LegacyImportBatch;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<LegacyImportBatch> */
class LegacyImportBatchFactory extends Factory
{
    protected $model = LegacyImportBatch::class;

    public function definition(): array
    {
        $datasetId = 'synthetic-dataset-'.fake()->unique()->numerify('####');

        return [
            'dataset_id' => $datasetId,
            'source_label' => 'Synthetic Legacy Rehearsal Fixture',
            'source_sha256' => hash('sha256', $datasetId),
            'is_synthetic' => true,
            'staged_at' => now()->utc(),
            'initiated_by_user_id' => null,
            'status' => LegacyImportBatchStatus::Staged,
            'source_record_count' => 0,
            'staged_record_count' => 0,
            'converted_record_count' => 0,
            'source_collection_counts' => [],
            'source_control_totals' => [],
        ];
    }
}
