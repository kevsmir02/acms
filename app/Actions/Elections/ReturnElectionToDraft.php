<?php

namespace App\Actions\Elections;

use App\Enums\ElectionPreparationStatus;
use App\Enums\ElectionSetupEventType;
use App\Enums\ElectionVotingStatus;
use App\Models\Election;
use App\Models\User;
use App\Support\Elections\ElectionAuditRecorder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReturnElectionToDraft
{
    public function __construct(
        private readonly ElectionAuditRecorder $auditRecorder,
    ) {}

    public function execute(
        User $actor,
        Election $election,
        string $authorityReference,
        string $changeReason,
    ): Election {
        $normalizedRef = trim($authorityReference);
        $normalizedReason = trim($changeReason);

        return DB::transaction(function () use (
            $actor,
            $election,
            $normalizedRef,
            $normalizedReason,
        ): Election {
            /** @var Election $lockedElection */
            $lockedElection = Election::query()
                ->whereKey($election->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedElection->isPrepared()) {
                throw ValidationException::withMessages([
                    'election' => 'Only a prepared election can be returned to draft.',
                ]);
            }

            $beforeSnapshot = $this->auditRecorder->electionSnapshot($lockedElection);
            $occurredAt = CarbonImmutable::now('UTC');

            $lockedElection->fill([
                'preparation_status' => ElectionPreparationStatus::Draft,
                'voting_status' => ElectionVotingStatus::Disabled,
                'prepared_at' => null,
                'prepared_by_user_id' => null,
                'updated_by_user_id' => $actor->id,
            ]);
            $lockedElection->save();

            $this->auditRecorder->record(
                election: $lockedElection,
                actor: $actor,
                eventType: ElectionSetupEventType::ReturnedToDraft,
                subjectType: 'election',
                subjectId: $lockedElection->id,
                authorityReference: $normalizedRef,
                changeReason: $normalizedReason,
                beforeSnapshot: $beforeSnapshot,
                afterSnapshot: $this->auditRecorder->electionSnapshot($lockedElection),
                occurredAt: $occurredAt,
            );

            return $lockedElection;
        });
    }
}
