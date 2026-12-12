<?php

namespace App\Actions\Elections;

use App\Enums\ElectionCandidateStatus;
use App\Enums\ElectionSetupEventType;
use App\Models\Election;
use App\Models\ElectionCandidate;
use App\Models\User;
use App\Support\Elections\ElectionAuditRecorder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WithdrawElectionCandidate
{
    public function __construct(
        private readonly ElectionAuditRecorder $auditRecorder,
    ) {}

    public function execute(
        User $actor,
        Election $election,
        ElectionCandidate $candidate,
        string $authorityReference,
        string $changeReason,
    ): ElectionCandidate {
        $normalizedRef = trim($authorityReference);
        $normalizedReason = trim($changeReason);

        return DB::transaction(function () use (
            $actor,
            $election,
            $candidate,
            $normalizedRef,
            $normalizedReason,
        ): ElectionCandidate {
            /** @var Election $lockedElection */
            $lockedElection = Election::query()
                ->whereKey($election->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedElection->isDraft()) {
                throw ValidationException::withMessages([
                    'election' => 'Return this election to draft with an authority reference before withdrawing candidates.',
                ]);
            }

            /** @var ElectionCandidate|null $lockedCandidate */
            $lockedCandidate = ElectionCandidate::query()
                ->where('election_id', $lockedElection->id)
                ->whereKey($candidate->id)
                ->lockForUpdate()
                ->first();

            if ($lockedCandidate === null) {
                throw ValidationException::withMessages([
                    'candidate' => 'Selected candidate does not belong to this election.',
                ]);
            }

            if (! $lockedCandidate->isActive()) {
                throw ValidationException::withMessages([
                    'candidate' => 'Only active candidates on the approved slate can be withdrawn.',
                ]);
            }

            $beforeSnapshot = $this->auditRecorder->candidateSnapshot($lockedCandidate);
            $occurredAt = CarbonImmutable::now('UTC');

            $lockedCandidate->fill([
                'status' => ElectionCandidateStatus::Withdrawn,
                'status_changed_at' => $occurredAt,
                'status_change_reason' => $normalizedReason,
                'status_change_authority_reference' => $normalizedRef,
                'updated_by_user_id' => $actor->id,
            ]);
            $lockedCandidate->save();

            $this->auditRecorder->record(
                election: $lockedElection,
                actor: $actor,
                eventType: ElectionSetupEventType::CandidateWithdrawn,
                subjectType: 'candidate',
                subjectId: $lockedCandidate->id,
                authorityReference: $normalizedRef,
                changeReason: $normalizedReason,
                beforeSnapshot: $beforeSnapshot,
                afterSnapshot: $this->auditRecorder->candidateSnapshot($lockedCandidate),
                occurredAt: $occurredAt,
            );

            return $lockedCandidate;
        });
    }
}
