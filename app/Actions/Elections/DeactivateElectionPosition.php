<?php

namespace App\Actions\Elections;

use App\Enums\ElectionCandidateStatus;
use App\Enums\ElectionSetupEventType;
use App\Models\Election;
use App\Models\ElectionCandidate;
use App\Models\ElectionPosition;
use App\Models\User;
use App\Support\Elections\ElectionAuditRecorder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeactivateElectionPosition
{
    public function __construct(
        private readonly ElectionAuditRecorder $auditRecorder,
    ) {}

    public function execute(
        User $actor,
        Election $election,
        ElectionPosition $position,
        string $authorityReference,
        string $changeReason,
    ): ElectionPosition {
        $normalizedRef = trim($authorityReference);
        $normalizedReason = trim($changeReason);

        return DB::transaction(function () use (
            $actor,
            $election,
            $position,
            $normalizedRef,
            $normalizedReason,
        ): ElectionPosition {
            /** @var Election $lockedElection */
            $lockedElection = Election::query()
                ->whereKey($election->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedElection->isDraft()) {
                throw ValidationException::withMessages([
                    'election' => 'Return this election to draft with an authority reference before deactivating positions.',
                ]);
            }

            /** @var ElectionPosition|null $lockedPosition */
            $lockedPosition = ElectionPosition::query()
                ->where('election_id', $lockedElection->id)
                ->whereKey($position->id)
                ->lockForUpdate()
                ->first();

            if ($lockedPosition === null) {
                throw ValidationException::withMessages([
                    'position' => 'Selected position does not belong to this election.',
                ]);
            }

            if (! $lockedPosition->is_active) {
                throw ValidationException::withMessages([
                    'position' => 'This position is already deactivated.',
                ]);
            }

            $hasActiveCandidates = ElectionCandidate::query()
                ->where('election_id', $lockedElection->id)
                ->where('election_position_id', $lockedPosition->id)
                ->where('status', ElectionCandidateStatus::Active->value)
                ->exists();

            if ($hasActiveCandidates) {
                throw ValidationException::withMessages([
                    'position' => 'Withdraw active candidates from this position before deactivating it.',
                ]);
            }

            $beforeSnapshot = $this->auditRecorder->positionSnapshot($lockedPosition);
            $occurredAt = CarbonImmutable::now('UTC');

            $lockedPosition->fill([
                'is_active' => false,
                'deactivated_at' => $occurredAt,
                'updated_by_user_id' => $actor->id,
            ]);
            $lockedPosition->save();

            $this->auditRecorder->record(
                election: $lockedElection,
                actor: $actor,
                eventType: ElectionSetupEventType::PositionDeactivated,
                subjectType: 'position',
                subjectId: $lockedPosition->id,
                authorityReference: $normalizedRef,
                changeReason: $normalizedReason,
                beforeSnapshot: $beforeSnapshot,
                afterSnapshot: $this->auditRecorder->positionSnapshot($lockedPosition),
                occurredAt: $occurredAt,
            );

            return $lockedPosition;
        });
    }
}
