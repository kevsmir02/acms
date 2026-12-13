<?php

namespace App\Actions\Elections;

use App\Enums\ElectionCandidateStatus;
use App\Enums\ElectionPreparationStatus;
use App\Enums\ElectionSetupEventType;
use App\Enums\ElectionVotingStatus;
use App\Models\Election;
use App\Models\ElectionCandidate;
use App\Models\ElectionPosition;
use App\Models\User;
use App\Support\Elections\ElectionAuditRecorder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PrepareElection
{
    public function __construct(
        private readonly ElectionAuditRecorder $auditRecorder,
    ) {}

    public function execute(User $actor, Election $election): Election
    {
        return DB::transaction(function () use ($actor, $election): Election {
            /** @var Election $lockedElection */
            $lockedElection = Election::query()
                ->whereKey($election->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedElection->isDraft()) {
                throw ValidationException::withMessages([
                    'preparation' => 'This election is already marked as prepared.',
                ]);
            }

            if (! $lockedElection->voting_closes_at->greaterThan($lockedElection->voting_opens_at)) {
                throw ValidationException::withMessages([
                    'preparation' => 'Set a valid voting window where the closing time is after the opening time.',
                ]);
            }

            $activePositions = ElectionPosition::query()
                ->where('election_id', $lockedElection->id)
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get();

            if ($activePositions->isEmpty()) {
                throw ValidationException::withMessages([
                    'preparation' => 'Add at least one approved position before marking preparation complete.',
                ]);
            }

            $activeCandidateCounts = ElectionCandidate::query()
                ->where('election_id', $lockedElection->id)
                ->where('status', ElectionCandidateStatus::Active->value)
                ->selectRaw('election_position_id, COUNT(*) as candidate_count')
                ->groupBy('election_position_id')
                ->pluck('candidate_count', 'election_position_id');

            $positionsMissingCandidates = [];

            foreach ($activePositions as $position) {
                $count = (int) ($activeCandidateCounts[$position->id] ?? 0);

                if ($count < 1) {
                    $positionsMissingCandidates[] = $position->title;
                }
            }

            if ($positionsMissingCandidates !== []) {
                throw ValidationException::withMessages([
                    'preparation' => sprintf(
                        'Every active position requires at least one active approved candidate before preparation is complete. Missing candidates for: %s.',
                        implode(', ', $positionsMissingCandidates),
                    ),
                ]);
            }

            $beforeSnapshot = $this->auditRecorder->electionSnapshot($lockedElection);
            $occurredAt = CarbonImmutable::now('UTC');

            $lockedElection->fill([
                'preparation_status' => ElectionPreparationStatus::Prepared,
                'voting_status' => ElectionVotingStatus::Disabled,
                'prepared_at' => $occurredAt,
                'prepared_by_user_id' => $actor->id,
                'updated_by_user_id' => $actor->id,
            ]);
            $lockedElection->save();

            $this->auditRecorder->record(
                election: $lockedElection,
                actor: $actor,
                eventType: ElectionSetupEventType::PreparationCompleted,
                subjectType: 'election',
                subjectId: $lockedElection->id,
                authorityReference: $lockedElection->authority_reference,
                changeReason: null,
                beforeSnapshot: $beforeSnapshot,
                afterSnapshot: $this->auditRecorder->electionSnapshot($lockedElection),
                occurredAt: $occurredAt,
            );

            return $lockedElection;
        });
    }
}
