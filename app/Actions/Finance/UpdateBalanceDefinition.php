<?php

namespace App\Actions\Finance;

use App\Models\BalanceDefinition;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateBalanceDefinition
{
    /** @param array{title: string, description: string|null} $attributes */
    public function execute(BalanceDefinition $balanceDefinition, array $attributes): BalanceDefinition
    {
        try {
            return DB::transaction(static function () use ($balanceDefinition, $attributes): BalanceDefinition {
                $locked = BalanceDefinition::query()
                    ->whereKey($balanceDefinition->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $locked->title = $attributes['title'];
                $locked->description = $attributes['description'];
                $locked->save();

                return $locked;
            });
        } catch (QueryException $exception) {
            if ($exception->getCode() === '23505') {
                throw ValidationException::withMessages([
                    'title' => 'A balance definition with this title already exists.',
                ]);
            }

            throw $exception;
        }
    }
}
