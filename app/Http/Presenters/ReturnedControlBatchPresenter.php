<?php

namespace App\Http\Presenters;

use App\Enums\PmaReturnedControlLinkageMode;
use App\Enums\ReturnedControlBatchRowConflictReason;
use App\Enums\ReturnedControlBatchRowEligibility;
use App\Enums\ReturnedControlBatchSourceFormat;
use App\Models\CogsCertificate;
use App\Models\CogsControlNumberRequest;
use App\Models\CogsControlNumberRequestLink;
use App\Models\Member;
use App\Models\PmaRemittanceFiling;
use App\Models\ReturnedControlBatch;
use App\Models\ReturnedControlBatchApplyItem;
use App\Models\ReturnedControlBatchApplyRun;
use App\Models\ReturnedControlBatchRow;
use App\Models\ReturnedControlNumber;
use Illuminate\Support\Collection;

class ReturnedControlBatchPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function summaryRow(ReturnedControlBatch $batch): array
    {
        return [
            'id' => (string) $batch->id,
            'batchLabel' => $batch->batch_label,
            'returnSource' => $batch->return_source,
            'sourceFormat' => $batch->source_format->value,
            'sourceFormatLabel' => $batch->source_format->label(),
            'sourceFilename' => $batch->source_filename,
            'batchStatus' => $batch->batch_status->value,
            'batchStatusLabel' => $batch->batch_status->label(),
            'tabCount' => $batch->tab_count,
            'totalRowCount' => $batch->total_row_count,
            'readyForReviewCount' => $batch->ready_for_review_count,
            'heldCount' => $batch->held_count,
            'unsupportedCount' => $batch->unsupported_count,
            'multiReportRowCount' => $batch->multi_report_row_count,
            'repeatedControlRowCount' => $batch->repeated_control_row_count,
            'stagedAt' => $batch->staged_at->utc()->toIso8601String(),
            'stagedByEmail' => $batch->stagedBy?->email,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function batchDetail(ReturnedControlBatch $batch): array
    {
        $tabSummaries = array_map(
            static fn (array $tab): array => [
                'tabName' => (string) ($tab['tab_name'] ?? ''),
                'totalRows' => (int) ($tab['total_rows'] ?? 0),
                'readyForReview' => (int) ($tab['ready_for_review'] ?? 0),
                'held' => (int) ($tab['held'] ?? 0),
                'unsupported' => (int) ($tab['unsupported'] ?? 0),
                'fiscalPeriods' => array_values(array_filter(
                    is_array($tab['fiscal_periods'] ?? null) ? $tab['fiscal_periods'] : [],
                    static fn (mixed $period): bool => is_string($period) && $period !== '',
                )),
            ],
            $batch->tab_summaries,
        );

        $periodSummaries = array_map(
            static fn (array $period): array => [
                'fiscalYearId' => isset($period['fiscal_year_id']) && is_numeric($period['fiscal_year_id'])
                    ? (string) $period['fiscal_year_id']
                    : null,
                'fiscalPeriodLabel' => (string) ($period['fiscal_period_label'] ?? 'Missing fiscal period'),
                'isMissing' => (bool) ($period['is_missing'] ?? false),
                'totalRows' => (int) ($period['total_rows'] ?? 0),
                'readyForReview' => (int) ($period['ready_for_review'] ?? 0),
                'held' => (int) ($period['held'] ?? 0),
                'unsupported' => (int) ($period['unsupported'] ?? 0),
            ],
            $batch->period_summaries,
        );

        return [
            ...self::summaryRow($batch),
            'returnSourceReference' => $batch->return_source_reference,
            'sourceSha256' => $batch->source_sha256,
            'sourceSizeBytes' => $batch->source_size_bytes,
            'provenanceNotes' => $batch->provenance_notes,
            'tabSummaries' => $tabSummaries,
            'periodSummaries' => $periodSummaries,
        ];
    }

    /**
     * @param  Collection<int, Member>  $candidateMembersById
     * @param  Collection<int, PmaRemittanceFiling>  $filingsById
     * @param  Collection<int, CogsControlNumberRequest>  $requestsById
     * @param  Collection<int, CogsControlNumberRequestLink>  $requestLinksById
     * @param  Collection<int, ReturnedControlNumber>  $returnedControlsById
     * @param  Collection<int, CogsCertificate>  $certificatesById
     * @return array<string, mixed>
     */
    public static function rowDetail(
        ReturnedControlBatchRow $row,
        Collection $candidateMembersById,
        Collection $filingsById,
        Collection $requestsById,
        Collection $requestLinksById,
        Collection $returnedControlsById,
        Collection $certificatesById,
        bool $canBrowseRoster,
        bool $canViewFilings,
        bool $canViewReturnedControls,
        bool $canViewCertificates,
    ): array {
        $evidence = $row->match_evidence;
        $member = $row->member;
        $fiscalYear = $row->fiscalYear;

        $candidateMembers = [];
        $rawCandidateIds = $evidence['candidate_member_ids'] ?? [];

        if (is_array($rawCandidateIds)) {
            foreach ($rawCandidateIds as $candidateId) {
                if (is_numeric($candidateId) && $candidateMembersById->has((int) $candidateId)) {
                    $candidate = $candidateMembersById->get((int) $candidateId);

                    if ($candidate instanceof Member) {
                        $candidateMembers[] = [
                            'id' => (string) $candidate->id,
                            'fullName' => $candidate->fullName(),
                            'pmaNumber' => $candidate->pma_number,
                            'membershipClassification' => $candidate->membershipClassificationLabel(),
                            'standing' => $candidate->standing->value,
                        ];
                    }
                }
            }
        }

        $matchedFilings = [];

        foreach ($row->matched_filing_ids as $filingId) {
            $filing = $filingsById->get($filingId);

            if ($filing instanceof PmaRemittanceFiling) {
                $matchedFilings[] = [
                    'id' => (string) $filing->id,
                    'reportReference' => $filing->report_reference,
                    'detailUrl' => $canViewFilings
                        ? route('staff.pma.remittance-filings.show', ['filing' => $filing->id], false)
                        : null,
                ];
            }
        }

        $matchedRequests = [];

        foreach ($row->matched_request_ids as $requestId) {
            $cogsRequest = $requestsById->get($requestId);

            if ($cogsRequest instanceof CogsControlNumberRequest) {
                $matchedRequests[] = [
                    'id' => (string) $cogsRequest->id,
                    'requestReference' => $cogsRequest->request_reference,
                ];
            }
        }

        $matchedRequestLinks = [];

        foreach ($row->matched_request_link_ids as $linkId) {
            $link = $requestLinksById->get($linkId);

            if ($link instanceof CogsControlNumberRequestLink) {
                $matchedRequestLinks[] = [
                    'id' => (string) $link->id,
                    'filingId' => (string) $link->pma_remittance_filing_id,
                    'requestId' => (string) $link->cogs_control_number_request_id,
                    'detailUrl' => $canViewFilings
                        ? route('staff.pma.remittance-filings.cogs-requests.show', [
                            'filing' => $link->pma_remittance_filing_id,
                            'requestLink' => $link->id,
                        ], false)
                        : null,
                ];
            }
        }

        $conflictingControls = [];
        $rawControlIds = $evidence['conflicting_returned_control_ids'] ?? [];

        if (is_array($rawControlIds)) {
            foreach ($rawControlIds as $controlId) {
                if (is_numeric($controlId) && $returnedControlsById->has((int) $controlId)) {
                    $conflict = $returnedControlsById->get((int) $controlId);

                    if ($conflict instanceof ReturnedControlNumber) {
                        $conflictingControls[] = [
                            'id' => (string) $conflict->id,
                            'controlNumberLiteral' => $conflict->control_number_literal,
                            'memberFullName' => $conflict->member?->fullName() ?? $conflict->reported_member_name,
                            'detailUrl' => $canViewReturnedControls
                                ? route('staff.pma.returned-controls.show', ['returnedControl' => $conflict->id], false)
                                : null,
                        ];
                    }
                }
            }
        }

        $conflictingCertificates = [];
        $rawCertIds = $evidence['conflicting_cogs_certificate_ids'] ?? [];

        if (is_array($rawCertIds)) {
            foreach ($rawCertIds as $certId) {
                if (is_numeric($certId) && $certificatesById->has((int) $certId)) {
                    $cert = $certificatesById->get((int) $certId);

                    if ($cert instanceof CogsCertificate) {
                        $conflictingCertificates[] = [
                            'id' => (string) $cert->id,
                            'controlNumberLiteral' => $cert->control_number_literal,
                            'memberFullName' => $cert->member?->fullName(),
                            'detailUrl' => $canViewCertificates
                                ? route('staff.cogs.certificates.show', ['certificate' => $cert->id], false)
                                : null,
                        ];
                    }
                }
            }
        }

        $batchDuplicateRowRefs = [];
        $rawDupRefs = $evidence['batch_duplicate_row_refs'] ?? [];

        if (is_array($rawDupRefs)) {
            foreach ($rawDupRefs as $dupRef) {
                if (is_array($dupRef) && isset($dupRef['source_tab'], $dupRef['source_row_number'])) {
                    $batchDuplicateRowRefs[] = [
                        'sourceTab' => (string) $dupRef['source_tab'],
                        'sourceRowNumber' => (int) $dupRef['source_row_number'],
                        'controlNumberLiteral' => isset($dupRef['control_number_literal']) && is_string($dupRef['control_number_literal'])
                            ? $dupRef['control_number_literal']
                            : null,
                    ];
                }
            }
        }

        $conflictReasons = [];

        foreach ($row->conflict_reasons as $code) {
            $reason = ReturnedControlBatchRowConflictReason::tryFrom($code);
            $conflictReasons[] = [
                'code' => $code,
                'label' => $reason?->label() ?? $code,
                'description' => $reason?->description() ?? 'Held pending review.',
            ];
        }

        return [
            'id' => (string) $row->id,
            'rowSequence' => $row->row_sequence,
            'sourceTab' => $row->source_tab,
            'sourceRowNumber' => $row->source_row_number,
            'rowKind' => $row->row_kind,
            'controlNumberLiteral' => $row->control_number_literal,
            'controlNumberNormalized' => $row->control_number_normalized,
            'isCompoundReference' => $row->is_compound_reference,
            'detectedCompoundTokens' => self::extractStringList($evidence['detected_compound_tokens'] ?? []),
            'isMultiReportReference' => $row->is_multi_report_reference,
            'reviewEligibility' => $row->review_eligibility->value,
            'reviewEligibilityLabel' => $row->review_eligibility->label(),
            'conflictReasons' => $conflictReasons,
            'member' => $member !== null ? [
                'id' => (string) $member->id,
                'fullName' => $member->fullName(),
                'pmaNumber' => $member->pma_number,
                'membershipClassification' => $member->membershipClassificationLabel(),
                'standing' => $member->standing->value,
                'detailUrl' => $canBrowseRoster
                    ? route('staff.members.show', ['member' => $member->id], false)
                    : null,
            ] : null,
            'reportedMemberName' => $row->reported_member_name,
            'reportedPmaNumber' => $row->reported_pma_number,
            'memberMatchBasis' => is_string($evidence['member_match_basis'] ?? null)
                ? $evidence['member_match_basis']
                : null,
            'candidateMembers' => $candidateMembers,
            'fiscalYear' => $fiscalYear !== null ? [
                'id' => (string) $fiscalYear->id,
                'label' => $fiscalYear->label,
            ] : null,
            'reportedFiscalPeriod' => $row->reported_fiscal_period,
            'externalReturnDate' => $row->external_return_date?->toDateString(),
            'externalReturnDateUnknown' => $row->external_return_date_unknown,
            'externalIssuanceDate' => $row->external_issuance_date?->toDateString(),
            'externalIssuanceDateUnknown' => $row->external_issuance_date_unknown,
            'remittanceLinkageMode' => $row->remittance_linkage_mode->value,
            'remittanceLinkageModeLabel' => $row->remittance_linkage_mode->label(),
            'matchedFilings' => $matchedFilings,
            'matchedRequests' => $matchedRequests,
            'matchedRequestLinks' => $matchedRequestLinks,
            'reportedFilingReferences' => $row->reported_filing_references,
            'reportedRequestReferences' => $row->reported_request_references,
            'unresolvedFilingReferences' => self::extractStringList($evidence['unresolved_filing_references'] ?? []),
            'unresolvedRequestReferences' => self::extractStringList($evidence['unresolved_request_references'] ?? []),
            'noRemittance' => $row->remittance_linkage_mode === PmaReturnedControlLinkageMode::EvidencedNoRemittance ? [
                'reason' => $row->no_remittance_reason?->value,
                'reasonLabel' => $row->no_remittance_reason?->label(),
                'evidenceSource' => $row->no_remittance_evidence_source,
                'evidenceBasis' => $row->no_remittance_evidence_basis,
                'confirmed' => $row->no_remittance_confirmed,
                'operationalExemptionObserved' => isset($evidence['operational_exemption_observed'])
                    ? (bool) $evidence['operational_exemption_observed']
                    : null,
            ] : null,
            'batchDuplicateRowRefs' => $batchDuplicateRowRefs,
            'conflictingReturnedControls' => $conflictingControls,
            'conflictingCertificates' => $conflictingCertificates,
            'unsupportedDetails' => self::extractStringList($evidence['unsupported_details'] ?? []),
            'returnSourceReference' => $row->return_source_reference,
            'provenanceNotes' => $row->provenance_notes,
            'latestApplyOutcome' => self::rowLatestApplyOutcome(
                item: $row->relationLoaded('latestApplyItem') ? $row->latestApplyItem : null,
                canViewReturnedControls: $canViewReturnedControls,
                canViewCertificates: $canViewCertificates,
            ),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function rowLatestApplyOutcome(
        ?ReturnedControlBatchApplyItem $item,
        bool $canViewReturnedControls,
        bool $canViewCertificates,
    ): ?array {
        if (! $item instanceof ReturnedControlBatchApplyItem) {
            return null;
        }

        $certificate = $item->relationLoaded('cogsCertificate') ? $item->cogsCertificate : null;
        $returnedControl = $item->relationLoaded('returnedControlNumber') ? $item->returnedControlNumber : null;

        return [
            'applyRunId' => (string) $item->apply_run_id,
            'outcome' => $item->outcome->value,
            'outcomeLabel' => $item->outcome->label(),
            'reasonCode' => $item->reason_code,
            'message' => $item->outcome_message,
            'processedAt' => $item->processed_at->utc()->toIso8601String(),
            'returnedControl' => $returnedControl instanceof ReturnedControlNumber ? [
                'id' => (string) $returnedControl->id,
                'controlNumberLiteral' => $returnedControl->control_number_literal,
                'detailUrl' => $canViewReturnedControls
                    ? route('staff.pma.returned-controls.show', ['returnedControl' => $returnedControl->id], false)
                    : null,
            ] : null,
            'certificate' => $certificate instanceof CogsCertificate ? [
                'id' => (string) $certificate->id,
                'controlNumberLiteral' => $certificate->control_number_literal,
                'isReleased' => $certificate->isReleased(),
                'releaseStatusLabel' => $certificate->isReleased() ? 'Released' : 'Awaiting release authorization',
                'detailUrl' => $canViewCertificates
                    ? route('staff.cogs.certificates.show', ['certificate' => $certificate->id], false)
                    : null,
            ] : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function applyRunSummary(ReturnedControlBatchApplyRun $run): array
    {
        return [
            'id' => (string) $run->id,
            'status' => $run->status->value,
            'statusLabel' => $run->status->label(),
            'appliedByEmail' => $run->appliedBy?->email,
            'selectedRowCount' => $run->selected_row_count,
            'processedRowCount' => $run->processed_row_count,
            'appliedCount' => $run->applied_count,
            'unchangedCount' => $run->unchanged_count,
            'conflictedCount' => $run->conflicted_count,
            'failedCount' => $run->failed_count,
            'interruptionReason' => $run->interruption_reason,
            'startedAt' => $run->started_at->utc()->toIso8601String(),
            'finishedAt' => $run->finished_at?->utc()->toIso8601String(),
        ];
    }

    /**
     * @param  Collection<int, CogsCertificate>  $conflictingCertificatesById
     * @return array<string, mixed>
     */
    public static function applyRunDetail(
        ReturnedControlBatchApplyRun $run,
        Collection $conflictingCertificatesById,
        bool $canViewReturnedControls,
        bool $canViewCertificates,
    ): array {
        $items = [];

        foreach ($run->items as $item) {
            $row = $item->relationLoaded('batchRow') ? $item->batchRow : null;
            $certificate = $item->relationLoaded('cogsCertificate') ? $item->cogsCertificate : null;
            $returnedControl = $item->relationLoaded('returnedControlNumber') ? $item->returnedControlNumber : null;

            $conflictingCertId = $item->details['conflicting_cogs_certificate_id'] ?? null;
            $conflictingCert = is_numeric($conflictingCertId)
                ? $conflictingCertificatesById->get((int) $conflictingCertId)
                : null;

            $rowFiscalYear = $row?->fiscalYear;
            $rowMember = $row?->member;

            $items[] = [
                'id' => (string) $item->id,
                'batchRowId' => (string) $item->batch_row_id,
                'sourceTab' => $row?->source_tab,
                'sourceRowNumber' => $row?->source_row_number,
                'controlNumberLiteral' => $row?->control_number_literal,
                'memberFullName' => $rowMember !== null ? $rowMember->fullName() : $row?->reported_member_name,
                'fiscalYearLabel' => $rowFiscalYear !== null ? $rowFiscalYear->label : $row?->reported_fiscal_period,
                'outcome' => $item->outcome->value,
                'outcomeLabel' => $item->outcome->label(),
                'reasonCode' => $item->reason_code,
                'message' => $item->outcome_message,
                'processedAt' => $item->processed_at->utc()->toIso8601String(),
                'returnedControl' => $returnedControl instanceof ReturnedControlNumber ? [
                    'id' => (string) $returnedControl->id,
                    'controlNumberLiteral' => $returnedControl->control_number_literal,
                    'detailUrl' => $canViewReturnedControls
                        ? route('staff.pma.returned-controls.show', ['returnedControl' => $returnedControl->id], false)
                        : null,
                ] : null,
                'certificate' => $certificate instanceof CogsCertificate ? [
                    'id' => (string) $certificate->id,
                    'controlNumberLiteral' => $certificate->control_number_literal,
                    'isReleased' => $certificate->isReleased(),
                    'releaseStatusLabel' => $certificate->isReleased() ? 'Released' : 'Awaiting release authorization',
                    'detailUrl' => $canViewCertificates
                        ? route('staff.cogs.certificates.show', ['certificate' => $certificate->id], false)
                        : null,
                ] : null,
                'conflictingCertificate' => $conflictingCert instanceof CogsCertificate ? [
                    'id' => (string) $conflictingCert->id,
                    'controlNumberLiteral' => $conflictingCert->control_number_literal,
                    'detailUrl' => $canViewCertificates
                        ? route('staff.cogs.certificates.show', ['certificate' => $conflictingCert->id], false)
                        : null,
                ] : null,
            ];
        }

        return [
            ...self::applyRunSummary($run),
            'selectedRowIds' => array_map(static fn (int $id): string => (string) $id, $run->selected_row_ids),
            'items' => $items,
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function sourceFormatOptions(): array
    {
        return array_map(
            static fn (ReturnedControlBatchSourceFormat $format): array => [
                'value' => $format->value,
                'label' => $format->label(),
            ],
            ReturnedControlBatchSourceFormat::cases(),
        );
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function eligibilityOptions(): array
    {
        return array_map(
            static fn (ReturnedControlBatchRowEligibility $eligibility): array => [
                'value' => $eligibility->value,
                'label' => $eligibility->label(),
            ],
            ReturnedControlBatchRowEligibility::cases(),
        );
    }

    /**
     * @return list<string>
     */
    private static function extractStringList(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        $items = [];

        foreach ($raw as $value) {
            if (is_string($value) && $value !== '') {
                $items[] = $value;
            }
        }

        return $items;
    }
}
