<?php

namespace App\Actions\Classifications;

use App\Models\MembershipClassification;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateMembershipClassification
{
    /** @param array{name: string, description: string|null} $attributes */
    public function execute(MembershipClassification $classification, array $attributes): MembershipClassification
    {
        try {
            return DB::transaction(static function () use ($classification, $attributes): MembershipClassification {
                $locked = MembershipClassification::query()
                    ->whereKey($classification->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $nameChanged = $locked->name !== $attributes['name'];

                $locked->name = $attributes['name'];
                $locked->description = $attributes['description'];
                $locked->save();

                if ($nameChanged) {
                    DB::table('members')
                        ->where('membership_classification_id', $locked->id)
                        ->update(['membership_classification' => $locked->name]);
                }

                return $locked;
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
