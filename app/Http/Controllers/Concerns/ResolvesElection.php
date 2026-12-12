<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Election;
use App\Models\ElectionCandidate;
use App\Models\ElectionPosition;
use App\Models\ElectionVoterRollEntry;
use App\Models\ElectionVoterRollVersion;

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

    private function findVoterRollVersionForElectionOrFail(Election $election, string $version): ElectionVoterRollVersion
    {
        $versionId = filter_var($version, FILTER_VALIDATE_INT);

        if ($versionId === false || $versionId <= 0) {
            abort(404);
        }

        return ElectionVoterRollVersion::query()
            ->where('election_id', $election->id)
            ->findOrFail($versionId);
    }

    private function findVoterRollEntryForVersionOrFail(
        Election $election,
        ElectionVoterRollVersion $version,
        string $entry,
    ): ElectionVoterRollEntry {
        $entryId = filter_var($entry, FILTER_VALIDATE_INT);

        if ($entryId === false || $entryId <= 0) {
            abort(404);
        }

        return ElectionVoterRollEntry::query()
            ->where('election_id', $election->id)
            ->where('election_voter_roll_version_id', $version->id)
            ->findOrFail($entryId);
    }
}
