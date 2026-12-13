<?php

namespace App\Actions\LegacyStaging;

use App\Models\Member;
use Illuminate\Validation\ValidationException;

class BlockExistingAccountMergeUntilGate05
{
    public function execute(int $primaryMemberId, int $secondaryMemberId): never
    {
        if ($primaryMemberId === $secondaryMemberId) {
            throw ValidationException::withMessages([
                'merge' => 'Select two distinct Member records. Existing-account merges remain held until GATE-05.',
            ]);
        }

        $primaryExists = Member::query()->whereKey($primaryMemberId)->exists();
        $secondaryExists = Member::query()->whereKey($secondaryMemberId)->exists();

        if (! $primaryExists || ! $secondaryExists) {
            throw ValidationException::withMessages([
                'merge' => 'One or more referenced Member records do not exist. Existing-account merges remain held until GATE-05.',
            ]);
        }

        throw ValidationException::withMessages([
            'merge' => 'Merging existing Member accounts is unavailable and held until GATE-05 authority is granted. Keep both Member records separate with attributable source references; no records, sign-in accounts, or financial postings were modified.',
        ]);
    }
}
