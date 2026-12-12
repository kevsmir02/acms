<?php

namespace App\Actions\Elections;

use App\Enums\ElectionSetupEventType;
use App\Models\Election;
use App\Models\ElectionPosition;
use App\Models\User;
use App\Support\Elections\ElectionAuditRecorder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateElectionPosition
{
    public function __construct(
        private readonly ElectionAuditRecorder $auditRecorder,
    ) {}

    public function execute(
        User $actor,
        Election $election,
        ElectionPosition $position,
        string $title,
        int $seatCount,
        int $sortOrder,
        string $authorityReference,
        string $changeReason,
    ): ElectionPosition {
        $normalizedTitle = trim($title);
        $normalizedRef = trim($authorityReference);
        $normalizedReason = trim($changeReason);

        return DB::transaction(function () use (
            $actor,
            $election,
            $position,
            $normalizedTitle,
            $seatCount,
            $sortOrder,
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
                    'election' => 'Return this election to draft with an authority reference before editing positions.',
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
                    'position' => 'Deactivated positions cannot be edited.',
                ]);
            }

            if (ElectionPosition::existsActiveWithCanonicalTitle($lockedElection->id, $normalizedTitle, $lockedPosition->id)) {
                throw ValidationException::withMessages([
                    'title' => 'Another active position in this election already uses this title.',
                ]);
            }

            $beforeSnapshot = $this->auditRecorder->positionSnapshot($lockedPosition);

            $lockedPosition->fill([
                'title' => $normalizedTitle,
                'seat_count' => $seatCount,
                'sort_order' => $sortOrder,
                'authority_reference' => $normalizedRef,
                'updated_by_user_id' => $actor->id,
            ]);
            $lockedPosition->save();

            $this->auditRecorder->record(
                election: $lockedElection,
                actor: $actor,
                eventType: ElectionSetupEventType::PositionUpdated,
                subjectType: 'position',
                subjectId: $lockedPosition->id,
                authorityReference: $normalizedRef,
                changeReason: $normalizedReason,
                beforeSnapshot: $beforeSnapshot,
                afterSnapshot: $this->auditRecorder->positionSnapshot($lockedPosition),
            );

            return $lockedPosition;
        });
    }
}
