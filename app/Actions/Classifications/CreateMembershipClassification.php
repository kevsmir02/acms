<?php

namespace App\Actions\Classifications;

use App\Models\MembershipClassification;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateMembershipClassification
{
    /** @param array{name: string, description: string|null} $attributes */
    public function execute(array $attributes): MembershipClassification
    {
        try {
            return DB::transaction(static function () use ($attributes): MembershipClassification {
                return MembershipClassification::query()->create([
                    'name' => $attributes['name'],
                    'description' => $attributes['description'],
                    'is_active' => true,
                    'is_default' => false,
                ]);
            });
        } catch (QueryException $exception) {
            if ($exception->getCode() === '23505') {
                throw ValidationException::withMessages([
                    'name' => 'A membership classification with this name already exists.',
                ]);
            }

            throw $exception;
        }
    }
}
