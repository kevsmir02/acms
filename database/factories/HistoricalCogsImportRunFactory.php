<?php

namespace Database\Factories;

use App\Enums\HistoricalCogsImportRunStatus;
use App\Models\HistoricalCogsImportRun;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HistoricalCogsImportRun>
 */
class HistoricalCogsImportRunFactory extends Factory
{
    protected $model = HistoricalCogsImportRun::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        $now = CarbonImmutable::now('UTC');

        return [
            'dataset_id' => 'synthetic-historical-cogs-'.$this->faker->unique()->numerify('####'),
            'source_label' => 'Synthetic Historical COGS Fixture',
            'manifest_sha256' => hash('sha256', 'synthetic-historical-cogs-manifest-'.$this->faker->uuid()),
            'mapping_version' => 'historical-cogs-v1',
            'is_synthetic' => true,
            'authorization_reference' => 'SYN-H6-AUTH-'.$this->faker->numerify('####'),
            'initiated_by_user_id' => User::factory(),
            'status' => HistoricalCogsImportRunStatus::Running,
            'total_records_count' => 0,
            'imported_count' => 0,
            'unchanged_count' => 0,
            'issued_original_count' => 0,
            'missing_document_count' => 0,
            'conflicting_number_count' => 0,
            'communication_only_count' => 0,
            'failed_count' => 0,
            'last_processed_record_ref' => null,
            'failure_summary' => null,
            'started_at' => $now,
            'completed_at' => null,
            'failed_at' => null,
        ];
    }

    public function completed(): static
    {
        return $this->state(fn (): array => [
            'status' => HistoricalCogsImportRunStatus::Completed,
            'completed_at' => CarbonImmutable::now('UTC'),
            'failed_at' => null,
        ]);
    }
}
