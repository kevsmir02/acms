<?php

namespace App\Actions\Finance;

use App\Models\BalanceDefinition;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateBalanceDefinition
{
    /** @param array{title: string, description: string|null} $attributes */
    public function execute(array $attributes): BalanceDefinition
    {
        try {
            return DB::transaction(static function () use ($attributes): BalanceDefinition {
                return BalanceDefinition::query()->create([
                    'title' => $attributes['title'],
                    'description' => $attributes['description'],
                    'is_active' => true,
                    'deactivated_at' => null,
                ]);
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
