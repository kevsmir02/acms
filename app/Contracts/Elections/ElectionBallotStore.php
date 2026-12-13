<?php

namespace App\Contracts\Elections;

use App\Models\Election;
use App\Models\ElectionBallot;
use App\Models\ElectionCandidate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

interface ElectionBallotStore
{
    /**
     * @param  Collection<int, ElectionCandidate>  $candidates
     */
    public function persistAnonymousBallot(
        Election $election,
        Collection $candidates,
        CarbonImmutable $submittedAt,
    ): ElectionBallot;
}
