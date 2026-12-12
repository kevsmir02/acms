<?php

namespace App\Support\Elections;

use App\Models\ElectionVoterParticipation;

readonly class BallotConfirmationResult
{
    public function __construct(
        public ElectionVoterParticipation $participation,
        public bool $wasReplay,
    ) {}
}
