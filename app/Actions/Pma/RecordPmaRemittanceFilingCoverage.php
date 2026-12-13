<?php

namespace App\Actions\Pma;

use App\Enums\FeeScheduleComponentType;
use App\Enums\ObligationStatus;
use App\Enums\PmaFilingKind;
use App\Enums\PmaRemittanceCoverageHoldReason;
use App\Enums\PmaRemittanceCoverageRole;
use App\Enums\PmaRemittanceCoverageStatus;
use App\Models\ConfirmedPayment;
use App\Models\Obligation;
use App\Models\PmaRemittanceFiling;
use App\Models\PmaRemittanceFilingCoverage;
use App\Models\PmaRemittanceFilingCoverageTransfer;
use App\Models\User;
use App\Support\Money\Money;
use App\Support\Pma\PmaStringNormalizer;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class RecordPmaRemittanceFilingCoverage
{
    public function execute(
        User $actor,
        PmaRemittanceFiling $filing,
        int $obligationId,
        ?int $confirmedPaymentId,
        string $reportedLineReference,
        Money $reportedRemittanceAmount,
        ?int $adjustsCoverageId = null,
        ?string $coverageNotes = null,
        ?string $idempotencyKey = null,
    ): RecordPmaRemittanceFilingCoverageResult {
        $normalizedLineReference = trim($reportedLineReference);

        if ($normalizedLineReference === '') {
            throw ValidationException::withMessages([
                'reported_line_reference' => 'Enter the reported line or row reference from the filed PMA remittance report.',
            ]);
        }

        if ($reportedRemittanceAmount->isNegative()) {
            throw ValidationException::withMessages([
                'reported_remittance_amount' => 'Reported remittance amount cannot be negative.',
            ]);
        }

        if ($adjustsCoverageId !== null && $filing->filing_kind !== PmaFilingKind::ExternalAdjustment) {
            throw ValidationException::withMessages([
                'adjusts_coverage_id' => 'Only external adjustment filings can reference a prior coverage row.',
            ]);
        }

        $normalizedNotes = PmaStringNormalizer::optionalString($coverageNotes);
        $normalizedIdempotencyKey = PmaStringNormalizer::optionalString($idempotencyKey);

        try {
            return DB::transaction(function () use (
                $actor,
                $filing,
                $obligationId,
                $confirmedPaymentId,
                $normalizedLineReference,
                $reportedRemittanceAmount,
                $adjustsCoverageId,
                $normalizedNotes,
                $normalizedIdempotencyKey,
            ): RecordPmaRemittanceFilingCoverageResult {
                $this->acquireTransactionLocks($filing->id, $obligationId, $normalizedIdempotencyKey);

                $obligation = Obligation::query()
                    ->with([
                        'member',
                        'fiscalYear',
                        'paymentAllocation.confirmedPayment.transfers.allocations',
                    ])
                    ->find($obligationId);

                if (! $obligation instanceof Obligation || $obligation->member === null) {
                    throw ValidationException::withMessages([
                        'obligation_id' => 'The selected member obligation could not be found.',
                    ]);
                }

                if ($obligation->status !== ObligationStatus::Active) {
                    throw ValidationException::withMessages([
                        'obligation_id' => 'Voided obligations cannot be traced to a filed PMA remittance report.',
                    ]);
                }

                $member = $obligation->member;
                $periodLabel = $this->resolvePeriodLabel($obligation);
                $classificationSnapshot = trim($member->membership_classification) !== ''
                    ? trim($member->membership_classification)
                    : 'Unknown';

                [$expectedPmaDues, $isPmaDuesExempt] = $this->inspectOperationalPmaDues($obligation);
                $isLifeOrEmeritus = $this->isLifeOrEmeritusMember($classificationSnapshot, $obligation);

                $allocation = $obligation->paymentAllocation;
                $operationalPayment = $allocation?->confirmedPayment;

                if ($confirmedPaymentId !== null) {
                    if (
                        ! $operationalPayment instanceof ConfirmedPayment
                        || $operationalPayment->id !== $confirmedPaymentId
                        || $operationalPayment->member_id !== $member->id
                    ) {
                        throw ValidationException::withMessages([
                            'confirmed_payment_id' => 'The selected confirmed payment does not allocate to this member obligation.',
                        ]);
                    }
                }

                $reconciliationStatus = PmaRemittanceCoverageStatus::Reconciled;
                $holdReason = null;
                $holdDetails = null;

                if ($isLifeOrEmeritus && $reportedRemittanceAmount->isPositive()) {
                    $reconciliationStatus = PmaRemittanceCoverageStatus::HeldForPmaFinance;
                    $holdReason = PmaRemittanceCoverageHoldReason::ConflictingLifeRemittance;
                    $holdDetails = sprintf(
                        'Conflicting Life membership remittance row: PHP %s reported for %s (%s) on %s. Held for PMA/Finance review pending GATE-04 resolution.',
                        $reportedRemittanceAmount->toDecimalString(),
                        $member->fullName(),
                        $classificationSnapshot,
                        $periodLabel,
                    );
                } elseif ($isPmaDuesExempt && $reportedRemittanceAmount->isPositive()) {
                    $reconciliationStatus = PmaRemittanceCoverageStatus::HeldForPmaFinance;
                    $holdReason = PmaRemittanceCoverageHoldReason::ConflictingExemptionRemittance;
                    $holdDetails = sprintf(
                        'Conflicting exemption and remittance row: PHP %s reported against a PMA-dues-exempt obligation for %s (%s). Held for PMA/Finance review pending GATE-04 resolution.',
                        $reportedRemittanceAmount->toDecimalString(),
                        $member->fullName(),
                        $periodLabel,
                    );
                } elseif ($reportedRemittanceAmount->isZero()) {
                    throw ValidationException::withMessages([
                        'reported_remittance_amount' => 'Enter a positive remitted amount to trace or flag a remittance line.',
                    ]);
                } elseif ($expectedPmaDues !== null && ! $reportedRemittanceAmount->equals($expectedPmaDues)) {
                    $reconciliationStatus = PmaRemittanceCoverageStatus::HeldForPmaFinance;
                    $holdReason = PmaRemittanceCoverageHoldReason::AmountMismatchConflict;
                    $holdDetails = sprintf(
                        'Reported remittance amount PHP %s disagrees with expected operational PMA dues PHP %s for %s (%s). Held for PMA/Finance review pending GATE-04 resolution.',
                        $reportedRemittanceAmount->toDecimalString(),
                        $expectedPmaDues->toDecimalString(),
                        $member->fullName(),
                        $periodLabel,
                    );
                }

                $resolvedPayment = null;

                if ($confirmedPaymentId !== null) {
                    $resolvedPayment = $operationalPayment;
                } elseif ($reconciliationStatus === PmaRemittanceCoverageStatus::Reconciled) {
                    if (! $operationalPayment instanceof ConfirmedPayment) {
                        throw ValidationException::withMessages([
                            'confirmed_payment_id' => 'An unpaid obligation without a confirmed payment cannot be traced as reconciled coverage.',
                        ]);
                    }

                    $resolvedPayment = $operationalPayment;
                } elseif ($operationalPayment instanceof ConfirmedPayment) {
                    $resolvedPayment = $operationalPayment;
                }

                $coverageRole = $filing->filing_kind === PmaFilingKind::ExternalAdjustment
                    ? PmaRemittanceCoverageRole::AdjustmentCoverage
                    : PmaRemittanceCoverageRole::InitialCoverage;

                $ancestorFilingIds = $filing->filing_kind === PmaFilingKind::ExternalAdjustment
                    ? $this->collectAncestorFilingIds($filing)
                    : [];

                $resolvedAdjustsCoverageId = $this->resolveAdjustsCoverageId(
                    filing: $filing,
                    obligationId: $obligation->id,
                    requestedAdjustsCoverageId: $adjustsCoverageId,
                    ancestorFilingIds: $ancestorFilingIds,
                );

                $coverageFingerprint = $this->computeCoverageFingerprint(
                    filingId: $filing->id,
                    obligationId: $obligation->id,
                    confirmedPaymentId: $resolvedPayment?->id,
                    coverageRole: $coverageRole,
                    adjustsCoverageId: $resolvedAdjustsCoverageId,
                    reportedLineReference: $normalizedLineReference,
                    reportedRemittanceAmount: $reportedRemittanceAmount,
                    reconciliationStatus: $reconciliationStatus,
                    holdReason: $holdReason,
                    coverageNotes: $normalizedNotes,
                );

                $existingReplay = $this->resolveExistingReplayOrConflict(
                    filing: $filing,
                    idempotencyKey: $normalizedIdempotencyKey,
                    coverageFingerprint: $coverageFingerprint,
                );

                if ($existingReplay !== null) {
                    $existingReplay->loadMissing(['transfers', 'member', 'obligation', 'confirmedPayment']);

                    return new RecordPmaRemittanceFilingCoverageResult($existingReplay, wasReplay: true);
                }

                if ($reconciliationStatus === PmaRemittanceCoverageStatus::Reconciled) {
                    $this->assertNoDuplicateReconciledCoverage(
                        filing: $filing,
                        obligationId: $obligation->id,
                        coverageRole: $coverageRole,
                        ancestorFilingIds: $ancestorFilingIds,
                    );
                }

                $transferSnapshots = $resolvedPayment instanceof ConfirmedPayment
                    ? $this->collectTransferSnapshots($resolvedPayment, $obligation)
                    : [];

                $coverage = PmaRemittanceFilingCoverage::query()->create([
                    'pma_remittance_filing_id' => $filing->id,
                    'member_id' => $member->id,
                    'obligation_id' => $obligation->id,
                    'fiscal_year_id' => $obligation->fiscal_year_id,
                    'covered_period_label' => $periodLabel,
                    'confirmed_payment_id' => $resolvedPayment?->id,
                    'coverage_role' => $coverageRole,
                    'adjusts_coverage_id' => $resolvedAdjustsCoverageId,
                    'reported_line_reference' => $normalizedLineReference,
                    'reported_remittance_amount' => $reportedRemittanceAmount,
                    'expected_pma_dues_amount' => $expectedPmaDues,
                    'settled_obligation_amount' => $obligation->amount_owed,
                    'post_cutoff_consolidated_transfers' => count($transferSnapshots) > 1,
                    'member_classification_snapshot' => $classificationSnapshot,
                    'reconciliation_status' => $reconciliationStatus,
                    'hold_reason' => $holdReason,
                    'hold_details' => $holdDetails,
                    'coverage_notes' => $normalizedNotes,
                    'recorded_by_user_id' => $actor->id,
                    'recorded_at' => CarbonImmutable::now('UTC'),
                    'idempotency_key' => $normalizedIdempotencyKey,
                    'coverage_fingerprint' => $coverageFingerprint,
                ]);

                foreach ($transferSnapshots as $snapshot) {
                    PmaRemittanceFilingCoverageTransfer::query()->create([
                        'pma_remittance_filing_coverage_id' => $coverage->id,
                        'confirmed_payment_transfer_id' => $snapshot['confirmed_payment_transfer_id'],
                        'payment_submission_id' => $snapshot['payment_submission_id'],
                        'payment_review_attempt_id' => $snapshot['payment_review_attempt_id'],
                        'transfer_amount' => $snapshot['transfer_amount'],
                        'allocated_to_obligation_amount' => $snapshot['allocated_to_obligation_amount'],
                        'transfer_date' => $snapshot['transfer_date'],
                        'proof_sha256' => $snapshot['proof_sha256'],
                    ]);
                }

                $coverage->loadMissing(['transfers', 'member', 'obligation', 'confirmedPayment']);

                return new RecordPmaRemittanceFilingCoverageResult($coverage, wasReplay: false);
            });
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (UniqueConstraintViolationException) {
            return $this->recoverAfterUniqueConstraintConflict(
                filing: $filing,
                obligationId: $obligationId,
                idempotencyKey: $normalizedIdempotencyKey,
            );
        } catch (Throwable) {
            throw new PmaRemittanceFilingCoveragePersistenceException;
        }
    }

    private function acquireTransactionLocks(
        int $filingId,
        int $obligationId,
        ?string $idempotencyKey,
    ): void {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $lockKeys = [
            'pma_coverage_filing:'.$filingId,
            'pma_coverage_obligation:'.$obligationId,
        ];

        if ($idempotencyKey !== null) {
            $lockKeys[] = 'pma_coverage_idem:'.$idempotencyKey;
        }

        sort($lockKeys);

        foreach ($lockKeys as $lockKey) {
            DB::statement('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [$lockKey]);
        }
    }

    /**
     * @return array{0: Money|null, 1: bool}
     */
    private function inspectOperationalPmaDues(Obligation $obligation): array
    {
        $exemptComponents = is_array($obligation->exemption_basis)
            ? $obligation->exemption_basis['exemptComponents']
            : [];

        $isExemptViaBasis = in_array(FeeScheduleComponentType::PmaDues->value, $exemptComponents, true);

        if (! is_array($obligation->component_breakdown)) {
            return [null, $isExemptViaBasis];
        }

        foreach ($obligation->component_breakdown as $component) {
            if ($component['componentType'] !== FeeScheduleComponentType::PmaDues->value) {
                continue;
            }

            $amount = Money::fromDecimalString($component['amount']);
            $isExempt = $isExemptViaBasis || $component['isExempt'] || $amount->isZero();

            return [$amount, $isExempt];
        }

        return [null, $isExemptViaBasis];
    }

    private function isLifeOrEmeritusMember(string $classificationSnapshot, Obligation $obligation): bool
    {
        $candidates = [$classificationSnapshot];

        if (is_array($obligation->original_member_classification_snapshot)) {
            $snapshotName = $obligation->original_member_classification_snapshot['membershipClassificationName'] ?? null;

            if (is_string($snapshotName) && trim($snapshotName) !== '') {
                $candidates[] = trim($snapshotName);
            }
        }

        foreach ($candidates as $candidate) {
            $lower = mb_strtolower($candidate, 'UTF-8');

            if (str_contains($lower, 'life') || str_contains($lower, 'emeritus')) {
                return true;
            }
        }

        return false;
    }

    private function resolvePeriodLabel(Obligation $obligation): string
    {
        if ($obligation->fiscalYear !== null && trim($obligation->fiscalYear->label) !== '') {
            return trim($obligation->fiscalYear->label);
        }

        if (is_string($obligation->covered_period_label) && trim($obligation->covered_period_label) !== '') {
            return trim($obligation->covered_period_label);
        }

        return 'Obligation #'.$obligation->id;
    }

    /**
     * @return list<int>
     */
    private function collectAncestorFilingIds(PmaRemittanceFiling $filing): array
    {
        $ancestors = [];
        $currentId = $filing->amends_filing_id;
        $depth = 0;

        while (is_int($currentId) && $currentId > 0 && ! in_array($currentId, $ancestors, true) && $depth < 25) {
            $ancestors[] = $currentId;
            $parent = PmaRemittanceFiling::query()
                ->select(['id', 'amends_filing_id'])
                ->find($currentId);
            $currentId = $parent?->amends_filing_id;
            $depth++;
        }

        return $ancestors;
    }

    /**
     * @param  list<int>  $ancestorFilingIds
     */
    private function resolveAdjustsCoverageId(
        PmaRemittanceFiling $filing,
        int $obligationId,
        ?int $requestedAdjustsCoverageId,
        array $ancestorFilingIds,
    ): ?int {
        if ($filing->filing_kind !== PmaFilingKind::ExternalAdjustment) {
            return null;
        }

        if ($requestedAdjustsCoverageId !== null) {
            $target = PmaRemittanceFilingCoverage::query()->find($requestedAdjustsCoverageId);

            if (
                ! $target instanceof PmaRemittanceFilingCoverage
                || $target->obligation_id !== $obligationId
                || ! in_array($target->pma_remittance_filing_id, $ancestorFilingIds, true)
            ) {
                throw ValidationException::withMessages([
                    'adjusts_coverage_id' => 'Referenced prior coverage must belong to this obligation within the amended filing lineage.',
                ]);
            }

            return $target->id;
        }

        if ($ancestorFilingIds === []) {
            return null;
        }

        $priorCoverage = PmaRemittanceFilingCoverage::query()
            ->whereIn('pma_remittance_filing_id', $ancestorFilingIds)
            ->where('obligation_id', $obligationId)
            ->where('reconciliation_status', PmaRemittanceCoverageStatus::Reconciled->value)
            ->orderByDesc('recorded_at')
            ->orderByDesc('id')
            ->first();

        return $priorCoverage?->id;
    }

    /**
     * @param  list<int>  $ancestorFilingIds
     */
    private function assertNoDuplicateReconciledCoverage(
        PmaRemittanceFiling $filing,
        int $obligationId,
        PmaRemittanceCoverageRole $coverageRole,
        array $ancestorFilingIds,
    ): void {
        $existingOnSameFiling = PmaRemittanceFilingCoverage::query()
            ->where('pma_remittance_filing_id', $filing->id)
            ->where('obligation_id', $obligationId)
            ->where('reconciliation_status', PmaRemittanceCoverageStatus::Reconciled->value)
            ->first();

        if ($existingOnSameFiling !== null) {
            throw ValidationException::withMessages([
                'obligation_id' => sprintf(
                    'Duplicate coverage held for PMA/Finance: this member period is already covered on filing %s (%s).',
                    $filing->report_reference,
                    $existingOnSameFiling->reported_line_reference,
                ),
            ]);
        }

        if ($coverageRole === PmaRemittanceCoverageRole::InitialCoverage) {
            $existingInitial = PmaRemittanceFilingCoverage::query()
                ->with('filing:id,report_reference')
                ->where('obligation_id', $obligationId)
                ->where('reconciliation_status', PmaRemittanceCoverageStatus::Reconciled->value)
                ->where('coverage_role', PmaRemittanceCoverageRole::InitialCoverage->value)
                ->first();

            if ($existingInitial !== null) {
                $existingFilingRef = $existingInitial->filing !== null
                    ? $existingInitial->filing->report_reference
                    : '#'.$existingInitial->pma_remittance_filing_id;

                throw ValidationException::withMessages([
                    'obligation_id' => sprintf(
                        'Duplicate coverage held for PMA/Finance: this member period and confirmed payment are already covered by filing %s. Record an evidenced external adjustment amending that filing instead of double-covering across non-adjustment filings.',
                        $existingFilingRef,
                    ),
                ]);
            }

            return;
        }

        $unrelatedCoverage = PmaRemittanceFilingCoverage::query()
            ->with('filing:id,report_reference')
            ->where('obligation_id', $obligationId)
            ->where('reconciliation_status', PmaRemittanceCoverageStatus::Reconciled->value)
            ->whereNotIn('pma_remittance_filing_id', array_merge($ancestorFilingIds, [$filing->id]))
            ->first();

        if ($unrelatedCoverage !== null) {
            $unrelatedFilingRef = $unrelatedCoverage->filing !== null
                ? $unrelatedCoverage->filing->report_reference
                : '#'.$unrelatedCoverage->pma_remittance_filing_id;

            throw ValidationException::withMessages([
                'obligation_id' => sprintf(
                    'Duplicate coverage held for PMA/Finance: this member period is already covered by unrelated filing %s outside this adjustment lineage.',
                    $unrelatedFilingRef,
                ),
            ]);
        }
    }

    /**
     * @return list<array{
     *     confirmed_payment_transfer_id: int,
     *     payment_submission_id: int,
     *     payment_review_attempt_id: int,
     *     transfer_amount: Money,
     *     allocated_to_obligation_amount: Money,
     *     transfer_date: string|null,
     *     proof_sha256: string|null,
     * }>
     */
    private function collectTransferSnapshots(ConfirmedPayment $confirmedPayment, Obligation $obligation): array
    {
        $transfers = $confirmedPayment->transfers;

        if ($transfers->isEmpty()) {
            return [];
        }

        $snapshots = [];

        foreach ($transfers as $transfer) {
            $transferAllocations = $transfer->allocations;
            $allocatedAmount = null;

            if ($transferAllocations->isNotEmpty()) {
                $matching = $transferAllocations->firstWhere('obligation_id', $obligation->id);

                if ($matching === null || ! $matching->allocated_amount->isPositive()) {
                    continue;
                }

                $allocatedAmount = $matching->allocated_amount;
            } else {
                $allocatedMinor = min(
                    $transfer->transfer_amount->minorUnits(),
                    max(1, $obligation->amount_owed->minorUnits()),
                );
                $allocatedAmount = Money::fromMinorUnits($allocatedMinor);
            }

            $snapshots[] = [
                'confirmed_payment_transfer_id' => $transfer->id,
                'payment_submission_id' => $transfer->payment_submission_id,
                'payment_review_attempt_id' => $transfer->payment_review_attempt_id,
                'transfer_amount' => $transfer->transfer_amount,
                'allocated_to_obligation_amount' => $allocatedAmount,
                'transfer_date' => $transfer->transfer_date?->toDateString(),
                'proof_sha256' => $transfer->proof_sha256,
            ];
        }

        return $snapshots;
    }

    private function computeCoverageFingerprint(
        int $filingId,
        int $obligationId,
        ?int $confirmedPaymentId,
        PmaRemittanceCoverageRole $coverageRole,
        ?int $adjustsCoverageId,
        string $reportedLineReference,
        Money $reportedRemittanceAmount,
        PmaRemittanceCoverageStatus $reconciliationStatus,
        ?PmaRemittanceCoverageHoldReason $holdReason,
        ?string $coverageNotes,
    ): string {
        $payload = [
            'pma_remittance_filing_id' => $filingId,
            'obligation_id' => $obligationId,
            'confirmed_payment_id' => $confirmedPaymentId,
            'coverage_role' => $coverageRole->value,
            'adjusts_coverage_id' => $adjustsCoverageId,
            'reported_line_reference' => $reportedLineReference,
            'reported_remittance_amount' => $reportedRemittanceAmount->toDecimalString(),
            'reconciliation_status' => $reconciliationStatus->value,
            'hold_reason' => $holdReason?->value,
            'coverage_notes' => $coverageNotes,
        ];

        return hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
    }

    private function resolveExistingReplayOrConflict(
        PmaRemittanceFiling $filing,
        ?string $idempotencyKey,
        string $coverageFingerprint,
    ): ?PmaRemittanceFilingCoverage {
        if ($idempotencyKey !== null) {
            $existingByKey = PmaRemittanceFilingCoverage::query()
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existingByKey !== null) {
                if (
                    $existingByKey->pma_remittance_filing_id === $filing->id
                    && hash_equals($existingByKey->coverage_fingerprint, $coverageFingerprint)
                ) {
                    return $existingByKey;
                }

                throw ValidationException::withMessages([
                    'idempotency_key' => 'This submission key has already been used for a different remittance coverage record.',
                ]);
            }
        }

        return PmaRemittanceFilingCoverage::query()
            ->where('coverage_fingerprint', $coverageFingerprint)
            ->first();
    }

    private function recoverAfterUniqueConstraintConflict(
        PmaRemittanceFiling $filing,
        int $obligationId,
        ?string $idempotencyKey,
    ): RecordPmaRemittanceFilingCoverageResult {
        if ($idempotencyKey !== null) {
            $existingByKey = PmaRemittanceFilingCoverage::query()
                ->with(['transfers', 'member', 'obligation', 'confirmedPayment'])
                ->where('idempotency_key', $idempotencyKey)
                ->where('pma_remittance_filing_id', $filing->id)
                ->first();

            if ($existingByKey !== null) {
                return new RecordPmaRemittanceFilingCoverageResult($existingByKey, wasReplay: true);
            }
        }

        $existingCoverage = PmaRemittanceFilingCoverage::query()
            ->with('filing:id,report_reference')
            ->where('obligation_id', $obligationId)
            ->where('reconciliation_status', PmaRemittanceCoverageStatus::Reconciled->value)
            ->first();

        if ($existingCoverage !== null) {
            $existingRef = $existingCoverage->filing !== null
                ? $existingCoverage->filing->report_reference
                : '#'.$existingCoverage->pma_remittance_filing_id;

            throw ValidationException::withMessages([
                'obligation_id' => sprintf(
                    'Duplicate coverage held for PMA/Finance: this member period is already covered by filing %s.',
                    $existingRef,
                ),
            ]);
        }

        throw new PmaRemittanceFilingCoveragePersistenceException(
            'Failed to persist PMA remittance filing coverage due to a conflicting storage constraint.',
        );
    }
}
