<?php

namespace App\Actions\Pma;

use App\Enums\ReturnedControlStagingStatus;
use App\Models\ReturnedControlNumber;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RetireReturnedControlNumber
{
    public function execute(
        User $actor,
        ReturnedControlNumber $returnedControl,
        string $retirementReason,
    ): ReturnedControlNumber {
        $normalizedReason = trim($retirementReason);

        if ($normalizedReason === '') {
            throw ValidationException::withMessages([
                'retirement_reason' => 'Provide a reason explaining why this unissued returned control number is being retired.',
            ]);
        }

        return DB::transaction(function () use ($actor, $returnedControl, $normalizedReason): ReturnedControlNumber {
            /** @var ReturnedControlNumber $locked */
            $locked = ReturnedControlNumber::query()
                ->whereKey($returnedControl->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->staging_status === ReturnedControlStagingStatus::Retired) {
                throw ValidationException::withMessages([
                    'returned_control' => 'This returned control number has already been retired.',
                ]);
            }

            if ($locked->cogsCertificate()->exists()) {
                throw ValidationException::withMessages([
                    'returned_control' => 'This returned control number is already assigned to an issued COGS certificate. Use the COGS certificate replacement or withdrawal workflow instead.',
                ]);
            }

            $locked->forceFill([
                'staging_status' => ReturnedControlStagingStatus::Retired,
                'retired_at' => CarbonImmutable::now('UTC'),
                'retired_by_user_id' => $actor->id,
                'retirement_reason' => $normalizedReason,
            ])->save();

            return $locked->fresh(['retiredBy:id,email']) ?? $locked;
        });
    }
}
