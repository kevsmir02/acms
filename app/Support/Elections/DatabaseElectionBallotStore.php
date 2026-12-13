<?php

namespace App\Support\Elections;

use App\Contracts\Elections\ElectionBallotStore;
use App\Models\Election;
use App\Models\ElectionBallot;
use App\Models\ElectionBallotSelection;
use App\Models\ElectionCandidate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class DatabaseElectionBallotStore implements ElectionBallotStore
{
    /**
     * @param  Collection<int, ElectionCandidate>  $candidates
     */
    public function persistAnonymousBallot(
        Election $election,
        Collection $candidates,
        CarbonImmutable $submittedAt,
    ): ElectionBallot {
        $coarsenedSubmittedAt = $submittedAt->utc()->startOfHour();

        $ballot = ElectionBallot::query()->create([
            'election_id' => $election->id,
            'ballot_uuid' => Str::uuid()->toString(),
            'submitted_at' => $coarsenedSubmittedAt,
            'created_at' => $coarsenedSubmittedAt,
        ]);

        $orderedCandidates = $candidates
            ->sortBy([
                ['election_position_id', 'asc'],
                ['id', 'asc'],
            ])
            ->values();

        foreach ($orderedCandidates as $candidate) {
            ElectionBallotSelection::query()->create([
                'election_id' => $election->id,
                'election_ballot_id' => $ballot->id,
                'election_position_id' => $candidate->election_position_id,
                'election_candidate_id' => $candidate->id,
                'created_at' => $coarsenedSubmittedAt,
            ]);
        }

        return $ballot;
    }
}
