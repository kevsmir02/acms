<?php

namespace App\Actions\Elections;

use App\Enums\ElectionSetupEventType;
use App\Models\Election;
use App\Models\User;
use App\Support\Elections\ElectionAuditRecorder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateElectionInterimCountsAuthorization
{
    public function __construct(
        private readonly ElectionAuditRecorder $auditRecorder,
    ) {}

    public function execute(
        User $actor,
        Election $election,
        bool $authorized,
        string $authorityReference,
        string $changeReason,
    ): Election {
        $normalizedRef = trim($authorityReference);
        $normalizedReason = trim($changeReason);

        if ($normalizedRef === '') {
            throw ValidationException::withMessages([
                'authority_reference' => 'Enter the authorizing COMELEC or board reference for this interim counts decision.',
            ]);
        }

        if ($normalizedReason === '') {
            throw ValidationException::withMessages([
                'change_reason' => 'Enter the reason for changing interim aggregate counts authorization.',
            ]);
        }

        return DB::transaction(function () use (
            $actor,
            $election,
            $authorized,
            $normalizedRef,
            $normalizedReason,
        ): Election {
            /** @var Election $locked */
            $locked = Election::query()
                ->whereKey($election->id)
                ->lockForUpdate()
                ->firstOrFail();

            $beforeSnapshot = [
                'interim_counts_authorized' => $locked->interim_counts_authorized,
                'interim_counts_authority_reference' => $locked->interim_counts_authority_reference,
            ];

            $locked->forceFill([
                'interim_counts_authorized' => $authorized,
                'interim_counts_authority_reference' => $authorized ? $normalizedRef : null,
                'updated_by_user_id' => $actor->id,
            ])->save();

            $afterSnapshot = [
                'interim_counts_authorized' => $locked->interim_counts_authorized,
                'interim_counts_authority_reference' => $locked->interim_counts_authority_reference,
            ];

            $this->auditRecorder->record(
                election: $locked,
                actor: $actor,
                eventType: ElectionSetupEventType::ElectionUpdated,
                subjectType: 'election',
                subjectId: $locked->id,
                authorityReference: $normalizedRef,
                changeReason: $normalizedReason,
                beforeSnapshot: $beforeSnapshot,
                afterSnapshot: $afterSnapshot,
            );

            return $locked->fresh() ?? $locked;
        });
    }
}
