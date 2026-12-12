<?php

namespace Database\Factories;

use App\Enums\ReturnedControlBatchSourceFormat;
use App\Enums\ReturnedControlBatchStatus;
use App\Models\ReturnedControlBatch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReturnedControlBatch>
 */
class ReturnedControlBatchFactory extends Factory
{
    protected $model = ReturnedControlBatch::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $uniqueSeed = (string) $this->faker->unique()->numerify('BATCH-####-####');

        return [
            'batch_label' => 'Synthetic PMA Return Batch '.$uniqueSeed,
            'return_source' => 'PMA National Returned Controls Export '.$uniqueSeed,
            'return_source_reference' => 'Synthetic export manifest '.$uniqueSeed,
            'source_format' => ReturnedControlBatchSourceFormat::Json,
            'source_filename' => 'synthetic-return-batch.json',
            'source_sha256' => hash('sha256', 'source:'.$uniqueSeed),
            'source_size_bytes' => 512,
            'batch_status' => ReturnedControlBatchStatus::Staged,
            'tab_count' => 1,
            'total_row_count' => 1,
            'ready_for_review_count' => 1,
            'held_count' => 0,
            'unsupported_count' => 0,
            'multi_report_row_count' => 0,
            'repeated_control_row_count' => 0,
            'tab_summaries' => [],
            'period_summaries' => [],
            'provenance_notes' => null,
            'staged_by_user_id' => User::factory(),
            'staged_at' => CarbonImmutable::now('UTC'),
            'idempotency_key' => null,
            'submission_fingerprint' => hash('sha256', 'fingerprint:'.$uniqueSeed),
        ];
    }
}
