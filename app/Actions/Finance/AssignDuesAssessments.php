<?php

namespace App\Actions\Finance;

use App\Enums\MemberStanding;
use App\Enums\ObligationKind;
use App\Enums\ObligationStatus;
use App\Enums\SocietyDesignation;
use App\Models\FeeSchedule;
use App\Models\Member;
use App\Models\MembershipClassification;
use App\Models\Obligation;
use App\Models\User;
use App\Support\Money\InvalidMoneyAmountException;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AssignDuesAssessments
{
    /**
     * @param  array{
     *     fee_schedule_id: int,
     *     target_mode: 'individual'|'batch'|'cohort',
     *     member_id: int|null,
     *     member_ids: list<int>,
     *     membership_classification_id: int|null,
     * }  $payload
     * @return Collection<int, Obligation>
     */
    public function execute(User $actor, array $payload): Collection
    {
        try {
            /** @var Collection<int, Obligation> $created */
            $created = DB::transaction(function () use ($actor, $payload): Collection {
                $schedule = FeeSchedule::query()
                    ->whereKey($payload['fee_schedule_id'])
                    ->sharedLock()
                    ->first();

                if ($schedule === null || ! $schedule->is_active) {
                    throw ValidationException::withMessages([
                        'fee_schedule_id' => 'Select an active fee schedule.',
                    ]);
                }

                $schedule->load(['fiscalYear', 'membershipClassification', 'components']);

                $componentBreakdown = [];
                $componentAmounts = [];

                foreach ($schedule->components as $component) {
                    $componentBreakdown[] = [
                        'componentType' => $component->component_type->value,
                        'label' => $component->label,
                        'amount' => $component->amount->toDecimalString(),
                        'isExempt' => $component->is_exempt,
                        'sortOrder' => $component->sort_order,
                    ];
                    $componentAmounts[] = $component->amount;
                }

                if ($componentBreakdown === []) {
                    throw ValidationException::withMessages([
                        'fee_schedule_id' => 'The selected fee schedule has no components to assess.',
                    ]);
                }

                try {
                    $totalAmount = Money::sum($componentAmounts);
                } catch (InvalidMoneyAmountException) {
                    throw ValidationException::withMessages([
                        'fee_schedule_id' => 'The combined fee schedule total exceeds the maximum supported NUMERIC(12,2) amount.',
                    ]);
                }
                $exemptionBasis = $this->normalizeExemptionBasis($schedule->exemption_metadata);

                $lockedMembers = $this->lockTargetMembers($schedule, $payload);

                $memberIds = $lockedMembers->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();

                $duplicateQuery = Obligation::query()
                    ->whereIn('member_id', $memberIds)
                    ->where('fee_schedule_id', $schedule->id)
                    ->where('status', ObligationStatus::Active->value);

                if ($schedule->fiscal_year_id !== null) {
                    $duplicateQuery->where('fiscal_year_id', $schedule->fiscal_year_id);
                } else {
                    $duplicateQuery->whereNull('fiscal_year_id');
                }

                $existingMemberIds = $duplicateQuery->pluck('member_id')->map(static fn (mixed $id): int => (int) $id)->all();

                if ($existingMemberIds !== []) {
                    $duplicateNames = $lockedMembers
                        ->whereIn('id', $existingMemberIds)
                        ->map(static fn (Member $member): string => $member->fullName())
                        ->values()
                        ->all();

                    throw ValidationException::withMessages([
                        'assessment' => sprintf(
                            'Active assessment already exists for this fee schedule (%s). No assessments were created.',
                            implode(', ', array_slice($duplicateNames, 0, 3)),
                        ),
                    ]);
                }

                $scheduleSnapshot = [
                    'feeScheduleId' => (string) $schedule->id,
                    'name' => $schedule->name,
                    'description' => $schedule->description,
                    'kind' => $schedule->kind->value,
                    'fiscalYearId' => $schedule->fiscal_year_id !== null ? (string) $schedule->fiscal_year_id : null,
                    'fiscalYearLabel' => $schedule->fiscalYear?->label,
                    'membershipClassificationId' => $schedule->membership_classification_id !== null
                        ? (string) $schedule->membership_classification_id
                        : null,
                    'membershipClassificationName' => $schedule->membershipClassification?->name,
                    'nominalTotal' => $totalAmount->toDecimalString(),
                ];

                $obligationKind = ObligationKind::fromFeeScheduleKind($schedule->kind);
                $assignedAt = CarbonImmutable::now('UTC');
                $createdRows = new Collection;

                foreach ($lockedMembers as $lockedMember) {
                    $memberSnapshot = [
                        'membershipClassificationId' => (string) $lockedMember->membership_classification_id,
                        'membershipClassificationName' => $lockedMember->membershipClassificationLabel(),
                        'designations' => SocietyDesignation::canonicalize($lockedMember->designations ?? []),
                        'standing' => $lockedMember->standing->value,
                    ];

                    $obligation = Obligation::query()->create([
                        'member_id' => $lockedMember->id,
                        'obligation_kind' => $obligationKind,
                        'fiscal_year_id' => $schedule->fiscal_year_id,
                        'fee_schedule_id' => $schedule->id,
                        'balance_definition_id' => null,
                        'assigned_by_user_id' => $actor->id,
                        'original_amount_owed' => $totalAmount,
                        'original_component_breakdown' => $componentBreakdown,
                        'original_exemption_basis' => $exemptionBasis,
                        'original_schedule_snapshot' => $scheduleSnapshot,
                        'original_member_classification_snapshot' => $memberSnapshot,
                        'amount_owed' => $totalAmount,
                        'component_breakdown' => $componentBreakdown,
                        'exemption_basis' => $exemptionBasis,
                        'status' => ObligationStatus::Active,
                        'voided_at' => null,
                        'needs_review' => false,
                        'review_flagged_at' => null,
                        'review_flag_reason' => null,
                        'assigned_at' => $assignedAt,
                        'assigned_date_unknown' => false,
                        'covered_period_label' => $schedule->fiscalYear?->label,
                        'provenance_source' => null,
                        'provenance_notes' => null,
                    ]);

                    $createdRows->push($obligation);
                }

                return $createdRows;
            });
        } catch (QueryException $exception) {
            if ($exception->getCode() === '23505') {
                throw ValidationException::withMessages([
                    'assessment' => 'One or more selected members already have an active assessment for this fee schedule. No assessments were created.',
                ]);
            }

            throw $exception;
        }

        return $created;
    }

    /**
     * @param  array{
     *     fee_schedule_id: int,
     *     target_mode: 'individual'|'batch'|'cohort',
     *     member_id: int|null,
     *     member_ids: list<int>,
     *     membership_classification_id: int|null,
     * }  $payload
     * @return Collection<int, Member>
     */
    private function lockTargetMembers(FeeSchedule $schedule, array $payload): Collection
    {
        if ($payload['target_mode'] === 'cohort') {
            $classificationId = $payload['membership_classification_id'] ?? $schedule->membership_classification_id;

            if ($classificationId === null) {
                throw ValidationException::withMessages([
                    'membership_classification_id' => 'Select an active membership classification for cohort assignment.',
                ]);
            }

            $classification = MembershipClassification::query()
                ->whereKey($classificationId)
                ->where('is_active', true)
                ->first();

            if ($classification === null) {
                throw ValidationException::withMessages([
                    'membership_classification_id' => 'Select an active membership classification.',
                ]);
            }

            if ($schedule->membership_classification_id !== null && (int) $schedule->membership_classification_id !== (int) $classification->id) {
                throw ValidationException::withMessages([
                    'membership_classification_id' => 'Selected cohort classification must match the fee schedule target classification.',
                ]);
            }

            $cohortMembers = Member::query()
                ->with('classification:id,name')
                ->where('membership_classification_id', $classification->id)
                ->where('standing', MemberStanding::Active->value)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($cohortMembers->isEmpty()) {
                throw ValidationException::withMessages([
                    'assessment' => sprintf('No active members currently hold classification "%s".', $classification->name),
                ]);
            }

            return $cohortMembers;
        }

        $targetIds = $payload['target_mode'] === 'individual'
            ? ($payload['member_id'] !== null ? [$payload['member_id']] : [])
            : $payload['member_ids'];

        $uniqueIds = array_values(array_unique($targetIds));
        sort($uniqueIds);

        if ($uniqueIds === []) {
            throw ValidationException::withMessages([
                'assessment' => 'Select at least one member to assign.',
            ]);
        }

        $lockedMembers = Member::query()
            ->with('classification:id,name')
            ->whereIn('id', $uniqueIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        if ($lockedMembers->count() !== count($uniqueIds)) {
            throw ValidationException::withMessages([
                'assessment' => 'One or more selected members could not be found.',
            ]);
        }

        if ($schedule->membership_classification_id !== null) {
            foreach ($lockedMembers as $member) {
                if ((int) $member->membership_classification_id !== (int) $schedule->membership_classification_id) {
                    throw ValidationException::withMessages([
                        'assessment' => sprintf(
                            'Member "%s" does not currently hold the fee schedule target classification.',
                            $member->fullName(),
                        ),
                    ]);
                }
            }
        }

        return $lockedMembers;
    }

    /**
     * @param  array{ruleLabel: string|null, notes: string|null, exemptComponents: list<string>}|null  $metadata
     * @return array{ruleLabel: string|null, notes: string|null, exemptComponents: list<string>}|null
     */
    private function normalizeExemptionBasis(?array $metadata): ?array
    {
        if ($metadata === null) {
            return null;
        }

        return [
            'ruleLabel' => $metadata['ruleLabel'] ?? null,
            'notes' => $metadata['notes'] ?? null,
            'exemptComponents' => $metadata['exemptComponents'],
        ];
    }
}
