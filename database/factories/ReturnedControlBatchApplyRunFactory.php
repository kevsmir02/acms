<?php

namespace Database\Factories;

use App\Enums\ReturnedControlBatchApplyRunStatus;
use App\Models\ReturnedControlBatch;
use App\Models\ReturnedControlBatchApplyRun;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReturnedControlBatchApplyRun>
 */
class ReturnedControlBatchApplyRunFactory extends Factory
{
    protected $model = ReturnedControlBatchApplyRun::class;

    public function definition(): array
    {
        $now = CarbonImmutable::now('UTC');

        return [
            'batch_id' => ReturnedControlBatch::factory(),
            'applied_by_user_id' => User::factory(),
            'status' => ReturnedControlBatchApplyRunStatus::Completed,
            'selected_row_ids' => [1],
            'selected_row_count' => 1,
            'processed_row_count' => 1,
            'applied_count' => 1,
            'unchanged_count' => 0,
            'conflicted_count' => 0,
            'failed_count' => 0,
            'last_processed_row_id' => 1,
            'interruption_reason' => null,
            'started_at' => $now,
            'finished_at' => $now,
            'idempotency_key' => null,
            'request_fingerprint' => hash('sha256', fake()->unique()->uuid()),
        ];
    }
}
