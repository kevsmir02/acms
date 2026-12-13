<?php

namespace App\Support\Elections;

use App\Enums\ElectionVotingStatus;
use App\Models\Election;
use Illuminate\Auth\Access\AuthorizationException;

class ElectionSyntheticBallotRehearsalGuard
{
    public function __construct(
        private readonly ElectionLiveVotingGuard $liveVotingGuard,
    ) {}

    public function isEnvironmentRehearsalEnabled(): bool
    {
        if ($this->liveVotingGuard->isLiveVotingEnabled()) {
            return false;
        }

        if (! (bool) config('acms.elections.synthetic_ballot_rehearsal_enabled', false)) {
            return false;
        }

        $allowedEnvironments = array_values(array_filter(
            (array) config('acms.elections.synthetic_ballot_allowed_environments', ['local', 'testing']),
            static fn (mixed $env): bool => is_string($env) && trim($env) !== '',
        ));

        return in_array(app()->environment(), $allowedEnvironments, true);
    }

    public function allowsSyntheticRehearsalForElection(Election $election): bool
    {
        return $this->isEnvironmentRehearsalEnabled()
            && $election->is_synthetic_rehearsal
            && $election->getRawOriginal('voting_status') === ElectionVotingStatus::Disabled->value;
    }

    public function assertCanConfirmSyntheticBallot(Election $election): void
    {
        if (! $this->isEnvironmentRehearsalEnabled()) {
            throw new AuthorizationException(
                'Private ballot confirmation is unavailable. Live voting remains disabled under GATE-01 and synthetic ballot rehearsal is not enabled in this environment.',
            );
        }

        if (
            ! $election->is_synthetic_rehearsal
            || $election->getRawOriginal('voting_status') !== ElectionVotingStatus::Disabled->value
        ) {
            throw new AuthorizationException(
                'Ballot confirmation is restricted to isolated synthetic rehearsal elections while live voting remains disabled under GATE-01.',
            );
        }
    }
}
