<?php

namespace App\Actions\Finance;

use App\Enums\FeeScheduleComponentType;
use App\Enums\FeeScheduleKind;
use App\Models\FeeSchedule;
use App\Support\Money\InvalidMoneyAmountException;
use App\Support\Money\Money;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateFeeSchedule
{
    /**
     * @param array{
     *     name: string,
     *     description: string|null,
     *     kind: FeeScheduleKind,
     *     fiscal_year_id: int|null,
     *     membership_classification_id: int|null,
     *     target_designation?: string|null,
     *     exemption_metadata: array{ruleLabel: string|null, notes: string|null, exemptComponents: list<string>}|null,
     *     effective_from?: string|null,
     *     effective_until?: string|null,
     *     evidence_reference?: string|null,
     *     components: list<array{component_type: FeeScheduleComponentType, label: string, amount: Money, is_exempt: bool}>,
     * } $attributes
     */
    public function execute(FeeSchedule $feeSchedule, array $attributes): FeeSchedule
    {
        try {
            $nominalTotal = Money::sum(
                array_map(
                    static fn (array $component): Money => $component['amount'],
                    $attributes['components'],
                ),
            );
        } catch (InvalidMoneyAmountException) {
            throw ValidationException::withMessages([
                'components' => 'The combined schedule total exceeds the maximum supported NUMERIC(12,2) amount.',
            ]);
        }

        try {
            return DB::transaction(static function () use ($feeSchedule, $attributes, $nominalTotal): FeeSchedule {
                $locked = FeeSchedule::query()
                    ->whereKey($feeSchedule->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $locked->fill([
                    'name' => $attributes['name'],
                    'description' => $attributes['description'],
                    'kind' => $attributes['kind'],
                    'fiscal_year_id' => $attributes['fiscal_year_id'],
                    'membership_classification_id' => $attributes['membership_classification_id'],
                    'target_designation' => array_key_exists('target_designation', $attributes)
                        ? $attributes['target_designation']
                        : $locked->target_designation,
                    'nominal_total' => $nominalTotal,
                    'exemption_metadata' => $attributes['exemption_metadata'],
                    'effective_from' => array_key_exists('effective_from', $attributes)
                        ? $attributes['effective_from']
                        : $locked->effective_from?->toDateString(),
                    'effective_until' => array_key_exists('effective_until', $attributes)
                        ? $attributes['effective_until']
                        : $locked->effective_until?->toDateString(),
                    'evidence_reference' => array_key_exists('evidence_reference', $attributes)
                        ? $attributes['evidence_reference']
                        : $locked->evidence_reference,
                ]);
                $locked->save();

                $locked->components()->delete();

                foreach ($attributes['components'] as $index => $component) {
                    $locked->components()->create([
                        'component_type' => $component['component_type'],
                        'label' => $component['label'],
                        'amount' => $component['amount'],
                        'is_exempt' => $component['is_exempt'],
                        'sort_order' => $index,
                    ]);
                }

                return $locked->load(['fiscalYear', 'membershipClassification', 'components']);
            });
        } catch (QueryException $exception) {
            if ($exception->getCode() === '23505') {
                throw ValidationException::withMessages([
                    'name' => 'A fee schedule with this name already exists for the selected fiscal year.',
                ]);
            }

            throw $exception;
        }
    }
}
