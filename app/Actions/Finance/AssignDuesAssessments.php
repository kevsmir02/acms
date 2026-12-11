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
     *     target_mode: 'batch'|'cohort',
     *     member_id: int|null,
     *     member_ids: list<int>,
     *     membership_classification_id: int|null,
     * }  $payload
     * @return array{
     *     previewFingerprint: string,
     *     targetMode: 'batch'|'cohort',
     *     feeSchedule: array{
     *         id: string,
     *         name: string,
     *         kind: string,
     *         kindLabel: string,
     *         fiscalYearId: string|null,
     *         fiscalYearLabel: string|null,
     *         membershipClassificationId: string|null,
     *         membershipClassificationName: string|null,
     *     },
     *     targetClassification: array{id: string, name: string}|null,
     *     matchingMemberCount: int,
     *     activeMemberCount: int,
     *     excludedByStandingCount: int,
     *     excludedByClassificationCount: int,
     *     mismatchedMemberNames: list<string>,
     *     duplicateCount: int,
     *     duplicateMemberIds: list<string>,
     *     duplicateMemberNames: list<string>,
     *     eligibleMemberCount: int,
     *     eligibleMemberIds: list<string>,
     *     perMemberAmount: string,
     *     totalNewAmount: string,
     *     canExecute: bool,
     *     blockingReasons: list<string>,
     * }
     */
    public function preview(array $payload): array
    {
        $evaluation = $this->evaluate($payload, lockForUpdate: false, allowInactiveSchedule: false);
        $schedule = $evaluation['schedule'];
        $classification = $evaluation['classification'];

        /** @var 'batch'|'cohort' $targetMode */
        $targetMode = $payload['target_mode'];

        return [
            'previewFingerprint' => $evaluation['previewFingerprint'],
            'targetMode' => $targetMode,
            'feeSchedule' => [
                'id' => (string) $schedule->id,
                'name' => $schedule->name,
                'kind' => $schedule->kind->value,
                'kindLabel' => $schedule->kind->label(),
                'fiscalYearId' => $schedule->fiscal_year_id !== null ? (string) $schedule->fiscal_year_id : null,
                'fiscalYearLabel' => $schedule->fiscalYear?->label,
                'membershipClassificationId' => $schedule->membership_classification_id !== null
                    ? (string) $schedule->membership_classification_id
                    : null,
                'membershipClassificationName' => $schedule->membershipClassification?->name,
            ],
            'targetClassification' => $classification !== null
                ? [
                    'id' => (string) $classification->id,
                    'name' => $classification->name,
                ]
                : null,
            'matchingMemberCount' => $evaluation['matchingMemberCount'],
            'activeMemberCount' => $evaluation['activeMemberCount'],
            'excludedByStandingCount' => $evaluation['excludedByStandingCount'],
            'excludedByClassificationCount' => $evaluation['excludedByClassificationCount'],
            'mismatchedMemberNames' => $evaluation['mismatchedMemberNames'],
            'duplicateCount' => $evaluation['duplicateCount'],
            'duplicateMemberIds' => array_map(
                static fn (int $id): string => (string) $id,
                $evaluation['duplicateMemberIds'],
            ),
            'duplicateMemberNames' => $evaluation['duplicateMemberNames'],
            'eligibleMemberCount' => $evaluation['eligibleMembers']->count(),
            'eligibleMemberIds' => array_values(
                $evaluation['eligibleMembers']
                    ->pluck('id')
                    ->map(static fn (mixed $id): string => (string) $id)
                    ->all(),
            ),
            'perMemberAmount' => $evaluation['perMemberAmount']->toDecimalString(),
            'totalNewAmount' => $evaluation['totalNewAmount']->toDecimalString(),
            'canExecute' => $evaluation['canExecute'],
            'blockingReasons' => $evaluation['blockingReasons'],
        ];
    }

    /**
     * @param  array{
     *     fee_schedule_id: int,
     *     target_mode: 'individual'|'batch'|'cohort',
     *     member_id: int|null,
     *     member_ids: list<int>,
     *     membership_classification_id: int|null,
     *     preview_fingerprint?: string|null,
     *     confirmed_preview?: bool|null,
     * }  $payload
     * @return Collection<int, Obligation>
     */
    public function execute(User $actor, array $payload): Collection
    {
        $isMultiMemberMode = $payload['target_mode'] !== 'individual';
        $confirmedPreview = ($payload['confirmed_preview'] ?? false) === true;
        $submittedFingerprint = is_string($payload['preview_fingerprint'] ?? null)
            ? trim($payload['preview_fingerprint'])
            : '';

        if ($isMultiMemberMode && (! $confirmedPreview || $submittedFingerprint === '')) {
            throw ValidationException::withMessages([
                'preview_fingerprint' => 'Preview and confirm the batch or cohort impact before assigning dues assessments.',
            ]);
        }

        try {
            /** @var Collection<int, Obligation> $created */
            $created = DB::transaction(function () use ($actor, $payload, $isMultiMemberMode, $submittedFingerprint): Collection {
                $evaluation = $this->evaluate(
                    $payload,
                    lockForUpdate: true,
                    allowInactiveSchedule: $isMultiMemberMode,
                );

                if ($isMultiMemberMode && ! hash_equals($evaluation['previewFingerprint'], $submittedFingerprint)) {
                    throw ValidationException::withMessages([
                        'preview_fingerprint' => 'Member eligibility, existing obligations, or the selected fee schedule changed since preview. Refresh the preview and confirm again.',
                    ]);
                }

                if ($evaluation['blockingException'] !== null) {
                    throw $evaluation['blockingException'];
                }

                $schedule = $evaluation['schedule'];
                $totalAmount = $evaluation['perMemberAmount'];
                $componentBreakdown = $evaluation['componentBreakdown'];
                $exemptionBasis = $evaluation['exemptionBasis'];
                $eligibleMembers = $evaluation['eligibleMembers'];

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

                foreach ($eligibleMembers as $lockedMember) {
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
     *     preview_fingerprint?: string|null,
     *     confirmed_preview?: bool|null,
     * }  $payload
     * @return array{
     *     schedule: FeeSchedule,
     *     classification: MembershipClassification|null,
     *     componentBreakdown: list<array{
     *         componentType: string,
     *         label: string,
     *         amount: string,
     *         isExempt: bool,
     *         sortOrder: int,
     *     }>,
     *     exemptionBasis: array{ruleLabel: string|null, notes: string|null, exemptComponents: list<string>}|null,
     *     perMemberAmount: Money,
     *     totalNewAmount: Money,
     *     matchingMemberCount: int,
     *     activeMemberCount: int,
     *     excludedByStandingCount: int,
     *     excludedByClassificationCount: int,
     *     mismatchedMemberNames: list<string>,
     *     duplicateCount: int,
     *     duplicateMemberIds: list<int>,
     *     duplicateMemberNames: list<string>,
     *     eligibleMembers: Collection<int, Member>,
     *     canExecute: bool,
     *     blockingReasons: list<string>,
     *     blockingException: ValidationException|null,
     *     previewFingerprint: string,
     * }
     */
    private function evaluate(array $payload, bool $lockForUpdate, bool $allowInactiveSchedule): array
    {
        $scheduleQuery = FeeSchedule::query()->whereKey($payload['fee_schedule_id']);

        if ($lockForUpdate) {
            $scheduleQuery->sharedLock();
        }

        $schedule = $scheduleQuery->first();

        if ($schedule === null || (! $allowInactiveSchedule && ! $schedule->is_active)) {
            throw ValidationException::withMessages([
                'fee_schedule_id' => 'Select an active fee schedule.',
            ]);
        }

        $blockingException = null;

        if (! $schedule->is_active) {
            $blockingException = ValidationException::withMessages([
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
            if (! $allowInactiveSchedule) {
                throw ValidationException::withMessages([
                    'fee_schedule_id' => 'The selected fee schedule has no components to assess.',
                ]);
            }

            $blockingException ??= ValidationException::withMessages([
                'fee_schedule_id' => 'The selected fee schedule has no components to assess.',
            ]);
            $perMemberAmount = Money::zero();
        } else {
            try {
                $perMemberAmount = Money::sum($componentAmounts);
            } catch (InvalidMoneyAmountException) {
                if (! $allowInactiveSchedule) {
                    throw ValidationException::withMessages([
                        'fee_schedule_id' => 'The combined fee schedule total exceeds the maximum supported NUMERIC(12,2) amount.',
                    ]);
                }

                $blockingException ??= ValidationException::withMessages([
                    'fee_schedule_id' => 'The combined fee schedule total exceeds the maximum supported NUMERIC(12,2) amount.',
                ]);
                $perMemberAmount = Money::zero();
            }
        }

        $exemptionBasis = $this->normalizeExemptionBasis($schedule->exemption_metadata);

        $classification = null;
        $cohortClassificationId = null;
        $cohortClassificationIsActive = null;
        $blockingReasons = [];

        if ($payload['target_mode'] === 'cohort') {
            $classificationId = $payload['membership_classification_id'] ?? $schedule->membership_classification_id;

            if ($classificationId === null) {
                throw ValidationException::withMessages([
                    'membership_classification_id' => 'Select an active membership classification for cohort assignment.',
                ]);
            }

            $classificationQuery = MembershipClassification::query()->whereKey($classificationId);

            if (! $allowInactiveSchedule) {
                $classificationQuery->where('is_active', true);
            }

            $classification = $classificationQuery->first();

            if ($classification === null) {
                throw ValidationException::withMessages([
                    'membership_classification_id' => 'Select an active membership classification.',
                ]);
            }

            if (! $classification->is_active) {
                $blockingException ??= ValidationException::withMessages([
                    'membership_classification_id' => 'Select an active membership classification.',
                ]);
                $blockingReasons[] = sprintf('Membership classification "%s" is inactive.', $classification->name);
            }

            if ($schedule->membership_classification_id !== null && (int) $schedule->membership_classification_id !== (int) $classification->id) {
                throw ValidationException::withMessages([
                    'membership_classification_id' => 'Selected cohort classification must match the fee schedule target classification.',
                ]);
            }

            $cohortClassificationId = (int) $classification->id;
            $cohortClassificationIsActive = (bool) $classification->is_active;

            $matchingMembersQuery = Member::query()
                ->with('classification:id,name')
                ->where('membership_classification_id', $classification->id)
                ->orderBy('id');

            if ($lockForUpdate) {
                $matchingMembersQuery->lockForUpdate();
            }

            $matchingMembers = $matchingMembersQuery->get();
            $matchingMemberCount = $matchingMembers->count();

            /** @var Collection<int, Member> $activeMembers */
            $activeMembers = $matchingMembers
                ->filter(static fn (Member $member): bool => $member->standing === MemberStanding::Active)
                ->values();

            $activeMemberCount = $activeMembers->count();
            $excludedByStandingCount = $matchingMemberCount - $activeMemberCount;
            $excludedByClassificationCount = 0;
            $mismatchedMemberNames = [];

            /** @var list<int> $activeMemberIds */
            $activeMemberIds = $activeMembers
                ->pluck('id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->values()
                ->all();

            $existingMemberIds = $this->findActiveDuplicateMemberIds($schedule, $activeMemberIds);

            $duplicateMembers = $activeMembers->whereIn('id', $existingMemberIds)->values();
            /** @var list<int> $duplicateMemberIds */
            $duplicateMemberIds = $duplicateMembers
                ->pluck('id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->values()
                ->all();
            /** @var list<string> $duplicateMemberNames */
            $duplicateMemberNames = $duplicateMembers
                ->map(static fn (Member $member): string => $member->fullName())
                ->values()
                ->all();

            /** @var Collection<int, Member> $eligibleMembers */
            $eligibleMembers = $activeMembers
                ->reject(static fn (Member $member): bool => in_array((int) $member->id, $duplicateMemberIds, true))
                ->values();

            if ($activeMemberCount === 0) {
                $reason = sprintf('No active members currently hold classification "%s".', $classification->name);
                $blockingReasons[] = $reason;
                $blockingException ??= ValidationException::withMessages([
                    'assessment' => $reason,
                ]);
            }

            if ($duplicateMemberIds !== []) {
                $duplicateNamesList = implode(', ', array_slice($duplicateMemberNames, 0, 3));
                $blockingReasons[] = sprintf(
                    'Active assessment already exists for %d active %s (%s).',
                    count($duplicateMemberIds),
                    count($duplicateMemberIds) === 1 ? 'member' : 'members',
                    $duplicateNamesList,
                );
                $blockingException ??= ValidationException::withMessages([
                    'assessment' => sprintf(
                        'Active assessment already exists for this fee schedule (%s). No assessments were created.',
                        $duplicateNamesList,
                    ),
                ]);
            }
        } else {
            $classification = $schedule->membershipClassification;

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

            $selectedMembersQuery = Member::query()
                ->with('classification:id,name')
                ->whereIn('id', $uniqueIds)
                ->orderBy('id');

            if ($lockForUpdate) {
                $selectedMembersQuery->lockForUpdate();
            }

            $matchingMembers = $selectedMembersQuery->get();

            if ($matchingMembers->count() !== count($uniqueIds)) {
                throw ValidationException::withMessages([
                    'assessment' => 'One or more selected members could not be found.',
                ]);
            }

            $matchingMemberCount = $matchingMembers->count();
            $activeMemberCount = $matchingMembers
                ->filter(static fn (Member $member): bool => $member->standing === MemberStanding::Active)
                ->count();
            $excludedByStandingCount = 0;

            /** @var Collection<int, Member> $mismatchedMembers */
            $mismatchedMembers = $schedule->membership_classification_id !== null
                ? $matchingMembers
                    ->filter(static fn (Member $member): bool => (int) $member->membership_classification_id !== (int) $schedule->membership_classification_id)
                    ->values()
                : new Collection;

            /** @var list<int> $mismatchedMemberIds */
            $mismatchedMemberIds = $mismatchedMembers
                ->pluck('id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->values()
                ->all();
            /** @var list<string> $mismatchedMemberNames */
            $mismatchedMemberNames = $mismatchedMembers
                ->map(static fn (Member $member): string => $member->fullName())
                ->values()
                ->all();
            $excludedByClassificationCount = count($mismatchedMemberIds);

            $existingMemberIds = $this->findActiveDuplicateMemberIds($schedule, $uniqueIds);

            $duplicateMembers = $matchingMembers->whereIn('id', $existingMemberIds)->values();
            /** @var list<int> $duplicateMemberIds */
            $duplicateMemberIds = $duplicateMembers
                ->pluck('id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->values()
                ->all();
            /** @var list<string> $duplicateMemberNames */
            $duplicateMemberNames = $duplicateMembers
                ->map(static fn (Member $member): string => $member->fullName())
                ->values()
                ->all();

            /** @var Collection<int, Member> $eligibleMembers */
            $eligibleMembers = $matchingMembers
                ->reject(
                    static fn (Member $member): bool => in_array((int) $member->id, $mismatchedMemberIds, true)
                        || in_array((int) $member->id, $duplicateMemberIds, true),
                )
                ->values();

            $firstMismatchedMember = $mismatchedMembers->first();

            if ($firstMismatchedMember !== null) {
                $mismatchList = implode(', ', array_slice($mismatchedMemberNames, 0, 3));
                $blockingReasons[] = sprintf(
                    '%d selected %s not hold the fee schedule target classification (%s).',
                    $excludedByClassificationCount,
                    $excludedByClassificationCount === 1 ? 'member does' : 'members do',
                    $mismatchList,
                );
                $blockingException ??= ValidationException::withMessages([
                    'assessment' => sprintf(
                        'Member "%s" does not currently hold the fee schedule target classification.',
                        $firstMismatchedMember->fullName(),
                    ),
                ]);
            }

            if ($duplicateMemberIds !== []) {
                $duplicateNamesList = implode(', ', array_slice($duplicateMemberNames, 0, 3));
                $blockingReasons[] = sprintf(
                    'Active assessment already exists for %d selected %s (%s).',
                    count($duplicateMemberIds),
                    count($duplicateMemberIds) === 1 ? 'member' : 'members',
                    $duplicateNamesList,
                );
                $blockingException ??= ValidationException::withMessages([
                    'assessment' => sprintf(
                        'Active assessment already exists for this fee schedule (%s). No assessments were created.',
                        $duplicateNamesList,
                    ),
                ]);
            }
        }

        try {
            $totalNewAmount = $eligibleMembers->isEmpty()
                ? Money::zero()
                : Money::sum(array_fill(0, $eligibleMembers->count(), $perMemberAmount));
        } catch (InvalidMoneyAmountException) {
            throw ValidationException::withMessages([
                'assessment' => 'The combined assessment total exceeds the maximum supported NUMERIC(12,2) amount.',
            ]);
        }

        $eligibleMemberIds = $eligibleMembers
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();
        sort($eligibleMemberIds);

        $sortedDuplicateMemberIds = $duplicateMemberIds;
        sort($sortedDuplicateMemberIds);

        $memberFingerprintRows = $matchingMembers
            ->map(static fn (Member $member): array => [
                'id' => (int) $member->id,
                'membership_classification_id' => (int) $member->membership_classification_id,
                'standing' => $member->standing->value,
            ])
            ->values()
            ->all();

        $fingerprintPayload = [
            'schedule' => [
                'id' => (int) $schedule->id,
                'is_active' => (bool) $schedule->is_active,
                'fiscal_year_id' => $schedule->fiscal_year_id !== null ? (int) $schedule->fiscal_year_id : null,
                'membership_classification_id' => $schedule->membership_classification_id !== null
                    ? (int) $schedule->membership_classification_id
                    : null,
                'nominal_total' => $schedule->nominal_total->toDecimalString(),
                'components' => $componentBreakdown,
                'exemption_basis' => $exemptionBasis,
            ],
            'target_mode' => $payload['target_mode'],
            'classification_id' => $cohortClassificationId,
            'classification_is_active' => $cohortClassificationIsActive,
            'members' => $memberFingerprintRows,
            'duplicate_member_ids' => $sortedDuplicateMemberIds,
            'eligible_member_ids' => $eligibleMemberIds,
            'eligible_member_count' => count($eligibleMemberIds),
            'total_new_amount' => $totalNewAmount->toDecimalString(),
        ];

        $previewFingerprint = hash(
            'sha256',
            json_encode($fingerprintPayload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        );

        $canExecute = $blockingException === null && $eligibleMembers->isNotEmpty();

        return [
            'schedule' => $schedule,
            'classification' => $classification,
            'componentBreakdown' => $componentBreakdown,
            'exemptionBasis' => $exemptionBasis,
            'perMemberAmount' => $perMemberAmount,
            'totalNewAmount' => $totalNewAmount,
            'matchingMemberCount' => $matchingMemberCount,
            'activeMemberCount' => $activeMemberCount,
            'excludedByStandingCount' => $excludedByStandingCount,
            'excludedByClassificationCount' => $excludedByClassificationCount,
            'mismatchedMemberNames' => $mismatchedMemberNames,
            'duplicateCount' => count($duplicateMemberIds),
            'duplicateMemberIds' => $duplicateMemberIds,
            'duplicateMemberNames' => $duplicateMemberNames,
            'eligibleMembers' => $eligibleMembers,
            'canExecute' => $canExecute,
            'blockingReasons' => $blockingReasons,
            'blockingException' => $blockingException,
            'previewFingerprint' => $previewFingerprint,
        ];
    }

    /**
     * @param  list<int>  $memberIds
     * @return list<int>
     */
    private function findActiveDuplicateMemberIds(FeeSchedule $schedule, array $memberIds): array
    {
        if ($memberIds === []) {
            return [];
        }

        $duplicateQuery = Obligation::query()
            ->whereIn('member_id', $memberIds)
            ->where('fee_schedule_id', $schedule->id)
            ->where('status', ObligationStatus::Active->value);

        if ($schedule->fiscal_year_id !== null) {
            $duplicateQuery->where('fiscal_year_id', $schedule->fiscal_year_id);
        } else {
            $duplicateQuery->whereNull('fiscal_year_id');
        }

        /** @var list<int> $duplicateIds */
        $duplicateIds = $duplicateQuery
            ->pluck('member_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->values()
            ->all();

        return $duplicateIds;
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
