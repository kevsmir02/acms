<?php

namespace App\Support\Pma;

use App\Enums\FeeScheduleComponentType;
use App\Enums\ObligationStatus;
use App\Enums\PmaNoRemittanceReason;
use App\Enums\PmaReturnedControlLinkageMode;
use App\Enums\ReturnedControlBatchRowConflictReason;
use App\Enums\ReturnedControlBatchRowEligibility;
use App\Enums\ReturnedControlStagingStatus;
use App\Models\CogsCertificate;
use App\Models\CogsControlNumberRequest;
use App\Models\CogsControlNumberRequestLink;
use App\Models\FiscalYear;
use App\Models\Member;
use App\Models\Obligation;
use App\Models\PmaRemittanceFiling;
use App\Models\ReturnedControlNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class ReturnedControlBatchRowEvaluator
{
    public function evaluate(ParsedReturnedControlBatchExport $export): EvaluatedReturnedControlBatch
    {
        $allMembers = Member::query()
            ->with('classification:id,name')
            ->select([
                'id',
                'first_name',
                'middle_name',
                'last_name',
                'pma_number',
                'membership_classification',
                'membership_classification_id',
            ])
            ->get();

        $membersById = $allMembers->keyBy('id');

        $fiscalYears = FiscalYear::query()->get(['id', 'label']);
        $fiscalYearsById = $fiscalYears->keyBy('id');
        $fiscalYearsByLabel = [];

        foreach ($fiscalYears as $fy) {
            $fiscalYearsByLabel[mb_strtolower(trim($fy->label), 'UTF-8')] = $fy;
        }

        $filings = PmaRemittanceFiling::query()->get(['id', 'report_reference']);
        $filingsById = $filings->keyBy('id');
        $filingsByRef = [];

        foreach ($filings as $filing) {
            $filingsByRef[mb_strtolower(trim($filing->report_reference), 'UTF-8')] = $filing;
        }

        $cogsRequests = CogsControlNumberRequest::query()->get(['id', 'request_reference', 'request_reference_normalized']);
        $cogsRequestsById = $cogsRequests->keyBy('id');
        $cogsRequestsByNormalized = [];

        foreach ($cogsRequests as $cogsRequest) {
            $cogsRequestsByNormalized[$cogsRequest->request_reference_normalized] = $cogsRequest;
        }

        $requestLinks = CogsControlNumberRequestLink::query()->get([
            'id',
            'pma_remittance_filing_id',
            'cogs_control_number_request_id',
        ]);

        $linksByFiling = [];
        $linksByPair = [];

        foreach ($requestLinks as $link) {
            $linksByFiling[$link->pma_remittance_filing_id][] = $link;
            $linksByPair[$link->pma_remittance_filing_id.':'.$link->cogs_control_number_request_id] = $link;
        }

        $allLookupTokens = $this->collectAllLookupTokens($export->rows);
        $existingReturnedControls = $this->loadConflictingReturnedControls($allLookupTokens);
        $existingCertificates = $this->loadConflictingCertificates($allLookupTokens);

        $evaluatedRows = [];
        $tokenOccurrences = [];

        foreach ($export->rows as $index => $parsedRow) {
            $evaluated = $this->evaluateSingleRow(
                row: $parsedRow,
                allMembers: $allMembers,
                membersById: $membersById,
                fiscalYearsById: $fiscalYearsById,
                fiscalYearsByLabel: $fiscalYearsByLabel,
                filingsById: $filingsById,
                filingsByRef: $filingsByRef,
                cogsRequestsById: $cogsRequestsById,
                cogsRequestsByNormalized: $cogsRequestsByNormalized,
                linksByFiling: $linksByFiling,
                linksByPair: $linksByPair,
                existingReturnedControls: $existingReturnedControls,
                existingCertificates: $existingCertificates,
            );

            $evaluatedRows[$index] = $evaluated;

            if ($evaluated['review_eligibility'] !== ReturnedControlBatchRowEligibility::Unsupported->value) {
                $rowTokens = $this->extractRowLookupTokens(
                    $evaluated['control_number_normalized'],
                    $evaluated['match_evidence']['detected_compound_tokens'] ?? [],
                );

                foreach ($rowTokens as $token) {
                    $tokenOccurrences[$token][] = $index;
                }
            }
        }

        foreach ($tokenOccurrences as $indices) {
            $uniqueIndices = array_values(array_unique($indices));

            if (count($uniqueIndices) < 2) {
                continue;
            }

            foreach ($uniqueIndices as $rowIndex) {
                $otherRefs = [];

                foreach ($uniqueIndices as $otherIndex) {
                    if ($otherIndex === $rowIndex) {
                        continue;
                    }

                    $other = $evaluatedRows[$otherIndex];
                    $refKey = $other['source_tab'].':'.$other['source_row_number'];
                    $otherRefs[$refKey] = [
                        'source_tab' => $other['source_tab'],
                        'source_row_number' => $other['source_row_number'],
                        'control_number_literal' => $other['control_number_literal'],
                    ];
                }

                $existingRefs = is_array($evaluatedRows[$rowIndex]['match_evidence']['batch_duplicate_row_refs'] ?? null)
                    ? $evaluatedRows[$rowIndex]['match_evidence']['batch_duplicate_row_refs']
                    : [];

                foreach ($existingRefs as $existingRef) {
                    if (is_array($existingRef) && isset($existingRef['source_tab'], $existingRef['source_row_number'])) {
                        $refKey = $existingRef['source_tab'].':'.$existingRef['source_row_number'];
                        $otherRefs[$refKey] = $existingRef;
                    }
                }

                $evaluatedRows[$rowIndex]['match_evidence']['batch_duplicate_row_refs'] = array_values($otherRefs);
                $evaluatedRows[$rowIndex]['conflict_reasons'][] = ReturnedControlBatchRowConflictReason::RepeatedControlNumberWithinBatch->value;
            }
        }

        $readyCount = 0;
        $heldCount = 0;
        $unsupportedCount = 0;
        $multiReportCount = 0;
        $repeatedCount = 0;

        $repeatedReasonValues = [
            ReturnedControlBatchRowConflictReason::RepeatedControlNumberWithinBatch->value,
            ReturnedControlBatchRowConflictReason::RepeatedControlNumberAcrossMembers->value,
            ReturnedControlBatchRowConflictReason::RepeatedControlNumberConflict->value,
            ReturnedControlBatchRowConflictReason::RepeatedControlNumberIssuedCertificate->value,
        ];

        $tabBuckets = [];

        foreach ($export->tabs as $tabName) {
            $tabBuckets[$tabName] = [
                'tab_name' => $tabName,
                'total_rows' => 0,
                'ready_for_review' => 0,
                'held' => 0,
                'unsupported' => 0,
                'fiscal_periods' => [],
            ];
        }

        $periodBuckets = [];

        foreach ($evaluatedRows as $index => $row) {
            $uniqueConflicts = array_values(array_unique($row['conflict_reasons']));
            $evaluatedRows[$index]['conflict_reasons'] = $uniqueConflicts;

            if ($row['review_eligibility'] !== ReturnedControlBatchRowEligibility::Unsupported->value) {
                $eligibility = $uniqueConflicts === []
                    ? ReturnedControlBatchRowEligibility::ReadyForReview->value
                    : ReturnedControlBatchRowEligibility::Held->value;
                $evaluatedRows[$index]['review_eligibility'] = $eligibility;
            } else {
                $eligibility = ReturnedControlBatchRowEligibility::Unsupported->value;
            }

            if ($eligibility === ReturnedControlBatchRowEligibility::ReadyForReview->value) {
                $readyCount++;
            } elseif ($eligibility === ReturnedControlBatchRowEligibility::Held->value) {
                $heldCount++;
            } else {
                $unsupportedCount++;
            }

            if ($row['is_multi_report_reference']) {
                $multiReportCount++;
            }

            if (array_intersect($uniqueConflicts, $repeatedReasonValues) !== []) {
                $repeatedCount++;
            }

            $tabName = $row['source_tab'];

            if (! isset($tabBuckets[$tabName])) {
                $tabBuckets[$tabName] = [
                    'tab_name' => $tabName,
                    'total_rows' => 0,
                    'ready_for_review' => 0,
                    'held' => 0,
                    'unsupported' => 0,
                    'fiscal_periods' => [],
                ];
            }

            $tabBuckets[$tabName]['total_rows']++;
            $tabBuckets[$tabName][$eligibility]++;

            $resolvedFyId = $row['fiscal_year_id'];
            $resolvedFyLabel = $resolvedFyId !== null && $fiscalYearsById->has($resolvedFyId)
                ? $fiscalYearsById->get($resolvedFyId)->label
                : null;
            $periodKey = $resolvedFyId !== null ? 'fy:'.$resolvedFyId : 'missing';
            $periodDisplayLabel = $resolvedFyLabel ?? 'Missing fiscal period';

            $tabBuckets[$tabName]['fiscal_periods'][$periodDisplayLabel] = true;

            if (! isset($periodBuckets[$periodKey])) {
                $periodBuckets[$periodKey] = [
                    'fiscal_year_id' => $resolvedFyId,
                    'fiscal_period_label' => $periodDisplayLabel,
                    'is_missing' => $resolvedFyId === null,
                    'total_rows' => 0,
                    'ready_for_review' => 0,
                    'held' => 0,
                    'unsupported' => 0,
                ];
            }

            $periodBuckets[$periodKey]['total_rows']++;
            $periodBuckets[$periodKey][$eligibility]++;
        }

        $tabSummaries = array_values(array_map(
            static function (array $bucket): array {
                $periods = array_keys($bucket['fiscal_periods']);
                sort($periods);

                return [
                    'tab_name' => $bucket['tab_name'],
                    'total_rows' => $bucket['total_rows'],
                    'ready_for_review' => $bucket['ready_for_review'],
                    'held' => $bucket['held'],
                    'unsupported' => $bucket['unsupported'],
                    'fiscal_periods' => $periods,
                ];
            },
            $tabBuckets,
        ));

        $periodSummaries = array_values($periodBuckets);
        usort($periodSummaries, static function (array $a, array $b): int {
            if ($a['is_missing'] !== $b['is_missing']) {
                return $a['is_missing'] ? 1 : -1;
            }

            return strcmp((string) $a['fiscal_period_label'], (string) $b['fiscal_period_label']);
        });

        return new EvaluatedReturnedControlBatch(
            tabCount: count($export->tabs),
            totalRowCount: count($evaluatedRows),
            readyForReviewCount: $readyCount,
            heldCount: $heldCount,
            unsupportedCount: $unsupportedCount,
            multiReportRowCount: $multiReportCount,
            repeatedControlRowCount: $repeatedCount,
            tabSummaries: $tabSummaries,
            periodSummaries: $periodSummaries,
            rows: array_values($evaluatedRows),
        );
    }

    /**
     * @param  Collection<int, Member>  $allMembers
     * @param  Collection<int, Member>  $membersById
     * @param  Collection<int, FiscalYear>  $fiscalYearsById
     * @param  array<string, FiscalYear>  $fiscalYearsByLabel
     * @param  Collection<int, PmaRemittanceFiling>  $filingsById
     * @param  array<string, PmaRemittanceFiling>  $filingsByRef
     * @param  Collection<int, CogsControlNumberRequest>  $cogsRequestsById
     * @param  array<string, CogsControlNumberRequest>  $cogsRequestsByNormalized
     * @param  array<int, list<CogsControlNumberRequestLink>>  $linksByFiling
     * @param  array<string, CogsControlNumberRequestLink>  $linksByPair
     * @param  Collection<int, ReturnedControlNumber>  $existingReturnedControls
     * @param  Collection<int, CogsCertificate>  $existingCertificates
     * @return array<string, mixed>
     */
    private function evaluateSingleRow(
        ParsedReturnedControlBatchRow $row,
        Collection $allMembers,
        Collection $membersById,
        Collection $fiscalYearsById,
        array $fiscalYearsByLabel,
        Collection $filingsById,
        array $filingsByRef,
        Collection $cogsRequestsById,
        array $cogsRequestsByNormalized,
        array $linksByFiling,
        array $linksByPair,
        Collection $existingReturnedControls,
        Collection $existingCertificates,
    ): array {
        $unsupportedReasons = [];
        $unsupportedDetails = [];

        if ($row->isMalformedShape) {
            $unsupportedReasons[] = ReturnedControlBatchRowConflictReason::UnsupportedRowShape->value;
            $unsupportedDetails[] = 'Row contains malformed or non-scalar field values.';
        }

        if ($row->rowKind !== 'control_return') {
            $unsupportedReasons[] = ReturnedControlBatchRowConflictReason::UnsupportedRowShape->value;
            $unsupportedDetails[] = sprintf('Row kind "%s" is not a control_return row.', $row->rowKind);
        }

        $controlError = ReturnedControlNumberValidator::validateControlNumberLiteral($row->controlNumberLiteral ?? '');

        if ($controlError !== null) {
            $unsupportedReasons[] = ReturnedControlBatchRowConflictReason::MissingOrInvalidControlNumber->value;
            $unsupportedDetails[] = $controlError;
        }

        if ($row->memberId === null && $row->reportedMemberName === null && $row->reportedPmaNumber === null) {
            $unsupportedReasons[] = ReturnedControlBatchRowConflictReason::MissingMemberIdentity->value;
            $unsupportedDetails[] = 'No member_id, reported_member_name, or reported_pma_number supplied.';
        }

        if ($row->rawLinkageMode !== null && PmaReturnedControlLinkageMode::tryFrom($row->rawLinkageMode) === null) {
            $unsupportedReasons[] = ReturnedControlBatchRowConflictReason::UnsupportedRowShape->value;
            $unsupportedDetails[] = sprintf('Unsupported remittance_linkage_mode "%s".', $row->rawLinkageMode);
        }

        $sourceRefError = ReturnedControlNumberValidator::validateReturnSourceReference($row->returnSourceReference);

        if ($sourceRefError !== null) {
            $unsupportedReasons[] = ReturnedControlBatchRowConflictReason::UnsupportedRowShape->value;
            $unsupportedDetails[] = $sourceRefError;
        }

        if ($row->reportedMemberName !== null && mb_strlen($row->reportedMemberName, 'UTF-8') > 255) {
            $unsupportedReasons[] = ReturnedControlBatchRowConflictReason::UnsupportedRowShape->value;
            $unsupportedDetails[] = 'Reported member name exceeds 255 characters.';
        }

        if ($row->reportedPmaNumber !== null && mb_strlen($row->reportedPmaNumber, 'UTF-8') > 64) {
            $unsupportedReasons[] = ReturnedControlBatchRowConflictReason::UnsupportedRowShape->value;
            $unsupportedDetails[] = 'Reported PMA number exceeds 64 characters.';
        }

        if ($row->reportedFiscalPeriod !== null && mb_strlen($row->reportedFiscalPeriod, 'UTF-8') > 128) {
            $unsupportedReasons[] = ReturnedControlBatchRowConflictReason::UnsupportedRowShape->value;
            $unsupportedDetails[] = 'Reported fiscal period exceeds 128 characters.';
        }

        if ($row->provenanceNotes !== null && mb_strlen($row->provenanceNotes, 'UTF-8') > 2000) {
            $unsupportedReasons[] = ReturnedControlBatchRowConflictReason::UnsupportedRowShape->value;
            $unsupportedDetails[] = 'Row notes exceed 2000 characters.';
        }

        $resolvedFiscalYear = $this->resolveFiscalYear($row, $fiscalYearsById, $fiscalYearsByLabel);

        if ($unsupportedReasons !== []) {
            $safeControlLiteral = $controlError === null && $row->controlNumberLiteral !== null
                ? ReturnedControlNumberValidator::normalizeLiteral($row->controlNumberLiteral)
                : null;
            $safeControlNormalized = $safeControlLiteral !== null
                ? ReturnedControlNumberValidator::normalizeControlNumberKey($safeControlLiteral)
                : null;

            return [
                'row_sequence' => $row->rowSequence,
                'source_tab' => $row->sourceTab,
                'source_row_number' => $row->sourceRowNumber,
                'row_kind' => $row->rowKind,
                'control_number_literal' => $safeControlLiteral,
                'control_number_normalized' => $safeControlNormalized,
                'is_compound_reference' => false,
                'is_multi_report_reference' => false,
                'return_source_reference' => $sourceRefError === null ? $row->returnSourceReference : null,
                'member_id' => null,
                'reported_member_name' => $row->reportedMemberName !== null ? mb_substr($row->reportedMemberName, 0, 255, 'UTF-8') : null,
                'reported_pma_number' => $row->reportedPmaNumber !== null ? mb_substr($row->reportedPmaNumber, 0, 64, 'UTF-8') : null,
                'fiscal_year_id' => $resolvedFiscalYear?->id,
                'reported_fiscal_period' => $row->reportedFiscalPeriod !== null ? mb_substr($row->reportedFiscalPeriod, 0, 128, 'UTF-8') : null,
                'external_return_date' => null,
                'external_return_date_unknown' => true,
                'external_issuance_date' => null,
                'external_issuance_date_unknown' => true,
                'remittance_linkage_mode' => PmaReturnedControlLinkageMode::UnlinkedPendingEvidence->value,
                'matched_filing_ids' => [],
                'matched_request_ids' => [],
                'matched_request_link_ids' => [],
                'reported_filing_references' => $row->filingReferences,
                'reported_request_references' => $row->requestReferences,
                'no_remittance_reason' => null,
                'no_remittance_evidence_source' => null,
                'no_remittance_evidence_basis' => null,
                'no_remittance_confirmed' => false,
                'review_eligibility' => ReturnedControlBatchRowEligibility::Unsupported->value,
                'conflict_reasons' => array_values(array_unique($unsupportedReasons)),
                'match_evidence' => [
                    'unsupported_details' => $unsupportedDetails,
                ],
                'raw_row_payload' => $row->rawPayload,
                'provenance_notes' => $row->provenanceNotes !== null ? mb_substr($row->provenanceNotes, 0, 2000, 'UTF-8') : null,
            ];
        }

        $normalizedLiteral = ReturnedControlNumberValidator::normalizeLiteral((string) $row->controlNumberLiteral);
        $controlNormalized = ReturnedControlNumberValidator::normalizeControlNumberKey($normalizedLiteral);
        $compoundAnalysis = ReturnedControlNumberValidator::analyzeCompoundReference($normalizedLiteral);

        $conflictReasons = [];
        $matchEvidence = [];

        if ($compoundAnalysis['isCompound']) {
            $conflictReasons[] = ReturnedControlBatchRowConflictReason::CompoundControlReference->value;
            $matchEvidence['detected_compound_tokens'] = $compoundAnalysis['tokens'];
        }

        [$matchedMember, $memberConflictReason, $memberEvidence] = $this->evaluateMemberMatch(
            row: $row,
            allMembers: $allMembers,
            membersById: $membersById,
        );

        if ($memberConflictReason !== null) {
            $conflictReasons[] = $memberConflictReason->value;
        }

        $matchEvidence = [...$matchEvidence, ...$memberEvidence];

        if ($resolvedFiscalYear === null) {
            $conflictReasons[] = ReturnedControlBatchRowConflictReason::MissingFiscalPeriod->value;
        }

        $externalReturnDate = null;
        $externalReturnDateUnknown = true;

        if ($row->rawExternalReturnDate === null) {
            $conflictReasons[] = ReturnedControlBatchRowConflictReason::MissingReturnDate->value;
        } elseif (! ReturnedControlNumberValidator::isValidDateString($row->rawExternalReturnDate)) {
            $conflictReasons[] = ReturnedControlBatchRowConflictReason::InvalidExternalDate->value;
            $matchEvidence['invalid_external_return_date'] = $row->rawExternalReturnDate;
        } else {
            $externalReturnDate = $row->rawExternalReturnDate;
            $externalReturnDateUnknown = false;
        }

        $externalIssuanceDate = null;
        $externalIssuanceDateUnknown = true;

        if ($row->rawExternalIssuanceDate !== null) {
            if (! ReturnedControlNumberValidator::isValidDateString($row->rawExternalIssuanceDate)) {
                $conflictReasons[] = ReturnedControlBatchRowConflictReason::InvalidExternalDate->value;
                $matchEvidence['invalid_external_issuance_date'] = $row->rawExternalIssuanceDate;
            } else {
                $externalIssuanceDate = $row->rawExternalIssuanceDate;
                $externalIssuanceDateUnknown = false;
            }
        }

        $linkageMode = $this->resolveLinkageMode($row);
        $matchedFilingIds = [];
        $matchedRequestIds = [];
        $matchedRequestLinkIds = [];
        $isMultiReport = false;
        $noRemittanceReason = null;
        $noRemittanceSource = null;
        $noRemittanceBasis = null;
        $noRemittanceConfirmed = false;

        if ($linkageMode === PmaReturnedControlLinkageMode::UnlinkedPendingEvidence) {
            $conflictReasons[] = ReturnedControlBatchRowConflictReason::PendingRemittanceEvidence->value;
        } elseif ($linkageMode === PmaReturnedControlLinkageMode::EvidencedNoRemittance) {
            $parsedReason = $row->rawNoRemittanceReason !== null
                ? PmaNoRemittanceReason::tryFrom($row->rawNoRemittanceReason)
                : null;
            $noRemErrors = ReturnedControlNumberValidator::validateNoRemittanceEvidence(
                reason: $parsedReason,
                evidenceSource: $row->noRemittanceEvidenceSource,
                evidenceBasis: $row->noRemittanceEvidenceBasis,
                confirmed: $row->noRemittanceConfirmed,
            );

            if ($row->filingReferences !== [] || $row->filingIds !== []) {
                $noRemErrors['filing_references'] = 'An evidenced no-remittance row must not attach PMA remittance filings.';
            }

            if ($noRemErrors !== []) {
                $conflictReasons[] = ReturnedControlBatchRowConflictReason::IncompleteNoRemittanceEvidence->value;
                $matchEvidence['no_remittance_errors'] = $noRemErrors;
            }

            $noRemittanceReason = $parsedReason?->value;
            $noRemittanceSource = $row->noRemittanceEvidenceSource;
            $noRemittanceBasis = $row->noRemittanceEvidenceBasis;
            $noRemittanceConfirmed = $row->noRemittanceConfirmed;

            if ($row->requestReferences !== [] || $row->requestIds !== []) {
                [$resolvedReqIds, $unresolvedReqRefs] = $this->resolveRequests($row, $cogsRequestsById, $cogsRequestsByNormalized);
                $matchedRequestIds = $resolvedReqIds;

                if ($unresolvedReqRefs !== []) {
                    $conflictReasons[] = ReturnedControlBatchRowConflictReason::UnresolvedRemittanceReference->value;
                    $matchEvidence['unresolved_request_references'] = $unresolvedReqRefs;
                }
            }

            if ($matchedMember !== null) {
                $matchEvidence['operational_exemption_observed'] = $this->observeOperationalPmaExemption(
                    member: $matchedMember,
                    fiscalYear: $resolvedFiscalYear,
                );
            }
        } else {
            [$matchedFilingIds, $unresolvedFilingRefs] = $this->resolveFilings($row, $filingsById, $filingsByRef);
            [$matchedRequestIds, $unresolvedRequestRefs] = $this->resolveRequests($row, $cogsRequestsById, $cogsRequestsByNormalized);

            $totalReportedFilings = count($row->filingReferences) + count($row->filingIds);
            $totalReportedRequests = count($row->requestReferences) + count($row->requestIds);
            $isMultiReport = $totalReportedFilings > 1 || count($matchedFilingIds) > 1 || count($matchedRequestIds) > 1;

            if ($totalReportedFilings === 0 && $totalReportedRequests === 0) {
                $conflictReasons[] = ReturnedControlBatchRowConflictReason::PendingRemittanceEvidence->value;
            }

            if ($unresolvedFilingRefs !== [] || $unresolvedRequestRefs !== []) {
                $conflictReasons[] = ReturnedControlBatchRowConflictReason::UnresolvedRemittanceReference->value;

                if ($unresolvedFilingRefs !== []) {
                    $matchEvidence['unresolved_filing_references'] = $unresolvedFilingRefs;
                }

                if ($unresolvedRequestRefs !== []) {
                    $matchEvidence['unresolved_request_references'] = $unresolvedRequestRefs;
                }
            }

            if ($matchedFilingIds !== [] && $matchedRequestIds !== []) {
                foreach ($matchedFilingIds as $filingId) {
                    foreach ($matchedRequestIds as $requestId) {
                        $pairKey = $filingId.':'.$requestId;

                        if (isset($linksByPair[$pairKey])) {
                            $matchedRequestLinkIds[] = $linksByPair[$pairKey]->id;
                        }
                    }
                }
            } elseif (count($matchedFilingIds) === 1) {
                $singleFilingLinks = $linksByFiling[$matchedFilingIds[0]] ?? [];

                if (count($singleFilingLinks) === 1) {
                    $matchedRequestIds = [$singleFilingLinks[0]->cogs_control_number_request_id];
                    $matchedRequestLinkIds = [$singleFilingLinks[0]->id];
                }
            } elseif (count($matchedFilingIds) > 1) {
                $sharedRequestIds = null;

                foreach ($matchedFilingIds as $filingId) {
                    $filingReqIds = array_values(array_unique(array_map(
                        static fn (CogsControlNumberRequestLink $link): int => $link->cogs_control_number_request_id,
                        $linksByFiling[$filingId] ?? [],
                    )));

                    $sharedRequestIds = $sharedRequestIds === null
                        ? $filingReqIds
                        : array_values(array_intersect($sharedRequestIds, $filingReqIds));
                }

                if (count($sharedRequestIds) === 1) {
                    $sharedReqId = $sharedRequestIds[0];
                    $matchedRequestIds = [$sharedReqId];

                    foreach ($matchedFilingIds as $filingId) {
                        $pairKey = $filingId.':'.$sharedReqId;

                        if (isset($linksByPair[$pairKey])) {
                            $matchedRequestLinkIds[] = $linksByPair[$pairKey]->id;
                        }
                    }
                }
            }

            $matchedRequestLinkIds = array_values(array_unique($matchedRequestLinkIds));

            if (count($matchedFilingIds) > 1) {
                $coveredBySingleConfirmedRequest = false;

                foreach ($matchedRequestIds as $requestId) {
                    $allLinked = true;

                    foreach ($matchedFilingIds as $filingId) {
                        if (! isset($linksByPair[$filingId.':'.$requestId])) {
                            $allLinked = false;
                            break;
                        }
                    }

                    if ($allLinked) {
                        $coveredBySingleConfirmedRequest = true;
                        break;
                    }
                }

                if (! $coveredBySingleConfirmedRequest) {
                    $conflictReasons[] = ReturnedControlBatchRowConflictReason::UnconfirmedMultiReportLinkage->value;
                }
            }
        }

        $lookupTokens = $this->extractRowLookupTokens($controlNormalized, $compoundAnalysis['tokens']);
        $conflictingReturnedControls = $this->matchExistingReturnedControls($lookupTokens, $existingReturnedControls);

        if ($conflictingReturnedControls->isNotEmpty()) {
            $matchEvidence['conflicting_returned_control_ids'] = $conflictingReturnedControls
                ->pluck('id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->values()
                ->all();

            $hasOtherMemberConflict = $conflictingReturnedControls->contains(
                static fn (ReturnedControlNumber $existing): bool => $matchedMember === null
                    || $existing->member_id === null
                    || $existing->member_id !== $matchedMember->id
            );

            $conflictReasons[] = $hasOtherMemberConflict
                ? ReturnedControlBatchRowConflictReason::RepeatedControlNumberAcrossMembers->value
                : ReturnedControlBatchRowConflictReason::RepeatedControlNumberConflict->value;
        }

        $conflictingCertificates = $this->matchExistingCertificates($lookupTokens, $existingCertificates);

        if ($conflictingCertificates->isNotEmpty()) {
            $matchEvidence['conflicting_cogs_certificate_ids'] = $conflictingCertificates
                ->pluck('id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->values()
                ->all();
            $conflictReasons[] = ReturnedControlBatchRowConflictReason::RepeatedControlNumberIssuedCertificate->value;
        }

        return [
            'row_sequence' => $row->rowSequence,
            'source_tab' => $row->sourceTab,
            'source_row_number' => $row->sourceRowNumber,
            'row_kind' => $row->rowKind,
            'control_number_literal' => $normalizedLiteral,
            'control_number_normalized' => $controlNormalized,
            'is_compound_reference' => $compoundAnalysis['isCompound'],
            'is_multi_report_reference' => $isMultiReport,
            'return_source_reference' => $row->returnSourceReference,
            'member_id' => $matchedMember?->id,
            'reported_member_name' => $row->reportedMemberName ?? $matchedMember?->fullName(),
            'reported_pma_number' => $row->reportedPmaNumber,
            'fiscal_year_id' => $resolvedFiscalYear?->id,
            'reported_fiscal_period' => $row->reportedFiscalPeriod ?? $resolvedFiscalYear?->label,
            'external_return_date' => $externalReturnDate,
            'external_return_date_unknown' => $externalReturnDateUnknown,
            'external_issuance_date' => $externalIssuanceDate,
            'external_issuance_date_unknown' => $externalIssuanceDateUnknown,
            'remittance_linkage_mode' => $linkageMode->value,
            'matched_filing_ids' => $matchedFilingIds,
            'matched_request_ids' => $matchedRequestIds,
            'matched_request_link_ids' => $matchedRequestLinkIds,
            'reported_filing_references' => $row->filingReferences,
            'reported_request_references' => $row->requestReferences,
            'no_remittance_reason' => $noRemittanceReason,
            'no_remittance_evidence_source' => $noRemittanceSource,
            'no_remittance_evidence_basis' => $noRemittanceBasis,
            'no_remittance_confirmed' => $noRemittanceConfirmed,
            'review_eligibility' => ReturnedControlBatchRowEligibility::Held->value,
            'conflict_reasons' => array_values(array_unique($conflictReasons)),
            'match_evidence' => $matchEvidence,
            'raw_row_payload' => $row->rawPayload,
            'provenance_notes' => $row->provenanceNotes,
        ];
    }

    /**
     * @param  Collection<int, Member>  $allMembers
     * @param  Collection<int, Member>  $membersById
     * @return array{0: Member|null, 1: ReturnedControlBatchRowConflictReason|null, 2: array<string, mixed>}
     */
    private function evaluateMemberMatch(
        ParsedReturnedControlBatchRow $row,
        Collection $allMembers,
        Collection $membersById,
    ): array {
        $normalizedReportedPma = ReturnedControlNumberValidator::normalizePmaNumberForComparison($row->reportedPmaNumber);

        if ($row->memberId !== null) {
            $proposedMember = $membersById->get($row->memberId);

            if (! $proposedMember instanceof Member) {
                return [
                    null,
                    ReturnedControlBatchRowConflictReason::UnmatchedMember,
                    [
                        'member_match_basis' => 'explicit_member_id_missing',
                        'proposed_member_id' => $row->memberId,
                        'candidate_member_ids' => [],
                    ],
                ];
            }

            $memberPma = ReturnedControlNumberValidator::normalizePmaNumberForComparison($proposedMember->pma_number);
            $sameNameMembers = $this->findMembersWithSameName($proposedMember, $allMembers);

            if ($normalizedReportedPma !== null) {
                if ($memberPma === null || $memberPma !== $normalizedReportedPma) {
                    return [
                        null,
                        ReturnedControlBatchRowConflictReason::MemberIdentifierMismatch,
                        [
                            'member_match_basis' => 'identifier_mismatch',
                            'proposed_member_id' => $proposedMember->id,
                            'candidate_member_ids' => [$proposedMember->id],
                            'expected_pma_number' => $proposedMember->pma_number,
                            'reported_pma_number' => $row->reportedPmaNumber,
                        ],
                    ];
                }

                return [
                    $proposedMember,
                    null,
                    ['member_match_basis' => 'explicit_member_id_and_pma_number'],
                ];
            }

            if ($sameNameMembers->count() > 1) {
                return [
                    null,
                    ReturnedControlBatchRowConflictReason::AmbiguousSameNameMember,
                    [
                        'member_match_basis' => 'same_name_ambiguity',
                        'proposed_member_id' => $proposedMember->id,
                        'candidate_member_ids' => $sameNameMembers
                            ->pluck('id')
                            ->map(static fn (mixed $id): int => (int) $id)
                            ->values()
                            ->all(),
                    ],
                ];
            }

            return [
                $proposedMember,
                null,
                ['member_match_basis' => 'explicit_member_id'],
            ];
        }

        $pmaMatches = $normalizedReportedPma !== null
            ? $allMembers
                ->filter(static fn (Member $candidate): bool => ReturnedControlNumberValidator::normalizePmaNumberForComparison($candidate->pma_number) === $normalizedReportedPma)
                ->values()
            : collect();

        $nameMatches = $row->reportedMemberName !== null
            ? $this->findMembersMatchingName($row->reportedMemberName, $allMembers)
            : collect();

        if ($normalizedReportedPma !== null) {
            if ($pmaMatches->isEmpty()) {
                $candidateIds = $nameMatches->pluck('id')->map(static fn (mixed $id): int => (int) $id)->values()->all();

                return [
                    null,
                    ReturnedControlBatchRowConflictReason::UnmatchedMember,
                    [
                        'member_match_basis' => 'pma_number_unmatched',
                        'candidate_member_ids' => $candidateIds,
                    ],
                ];
            }

            if ($pmaMatches->count() > 1) {
                return [
                    null,
                    ReturnedControlBatchRowConflictReason::AmbiguousSameNameMember,
                    [
                        'member_match_basis' => 'duplicate_pma_number_candidates',
                        'candidate_member_ids' => $pmaMatches->pluck('id')->map(static fn (mixed $id): int => (int) $id)->values()->all(),
                    ],
                ];
            }

            /** @var Member $pmaMember */
            $pmaMember = $pmaMatches->first();

            if ($row->reportedMemberName !== null && ! $this->memberMatchesReportedName($pmaMember, $row->reportedMemberName)) {
                $candidateIds = $pmaMatches->merge($nameMatches)
                    ->unique('id')
                    ->pluck('id')
                    ->map(static fn (mixed $id): int => (int) $id)
                    ->values()
                    ->all();

                return [
                    null,
                    ReturnedControlBatchRowConflictReason::MemberIdentifierMismatch,
                    [
                        'member_match_basis' => 'pma_number_name_mismatch',
                        'candidate_member_ids' => $candidateIds,
                        'expected_member_name' => $pmaMember->fullName(),
                        'reported_member_name' => $row->reportedMemberName,
                        'reported_pma_number' => $row->reportedPmaNumber,
                    ],
                ];
            }

            return [
                $pmaMember,
                null,
                ['member_match_basis' => $row->reportedMemberName !== null ? 'pma_number_and_name' : 'pma_number'],
            ];
        }

        if ($nameMatches->isEmpty()) {
            return [
                null,
                ReturnedControlBatchRowConflictReason::UnmatchedMember,
                [
                    'member_match_basis' => 'name_unmatched',
                    'candidate_member_ids' => [],
                ],
            ];
        }

        $candidateIds = $nameMatches->pluck('id')->map(static fn (mixed $id): int => (int) $id)->values()->all();

        if ($nameMatches->count() > 1) {
            return [
                null,
                ReturnedControlBatchRowConflictReason::AmbiguousSameNameMember,
                [
                    'member_match_basis' => 'same_name_ambiguity',
                    'candidate_member_ids' => $candidateIds,
                ],
            ];
        }

        return [
            null,
            ReturnedControlBatchRowConflictReason::UnconfirmedMemberMatch,
            [
                'member_match_basis' => 'name_only_unconfirmed',
                'candidate_member_ids' => $candidateIds,
            ],
        ];
    }

    /**
     * @param  Collection<int, FiscalYear>  $fiscalYearsById
     * @param  array<string, FiscalYear>  $fiscalYearsByLabel
     */
    private function resolveFiscalYear(
        ParsedReturnedControlBatchRow $row,
        Collection $fiscalYearsById,
        array $fiscalYearsByLabel,
    ): ?FiscalYear {
        if ($row->fiscalYearId !== null) {
            return $fiscalYearsById->get($row->fiscalYearId);
        }

        if ($row->reportedFiscalPeriod === null) {
            return null;
        }

        $normalized = mb_strtolower(trim($row->reportedFiscalPeriod), 'UTF-8');

        return $fiscalYearsByLabel[$normalized] ?? null;
    }

    private function resolveLinkageMode(ParsedReturnedControlBatchRow $row): PmaReturnedControlLinkageMode
    {
        if ($row->rawLinkageMode !== null) {
            return PmaReturnedControlLinkageMode::from($row->rawLinkageMode);
        }

        if (
            $row->filingReferences !== []
            || $row->requestReferences !== []
            || $row->filingIds !== []
            || $row->requestIds !== []
        ) {
            return PmaReturnedControlLinkageMode::EvidencedRemittance;
        }

        if (
            $row->rawNoRemittanceReason !== null
            || $row->noRemittanceEvidenceSource !== null
            || $row->noRemittanceEvidenceBasis !== null
            || $row->noRemittanceConfirmed
        ) {
            return PmaReturnedControlLinkageMode::EvidencedNoRemittance;
        }

        return PmaReturnedControlLinkageMode::UnlinkedPendingEvidence;
    }

    /**
     * @param  Collection<int, PmaRemittanceFiling>  $filingsById
     * @param  array<string, PmaRemittanceFiling>  $filingsByRef
     * @return array{0: list<int>, 1: list<string>}
     */
    private function resolveFilings(
        ParsedReturnedControlBatchRow $row,
        Collection $filingsById,
        array $filingsByRef,
    ): array {
        $matchedIds = [];
        $unresolved = [];

        foreach ($row->filingIds as $filingId) {
            if ($filingsById->has($filingId)) {
                $matchedIds[$filingId] = $filingId;
            } else {
                $unresolved[] = 'Filing #'.$filingId;
            }
        }

        foreach ($row->filingReferences as $reference) {
            $key = mb_strtolower(trim($reference), 'UTF-8');

            if (isset($filingsByRef[$key])) {
                $id = $filingsByRef[$key]->id;
                $matchedIds[$id] = $id;
            } else {
                $unresolved[] = $reference;
            }
        }

        return [array_values($matchedIds), array_values(array_unique($unresolved))];
    }

    /**
     * @param  Collection<int, CogsControlNumberRequest>  $cogsRequestsById
     * @param  array<string, CogsControlNumberRequest>  $cogsRequestsByNormalized
     * @return array{0: list<int>, 1: list<string>}
     */
    private function resolveRequests(
        ParsedReturnedControlBatchRow $row,
        Collection $cogsRequestsById,
        array $cogsRequestsByNormalized,
    ): array {
        $matchedIds = [];
        $unresolved = [];

        foreach ($row->requestIds as $requestId) {
            if ($cogsRequestsById->has($requestId)) {
                $matchedIds[$requestId] = $requestId;
            } else {
                $unresolved[] = 'Request #'.$requestId;
            }
        }

        foreach ($row->requestReferences as $reference) {
            $normalized = CogsRequestLinkValidator::normalizeRequestReferenceKey($reference);

            if (isset($cogsRequestsByNormalized[$normalized])) {
                $id = $cogsRequestsByNormalized[$normalized]->id;
                $matchedIds[$id] = $id;
            } else {
                $unresolved[] = $reference;
            }
        }

        return [array_values($matchedIds), array_values(array_unique($unresolved))];
    }

    /**
     * @param  Collection<int, Member>  $allMembers
     * @return Collection<int, Member>
     */
    private function findMembersWithSameName(Member $member, Collection $allMembers): Collection
    {
        $targetFirstLast = ReturnedControlNumberValidator::normalizeNameForComparison(
            $member->first_name.' '.$member->last_name,
        );
        $targetFull = ReturnedControlNumberValidator::normalizeNameForComparison($member->fullName());

        return $allMembers
            ->filter(static function (Member $candidate) use ($targetFirstLast, $targetFull): bool {
                $candidateFirstLast = ReturnedControlNumberValidator::normalizeNameForComparison(
                    $candidate->first_name.' '.$candidate->last_name,
                );
                $candidateFull = ReturnedControlNumberValidator::normalizeNameForComparison($candidate->fullName());

                return $candidateFirstLast === $targetFirstLast || $candidateFull === $targetFull;
            })
            ->values();
    }

    /**
     * @param  Collection<int, Member>  $allMembers
     * @return Collection<int, Member>
     */
    private function findMembersMatchingName(string $reportedName, Collection $allMembers): Collection
    {
        return $allMembers
            ->filter(fn (Member $candidate): bool => $this->memberMatchesReportedName($candidate, $reportedName))
            ->values();
    }

    private function memberMatchesReportedName(Member $candidate, string $reportedName): bool
    {
        $target = ReturnedControlNumberValidator::normalizeNameForComparison($reportedName);
        $firstLast = ReturnedControlNumberValidator::normalizeNameForComparison($candidate->first_name.' '.$candidate->last_name);
        $full = ReturnedControlNumberValidator::normalizeNameForComparison($candidate->fullName());

        return $firstLast === $target || $full === $target;
    }

    /**
     * @param  list<ParsedReturnedControlBatchRow>  $rows
     * @return list<string>
     */
    private function collectAllLookupTokens(array $rows): array
    {
        $tokens = [];

        foreach ($rows as $row) {
            if ($row->rowKind !== 'control_return' || $row->controlNumberLiteral === null) {
                continue;
            }

            if (ReturnedControlNumberValidator::validateControlNumberLiteral($row->controlNumberLiteral) !== null) {
                continue;
            }

            $literal = ReturnedControlNumberValidator::normalizeLiteral($row->controlNumberLiteral);
            $normalized = ReturnedControlNumberValidator::normalizeControlNumberKey($literal);
            $compound = ReturnedControlNumberValidator::analyzeCompoundReference($literal);

            foreach ($this->extractRowLookupTokens($normalized, $compound['tokens']) as $token) {
                $tokens[$token] = $token;
            }
        }

        return array_values($tokens);
    }

    /**
     * @param  list<string>  $compoundTokens
     * @return list<string>
     */
    private function extractRowLookupTokens(?string $normalized, array $compoundTokens): array
    {
        $tokens = [];

        if ($normalized !== null && $normalized !== '') {
            $tokens[$normalized] = $normalized;
        }

        foreach ($compoundTokens as $token) {
            if ($token !== '') {
                $tokens[$token] = $token;
            }
        }

        return array_values($tokens);
    }

    /**
     * @param  list<string>  $lookupTokens
     * @return Collection<int, ReturnedControlNumber>
     */
    private function loadConflictingReturnedControls(array $lookupTokens): Collection
    {
        if ($lookupTokens === []) {
            return collect();
        }

        $placeholders = implode(', ', array_fill(0, count($lookupTokens), '?'));

        return ReturnedControlNumber::query()
            ->where('staging_status', '!=', ReturnedControlStagingStatus::Retired->value)
            ->where(static function (Builder $query) use ($lookupTokens, $placeholders): void {
                $query->whereIn('control_number_normalized', $lookupTokens)
                    ->orWhereRaw(
                        "EXISTS (SELECT 1 FROM jsonb_array_elements_text(COALESCE(match_diagnostics->'detected_compound_tokens', '[]'::jsonb)) AS tok WHERE tok IN ({$placeholders}))",
                        $lookupTokens,
                    );
            })
            ->orderBy('id')
            ->get(['id', 'control_number_normalized', 'member_id', 'match_diagnostics']);
    }

    /**
     * @param  list<string>  $lookupTokens
     * @return Collection<int, CogsCertificate>
     */
    private function loadConflictingCertificates(array $lookupTokens): Collection
    {
        if ($lookupTokens === []) {
            return collect();
        }

        return CogsCertificate::query()
            ->whereIn('control_number_normalized', $lookupTokens)
            ->orderBy('id')
            ->get(['id', 'control_number_normalized', 'member_id']);
    }

    /**
     * @param  list<string>  $lookupTokens
     * @param  Collection<int, ReturnedControlNumber>  $existingReturnedControls
     * @return Collection<int, ReturnedControlNumber>
     */
    private function matchExistingReturnedControls(array $lookupTokens, Collection $existingReturnedControls): Collection
    {
        if ($lookupTokens === [] || $existingReturnedControls->isEmpty()) {
            return collect();
        }

        $tokenSet = array_flip($lookupTokens);

        return $existingReturnedControls
            ->filter(static function (ReturnedControlNumber $record) use ($tokenSet): bool {
                if (isset($tokenSet[$record->control_number_normalized])) {
                    return true;
                }

                $compoundTokens = $record->match_diagnostics['detected_compound_tokens'] ?? [];

                if (is_array($compoundTokens)) {
                    foreach ($compoundTokens as $token) {
                        if (is_string($token) && isset($tokenSet[$token])) {
                            return true;
                        }
                    }
                }

                return false;
            })
            ->values();
    }

    /**
     * @param  list<string>  $lookupTokens
     * @param  Collection<int, CogsCertificate>  $existingCertificates
     * @return Collection<int, CogsCertificate>
     */
    private function matchExistingCertificates(array $lookupTokens, Collection $existingCertificates): Collection
    {
        if ($lookupTokens === [] || $existingCertificates->isEmpty()) {
            return collect();
        }

        $tokenSet = array_flip($lookupTokens);

        return $existingCertificates
            ->filter(static fn (CogsCertificate $cert): bool => isset($tokenSet[$cert->control_number_normalized]))
            ->values();
    }

    private function observeOperationalPmaExemption(Member $member, ?FiscalYear $fiscalYear): bool
    {
        $classification = mb_strtolower($member->membershipClassificationLabel(), 'UTF-8');

        if (str_contains($classification, 'life') || str_contains($classification, 'emeritus')) {
            return true;
        }

        if ($fiscalYear === null) {
            return false;
        }

        $obligations = Obligation::query()
            ->where('member_id', $member->id)
            ->where('fiscal_year_id', $fiscalYear->id)
            ->where('status', ObligationStatus::Active->value)
            ->get();

        foreach ($obligations as $obligation) {
            $breakdown = $obligation->component_breakdown ?? [];

            foreach ($breakdown as $component) {
                if (
                    $component['componentType'] === FeeScheduleComponentType::PmaDues->value
                    && $component['isExempt']
                ) {
                    return true;
                }
            }
        }

        return false;
    }
}
