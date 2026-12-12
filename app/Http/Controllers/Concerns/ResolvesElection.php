<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Election;
use App\Models\ElectionCandidate;
use App\Models\ElectionPosition;

trait ResolvesElection
{
    private function findElectionOrFail(string $election): Election
    {
        $electionId = filter_var($election, FILTER_VALIDATE_INT);

        if ($electionId === false || $electionId <= 0) {
            abort(404);
        }

        return Election::query()->findOrFail($electionId);
    }

    private function findPositionForElectionOrFail(Election $election, string $position): ElectionPosition
    {
        $positionId = filter_var($position, FILTER_VALIDATE_INT);

        if ($positionId === false || $positionId <= 0) {
            abort(404);
        }

        return ElectionPosition::query()
            ->where('election_id', $election->id)
            ->findOrFail($positionId);
    }

    private function findCandidateForElectionOrFail(Election $election, string $candidate): ElectionCandidate
    {
        $candidateId = filter_var($candidate, FILTER_VALIDATE_INT);

        if ($candidateId === false || $candidateId <= 0) {
            abort(404);
        }

        return ElectionCandidate::query()
            ->where('election_id', $election->id)
            ->findOrFail($candidateId);
    }
}
