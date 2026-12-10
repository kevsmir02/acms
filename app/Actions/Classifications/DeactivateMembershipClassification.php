<?php

namespace App\Actions\Classifications;

use App\Models\MembershipClassification;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeactivateMembershipClassification
{
    public function execute(MembershipClassification $classification): bool
    {
        return DB::transaction(static function () use ($classification): bool {
            $locked = MembershipClassification::query()
                ->whereKey($classification->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->is_default) {
                throw ValidationException::withMessages([
                    'classification' => sprintf(
                        'The active default classification (%s) cannot be deactivated.',
                        $locked->name,
                    ),
                ]);
            }

            if (! $locked->is_active) {
                return false;
            }

            $locked->is_active = false;
            $locked->save();

            return true;
        });
    }
}
