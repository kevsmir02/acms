<?php

namespace App\Support\Elections;

use App\Models\ElectionVoterParticipation;

readonly class BallotConfirmationResult
{
    /**
     * @param  list<array{
     *     positionId: string,
     *     positionTitle: string,
     *     sortOrder: int,
     *     candidates: list<array{displayName: string, candidateCode: string|null}>
     * }>  $acceptedSelections
     */
    public function __construct(
        public ElectionVoterParticipation $participation,
        public bool $wasReplay,
        public array $acceptedSelections = [],
    ) {}
}
