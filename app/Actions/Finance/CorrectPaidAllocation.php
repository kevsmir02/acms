<?php

namespace App\Actions\Finance;

use App\Contracts\Finance\ObligationSettlementGuard;
use App\Enums\ObligationEventType;
use App\Enums\ObligationStatus;
use App\Enums\PaidAllocationCorrectionDisposition;
use App\Enums\PaidAllocationCorrectionScope;
use App\Enums\Permission;
use App\Models\ConfirmedPayment;
use App\Models\ConfirmedPaymentTransfer;
use App\Models\ConfirmedPaymentTransferAllocation;
use App\Models\Obligation;
use App\Models\ObligationEvent;
use App\Models\PaidAllocationCorrection;
use App\Models\PaymentAllocation;
use App\Models\User;
use App\Support\Finance\ManilaReportMonth;
use App\Support\Finance\MultiYearReviewAid;
use App\Support\Money\Money;
use App\Support\Money\MoneyTotal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CorrectPaidAllocation
{
    public function __construct(
        private readonly ObligationSettlementGuard $settlementGuard,
    ) {}

    public function execute(
        User $actor,
        ConfirmedPayment $confirmedPayment,
        int $sourceObligationId,
        int $targetObligationId,
        PaidAllocationCorrectionDisposition $disposition,
        PaidAllocationCorrectionScope $scope,
        string $externalAuthorityReference,
        string $reason,
        CarbonImmutable $effectiveDateLocal,
        int $expectedAllocationVersion,
        ?string $idempotencyKey = null,
    ): PaidAllocationCorrectionResult {
        if (! $actor->hasPermission(Permission::CorrectPaidAllocations)) {
            throw ValidationException::withMessages([
                'authority' => 'You are not authorized to record paid allocation corrections.',
            ]);
        }

        $trimmedAuthorityReference = trim($externalAuthorityReference);

        if ($trimmedAuthorityReference === '') {
            throw ValidationException::withMessages([
                'external_authority_reference' => 'Provide the approved external authority reference before recording a paid allocation correction.',
            ]);
        }

        $trimmedReason = trim($reason);

        if ($trimmedReason === '') {
            throw ValidationException::withMessages([
                'reason' => 'Provide the reason documenting this paid allocation correction.',
            ]);
        }

        if ($sourceObligationId === $targetObligationId) {
            throw ValidationException::withMessages([
                'target_obligation_id' => 'Select a different target obligation from the currently allocated obligation.',
            ]);
        }

        $normalizedIdempotencyKey = $idempotencyKey !== null && trim($idempotencyKey) !== ''
            ? trim($idempotencyKey)
            : null;

        $effectiveDateString = $effectiveDateLocal->toDateString();

        /** @var PaidAllocationCorrectionResult $result */
        $result = DB::transaction(function () use (
            $actor,
            $confirmedPayment,
            $sourceObligationId,
            $targetObligationId,
            $disposition,
            $scope,
            $trimmedAuthorityReference,
            $trimmedReason,
            $effectiveDateString,
            $expectedAllocationVersion,
            $normalizedIdempotencyKey,
        ): PaidAllocationCorrectionResult {
            $lockedPayment = ConfirmedPayment::query()
                ->whereKey($confirmedPayment->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($normalizedIdempotencyKey !== null) {
                $existingCorrection = PaidAllocationCorrection::query()
                    ->where('confirmed_payment_id', $lockedPayment->id)
                    ->where('idempotency_key', $normalizedIdempotencyKey)
                    ->first();

                if ($existingCorrection instanceof PaidAllocationCorrection) {
                    if ($this->matchesReplayPayload(
                        $existingCorrection,
                        $sourceObligationId,
                        $targetObligationId,
                        $disposition,
                        $scope,
                        $trimmedAuthorityReference,
                        $trimmedReason,
                        $effectiveDateString,
                        $expectedAllocationVersion,
                    )) {
                        return new PaidAllocationCorrectionResult(
                            correction: $existingCorrection,
                            wasReplay: true,
                        );
                    }

                    throw StalePaidAllocationCorrectionException::forIdempotencyConflict();
                }
            }

            if ($lockedPayment->allocation_version !== $expectedAllocationVersion) {
                throw StalePaidAllocationCorrectionException::forVersionMismatch();
            }

            $occurredAt = CarbonImmutable::now('UTC');
            $nowManila = $occurredAt->setTimezone(ManilaReportMonth::TIMEZONE);
            $currentMonthStartManila = $nowManila->startOfMonth()->toDateString();
            $currentMonthEndManila = $nowManila->endOfMonth()->toDateString();

            if ($lockedPayment->approval_date_unknown || $lockedPayment->approved_at === null) {
                throw ValidationException::withMessages([
                    'effective_date_local' => 'Closed-period treatment is not permitted. Undated historical confirmed payments cannot be reallocated pending GATE-04.',
                ]);
            }

            $approvedDateManila = $lockedPayment->approved_at
                ->setTimezone(ManilaReportMonth::TIMEZONE)
                ->toDateString();

            if ($approvedDateManila < $currentMonthStartManila) {
                throw ValidationException::withMessages([
                    'effective_date_local' => 'Closed-period treatment is not permitted. Payments approved in a prior closed reporting month cannot be reallocated pending GATE-04.',
                ]);
            }

            if ($effectiveDateString < $currentMonthStartManila) {
                throw ValidationException::withMessages([
                    'effective_date_local' => 'Closed-period treatment is not permitted. Effective dates in a prior closed calendar month are blocked pending GATE-04.',
                ]);
            }

            if ($effectiveDateString < $approvedDateManila) {
                throw ValidationException::withMessages([
                    'effective_date_local' => sprintf(
                        'Effective date cannot precede the confirmed payment approval date (%s in Asia/Manila).',
                        $approvedDateManila,
                    ),
                ]);
            }

            if ($effectiveDateString > $currentMonthEndManila) {
                throw ValidationException::withMessages([
                    'effective_date_local' => 'Effective date must remain within the current open Asia/Manila reporting month pending GATE-04.',
                ]);
            }

            $lockedAllocations = PaymentAllocation::query()
                ->where('confirmed_payment_id', $lockedPayment->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $sourceAllocation = $lockedAllocations->first(
                static fn (PaymentAllocation $allocation): bool => $allocation->obligation_id === $sourceObligationId,
            );

            if (! $sourceAllocation instanceof PaymentAllocation) {
                throw ValidationException::withMessages([
                    'source_obligation_id' => 'The selected source obligation is not currently allocated on this confirmed payment.',
                ]);
            }

            $obligationIdsToLock = array_values(array_unique(array_merge(
                $lockedAllocations->pluck('obligation_id')->map(static fn (mixed $id): int => (int) $id)->all(),
                [$targetObligationId],
            )));
            sort($obligationIdsToLock, SORT_NUMERIC);

            $lockedObligations = Obligation::query()
                ->with([
                    'fiscalYear:id,label',
                    'balanceDefinition:id,title',
                ])
                ->whereIn('id', $obligationIdsToLock)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $sourceObligation = $lockedObligations->get($sourceObligationId);
            $targetObligation = $lockedObligations->get($targetObligationId);

            if (! $sourceObligation instanceof Obligation) {
                throw ValidationException::withMessages([
                    'source_obligation_id' => 'The source obligation could not be found.',
                ]);
            }

            if (! $targetObligation instanceof Obligation || $targetObligation->member_id !== $lockedPayment->member_id) {
                throw ValidationException::withMessages([
                    'target_obligation_id' => 'Target obligation must belong to the same member record as the confirmed payment.',
                ]);
            }

            if ($targetObligation->status !== ObligationStatus::Active) {
                throw ValidationException::withMessages([
                    'target_obligation_id' => 'Voided obligations cannot receive a reallocated paid allocation.',
                ]);
            }

            if (! $targetObligation->amount_owed->isPositive()) {
                throw ValidationException::withMessages([
                    'target_obligation_id' => 'Obligations with PHP 0.00 amount owed cannot receive a paid allocation.',
                ]);
            }

            $targetSettlementStatus = $this->settlementGuard->inspect($targetObligation);

            if ($targetSettlementStatus->hasConfirmedSettlement()) {
                throw ValidationException::withMessages([
                    'target_obligation_id' => 'The selected target obligation is already paid or allocated.',
                ]);
            }

            if ($targetSettlementStatus->hasActiveAwaitingReviewSubmissions) {
                throw ValidationException::withMessages([
                    'target_obligation_id' => 'The selected target obligation has an active payment submission awaiting review and cannot receive a reallocated payment.',
                ]);
            }

            if (! $targetObligation->amount_owed->equals($sourceAllocation->allocated_amount)) {
                throw ValidationException::withMessages([
                    'target_obligation_id' => sprintf(
                        'Exact full-amount match is required. Source allocation PHP %s does not match target obligation amount owed PHP %s; partial or excess reallocation remains held under GATE-04.',
                        $sourceAllocation->allocated_amount->toDecimalString(),
                        $targetObligation->amount_owed->toDecimalString(),
                    ),
                ]);
            }

            if (
                $disposition->requiresDifferentPeriod()
                && $sourceObligation->fiscal_year_id !== null
                && $targetObligation->fiscal_year_id !== null
                && $sourceObligation->fiscal_year_id === $targetObligation->fiscal_year_id
            ) {
                throw ValidationException::withMessages([
                    'target_obligation_id' => 'Wrong-year reallocation requires a target obligation in a different fiscal year or covered period.',
                ]);
            }

            $beforeAllocatedTotal = MoneyTotal::sum(
                $lockedAllocations->map(static fn (PaymentAllocation $allocation): Money => $allocation->allocated_amount),
            );

            if (! $beforeAllocatedTotal->equals($lockedPayment->confirmed_amount)) {
                throw ValidationException::withMessages([
                    'source_obligation_id' => 'Confirmed payment allocations do not reconcile to the confirmed payment total; manual reconciliation is required under GATE-04.',
                ]);
            }

            $beforeSnapshot = $this->buildSnapshot($lockedAllocations, $lockedObligations);

            $lockedTransfers = ConfirmedPaymentTransfer::query()
                ->where('confirmed_payment_id', $lockedPayment->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $transferIds = $lockedTransfers->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();

            $lockedTransferAllocations = $transferIds === []
                ? collect()
                : ConfirmedPaymentTransferAllocation::query()
                    ->whereIn('confirmed_payment_transfer_id', $transferIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

            $sourceAllocation->obligation_id = $targetObligation->id;
            $sourceAllocation->save();

            foreach ($lockedTransferAllocations as $transferAllocation) {
                if ($transferAllocation->obligation_id === $sourceObligation->id) {
                    $transferAllocation->obligation_id = $targetObligation->id;
                    $transferAllocation->save();
                }
            }

            $resultingAllocationVersion = $lockedPayment->allocation_version + 1;
            $lockedPayment->allocation_version = $resultingAllocationVersion;
            $lockedPayment->save();

            $updatedAllocations = PaymentAllocation::query()
                ->where('confirmed_payment_id', $lockedPayment->id)
                ->orderBy('obligation_id')
                ->get();

            $afterAllocatedTotal = MoneyTotal::sum(
                $updatedAllocations->map(static fn (PaymentAllocation $allocation): Money => $allocation->allocated_amount),
            );

            if (! $afterAllocatedTotal->equals($beforeAllocatedTotal)) {
                throw ValidationException::withMessages([
                    'target_obligation_id' => 'Paid allocation correction total mismatch detected; transaction rolled back to prevent double recognition.',
                ]);
            }

            $afterSnapshot = $this->buildSnapshot($updatedAllocations, $lockedObligations);

            $correction = PaidAllocationCorrection::query()->create([
                'confirmed_payment_id' => $lockedPayment->id,
                'actor_user_id' => $actor->id,
                'correction_disposition' => $disposition,
                'correction_scope' => $scope,
                'external_authority_reference' => $trimmedAuthorityReference,
                'reason' => $trimmedReason,
                'effective_date_local' => $effectiveDateString,
                'occurred_at' => $occurredAt,
                'expected_allocation_version' => $expectedAllocationVersion,
                'resulting_allocation_version' => $resultingAllocationVersion,
                'before_allocations_snapshot' => $beforeSnapshot,
                'after_allocations_snapshot' => $afterSnapshot,
                'before_allocated_total' => Money::fromDecimalString($beforeAllocatedTotal->toDecimalString()),
                'after_allocated_total' => Money::fromDecimalString($afterAllocatedTotal->toDecimalString()),
                'idempotency_key' => $normalizedIdempotencyKey,
            ]);

            $sourceTitle = MultiYearReviewAid::resolveTitle($sourceObligation);
            $targetTitle = MultiYearReviewAid::resolveTitle($targetObligation);
            $movedAmount = $sourceAllocation->allocated_amount->toDecimalString();

            ObligationEvent::query()->create([
                'obligation_id' => $sourceObligation->id,
                'actor_user_id' => $actor->id,
                'event_type' => ObligationEventType::AllocationReallocatedOut,
                'occurred_at' => $occurredAt,
                'before_amount_owed' => $sourceObligation->amount_owed,
                'after_amount_owed' => $sourceObligation->amount_owed,
                'before_component_breakdown' => $sourceObligation->component_breakdown,
                'after_component_breakdown' => $sourceObligation->component_breakdown,
                'before_exemption_basis' => $sourceObligation->exemption_basis,
                'after_exemption_basis' => $sourceObligation->exemption_basis,
                'before_status' => $sourceObligation->status,
                'after_status' => $sourceObligation->status,
                'reason' => mb_substr(sprintf(
                    '[%s] Paid allocation of PHP %s from Confirmed Payment #%d moved to %s (#%d) effective %s: %s',
                    $scope->label(),
                    $movedAmount,
                    $lockedPayment->id,
                    $targetTitle,
                    $targetObligation->id,
                    $effectiveDateString,
                    $trimmedReason,
                ), 0, 1000),
                'external_approval_reference' => $trimmedAuthorityReference,
            ]);

            ObligationEvent::query()->create([
                'obligation_id' => $targetObligation->id,
                'actor_user_id' => $actor->id,
                'event_type' => ObligationEventType::AllocationReallocatedIn,
                'occurred_at' => $occurredAt,
                'before_amount_owed' => $targetObligation->amount_owed,
                'after_amount_owed' => $targetObligation->amount_owed,
                'before_component_breakdown' => $targetObligation->component_breakdown,
                'after_component_breakdown' => $targetObligation->component_breakdown,
                'before_exemption_basis' => $targetObligation->exemption_basis,
                'after_exemption_basis' => $targetObligation->exemption_basis,
                'before_status' => $targetObligation->status,
                'after_status' => $targetObligation->status,
                'reason' => mb_substr(sprintf(
                    '[%s] Paid allocation of PHP %s from Confirmed Payment #%d moved from %s (#%d) effective %s: %s',
                    $scope->label(),
                    $movedAmount,
                    $lockedPayment->id,
                    $sourceTitle,
                    $sourceObligation->id,
                    $effectiveDateString,
                    $trimmedReason,
                ), 0, 1000),
                'external_approval_reference' => $trimmedAuthorityReference,
            ]);

            return new PaidAllocationCorrectionResult(
                correction: $correction,
                wasReplay: false,
            );
        });

        return $result;
    }

    /**
     * @param  Collection<int, PaymentAllocation>  $allocations
     * @param  Collection<int, Obligation>  $obligationsById
     * @return list<array{
     *     obligationId: string,
     *     title: string,
     *     obligationKind: string,
     *     fiscalYearLabel: string|null,
     *     coveredPeriodLabel: string|null,
     *     allocatedAmount: string,
     * }>
     */
    private function buildSnapshot(Collection $allocations, Collection $obligationsById): array
    {
        $sorted = $allocations->sortBy('obligation_id')->values();
        $snapshot = [];

        foreach ($sorted as $allocation) {
            $obligation = $obligationsById->get($allocation->obligation_id);
            $fiscalYearLabel = $obligation?->fiscalYear !== null
                ? $obligation->fiscalYear->label
                : ($obligation?->original_schedule_snapshot['fiscalYearLabel'] ?? null);

            $snapshot[] = [
                'obligationId' => (string) $allocation->obligation_id,
                'title' => $obligation instanceof Obligation
                    ? MultiYearReviewAid::resolveTitle($obligation)
                    : 'Obligation #'.$allocation->obligation_id,
                'obligationKind' => $obligation instanceof Obligation
                    ? $obligation->obligation_kind->value
                    : 'unknown',
                'fiscalYearLabel' => $fiscalYearLabel,
                'coveredPeriodLabel' => $obligation?->covered_period_label,
                'allocatedAmount' => $allocation->allocated_amount->toDecimalString(),
            ];
        }

        return $snapshot;
    }

    private function matchesReplayPayload(
        PaidAllocationCorrection $existing,
        int $sourceObligationId,
        int $targetObligationId,
        PaidAllocationCorrectionDisposition $disposition,
        PaidAllocationCorrectionScope $scope,
        string $authorityReference,
        string $reason,
        string $effectiveDateString,
        int $expectedAllocationVersion,
    ): bool {
        $beforeIds = array_map(
            static fn (array $item): int => (int) $item['obligationId'],
            $existing->before_allocations_snapshot,
        );
        $afterIds = array_map(
            static fn (array $item): int => (int) $item['obligationId'],
            $existing->after_allocations_snapshot,
        );

        return $existing->getRawOriginal('correction_disposition') === $disposition->value
            && $existing->correction_scope === $scope
            && $existing->external_authority_reference === $authorityReference
            && $existing->reason === $reason
            && $existing->effective_date_local->toDateString() === $effectiveDateString
            && $existing->expected_allocation_version === $expectedAllocationVersion
            && in_array($sourceObligationId, $beforeIds, true)
            && ! in_array($sourceObligationId, $afterIds, true)
            && ! in_array($targetObligationId, $beforeIds, true)
            && in_array($targetObligationId, $afterIds, true);
    }
}
