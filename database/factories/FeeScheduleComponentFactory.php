<?php

namespace Database\Factories;

use App\Enums\FeeScheduleComponentType;
use App\Models\FeeSchedule;
use App\Models\FeeScheduleComponent;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<FeeScheduleComponent> */
class FeeScheduleComponentFactory extends Factory
{
    protected $model = FeeScheduleComponent::class;

    public function definition(): array
    {
        return [
            'fee_schedule_id' => FeeSchedule::factory(),
            'component_type' => FeeScheduleComponentType::PmaDues,
            'label' => 'PMA Dues',
            'amount' => '1500.00',
            'is_exempt' => false,
            'sort_order' => 0,
        ];
    }
}
