<?php

namespace App\Actions\LegacyStaging;

use App\Enums\LegacyDiscrepancyClassification;
use App\Enums\LegacyDiscrepancyDispositionStatus;
use App\Models\LegacyDiscrepancyDisposition;
use App\Models\LegacyReconciliationDiscrepancy;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecordLegacyDiscrepancyDisposition
{
    public function execute(
        User $actor,
        LegacyReconciliationDiscrepancy $discrepancy,
        LegacyDiscrepancyClassification $classification,
        LegacyDiscrepancyDispositionStatus $dispositionStatus,
        string $rationale,
        ?string $externalAuthorityReference = null,
    ): LegacyDiscrepancyDisposition {
        $normalizedRationale = trim($rationale);
        $normalizedReference = $externalAuthorityReference !== null && trim($externalAuthorityReference) !== ''
            ? trim($externalAuthorityReference)
            : null;

        if ($classification === LegacyDiscrepancyClassification::Unclassified) {
            throw ValidationException::withMessages([
                'classification' => 'Select an explicit Q25 classification (source_gap or conversion_defect).',
            ]);
        }

        if (
            $classification === LegacyDiscrepancyClassification::ConversionDefect
            && $dispositionStatus === LegacyDiscrepancyDispositionStatus::AcceptedSourceGap
        ) {
            throw ValidationException::withMessages([
                'disposition_status' => 'A conversion_defect cannot be disposed as accepted_source_gap (Q25 requires resolving rewrite or staging defects rather than accepting them as historical source gaps).',
            ]);
        }

        if ($normalizedRationale === '') {
            throw ValidationException::withMessages([
                'rationale' => 'Provide a rationale explaining this disposition decision.',
            ]);
        }

        return DB::transaction(function () use (
            $actor,
            $discrepancy,
            $classification,
            $dispositionStatus,
            $normalizedRationale,
            $normalizedReference,
        ): LegacyDiscrepancyDisposition {
            /** @var LegacyReconciliationDiscrepancy $locked */
            $locked = LegacyReconciliationDiscrepancy::query()
                ->whereKey($discrepancy->id)
                ->lockForUpdate()
                ->firstOrFail();

            $previousClassification = $locked->classification;
            $previousStatus = $locked->disposition_status;
            $occurredAt = CarbonImmutable::now('UTC');

            $locked->classification = $classification;
            $locked->disposition_status = $dispositionStatus;
            $locked->save();

            return LegacyDiscrepancyDisposition::query()->create([
                'discrepancy_id' => $locked->id,
                'actor_user_id' => $actor->id,
                'occurred_at' => $occurredAt,
                'previous_classification' => $previousClassification,
                'new_classification' => $classification,
                'previous_status' => $previousStatus,
                'new_status' => $dispositionStatus,
                'rationale' => $normalizedRationale,
                'external_authority_reference' => $normalizedReference,
            ]);
        });
    }
}
