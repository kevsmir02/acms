<?php

namespace App\Actions\Elections;

use App\Enums\ElectionCertificationHoldStatus;
use App\Enums\ElectionCertificationHoldType;
use App\Models\Election;
use App\Models\ElectionCertificationHold;
use App\Models\ElectionPosition;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OpenElectionCertificationHold
{
    public function execute(
        User $actor,
        Election $election,
        ElectionCertificationHoldType $holdType,
        ?int $positionId,
        string $title,
        string $summary,
        string $authorityReference,
    ): ElectionCertificationHold {
        $normalizedTitle = trim($title);
        $normalizedSummary = trim($summary);
        $normalizedAuthorityReference = trim($authorityReference);

        if ($normalizedTitle === '') {
            throw ValidationException::withMessages([
                'title' => 'Provide a concise title for this certification hold.',
            ]);
        }

        if ($normalizedSummary === '') {
            throw ValidationException::withMessages([
                'summary' => 'Describe the tie, protest, or recount basis for this hold.',
            ]);
        }

        if ($normalizedAuthorityReference === '') {
            throw ValidationException::withMessages([
                'authority_reference' => 'Record the COMELEC docket or authority reference for this hold.',
            ]);
        }

        return DB::transaction(function () use (
            $actor,
            $election,
            $holdType,
            $positionId,
            $normalizedTitle,
            $normalizedSummary,
            $normalizedAuthorityReference,
        ): ElectionCertificationHold {
            /** @var Election $lockedElection */
            $lockedElection = Election::query()
                ->whereKey($election->id)
                ->lockForUpdate()
                ->firstOrFail();

            $validatedPositionId = null;

            if ($positionId !== null) {
                $positionExists = ElectionPosition::query()
                    ->where('election_id', $lockedElection->id)
                    ->whereKey($positionId)
                    ->exists();

                if (! $positionExists) {
                    throw ValidationException::withMessages([
                        'election_position_id' => 'Selected position does not belong to this election.',
                    ]);
                }

                $validatedPositionId = $positionId;
            } elseif ($holdType === ElectionCertificationHoldType::UnresolvedTie) {
                throw ValidationException::withMessages([
                    'election_position_id' => 'Select the tied position for an unresolved seat-boundary tie hold.',
                ]);
            }

            $occurredAt = CarbonImmutable::now('UTC');

            return ElectionCertificationHold::query()->create([
                'election_id' => $lockedElection->id,
                'election_position_id' => $validatedPositionId,
                'hold_type' => $holdType,
                'status' => ElectionCertificationHoldStatus::Open,
                'title' => $normalizedTitle,
                'summary' => $normalizedSummary,
                'authority_reference' => $normalizedAuthorityReference,
                'opened_by_user_id' => $actor->id,
                'opened_at' => $occurredAt,
            ]);
        });
    }
}
