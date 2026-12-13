<?php

namespace App\Http\Presenters;

use App\Enums\FeeScheduleComponentType;
use App\Enums\PmaFilingEvidenceMode;
use App\Enums\PmaFilingKind;
use App\Enums\PmaRemittanceCoverageStatus;
use App\Models\CogsControlNumberRequestLink;
use App\Models\ConfirmedPaymentTransfer;
use App\Models\Obligation;
use App\Models\PmaRemittanceFiling;
use App\Models\PmaRemittanceFilingCoverage;
use App\Models\PmaRemittanceFilingCoverageTransfer;

class PmaRemittanceFilingPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function summaryRow(PmaRemittanceFiling $filing): array
    {
        return [
            'id' => (string) $filing->id,
            'reportReference' => $filing->report_reference,
            'filingKind' => $filing->filing_kind->value,
            'filingKindLabel' => $filing->filing_kind->label(),
            'amendsFilingId' => $filing->amends_filing_id !== null ? (string) $filing->amends_filing_id : null,
            'amendsReportReference' => $filing->amendsFiling?->report_reference,
            'adjustmentAuthorityReference' => $filing->adjustment_authority_reference,
            'evidenceMode' => $filing->evidence_mode->value,
            'evidenceModeLabel' => $filing->evidence_mode->label(),
            'remittanceDate' => $filing->remittance_date?->toDateString(),
            'remittanceDateUnknown' => $filing->remittance_date_unknown,
            'filingDate' => $filing->filing_date?->toDateString(),
            'filingDateUnknown' => $filing->filing_date_unknown,
            'recordedAt' => $filing->recorded_at->utc()->toIso8601String(),
            'recordedByEmail' => $filing->recordedBy?->email,
            'artifactOriginalFilename' => $filing->artifact_original_filename,
            'externalCustodyLocation' => $filing->external_custody_location,
            'externalReferenceAttribution' => $filing->external_reference_attribution,
            'cogsRequestLinksCount' => (int) ($filing->getAttribute('cogs_request_links_count') ?? 0),
            'adjustmentsCount' => (int) ($filing->getAttribute('adjustments_count') ?? 0),
            'reconciledCoveragesCount' => (int) ($filing->getAttribute('reconciled_coverages_count') ?? 0),
            'heldCoveragesCount' => (int) ($filing->getAttribute('held_coverages_count') ?? 0),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function detail(PmaRemittanceFiling $filing): array
    {
        $isPrivateArtifact = $filing->evidence_mode === PmaFilingEvidenceMode::PrivateArtifact;
        $amendsFiling = $filing->relationLoaded('amendsFiling') ? $filing->amendsFiling : null;

        return [
            'id' => (string) $filing->id,
            'reportReference' => $filing->report_reference,
            'filingKind' => $filing->filing_kind->value,
            'filingKindLabel' => $filing->filing_kind->label(),
            'amendsFiling' => $amendsFiling instanceof PmaRemittanceFiling ? [
                'id' => (string) $amendsFiling->id,
                'reportReference' => $amendsFiling->report_reference,
                'filingKind' => $amendsFiling->filing_kind->value,
                'filingKindLabel' => $amendsFiling->filing_kind->label(),
                'detailUrl' => route('staff.pma.remittance-filings.show', ['filing' => $amendsFiling->id], false),
            ] : null,
            'adjustmentReason' => $filing->adjustment_reason,
            'adjustmentAuthorityReference' => $filing->adjustment_authority_reference,
            'evidenceMode' => $filing->evidence_mode->value,
            'evidenceModeLabel' => $filing->evidence_mode->label(),
            'remittanceDate' => $filing->remittance_date?->toDateString(),
            'remittanceDateUnknown' => $filing->remittance_date_unknown,
            'filingDate' => $filing->filing_date?->toDateString(),
            'filingDateUnknown' => $filing->filing_date_unknown,
            'recordedAt' => $filing->recorded_at->utc()->toIso8601String(),
            'recordedByEmail' => $filing->recordedBy?->email,
            'provenanceNotes' => $filing->provenance_notes,
            'artifact' => $isPrivateArtifact ? [
                'originalFilename' => $filing->artifact_original_filename,
                'mimeType' => $filing->artifact_mime_type,
                'sizeBytes' => $filing->artifact_size_bytes,
                'sha256' => $filing->artifact_sha256,
                'downloadUrl' => route('staff.pma.remittance-filings.artifact', ['filing' => $filing->id], false),
            ] : null,
            'externalReference' => ! $isPrivateArtifact ? [
                'custodyLocation' => $filing->external_custody_location,
                'evidenceReference' => $filing->external_evidence_reference,
                'attribution' => $filing->external_reference_attribution,
            ] : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function adjustmentSummary(PmaRemittanceFiling $adjustment): array
    {
        return [
            'id' => (string) $adjustment->id,
            'reportReference' => $adjustment->report_reference,
            'filingKind' => $adjustment->filing_kind->value,
            'filingKindLabel' => $adjustment->filing_kind->label(),
            'evidenceMode' => $adjustment->evidence_mode->value,
            'evidenceModeLabel' => $adjustment->evidence_mode->label(),
            'adjustmentAuthorityReference' => $adjustment->adjustment_authority_reference,
            'adjustmentReason' => $adjustment->adjustment_reason,
            'remittanceDate' => $adjustment->remittance_date?->toDateString(),
            'remittanceDateUnknown' => $adjustment->remittance_date_unknown,
            'filingDate' => $adjustment->filing_date?->toDateString(),
            'filingDateUnknown' => $adjustment->filing_date_unknown,
            'recordedAt' => $adjustment->recorded_at->utc()->toIso8601String(),
            'recordedByEmail' => $adjustment->recordedBy?->email,
            'reconciledCoveragesCount' => (int) ($adjustment->getAttribute('reconciled_coverages_count') ?? 0),
            'heldCoveragesCount' => (int) ($adjustment->getAttribute('held_coverages_count') ?? 0),
            'detailUrl' => route('staff.pma.remittance-filings.show', ['filing' => $adjustment->id], false),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function coverage(PmaRemittanceFilingCoverage $coverage): array
    {
        $cutoffDate = $coverage->fiscalYear !== null
            ? sprintf('%04d-09-30', $coverage->fiscalYear->starts_on->year)
            : null;

        $transfers = $coverage->transfers
            ->map(static function (PmaRemittanceFilingCoverageTransfer $transfer) use ($cutoffDate): array {
                $transferDateString = $transfer->transfer_date?->toDateString();
                $isAfterCutoff = $transferDateString !== null
                    && ($cutoffDate !== null
                        ? $transferDateString > $cutoffDate
                        : ((int) $transfer->transfer_date->format('m') >= 10));

                return [
                    'id' => (string) $transfer->id,
                    'confirmedPaymentTransferId' => (string) $transfer->confirmed_payment_transfer_id,
                    'paymentSubmissionId' => (string) $transfer->payment_submission_id,
                    'paymentReviewAttemptId' => (string) $transfer->payment_review_attempt_id,
                    'transferAmount' => $transfer->transfer_amount->toDecimalString(),
                    'allocatedToObligationAmount' => $transfer->allocated_to_obligation_amount->toDecimalString(),
                    'transferDate' => $transferDateString,
                    'isAfterSeptember30Cutoff' => $isAfterCutoff,
                    'proofSha256' => $transfer->proof_sha256,
                ];
            })
            ->values()
            ->all();

        $hasPostSeptember30Transfer = false;

        foreach ($transfers as $transfer) {
            if ($transfer['isAfterSeptember30Cutoff'] === true) {
                $hasPostSeptember30Transfer = true;
                break;
            }
        }

        $adjustsCoverage = $coverage->relationLoaded('adjustsCoverage') ? $coverage->adjustsCoverage : null;

        return [
            'id' => (string) $coverage->id,
            'filingId' => (string) $coverage->pma_remittance_filing_id,
            'memberId' => (string) $coverage->member_id,
            'memberFullName' => $coverage->member?->fullName() ?? 'Unknown Member',
            'memberPmaNumber' => $coverage->member?->pma_number,
            'memberClassificationSnapshot' => $coverage->member_classification_snapshot,
            'obligationId' => (string) $coverage->obligation_id,
            'coveredPeriodLabel' => $coverage->covered_period_label,
            'confirmedPaymentId' => $coverage->confirmed_payment_id !== null ? (string) $coverage->confirmed_payment_id : null,
            'confirmedPaymentAmount' => $coverage->confirmedPayment?->confirmed_amount->toDecimalString(),
            'confirmedPaymentApprovedAt' => $coverage->confirmedPayment?->approved_at?->utc()->toIso8601String(),
            'coverageRole' => $coverage->coverage_role->value,
            'coverageRoleLabel' => $coverage->coverage_role->label(),
            'adjustsCoverage' => $adjustsCoverage instanceof PmaRemittanceFilingCoverage ? [
                'id' => (string) $adjustsCoverage->id,
                'filingId' => (string) $adjustsCoverage->pma_remittance_filing_id,
                'filingReportReference' => $adjustsCoverage->filing !== null
                    ? $adjustsCoverage->filing->report_reference
                    : '#'.$adjustsCoverage->pma_remittance_filing_id,
                'reportedLineReference' => $adjustsCoverage->reported_line_reference,
                'reportedRemittanceAmount' => $adjustsCoverage->reported_remittance_amount->toDecimalString(),
                'filingDetailUrl' => route('staff.pma.remittance-filings.show', ['filing' => $adjustsCoverage->pma_remittance_filing_id], false),
            ] : null,
            'reportedLineReference' => $coverage->reported_line_reference,
            'reportedRemittanceAmount' => $coverage->reported_remittance_amount->toDecimalString(),
            'expectedPmaDuesAmount' => $coverage->expected_pma_dues_amount?->toDecimalString(),
            'settledObligationAmount' => $coverage->settled_obligation_amount->toDecimalString(),
            'postCutoffConsolidatedTransfers' => $coverage->post_cutoff_consolidated_transfers,
            'hasPostSeptember30Transfer' => $hasPostSeptember30Transfer,
            'reconciliationStatus' => $coverage->reconciliation_status->value,
            'reconciliationStatusLabel' => $coverage->reconciliation_status->label(),
            'holdReason' => $coverage->hold_reason?->value,
            'holdReasonLabel' => $coverage->hold_reason?->label(),
            'holdDetails' => $coverage->hold_details,
            'coverageNotes' => $coverage->coverage_notes,
            'recordedAt' => $coverage->recorded_at->utc()->toIso8601String(),
            'recordedByEmail' => $coverage->recordedBy?->email,
            'transfers' => $transfers,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function coverableObligationOption(Obligation $obligation): array
    {
        $member = $obligation->member;
        $periodLabel = $obligation->fiscalYear !== null
            ? $obligation->fiscalYear->label
            : ($obligation->covered_period_label ?? 'Obligation #'.$obligation->id);

        $expectedPmaDues = null;
        $isPmaDuesExempt = is_array($obligation->exemption_basis)
            && in_array(FeeScheduleComponentType::PmaDues->value, $obligation->exemption_basis['exemptComponents'], true);

        if (is_array($obligation->component_breakdown)) {
            foreach ($obligation->component_breakdown as $component) {
                if ($component['componentType'] === FeeScheduleComponentType::PmaDues->value) {
                    $expectedPmaDues = $component['amount'];
                    $isPmaDuesExempt = $isPmaDuesExempt || $component['isExempt'] || $expectedPmaDues === '0.00';
                    break;
                }
            }
        }

        $payment = $obligation->paymentAllocation?->confirmedPayment;
        $transfers = $payment !== null
            ? $payment->transfers->map(static fn (ConfirmedPaymentTransfer $transfer): array => [
                'id' => (string) $transfer->id,
                'transferAmount' => $transfer->transfer_amount->toDecimalString(),
                'transferDate' => $transfer->transfer_date?->toDateString(),
            ])->values()->all()
            : [];

        $existingReconciledCoverage = $obligation->pmaRemittanceCoverages
            ->first(static fn (PmaRemittanceFilingCoverage $row): bool => $row->reconciliation_status === PmaRemittanceCoverageStatus::Reconciled);

        return [
            'obligationId' => (string) $obligation->id,
            'memberId' => (string) $obligation->member_id,
            'memberFullName' => $member?->fullName() ?? 'Unknown Member',
            'memberPmaNumber' => $member?->pma_number,
            'memberClassification' => $member !== null ? $member->membership_classification : 'Unknown',
            'coveredPeriodLabel' => $periodLabel,
            'amountOwed' => $obligation->amount_owed->toDecimalString(),
            'expectedPmaDuesAmount' => $expectedPmaDues,
            'isPmaDuesExempt' => $isPmaDuesExempt,
            'confirmedPaymentId' => $payment !== null ? (string) $payment->id : null,
            'confirmedPaymentAmount' => $payment?->confirmed_amount->toDecimalString(),
            'transferCount' => count($transfers),
            'transfers' => $transfers,
            'existingReconciledFilingReference' => $existingReconciledCoverage?->filing?->report_reference,
            'existingReconciledCoverageId' => $existingReconciledCoverage !== null ? (string) $existingReconciledCoverage->id : null,
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function evidenceModeOptions(): array
    {
        return array_map(
            static fn (PmaFilingEvidenceMode $mode): array => [
                'value' => $mode->value,
                'label' => $mode->label(),
            ],
            PmaFilingEvidenceMode::cases(),
        );
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function filingKindOptions(): array
    {
        return array_map(
            static fn (PmaFilingKind $kind): array => [
                'value' => $kind->value,
                'label' => $kind->label(),
            ],
            PmaFilingKind::cases(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public static function cogsRequestLink(CogsControlNumberRequestLink $requestLink): array
    {
        $request = $requestLink->request;
        $linkedFilings = [];

        if ($request !== null && $request->relationLoaded('filingLinks')) {
            $linkedFilings = $request->filingLinks
                ->filter(static fn (CogsControlNumberRequestLink $sibling): bool => $sibling->filing !== null)
                ->map(static fn (CogsControlNumberRequestLink $sibling): array => [
                    'filingId' => (string) $sibling->pma_remittance_filing_id,
                    'reportReference' => $sibling->filing->report_reference,
                    'filingKind' => $sibling->filing->filing_kind->value,
                    'filingKindLabel' => $sibling->filing->filing_kind->label(),
                    'evidenceModeLabel' => $sibling->filing->evidence_mode->label(),
                    'relationshipEvidenceSource' => $sibling->relationship_evidence_source,
                    'linkedAt' => $sibling->linked_at->utc()->toIso8601String(),
                    'linkedByEmail' => $sibling->linkedBy?->email,
                    'isCurrentFiling' => $sibling->pma_remittance_filing_id === $requestLink->pma_remittance_filing_id,
                    'filingDetailUrl' => route('staff.pma.remittance-filings.show', [
                        'filing' => $sibling->pma_remittance_filing_id,
                    ], false),
                    'requestLinkDetailUrl' => route('staff.pma.remittance-filings.cogs-requests.show', [
                        'filing' => $sibling->pma_remittance_filing_id,
                        'requestLink' => $sibling->id,
                    ], false),
                ])
                ->values()
                ->all();
        }

        return [
            'id' => (string) $requestLink->id,
            'filingId' => (string) $requestLink->pma_remittance_filing_id,
            'requestId' => (string) $requestLink->cogs_control_number_request_id,
            'requestReference' => $request->request_reference,
            'relationshipEvidenceSource' => $requestLink->relationship_evidence_source,
            'relationshipEvidenceBasis' => $requestLink->relationship_evidence_basis,
            'externalCustodyReference' => $request->external_custody_reference,
            'relationshipConfirmed' => $requestLink->relationship_confirmed,
            'linkedAt' => $requestLink->linked_at->utc()->toIso8601String(),
            'linkedByEmail' => $requestLink->linkedBy?->email,
            'linkedFilingsCount' => count($linkedFilings) > 0 ? count($linkedFilings) : 1,
            'linkedFilings' => $linkedFilings,
            'detailUrl' => route('staff.pma.remittance-filings.cogs-requests.show', [
                'filing' => $requestLink->pma_remittance_filing_id,
                'requestLink' => $requestLink->id,
            ], false),
        ];
    }
}
