<?php

namespace App\Actions\Elections;

use App\Enums\ElectionPreparationStatus;
use App\Enums\ElectionSetupEventType;
use App\Enums\ElectionVotingStatus;
use App\Models\Election;
use App\Models\User;
use App\Support\Elections\ElectionAuditRecorder;
use App\Support\Elections\ElectionSyntheticBallotRehearsalGuard;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateElection
{
    public function __construct(
        private readonly ElectionAuditRecorder $auditRecorder,
        private readonly ElectionSyntheticBallotRehearsalGuard $rehearsalGuard,
    ) {}

    public function execute(
        User $actor,
        string $electionCode,
        string $title,
        ?string $scopeLabel,
        string $authoritySource,
        string $authorityReference,
        CarbonImmutable $votingOpensAt,
        CarbonImmutable $votingClosesAt,
        ?string $setupNotes = null,
        int $ballotMinSelections = 1,
        int $ballotMaxSelections = 15,
        bool $isSyntheticRehearsal = false,
    ): Election {
        if ($isSyntheticRehearsal && ! $this->rehearsalGuard->isEnvironmentRehearsalEnabled()) {
            throw new AuthorizationException(
                'Isolated synthetic ballot rehearsal cannot be enabled outside a permitted non-production rehearsal environment.',
            );
        }

        if ($ballotMaxSelections < 1 || $ballotMaxSelections > 100 || $ballotMinSelections < 0 || $ballotMinSelections > $ballotMaxSelections) {
            throw ValidationException::withMessages([
                'ballot_min_selections' => 'Ballot selection limits must satisfy 0 <= minimum <= maximum <= 100.',
            ]);
        }
        $normalizedCode = trim($electionCode);
        $normalizedTitle = trim($title);
        $normalizedScope = $scopeLabel !== null && trim($scopeLabel) !== '' ? trim($scopeLabel) : null;
        $normalizedSource = trim($authoritySource);
        $normalizedRef = trim($authorityReference);
        $normalizedNotes = $setupNotes !== null && trim($setupNotes) !== '' ? trim($setupNotes) : null;

        if (! $votingClosesAt->greaterThan($votingOpensAt)) {
            throw ValidationException::withMessages([
                'voting_closes_at' => 'Voting close time must be later than the voting open time.',
            ]);
        }

        return DB::transaction(function () use (
            $actor,
            $normalizedCode,
            $normalizedTitle,
            $normalizedScope,
            $normalizedSource,
            $normalizedRef,
            $normalizedNotes,
            $votingOpensAt,
            $votingClosesAt,
            $ballotMinSelections,
            $ballotMaxSelections,
            $isSyntheticRehearsal,
        ): Election {
            if (Election::existsWithCanonicalCode($normalizedCode)) {
                throw ValidationException::withMessages([
                    'election_code' => 'An election with this election code already exists.',
                ]);
            }

            $occurredAt = CarbonImmutable::now('UTC');

            $election = Election::query()->create([
                'election_code' => $normalizedCode,
                'title' => $normalizedTitle,
                'scope_label' => $normalizedScope,
                'authority_source' => $normalizedSource,
                'authority_reference' => $normalizedRef,
                'setup_notes' => $normalizedNotes,
                'voting_opens_at' => $votingOpensAt->utc(),
                'voting_closes_at' => $votingClosesAt->utc(),
                'preparation_status' => ElectionPreparationStatus::Draft,
                'voting_status' => ElectionVotingStatus::Disabled,
                'is_synthetic_rehearsal' => $isSyntheticRehearsal,
                'ballot_min_selections' => $ballotMinSelections,
                'ballot_max_selections' => $ballotMaxSelections,
                'prepared_at' => null,
                'prepared_by_user_id' => null,
                'created_by_user_id' => $actor->id,
                'updated_by_user_id' => $actor->id,
            ]);

            $this->auditRecorder->record(
                election: $election,
                actor: $actor,
                eventType: ElectionSetupEventType::ElectionCreated,
                subjectType: 'election',
                subjectId: $election->id,
                authorityReference: $normalizedRef,
                changeReason: null,
                beforeSnapshot: null,
                afterSnapshot: $this->auditRecorder->electionSnapshot($election),
                occurredAt: $occurredAt,
            );

            return $election;
        });
    }
}
