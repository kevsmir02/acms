<?php

namespace App\Http\Presenters;

use App\Enums\FeeScheduleComponentType;
use App\Enums\ObligationStatus;
use App\Enums\PmaNoRemittanceReason;
use App\Enums\PmaReturnedControlLinkageMode;
use App\Enums\ReturnedControlHoldReason;
use App\Enums\ReturnedControlStagingStatus;
use App\Models\Member;
use App\Models\Obligation;
use App\Models\ReturnedControlNumber;
use Illuminate\Support\Collection;

class ReturnedControlNumberPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function summaryRow(ReturnedControlNumber $record): array
    {
        $member = $record->member;
        $fiscalYear = $record->fiscalYear;
        $filing = $record->filing;
        $cogsRequest = $record->cogsRequest;

        return [
            'id' => (string) $record->id,
            'controlNumberLiteral' => $record->control_number_literal,
            'isCompoundReference' => $record->is_compound_reference,
            'stagingStatus' => $record->staging_status->value,
            'stagingStatusLabel' => $record->staging_status->label(),
            'holdReasonsCount' => count($record->hold_reasons),
            'holdReasonLabels' => self::mapHoldReasonLabels($record->hold_reasons),
            'returnSource' => $record->return_source,
            'memberId' => $member !== null ? (string) $member->id : null,
            'memberFullName' => $member?->fullName(),
            'memberPmaNumber' => $member?->pma_number,
            'reportedMemberName' => $record->reported_member_name,
            'reportedPmaNumber' => $record->reported_pma_number,
            'fiscalYearId' => $fiscalYear !== null ? (string) $fiscalYear->id : null,
            'fiscalYearLabel' => $fiscalYear?->label,
            'reportedFiscalPeriod' => $record->reported_fiscal_period,
            'remittanceLinkageMode' => $record->remittance_linkage_mode->value,
            'remittanceLinkageModeLabel' => $record->remittance_linkage_mode->label(),
            'filingReportReference' => $filing?->report_reference,
            'cogsRequestReference' => $cogsRequest?->request_reference,
            'externalReturnDate' => $record->external_return_date?->toDateString(),
            'externalReturnDateUnknown' => $record->external_return_date_unknown,
            'externalIssuanceDate' => $record->external_issuance_date?->toDateString(),
            'externalIssuanceDateUnknown' => $record->external_issuance_date_unknown,
            'encodedAt' => $record->encoded_at->utc()->toIso8601String(),
            'encodedByEmail' => $record->encodedBy?->email,
        ];
    }

    /**
     * @param  Collection<int, Member>  $candidateMembers
     * @param  Collection<int, ReturnedControlNumber>  $conflictingControls
     * @return array<string, mixed>
     */
    public static function detail(
        ReturnedControlNumber $record,
        Collection $candidateMembers,
        Collection $conflictingControls,
        bool $canViewFilings,
        bool $canBrowseRoster,
        bool $canViewCertificates = false,
        bool $canIssueCertificates = false,
        bool $canRetireControls = false,
    ): array {
        $member = $record->member;
        $fiscalYear = $record->fiscalYear;
        $filing = $record->filing;
        $cogsRequest = $record->cogsRequest;
        $cogsRequestLink = $record->cogsRequestLink;
        $diagnostics = $record->match_diagnostics;
        $issuedCertificate = $record->cogsCertificate;

        $detectedCompoundTokens = [];
        if (isset($diagnostics['detected_compound_tokens']) && is_array($diagnostics['detected_compound_tokens'])) {
            foreach ($diagnostics['detected_compound_tokens'] as $token) {
                if (is_string($token) && $token !== '') {
                    $detectedCompoundTokens[] = $token;
                }
            }
        }

        return [
            'id' => (string) $record->id,
            'controlNumberLiteral' => $record->control_number_literal,
            'controlNumberNormalized' => $record->control_number_normalized,
            'isCompoundReference' => $record->is_compound_reference,
            'detectedCompoundTokens' => $detectedCompoundTokens,
            'stagingStatus' => $record->staging_status->value,
            'stagingStatusLabel' => $record->staging_status->label(),
            'holdReasons' => self::mapHoldReasonDetails($record->hold_reasons),
            'returnSource' => $record->return_source,
            'returnSourceReference' => $record->return_source_reference,
            'member' => $member !== null ? [
                'id' => (string) $member->id,
                'fullName' => $member->fullName(),
                'pmaNumber' => $member->pma_number,
                'prcNumber' => $member->prc_number,
                'licenceExpiryDate' => $member->licence_expiry_date?->toDateString(),
                'membershipClassification' => $member->membershipClassificationLabel(),
                'standing' => $member->standing->value,
                'detailUrl' => $canBrowseRoster
                    ? route('staff.members.show', ['member' => $member->id], false)
                    : null,
            ] : null,
            'reportedMemberName' => $record->reported_member_name,
            'reportedPmaNumber' => $record->reported_pma_number,
            'fiscalYear' => $fiscalYear !== null ? [
                'id' => (string) $fiscalYear->id,
                'label' => $fiscalYear->label,
            ] : null,
            'reportedFiscalPeriod' => $record->reported_fiscal_period,
            'externalReturnDate' => $record->external_return_date?->toDateString(),
            'externalReturnDateUnknown' => $record->external_return_date_unknown,
            'externalIssuanceDate' => $record->external_issuance_date?->toDateString(),
            'externalIssuanceDateUnknown' => $record->external_issuance_date_unknown,
            'encodedAt' => $record->encoded_at->utc()->toIso8601String(),
            'encodedByEmail' => $record->encodedBy?->email,
            'retiredAt' => $record->retired_at?->utc()->toIso8601String(),
            'retiredByEmail' => $record->retiredBy?->email,
            'retirementReason' => $record->retirement_reason,
            'canRetire' => $canRetireControls
                && $issuedCertificate === null
                && $record->staging_status !== ReturnedControlStagingStatus::Retired,
            'remittanceLinkageMode' => $record->remittance_linkage_mode->value,
            'remittanceLinkageModeLabel' => $record->remittance_linkage_mode->label(),
            'filing' => $filing !== null ? [
                'id' => (string) $filing->id,
                'reportReference' => $filing->report_reference,
                'detailUrl' => $canViewFilings
                    ? route('staff.pma.remittance-filings.show', ['filing' => $filing->id], false)
                    : null,
            ] : null,
            'cogsRequest' => $cogsRequest !== null ? [
                'id' => (string) $cogsRequest->id,
                'requestReference' => $cogsRequest->request_reference,
            ] : null,
            'cogsRequestLink' => ($cogsRequestLink !== null && $filing !== null) ? [
                'id' => (string) $cogsRequestLink->id,
                'detailUrl' => $canViewFilings
                    ? route('staff.pma.remittance-filings.cogs-requests.show', [
                        'filing' => $filing->id,
                        'requestLink' => $cogsRequestLink->id,
                    ], false)
                    : null,
            ] : null,
            'noRemittance' => $record->remittance_linkage_mode === PmaReturnedControlLinkageMode::EvidencedNoRemittance ? [
                'reason' => $record->no_remittance_reason?->value,
                'reasonLabel' => $record->no_remittance_reason?->label(),
                'evidenceSource' => $record->no_remittance_evidence_source,
                'evidenceBasis' => $record->no_remittance_evidence_basis,
                'confirmed' => $record->no_remittance_confirmed,
                'operationalExemptionObserved' => isset($diagnostics['operational_exemption_observed'])
                    ? (bool) $diagnostics['operational_exemption_observed']
                    : null,
            ] : null,
            'provenanceNotes' => $record->provenance_notes,
            'candidateMembers' => $candidateMembers->map(static fn (Member $candidate): array => [
                'id' => (string) $candidate->id,
                'fullName' => $candidate->fullName(),
                'pmaNumber' => $candidate->pma_number,
                'prcNumber' => $candidate->prc_number,
                'membershipClassification' => $candidate->membershipClassificationLabel(),
                'standing' => $candidate->standing->value,
            ])->values()->all(),
            'conflictingControls' => $conflictingControls->map(static fn (ReturnedControlNumber $conflict): array => [
                'id' => (string) $conflict->id,
                'controlNumberLiteral' => $conflict->control_number_literal,
                'stagingStatus' => $conflict->staging_status->value,
                'stagingStatusLabel' => $conflict->staging_status->label(),
                'memberFullName' => $conflict->member?->fullName() ?? $conflict->reported_member_name,
                'fiscalYearLabel' => $conflict->fiscalYear !== null
                    ? $conflict->fiscalYear->label
                    : $conflict->reported_fiscal_period,
                'encodedAt' => $conflict->encoded_at->utc()->toIso8601String(),
                'detailUrl' => route('staff.pma.returned-controls.show', ['returnedControl' => $conflict->id], false),
            ])->values()->all(),
            'operationalContext' => $member !== null
                ? self::buildOperationalMemberContext($member, $record->fiscal_year_id)
                : null,
            'issuedCertificate' => $issuedCertificate !== null ? [
                'id' => (string) $issuedCertificate->id,
                'isReleased' => $issuedCertificate->isReleased(),
                'releaseStatusLabel' => $issuedCertificate->isReleased()
                    ? 'Released'
                    : 'Awaiting release authorization',
                'detailUrl' => $canViewCertificates
                    ? route('staff.cogs.certificates.show', ['certificate' => $issuedCertificate->id], false)
                    : null,
            ] : null,
            'issueActionUrl' => (
                $issuedCertificate === null
                && $canIssueCertificates
                && $record->staging_status === ReturnedControlStagingStatus::StagedForReview
            )
                ? route('staff.cogs.certificates.create', ['returned_control' => $record->id], false)
                : null,
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function stagingStatusOptions(): array
    {
        return array_map(
            static fn (ReturnedControlStagingStatus $status): array => [
                'value' => $status->value,
                'label' => $status->label(),
            ],
            ReturnedControlStagingStatus::cases(),
        );
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function linkageModeOptions(): array
    {
        return array_map(
            static fn (PmaReturnedControlLinkageMode $mode): array => [
                'value' => $mode->value,
                'label' => $mode->label(),
            ],
            PmaReturnedControlLinkageMode::cases(),
        );
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function noRemittanceReasonOptions(): array
    {
        return array_map(
            static fn (PmaNoRemittanceReason $reason): array => [
                'value' => $reason->value,
                'label' => $reason->label(),
            ],
            PmaNoRemittanceReason::cases(),
        );
    }

    /**
     * @param  list<string>  $reasonCodes
     * @return list<string>
     */
    private static function mapHoldReasonLabels(array $reasonCodes): array
    {
        $labels = [];

        foreach ($reasonCodes as $code) {
            $reason = ReturnedControlHoldReason::tryFrom($code);
            $labels[] = $reason?->label() ?? $code;
        }

        return $labels;
    }

    /**
     * @param  list<string>  $reasonCodes
     * @return list<array{code: string, label: string, description: string}>
     */
    private static function mapHoldReasonDetails(array $reasonCodes): array
    {
        $items = [];

        foreach ($reasonCodes as $code) {
            $reason = ReturnedControlHoldReason::tryFrom($code);

            $items[] = [
                'code' => $code,
                'label' => $reason?->label() ?? $code,
                'description' => $reason?->description() ?? 'Held pending review.',
            ];
        }

        return $items;
    }

    /**
     * @return array<string, mixed>
     */
    private static function buildOperationalMemberContext(Member $member, ?int $fiscalYearId): array
    {
        $activeObligations = Obligation::query()
            ->with('paymentAllocation')
            ->where('member_id', $member->id)
            ->where('status', ObligationStatus::Active->value)
            ->get();

        $fiscalYearObligations = $fiscalYearId !== null
            ? $activeObligations->where('fiscal_year_id', $fiscalYearId)->values()
            : collect();

        $pmaDuesExemptForFiscalYear = false;
        $fiscalYearSettledCount = 0;

        foreach ($fiscalYearObligations as $obligation) {
            $isZeroDue = $obligation->amount_owed->minorUnits() === 0;
            $hasAllocation = $obligation->paymentAllocation !== null;

            if ($isZeroDue || $hasAllocation) {
                $fiscalYearSettledCount++;
            }

            $breakdown = $obligation->component_breakdown ?? [];

            foreach ($breakdown as $component) {
                if (
                    $component['componentType'] === FeeScheduleComponentType::PmaDues->value
                    && $component['isExempt']
                ) {
                    $pmaDuesExemptForFiscalYear = true;
                }
            }
        }

        $unsettledObligationsCount = $activeObligations
            ->filter(static fn (Obligation $obligation): bool => $obligation->amount_owed->minorUnits() > 0 && $obligation->paymentAllocation === null)
            ->count();

        return [
            'standing' => $member->standing->value,
            'membershipClassification' => $member->membershipClassificationLabel(),
            'prcLicenceExpiryDate' => $member->licence_expiry_date?->toDateString(),
            'activeObligationsCount' => $activeObligations->count(),
            'unsettledObligationsCount' => $unsettledObligationsCount,
            'fiscalYearObligationsCount' => $fiscalYearObligations->count(),
            'fiscalYearSettledOrNoDueCount' => $fiscalYearSettledCount,
            'pmaDuesExemptForFiscalYear' => $pmaDuesExemptForFiscalYear,
        ];
    }
}
