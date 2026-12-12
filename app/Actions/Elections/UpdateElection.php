<?php

namespace App\Actions\Elections;

use App\Enums\ElectionSetupEventType;
use App\Models\Election;
use App\Models\User;
use App\Support\Elections\ElectionAuditRecorder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateElection
{
    public function __construct(
        private readonly ElectionAuditRecorder $auditRecorder,
    ) {}

    public function execute(
        User $actor,
        Election $election,
        string $electionCode,
        string $title,
        ?string $scopeLabel,
        string $authoritySource,
        string $authorityReference,
        CarbonImmutable $votingOpensAt,
        CarbonImmutable $votingClosesAt,
        ?string $setupNotes,
        string $changeReason,
    ): Election {
        $normalizedCode = trim($electionCode);
        $normalizedTitle = trim($title);
        $normalizedScope = $scopeLabel !== null && trim($scopeLabel) !== '' ? trim($scopeLabel) : null;
        $normalizedSource = trim($authoritySource);
        $normalizedRef = trim($authorityReference);
        $normalizedNotes = $setupNotes !== null && trim($setupNotes) !== '' ? trim($setupNotes) : null;
        $normalizedReason = trim($changeReason);

        if (! $votingClosesAt->greaterThan($votingOpensAt)) {
            throw ValidationException::withMessages([
                'voting_closes_at' => 'Voting close time must be later than the voting open time.',
            ]);
        }

        return DB::transaction(function () use (
            $actor,
            $election,
            $normalizedCode,
            $normalizedTitle,
            $normalizedScope,
            $normalizedSource,
            $normalizedRef,
            $normalizedNotes,
            $normalizedReason,
            $votingOpensAt,
            $votingClosesAt,
        ): Election {
            /** @var Election $lockedElection */
            $lockedElection = Election::query()
                ->whereKey($election->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedElection->isDraft()) {
                throw ValidationException::withMessages([
                    'election' => 'Return this election to draft with an authority reference before modifying a prepared setup.',
                ]);
            }

            if (Election::existsWithCanonicalCode($normalizedCode, $lockedElection->id)) {
                throw ValidationException::withMessages([
                    'election_code' => 'Another election already uses this election code.',
                ]);
            }

            $beforeSnapshot = $this->auditRecorder->electionSnapshot($lockedElection);

            $lockedElection->fill([
                'election_code' => $normalizedCode,
                'title' => $normalizedTitle,
                'scope_label' => $normalizedScope,
                'authority_source' => $normalizedSource,
                'authority_reference' => $normalizedRef,
                'setup_notes' => $normalizedNotes,
                'voting_opens_at' => $votingOpensAt->utc(),
                'voting_closes_at' => $votingClosesAt->utc(),
                'updated_by_user_id' => $actor->id,
            ]);
            $lockedElection->save();

            $this->auditRecorder->record(
                election: $lockedElection,
                actor: $actor,
                eventType: ElectionSetupEventType::ElectionUpdated,
                subjectType: 'election',
                subjectId: $lockedElection->id,
                authorityReference: $normalizedRef,
                changeReason: $normalizedReason,
                beforeSnapshot: $beforeSnapshot,
                afterSnapshot: $this->auditRecorder->electionSnapshot($lockedElection),
            );

            return $lockedElection;
        });
    }
}
