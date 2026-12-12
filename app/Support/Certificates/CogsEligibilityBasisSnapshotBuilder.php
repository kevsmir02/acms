<?php

namespace App\Support\Certificates;

use App\Models\ReturnedControlNumber;

class CogsEligibilityBasisSnapshotBuilder
{
    /** @return array<string, mixed> */
    public static function build(
        CogsEligibilityEvaluation $evaluation,
        ?ReturnedControlNumber $returnedControl = null,
    ): array {
        $latestPrc = $evaluation->latestPrcVerification;

        $snapshot = [
            'evaluated_at_utc' => $evaluation->evaluatedAtUtc->utc()->toIso8601String(),
            'evaluation_date_manila' => $evaluation->evaluationDateManila,
            'overall_status' => $evaluation->overallStatus->value,
            'is_eligible' => $evaluation->isEligible(),
            'member_id' => $evaluation->member->id,
            'member_standing' => $evaluation->member->standing->value,
            'member_classification' => $evaluation->member->membershipClassificationLabel(),
            'fiscal_year_id' => $evaluation->fiscalYear->id,
            'fiscal_year_label' => $evaluation->fiscalYear->label,
            'findings' => array_map(
                static fn (CogsEligibilityFinding $finding): array => [
                    'code' => $finding->code->value,
                    'state' => $finding->state->value,
                    'reason_code' => $finding->reasonCode,
                    'summary' => $finding->staffSummary,
                    'attribution' => $finding->attribution,
                ],
                $evaluation->orderedFindings(),
            ),
            'latest_prc_verification' => $latestPrc !== null ? [
                'id' => $latestPrc->id,
                'verification_status' => $latestPrc->verification_status->value,
                'verified_prc_number' => $latestPrc->verified_prc_number,
                'verified_expiry_date' => $latestPrc->verified_expiry_date?->toDateString(),
                'evidence_source' => $latestPrc->evidence_source,
                'external_evidence_reference' => $latestPrc->external_evidence_reference,
                'verified_by_user_id' => $latestPrc->verified_by_user_id,
                'verified_at_utc' => $latestPrc->verified_at->utc()->toIso8601String(),
            ] : null,
        ];

        if ($returnedControl !== null) {
            $snapshot['returned_control'] = [
                'id' => $returnedControl->id,
                'control_number_literal' => $returnedControl->control_number_literal,
                'control_number_normalized' => $returnedControl->control_number_normalized,
                'return_source' => $returnedControl->return_source,
                'remittance_linkage_mode' => $returnedControl->remittance_linkage_mode->value,
                'pma_remittance_filing_id' => $returnedControl->pma_remittance_filing_id,
                'cogs_control_number_request_id' => $returnedControl->cogs_control_number_request_id,
                'cogs_control_number_request_link_id' => $returnedControl->cogs_control_number_request_link_id,
                'no_remittance_reason' => $returnedControl->no_remittance_reason?->value,
                'encoded_by_user_id' => $returnedControl->encoded_by_user_id,
                'encoded_at_utc' => $returnedControl->encoded_at->utc()->toIso8601String(),
                'external_return_date' => $returnedControl->external_return_date?->toDateString(),
                'external_issuance_date' => $returnedControl->external_issuance_date?->toDateString(),
            ];
        }

        return $snapshot;
    }
}
