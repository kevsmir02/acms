<?php

namespace App\Actions\Pma;

use App\Enums\FeeScheduleComponentType;
use App\Enums\ObligationStatus;
use App\Enums\PmaNoRemittanceReason;
use App\Enums\PmaReturnedControlLinkageMode;
use App\Enums\ReturnedControlHoldReason;
use App\Enums\ReturnedControlStagingStatus;
use App\Models\CogsControlNumberRequest;
use App\Models\CogsControlNumberRequestLink;
use App\Models\FiscalYear;
use App\Models\Member;
use App\Models\Obligation;
use App\Models\PmaRemittanceFiling;
use App\Models\ReturnedControlNumber;
use App\Models\User;
use App\Support\Pma\PmaStringNormalizer;
use App\Support\Pma\ReturnedControlNumberValidator;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class RecordReturnedControlNumber
{
    public function execute(
        User $actor,
        string $controlNumberLiteral,
        string $returnSource,
        ?string $returnSourceReference,
        ?int $memberId,
        ?string $reportedMemberName,
        ?string $reportedPmaNumber,
        ?int $fiscalYearId,
        ?string $reportedFiscalPeriod,
        ?string $externalReturnDate,
        bool $externalReturnDateUnknown,
        ?string $externalIssuanceDate,
        bool $externalIssuanceDateUnknown,
        PmaReturnedControlLinkageMode $remittanceLinkageMode,
        ?int $pmaRemittanceFilingId,
        ?int $cogsControlNumberRequestId,
        ?int $cogsControlNumberRequestLinkId,
        ?PmaNoRemittanceReason $noRemittanceReason,
        ?string $noRemittanceEvidenceSource,
        ?string $noRemittanceEvidenceBasis,
        bool $noRemittanceConfirmed,
        ?string $provenanceNotes = null,
        ?string $idempotencyKey = null,
    ): RecordReturnedControlNumberResult {
        $validationErrors = ReturnedControlNumberValidator::validate(
            controlNumberLiteral: $controlNumberLiteral,
            returnSource: $returnSource,
            returnSourceReference: $returnSourceReference,
            memberId: $memberId,
            reportedMemberName: $reportedMemberName,
            reportedPmaNumber: $reportedPmaNumber,
            fiscalYearId: $fiscalYearId,
            reportedFiscalPeriod: $reportedFiscalPeriod,
            externalReturnDate: $externalReturnDate,
            externalReturnDateUnknown: $externalReturnDateUnknown,
            externalIssuanceDate: $externalIssuanceDate,
            externalIssuanceDateUnknown: $externalIssuanceDateUnknown,
            remittanceLinkageMode: $remittanceLinkageMode,
            pmaRemittanceFilingId: $pmaRemittanceFilingId,
            cogsControlNumberRequestId: $cogsControlNumberRequestId,
            cogsControlNumberRequestLinkId: $cogsControlNumberRequestLinkId,
            noRemittanceReason: $noRemittanceReason,
            noRemittanceEvidenceSource: $noRemittanceEvidenceSource,
            noRemittanceEvidenceBasis: $noRemittanceEvidenceBasis,
            noRemittanceConfirmed: $noRemittanceConfirmed,
            provenanceNotes: $provenanceNotes,
            idempotencyKey: $idempotencyKey,
        );

        if ($validationErrors !== []) {
            throw ValidationException::withMessages($validationErrors);
        }

        $normalizedLiteral = ReturnedControlNumberValidator::normalizeLiteral($controlNumberLiteral);
        $controlNumberNormalized = ReturnedControlNumberValidator::normalizeControlNumberKey($normalizedLiteral);
        $compoundAnalysis = ReturnedControlNumberValidator::analyzeCompoundReference($normalizedLiteral);

        $normalizedSource = trim($returnSource);
        $normalizedSourceRef = PmaStringNormalizer::optionalString($returnSourceReference);
        $normalizedReportedName = PmaStringNormalizer::optionalString($reportedMemberName);
        $normalizedReportedPmaNumber = PmaStringNormalizer::optionalString($reportedPmaNumber);
        $normalizedReportedPeriod = PmaStringNormalizer::optionalString($reportedFiscalPeriod);
        $normalizedReturnDate = $externalReturnDateUnknown ? null : PmaStringNormalizer::optionalString($externalReturnDate);
        $normalizedIssuanceDate = $externalIssuanceDateUnknown ? null : PmaStringNormalizer::optionalString($externalIssuanceDate);
        $normalizedNoRemSource = $remittanceLinkageMode === PmaReturnedControlLinkageMode::EvidencedNoRemittance
            ? PmaStringNormalizer::optionalString($noRemittanceEvidenceSource)
            : null;
        $normalizedNoRemBasis = $remittanceLinkageMode === PmaReturnedControlLinkageMode::EvidencedNoRemittance
            ? PmaStringNormalizer::optionalString($noRemittanceEvidenceBasis)
            : null;
        $normalizedNotes = PmaStringNormalizer::optionalString($provenanceNotes);
        $normalizedIdempotencyKey = PmaStringNormalizer::optionalString($idempotencyKey);

        $proposedMember = $this->resolveProposedMember($memberId);
        $fiscalYear = $this->resolveFiscalYear($fiscalYearId);
        [$resolvedFilingId, $resolvedRequestId, $resolvedRequestLinkId] = $this->resolveCanonicalLinkage(
            remittanceLinkageMode: $remittanceLinkageMode,
            pmaRemittanceFilingId: $pmaRemittanceFilingId,
            cogsControlNumberRequestId: $cogsControlNumberRequestId,
            cogsControlNumberRequestLinkId: $cogsControlNumberRequestLinkId,
        );

        $submissionFingerprint = $this->computeSubmissionFingerprint([
            'control_number_literal' => $normalizedLiteral,
            'control_number_normalized' => $controlNumberNormalized,
            'return_source' => $normalizedSource,
            'return_source_reference' => $normalizedSourceRef,
            'proposed_member_id' => $proposedMember?->id,
            'reported_member_name' => $normalizedReportedName,
            'reported_pma_number' => ReturnedControlNumberValidator::normalizePmaNumberForComparison($normalizedReportedPmaNumber),
            'fiscal_year_id' => $fiscalYear?->id,
            'reported_fiscal_period' => $normalizedReportedPeriod,
            'external_return_date' => $normalizedReturnDate,
            'external_return_date_unknown' => $externalReturnDateUnknown,
            'external_issuance_date' => $normalizedIssuanceDate,
            'external_issuance_date_unknown' => $externalIssuanceDateUnknown,
            'remittance_linkage_mode' => $remittanceLinkageMode->value,
            'pma_remittance_filing_id' => $resolvedFilingId,
            'cogs_control_number_request_id' => $resolvedRequestId,
            'cogs_control_number_request_link_id' => $resolvedRequestLinkId,
            'no_remittance_reason' => $remittanceLinkageMode === PmaReturnedControlLinkageMode::EvidencedNoRemittance ? $noRemittanceReason?->value : null,
            'no_remittance_evidence_source' => $normalizedNoRemSource,
            'no_remittance_evidence_basis' => $normalizedNoRemBasis,
            'no_remittance_confirmed' => $remittanceLinkageMode === PmaReturnedControlLinkageMode::EvidencedNoRemittance && $noRemittanceConfirmed,
            'provenance_notes' => $normalizedNotes,
        ]);

        try {
            return DB::transaction(function () use (
                $actor,
                $normalizedLiteral,
                $controlNumberNormalized,
                $compoundAnalysis,
                $normalizedSource,
                $normalizedSourceRef,
                $proposedMember,
                $normalizedReportedName,
                $normalizedReportedPmaNumber,
                $fiscalYear,
                $normalizedReportedPeriod,
                $normalizedReturnDate,
                $externalReturnDateUnknown,
                $normalizedIssuanceDate,
                $externalIssuanceDateUnknown,
                $remittanceLinkageMode,
                $resolvedFilingId,
                $resolvedRequestId,
                $resolvedRequestLinkId,
                $noRemittanceReason,
                $normalizedNoRemSource,
                $normalizedNoRemBasis,
                $noRemittanceConfirmed,
                $normalizedNotes,
                $normalizedIdempotencyKey,
                $submissionFingerprint,
            ): RecordReturnedControlNumberResult {
                $lookupTokens = $this->buildLookupTokens($controlNumberNormalized, $compoundAnalysis['tokens']);

                $this->acquireTransactionLocks($lookupTokens, $normalizedIdempotencyKey);

                $existingReplay = $this->resolveExistingReplayOrConflict(
                    idempotencyKey: $normalizedIdempotencyKey,
                    submissionFingerprint: $submissionFingerprint,
                );

                if ($existingReplay !== null) {
                    return new RecordReturnedControlNumberResult($existingReplay, wasReplay: true);
                }

                $holdReasons = [];
                $diagnostics = [];

                [$matchedMember, $memberHoldReason, $memberDiagnostics] = $this->evaluateMemberMatch(
                    proposedMember: $proposedMember,
                    reportedMemberName: $normalizedReportedName,
                    reportedPmaNumber: $normalizedReportedPmaNumber,
                );

                if ($memberHoldReason !== null) {
                    $holdReasons[] = $memberHoldReason->value;
                }

                $diagnostics = [...$diagnostics, ...$memberDiagnostics];

                if ($fiscalYear === null) {
                    $holdReasons[] = ReturnedControlHoldReason::MissingFiscalPeriod->value;
                }

                if ($compoundAnalysis['isCompound']) {
                    $holdReasons[] = ReturnedControlHoldReason::CompoundControlReference->value;
                    $diagnostics['detected_compound_tokens'] = $compoundAnalysis['tokens'];
                }

                if ($remittanceLinkageMode === PmaReturnedControlLinkageMode::UnlinkedPendingEvidence) {
                    $holdReasons[] = ReturnedControlHoldReason::PendingRemittanceEvidence->value;
                }

                $conflictingRecords = $this->findConflictingReturnedControls($lookupTokens);

                if ($conflictingRecords->isNotEmpty()) {
                    $diagnostics['conflicting_returned_control_ids'] = $conflictingRecords
                        ->pluck('id')
                        ->map(static fn (mixed $id): int => (int) $id)
                        ->values()
                        ->all();

                    $hasOtherMemberConflict = $conflictingRecords->contains(
                        static fn (ReturnedControlNumber $existing): bool => $matchedMember === null
                            || $existing->member_id === null
                            || $existing->member_id !== $matchedMember->id
                    );

                    $holdReasons[] = $hasOtherMemberConflict
                        ? ReturnedControlHoldReason::RepeatedControlNumberAcrossMembers->value
                        : ReturnedControlHoldReason::RepeatedControlNumberConflict->value;
                }

                if (
                    $remittanceLinkageMode === PmaReturnedControlLinkageMode::EvidencedNoRemittance
                    && $matchedMember !== null
                ) {
                    $diagnostics['operational_exemption_observed'] = $this->observeOperationalPmaExemption(
                        member: $matchedMember,
                        fiscalYear: $fiscalYear,
                    );
                }

                $uniqueHoldReasons = array_values(array_unique($holdReasons));
                $stagingStatus = $uniqueHoldReasons === []
                    ? ReturnedControlStagingStatus::StagedForReview
                    : ReturnedControlStagingStatus::Held;

                $effectiveReportedName = $normalizedReportedName
                    ?? $proposedMember?->fullName();

                $returnedControl = ReturnedControlNumber::query()->create([
                    'control_number_literal' => $normalizedLiteral,
                    'control_number_normalized' => $controlNumberNormalized,
                    'is_compound_reference' => $compoundAnalysis['isCompound'],
                    'return_source' => $normalizedSource,
                    'return_source_reference' => $normalizedSourceRef,
                    'member_id' => $matchedMember?->id,
                    'reported_member_name' => $effectiveReportedName,
                    'reported_pma_number' => $normalizedReportedPmaNumber,
                    'fiscal_year_id' => $fiscalYear?->id,
                    'reported_fiscal_period' => $normalizedReportedPeriod ?? $fiscalYear?->label,
                    'external_return_date' => $normalizedReturnDate,
                    'external_return_date_unknown' => $externalReturnDateUnknown,
                    'external_issuance_date' => $normalizedIssuanceDate,
                    'external_issuance_date_unknown' => $externalIssuanceDateUnknown,
                    'remittance_linkage_mode' => $remittanceLinkageMode,
                    'pma_remittance_filing_id' => $resolvedFilingId,
                    'cogs_control_number_request_id' => $resolvedRequestId,
                    'cogs_control_number_request_link_id' => $resolvedRequestLinkId,
                    'no_remittance_reason' => $remittanceLinkageMode === PmaReturnedControlLinkageMode::EvidencedNoRemittance ? $noRemittanceReason : null,
                    'no_remittance_evidence_source' => $normalizedNoRemSource,
                    'no_remittance_evidence_basis' => $normalizedNoRemBasis,
                    'no_remittance_confirmed' => $remittanceLinkageMode === PmaReturnedControlLinkageMode::EvidencedNoRemittance && $noRemittanceConfirmed,
                    'staging_status' => $stagingStatus,
                    'hold_reasons' => $uniqueHoldReasons,
                    'match_diagnostics' => $diagnostics,
                    'provenance_notes' => $normalizedNotes,
                    'encoded_by_user_id' => $actor->id,
                    'encoded_at' => CarbonImmutable::now('UTC'),
                    'idempotency_key' => $normalizedIdempotencyKey,
                    'submission_fingerprint' => $submissionFingerprint,
                ]);

                return new RecordReturnedControlNumberResult($returnedControl, wasReplay: false);
            });
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (UniqueConstraintViolationException) {
            return $this->recoverAfterUniqueConstraintConflict(
                idempotencyKey: $normalizedIdempotencyKey,
                submissionFingerprint: $submissionFingerprint,
            );
        } catch (Throwable) {
            throw new ReturnedControlNumberPersistenceException;
        }
    }

    private function resolveProposedMember(?int $memberId): ?Member
    {
        if ($memberId === null) {
            return null;
        }

        $member = Member::query()->find($memberId);

        if ($member === null) {
            throw ValidationException::withMessages([
                'member_id' => 'The selected Member does not exist.',
            ]);
        }

        return $member;
    }

    private function resolveFiscalYear(?int $fiscalYearId): ?FiscalYear
    {
        if ($fiscalYearId === null) {
            return null;
        }

        $fiscalYear = FiscalYear::query()->find($fiscalYearId);

        if ($fiscalYear === null) {
            throw ValidationException::withMessages([
                'fiscal_year_id' => 'The selected Fiscal Year does not exist.',
            ]);
        }

        return $fiscalYear;
    }

    /**
     * @return array{0: int|null, 1: int|null, 2: int|null}
     */
    private function resolveCanonicalLinkage(
        PmaReturnedControlLinkageMode $remittanceLinkageMode,
        ?int $pmaRemittanceFilingId,
        ?int $cogsControlNumberRequestId,
        ?int $cogsControlNumberRequestLinkId,
    ): array {
        if ($remittanceLinkageMode === PmaReturnedControlLinkageMode::UnlinkedPendingEvidence) {
            return [null, null, null];
        }

        if ($remittanceLinkageMode === PmaReturnedControlLinkageMode::EvidencedNoRemittance) {
            if ($cogsControlNumberRequestId === null) {
                return [null, null, null];
            }

            $request = CogsControlNumberRequest::query()->find($cogsControlNumberRequestId);

            if ($request === null) {
                throw ValidationException::withMessages([
                    'cogs_control_number_request_id' => 'The selected COGS control-number request does not exist.',
                ]);
            }

            return [null, $request->id, null];
        }

        $resolvedFilingId = $pmaRemittanceFilingId;
        $resolvedRequestId = $cogsControlNumberRequestId;
        $resolvedRequestLinkId = $cogsControlNumberRequestLinkId;

        if ($resolvedRequestLinkId !== null) {
            $requestLink = CogsControlNumberRequestLink::query()->find($resolvedRequestLinkId);

            if ($requestLink === null) {
                throw ValidationException::withMessages([
                    'cogs_control_number_request_link_id' => 'The selected COGS request-to-filing link does not exist.',
                ]);
            }

            if ($resolvedFilingId !== null && $resolvedFilingId !== $requestLink->pma_remittance_filing_id) {
                throw ValidationException::withMessages([
                    'pma_remittance_filing_id' => 'The selected PMA remittance filing does not match the selected COGS request-to-filing link.',
                ]);
            }

            if ($resolvedRequestId !== null && $resolvedRequestId !== $requestLink->cogs_control_number_request_id) {
                throw ValidationException::withMessages([
                    'cogs_control_number_request_id' => 'The selected COGS control-number request does not match the selected COGS request-to-filing link.',
                ]);
            }

            return [
                $requestLink->pma_remittance_filing_id,
                $requestLink->cogs_control_number_request_id,
                $requestLink->id,
            ];
        }

        if ($resolvedFilingId !== null && ! PmaRemittanceFiling::query()->whereKey($resolvedFilingId)->exists()) {
            throw ValidationException::withMessages([
                'pma_remittance_filing_id' => 'The selected PMA remittance filing does not exist.',
            ]);
        }

        if ($resolvedRequestId !== null && ! CogsControlNumberRequest::query()->whereKey($resolvedRequestId)->exists()) {
            throw ValidationException::withMessages([
                'cogs_control_number_request_id' => 'The selected COGS control-number request does not exist.',
            ]);
        }

        if ($resolvedFilingId !== null && $resolvedRequestId !== null) {
            $matchingCanonicalLink = CogsControlNumberRequestLink::query()
                ->where('pma_remittance_filing_id', $resolvedFilingId)
                ->where('cogs_control_number_request_id', $resolvedRequestId)
                ->first();

            if ($matchingCanonicalLink !== null) {
                $resolvedRequestLinkId = $matchingCanonicalLink->id;
            }
        }

        return [$resolvedFilingId, $resolvedRequestId, $resolvedRequestLinkId];
    }

    /**
     * @param  list<string>  $compoundTokens
     * @return list<string>
     */
    private function buildLookupTokens(string $controlNumberNormalized, array $compoundTokens): array
    {
        return array_values(array_unique([$controlNumberNormalized, ...$compoundTokens]));
    }

    /**
     * @param  list<string>  $lookupTokens
     */
    private function acquireTransactionLocks(array $lookupTokens, ?string $idempotencyKey): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $lockKeys = [];

        foreach ($lookupTokens as $token) {
            $lockKeys[] = 'returned_control_number:'.$token;
        }

        if ($idempotencyKey !== null) {
            $lockKeys[] = 'returned_control_idem:'.$idempotencyKey;
        }

        $lockKeys = array_values(array_unique($lockKeys));
        sort($lockKeys);

        foreach ($lockKeys as $lockKey) {
            DB::statement('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [$lockKey]);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function computeSubmissionFingerprint(array $payload): string
    {
        return hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
    }

    private function resolveExistingReplayOrConflict(
        ?string $idempotencyKey,
        string $submissionFingerprint,
    ): ?ReturnedControlNumber {
        if ($idempotencyKey !== null) {
            $existingByKey = ReturnedControlNumber::query()
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existingByKey !== null) {
                if (hash_equals($existingByKey->submission_fingerprint, $submissionFingerprint)) {
                    return $existingByKey;
                }

                throw ValidationException::withMessages([
                    'idempotency_key' => 'This submission key has already been used for a different returned control-number submission.',
                ]);
            }
        }

        return ReturnedControlNumber::query()
            ->where('submission_fingerprint', $submissionFingerprint)
            ->first();
    }

    /**
     * @return array{0: Member|null, 1: ReturnedControlHoldReason|null, 2: array<string, mixed>}
     */
    private function evaluateMemberMatch(
        ?Member $proposedMember,
        ?string $reportedMemberName,
        ?string $reportedPmaNumber,
    ): array {
        $normalizedReportedPma = ReturnedControlNumberValidator::normalizePmaNumberForComparison($reportedPmaNumber);

        if ($proposedMember !== null) {
            $memberPma = ReturnedControlNumberValidator::normalizePmaNumberForComparison($proposedMember->pma_number);
            $sameNameMembers = $this->findMembersWithSameName($proposedMember);

            if ($normalizedReportedPma !== null) {
                if ($memberPma === null || $memberPma !== $normalizedReportedPma) {
                    return [
                        null,
                        ReturnedControlHoldReason::MemberIdentifierMismatch,
                        [
                            'proposed_member_id' => $proposedMember->id,
                            'candidate_member_ids' => [$proposedMember->id],
                            'expected_pma_number' => $proposedMember->pma_number,
                            'reported_pma_number' => $reportedPmaNumber,
                        ],
                    ];
                }

                return [$proposedMember, null, []];
            }

            if ($sameNameMembers->count() > 1) {
                return [
                    null,
                    ReturnedControlHoldReason::AmbiguousSameNameMember,
                    [
                        'proposed_member_id' => $proposedMember->id,
                        'candidate_member_ids' => $sameNameMembers
                            ->pluck('id')
                            ->map(static fn (mixed $id): int => (int) $id)
                            ->values()
                            ->all(),
                    ],
                ];
            }

            return [$proposedMember, null, []];
        }

        $candidates = $this->findCandidatesFromReportedIdentity($reportedMemberName, $normalizedReportedPma);

        if ($candidates->isEmpty()) {
            return [
                null,
                ReturnedControlHoldReason::UnmatchedMember,
                ['candidate_member_ids' => []],
            ];
        }

        $candidateIds = $candidates
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->values()
            ->all();

        if ($candidates->count() > 1) {
            return [
                null,
                ReturnedControlHoldReason::AmbiguousSameNameMember,
                ['candidate_member_ids' => $candidateIds],
            ];
        }

        return [
            null,
            ReturnedControlHoldReason::UnconfirmedMemberMatch,
            ['candidate_member_ids' => $candidateIds],
        ];
    }

    /**
     * @return Collection<int, Member>
     */
    private function findMembersWithSameName(Member $member): Collection
    {
        $targetFirstLast = ReturnedControlNumberValidator::normalizeNameForComparison(
            $member->first_name.' '.$member->last_name,
        );
        $targetFull = ReturnedControlNumberValidator::normalizeNameForComparison($member->fullName());

        return Member::query()
            ->select(['id', 'first_name', 'middle_name', 'last_name', 'pma_number'])
            ->get()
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
     * @return Collection<int, Member>
     */
    private function findCandidatesFromReportedIdentity(
        ?string $reportedMemberName,
        ?string $normalizedReportedPma,
    ): Collection {
        $allMembers = Member::query()
            ->select(['id', 'first_name', 'middle_name', 'last_name', 'pma_number'])
            ->get();

        $pmaMatches = $normalizedReportedPma !== null
            ? $allMembers->filter(static fn (Member $candidate): bool => ReturnedControlNumberValidator::normalizePmaNumberForComparison($candidate->pma_number) === $normalizedReportedPma)->values()
            : collect();

        if ($reportedMemberName === null) {
            return $pmaMatches;
        }

        $targetName = ReturnedControlNumberValidator::normalizeNameForComparison($reportedMemberName);

        $nameMatches = $allMembers
            ->filter(static function (Member $candidate) use ($targetName): bool {
                $firstLast = ReturnedControlNumberValidator::normalizeNameForComparison(
                    $candidate->first_name.' '.$candidate->last_name,
                );
                $full = ReturnedControlNumberValidator::normalizeNameForComparison($candidate->fullName());

                return $firstLast === $targetName || $full === $targetName;
            })
            ->values();

        if ($normalizedReportedPma !== null && $pmaMatches->isNotEmpty()) {
            $intersection = $nameMatches->whereIn('id', $pmaMatches->pluck('id')->all())->values();

            if ($intersection->isNotEmpty()) {
                return $intersection;
            }

            return $nameMatches->merge($pmaMatches)->unique('id')->values();
        }

        return $nameMatches;
    }

    /**
     * @param  list<string>  $lookupTokens
     * @return Collection<int, ReturnedControlNumber>
     */
    private function findConflictingReturnedControls(array $lookupTokens): Collection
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
            ->get();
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

    private function recoverAfterUniqueConstraintConflict(
        ?string $idempotencyKey,
        string $submissionFingerprint,
    ): RecordReturnedControlNumberResult {
        try {
            $existing = $this->resolveExistingReplayOrConflict(
                idempotencyKey: $idempotencyKey,
                submissionFingerprint: $submissionFingerprint,
            );

            if ($existing !== null) {
                return new RecordReturnedControlNumberResult($existing, wasReplay: true);
            }
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable) {
            throw new ReturnedControlNumberPersistenceException;
        }

        throw new ReturnedControlNumberPersistenceException(
            'Failed to persist returned PMA control number due to a conflicting storage constraint.',
        );
    }
}
