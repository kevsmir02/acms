<?php

namespace App\Actions\Elections;

use App\Enums\ElectionSetupEventType;
use App\Models\Election;
use App\Models\ElectionPosition;
use App\Models\User;
use App\Support\Elections\ElectionAuditRecorder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AddElectionPosition
{
    public function __construct(
        private readonly ElectionAuditRecorder $auditRecorder,
    ) {}

    public function execute(
        User $actor,
        Election $election,
        string $title,
        int $seatCount,
        int $sortOrder,
        string $authorityReference,
    ): ElectionPosition {
        $normalizedTitle = trim($title);
        $normalizedRef = trim($authorityReference);

        return DB::transaction(function () use (
            $actor,
            $election,
            $normalizedTitle,
            $seatCount,
            $sortOrder,
            $normalizedRef,
        ): ElectionPosition {
            /** @var Election $lockedElection */
            $lockedElection = Election::query()
                ->whereKey($election->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedElection->isDraft()) {
                throw ValidationException::withMessages([
                    'election' => 'Return this election to draft with an authority reference before adding positions.',
                ]);
            }

            if (ElectionPosition::existsActiveWithCanonicalTitle($lockedElection->id, $normalizedTitle)) {
                throw ValidationException::withMessages([
                    'title' => 'An active position with this title already exists in this election.',
                ]);
            }

            $position = ElectionPosition::query()->create([
                'election_id' => $lockedElection->id,
                'title' => $normalizedTitle,
                'seat_count' => $seatCount,
                'sort_order' => $sortOrder,
                'authority_reference' => $normalizedRef,
                'is_active' => true,
                'deactivated_at' => null,
                'created_by_user_id' => $actor->id,
                'updated_by_user_id' => $actor->id,
            ]);

            $this->auditRecorder->record(
                election: $lockedElection,
                actor: $actor,
                eventType: ElectionSetupEventType::PositionAdded,
                subjectType: 'position',
                subjectId: $position->id,
                authorityReference: $normalizedRef,
                changeReason: null,
                beforeSnapshot: null,
                afterSnapshot: $this->auditRecorder->positionSnapshot($position),
            );

            return $position;
        });
    }
}
