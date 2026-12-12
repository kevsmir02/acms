<?php

namespace App\Actions\Elections;

use App\Enums\ElectionCertificationHoldStatus;
use App\Models\Election;
use App\Models\ElectionCertificationHold;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ResolveElectionCertificationHold
{
    public function execute(
        User $actor,
        Election $election,
        ElectionCertificationHold $hold,
        string $adjudicationAuthorityReference,
        string $adjudicationDisposition,
    ): ElectionCertificationHold {
        $normalizedReference = trim($adjudicationAuthorityReference);
        $normalizedDisposition = trim($adjudicationDisposition);

        if ($normalizedReference === '') {
            throw ValidationException::withMessages([
                'adjudication_authority_reference' => 'Record the external COMELEC adjudication authority reference.',
            ]);
        }

        if ($normalizedDisposition === '') {
            throw ValidationException::withMessages([
                'adjudication_disposition' => 'Record the external adjudication disposition before resolving this hold.',
            ]);
        }

        return DB::transaction(function () use (
            $actor,
            $election,
            $hold,
            $normalizedReference,
            $normalizedDisposition,
        ): ElectionCertificationHold {
            /** @var Election $lockedElection */
            $lockedElection = Election::query()
                ->whereKey($election->id)
                ->lockForUpdate()
                ->firstOrFail();

            /** @var ElectionCertificationHold|null $lockedHold */
            $lockedHold = ElectionCertificationHold::query()
                ->where('election_id', $lockedElection->id)
                ->whereKey($hold->id)
                ->lockForUpdate()
                ->first();

            if (! $lockedHold instanceof ElectionCertificationHold) {
                throw ValidationException::withMessages([
                    'hold' => 'Certification hold was not found for this election.',
                ]);
            }

            if ($lockedHold->isResolved()) {
                throw ValidationException::withMessages([
                    'hold' => 'This certification hold has already been resolved and is immutable.',
                ]);
            }

            $lockedHold->fill([
                'status' => ElectionCertificationHoldStatus::Resolved,
                'resolved_by_user_id' => $actor->id,
                'resolved_at' => CarbonImmutable::now('UTC'),
                'adjudication_authority_reference' => $normalizedReference,
                'adjudication_disposition' => $normalizedDisposition,
            ]);
            $lockedHold->save();

            return $lockedHold;
        });
    }
}
