<?php

namespace Database\Factories;

use App\Enums\ReturnedControlBatchApplyOutcome;
use App\Models\CogsCertificate;
use App\Models\ReturnedControlBatch;
use App\Models\ReturnedControlBatchApplyItem;
use App\Models\ReturnedControlBatchApplyRun;
use App\Models\ReturnedControlBatchRow;
use App\Models\ReturnedControlNumber;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReturnedControlBatchApplyItem>
 */
class ReturnedControlBatchApplyItemFactory extends Factory
{
    protected $model = ReturnedControlBatchApplyItem::class;

    public function definition(): array
    {
        return [
            'apply_run_id' => ReturnedControlBatchApplyRun::factory(),
            'batch_id' => ReturnedControlBatch::factory(),
            'batch_row_id' => ReturnedControlBatchRow::factory(),
            'outcome' => ReturnedControlBatchApplyOutcome::Applied,
            'reason_code' => 'issued',
            'outcome_message' => 'Assigned control number and preserved verified COGS synthetic specimen.',
            'returned_control_number_id' => ReturnedControlNumber::factory(),
            'cogs_certificate_id' => CogsCertificate::factory(),
            'details' => [],
            'processed_at' => CarbonImmutable::now('UTC'),
        ];
    }

    public function conflicted(): static
    {
        return $this->state(fn (): array => [
            'outcome' => ReturnedControlBatchApplyOutcome::Conflicted,
            'reason_code' => 'eligibility_blocked',
            'outcome_message' => 'Row conflicted with live eligibility or uniqueness checks.',
            'returned_control_number_id' => null,
            'cogs_certificate_id' => null,
        ]);
    }

    public function failed(): static
    {
        return $this->state(fn (): array => [
            'outcome' => ReturnedControlBatchApplyOutcome::Failed,
            'reason_code' => 'artifact_storage_failed',
            'outcome_message' => 'Private certificate PDF storage failed.',
            'returned_control_number_id' => null,
            'cogs_certificate_id' => null,
        ]);
    }
}
