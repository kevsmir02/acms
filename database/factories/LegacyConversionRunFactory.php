<?php

namespace Database\Factories;

use App\Enums\LegacyConversionRunStatus;
use App\Enums\LegacyConversionScope;
use App\Models\LegacyConversionRun;
use App\Models\LegacyImportBatch;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<LegacyConversionRun> */
class LegacyConversionRunFactory extends Factory
{
    protected $model = LegacyConversionRun::class;

    public function definition(): array
    {
        $seed = 'synthetic-run-'.fake()->unique()->numerify('######');

        return [
            'batch_id' => LegacyImportBatch::factory(),
            'conversion_scope' => LegacyConversionScope::Members,
            'mapping_version' => 'members-v1',
            'is_synthetic' => true,
            'source_dataset_id' => 'synthetic-dataset-factory',
            'source_sha256' => hash('sha256', $seed.':source'),
            'input_snapshot_sha256' => hash('sha256', $seed.':input'),
            'dispositions_snapshot_sha256' => hash('sha256', $seed.':dispositions'),
            'authorization_reference' => 'SYN-H2-AUTH-'.fake()->numerify('####'),
            'initiated_by_user_id' => null,
            'status' => LegacyConversionRunStatus::Completed,
            'total_units_count' => 0,
            'converted_units_count' => 0,
            'reused_units_count' => 0,
            'held_units_count' => 0,
            'excluded_units_count' => 0,
            'failed_units_count' => 0,
            'last_processed_cursor' => null,
            'resumed_count' => 0,
            'failure_summary' => null,
            'started_at' => now()->utc(),
            'interrupted_at' => null,
            'completed_at' => now()->utc(),
            'failed_at' => null,
        ];
    }
}
