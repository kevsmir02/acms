<?php

namespace App\Http\Controllers;

use App\Actions\Finance\AssignDuesAssessments;
use App\Actions\Finance\DismissObligationReviewFlag;
use App\Actions\Finance\EncodeHistoricalBalance;
use App\Actions\Finance\ReviseUnpaidObligation;
use App\Actions\Finance\VoidUnpaidObligation;
use App\Enums\ObligationKind;
use App\Enums\ObligationProvenanceSource;
use App\Enums\ObligationStatus;
use App\Enums\Permission;
use App\Http\Presenters\BalanceDefinitionPresenter;
use App\Http\Presenters\FeeSchedulePresenter;
use App\Http\Presenters\MembershipClassificationPresenter;
use App\Http\Presenters\ObligationPresenter;
use App\Http\Requests\DismissObligationReviewRequest;
use App\Http\Requests\PreviewDuesAssessmentRequest;
use App\Http\Requests\ReviseObligationRequest;
use App\Http\Requests\StoreDuesAssessmentRequest;
use App\Http\Requests\StoreHistoricalBalanceRequest;
use App\Http\Requests\VoidObligationRequest;
use App\Models\BalanceDefinition;
use App\Models\FeeSchedule;
use App\Models\Member;
use App\Models\MembershipClassification;
use App\Models\Obligation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class StaffObligationController
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('viewAny', Obligation::class);

        $canViewPrc = $user->hasPermission(Permission::BrowseRoster);

        $rawSearch = $request->query('search');
        $search = is_string($rawSearch) ? mb_substr(trim($rawSearch), 0, 128) : '';

        $rawStatus = $request->query('status');
        $statusFilter = is_string($rawStatus) && in_array($rawStatus, ObligationStatus::values(), true)
            ? $rawStatus
            : null;

        $rawKind = $request->query('kind');
        $kindFilter = is_string($rawKind) && in_array($rawKind, ObligationKind::values(), true)
            ? $rawKind
            : null;

        $needsReviewOnly = $request->query('needs_review') === '1';

        $obligationsQuery = Obligation::query();

        if ($search !== '') {
            $pattern = '%'.$this->escapeLikePattern($search).'%';

            $obligationsQuery->where(static function (Builder $builder) use ($pattern, $canViewPrc): void {
                $builder
                    ->whereRaw("covered_period_label ILIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("COALESCE(original_schedule_snapshot->>'name', '') ILIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("COALESCE(original_schedule_snapshot->>'fiscalYearLabel', '') ILIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereHas('fiscalYear', static function (Builder $fyQuery) use ($pattern): void {
                        $fyQuery->whereRaw("label ILIKE ? ESCAPE '\\'", [$pattern]);
                    })
                    ->orWhereHas('balanceDefinition', static function (Builder $defQuery) use ($pattern): void {
                        $defQuery->whereRaw("title ILIKE ? ESCAPE '\\'", [$pattern]);
                    })
                    ->orWhereHas('member', static function (Builder $memberQuery) use ($pattern, $canViewPrc): void {
                        $memberQuery
                            ->whereRaw("first_name ILIKE ? ESCAPE '\\'", [$pattern])
                            ->orWhereRaw("middle_name ILIKE ? ESCAPE '\\'", [$pattern])
                            ->orWhereRaw("last_name ILIKE ? ESCAPE '\\'", [$pattern])
                            ->orWhereRaw("CONCAT_WS(' ', first_name, NULLIF(middle_name, ''), last_name) ILIKE ? ESCAPE '\\'", [$pattern])
                            ->orWhereRaw("CONCAT_WS(' ', first_name, last_name) ILIKE ? ESCAPE '\\'", [$pattern])
                            ->orWhereRaw("CONCAT_WS(', ', last_name, CONCAT_WS(' ', first_name, NULLIF(middle_name, ''))) ILIKE ? ESCAPE '\\'", [$pattern])
                            ->orWhereRaw("pma_number ILIKE ? ESCAPE '\\'", [$pattern]);

                        if ($canViewPrc) {
                            $memberQuery->orWhereRaw("prc_number ILIKE ? ESCAPE '\\'", [$pattern]);
                        }
                    });
            });
        }

        if ($statusFilter !== null) {
            $obligationsQuery->where('status', $statusFilter);
        }

        if ($kindFilter !== null) {
            $obligationsQuery->where('obligation_kind', $kindFilter);
        }

        if ($needsReviewOnly) {
            $obligationsQuery->where('needs_review', true);
        }

        $summaryRow = (clone $obligationsQuery)
            ->selectRaw('
                COUNT(*) AS total_count,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS active_count,
                SUM(CASE WHEN needs_review = true THEN 1 ELSE 0 END) AS needs_review_count,
                CAST(COALESCE(SUM(CASE WHEN status = ? THEN amount_owed ELSE 0 END), 0) AS NUMERIC(18, 2)) AS total_active_amount_owed,
                SUM(CASE WHEN status = ? AND provenance_source = ? THEN 1 ELSE 0 END) AS paper_record_count,
                CAST(COALESCE(SUM(CASE WHEN status = ? AND provenance_source = ? THEN amount_owed ELSE 0 END), 0) AS NUMERIC(18, 2)) AS paper_record_total,
                SUM(CASE WHEN status = ? AND provenance_source = ? THEN 1 ELSE 0 END) AS legacy_current_count,
                CAST(COALESCE(SUM(CASE WHEN status = ? AND provenance_source = ? THEN amount_owed ELSE 0 END), 0) AS NUMERIC(18, 2)) AS legacy_current_total,
                SUM(CASE WHEN status = ? AND provenance_source = ? THEN 1 ELSE 0 END) AS legacy_archive_count,
                CAST(COALESCE(SUM(CASE WHEN status = ? AND provenance_source = ? THEN amount_owed ELSE 0 END), 0) AS NUMERIC(18, 2)) AS legacy_archive_total
            ', [
                ObligationStatus::Active->value,
                ObligationStatus::Active->value,
                ObligationStatus::Active->value,
                ObligationProvenanceSource::PaperRecord->value,
                ObligationStatus::Active->value,
                ObligationProvenanceSource::PaperRecord->value,
                ObligationStatus::Active->value,
                ObligationProvenanceSource::LegacyCurrent->value,
                ObligationStatus::Active->value,
                ObligationProvenanceSource::LegacyCurrent->value,
                ObligationStatus::Active->value,
                ObligationProvenanceSource::LegacyArchive->value,
                ObligationStatus::Active->value,
                ObligationProvenanceSource::LegacyArchive->value,
            ])
            ->first();

        $totalActiveRaw = $summaryRow !== null && is_scalar($summaryRow->getAttribute('total_active_amount_owed'))
            ? (string) $summaryRow->getAttribute('total_active_amount_owed')
            : '0.00';

        $provenanceSubtotals = [];

        foreach (ObligationProvenanceSource::cases() as $source) {
            $countAttr = $source->value.'_count';
            $totalAttr = $source->value.'_total';
            $rawTotal = $summaryRow !== null && is_scalar($summaryRow->getAttribute($totalAttr))
                ? (string) $summaryRow->getAttribute($totalAttr)
                : '0.00';

            $provenanceSubtotals[] = [
                'source' => $source->value,
                'label' => $source->label(),
                'count' => $summaryRow !== null ? (int) $summaryRow->getAttribute($countAttr) : 0,
                'totalAmount' => $rawTotal,
            ];
        }

        $summary = [
            'totalCount' => $summaryRow !== null ? (int) $summaryRow->getAttribute('total_count') : 0,
            'activeCount' => $summaryRow !== null ? (int) $summaryRow->getAttribute('active_count') : 0,
            'needsReviewCount' => $summaryRow !== null ? (int) $summaryRow->getAttribute('needs_review_count') : 0,
            'totalActiveAmountOwed' => $totalActiveRaw,
            'provenanceSubtotals' => $provenanceSubtotals,
        ];

        $paginator = (clone $obligationsQuery)
            ->with([
                'member.classification:id,name',
                'fiscalYear:id,label',
                'balanceDefinition:id,title',
                'assignedBy:id,email',
                'events.actor:id,email',
                'paymentAllocation.confirmedPayment',
                'paymentSubmissions.currentAttempt.paymentSubmission:id,member_id',
                'paymentSubmissions.currentAttempt.recoveredLegacyMediaArtifacts.ownerMember:id,standing',
            ])
            ->orderByDesc('needs_review')
            ->orderByRaw('assigned_at DESC NULLS LAST')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        $obligations = $paginator->getCollection()
            ->map(static fn (Obligation $obligation): array => ObligationPresenter::row($obligation, $user))
            ->values()
            ->all();

        $links = $paginator->linkCollection()
            ->map(static fn (array $link): array => [
                'url' => is_string($link['url'] ?? null) ? $link['url'] : null,
                'label' => is_string($link['label'] ?? null) ? $link['label'] : '',
                'active' => (bool) ($link['active'] ?? false),
            ])
            ->values()
            ->all();

        $feeScheduleOptions = FeeSchedule::selectableOptions()
            ->map(static fn (FeeSchedule $schedule): array => FeeSchedulePresenter::row($schedule))
            ->all();

        $balanceDefinitionOptions = BalanceDefinition::selectableOptions()
            ->map(static fn (BalanceDefinition $definition): array => BalanceDefinitionPresenter::row($definition))
            ->all();

        $classificationOptions = MembershipClassification::selectableOptions()
            ->map(static fn (MembershipClassification $classification): array => MembershipClassificationPresenter::option($classification))
            ->all();

        $memberSelectColumns = [
            'id',
            'first_name',
            'middle_name',
            'last_name',
            'pma_number',
            'membership_classification_id',
            'membership_classification',
            'standing',
        ];

        if ($canViewPrc) {
            $memberSelectColumns[] = 'prc_number';
        }

        $memberOptions = Member::query()
            ->with('classification:id,name')
            ->select($memberSelectColumns)
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->orderBy('middle_name')
            ->orderBy('id')
            ->get()
            ->map(static fn (Member $member): array => [
                'id' => (string) $member->id,
                'fullName' => $member->fullName(),
                'pmaNumber' => $member->pma_number,
                'prcNumber' => $canViewPrc ? $member->prc_number : null,
                'membershipClassificationId' => (string) $member->membership_classification_id,
                'membershipClassification' => $member->membershipClassificationLabel(),
                'standing' => $member->standing->value,
            ])
            ->all();

        $rawPrefillScheduleId = $request->query('fee_schedule_id');
        $prefillScheduleInt = is_string($rawPrefillScheduleId)
            ? filter_var($rawPrefillScheduleId, FILTER_VALIDATE_INT)
            : false;
        $validScheduleIds = array_column($feeScheduleOptions, 'id');
        $prefillFeeScheduleId = $prefillScheduleInt !== false
            && in_array((string) $prefillScheduleInt, $validScheduleIds, true)
            ? (string) $prefillScheduleInt
            : null;

        $rawPrefillMode = $request->query('target_mode');
        $prefillTargetMode = is_string($rawPrefillMode)
            && in_array($rawPrefillMode, ['individual', 'batch', 'cohort'], true)
            ? $rawPrefillMode
            : null;

        $rawOpenAssign = $request->query('open_assign');
        $prefillOpenAssign = $prefillFeeScheduleId !== null
            && in_array($rawOpenAssign, ['1', 'true', 'yes'], true);

        return Inertia::render('staff/finance/assessments/index', [
            'obligations' => $obligations,
            'pagination' => [
                'currentPage' => $paginator->currentPage(),
                'lastPage' => $paginator->lastPage(),
                'perPage' => $paginator->perPage(),
                'total' => $paginator->total(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
                'prevPageUrl' => $paginator->previousPageUrl(),
                'nextPageUrl' => $paginator->nextPageUrl(),
                'links' => $links,
            ],
            'summary' => $summary,
            'feeScheduleOptions' => $feeScheduleOptions,
            'balanceDefinitionOptions' => $balanceDefinitionOptions,
            'classificationOptions' => $classificationOptions,
            'memberOptions' => $memberOptions,
            'provenanceSources' => array_map(
                static fn (ObligationProvenanceSource $source): array => [
                    'value' => $source->value,
                    'label' => $source->label(),
                ],
                ObligationProvenanceSource::cases(),
            ),
            'filters' => [
                'search' => $search,
                'status' => $statusFilter,
                'kind' => $kindFilter,
                'needsReview' => $needsReviewOnly,
            ],
            'assignPrefill' => [
                'feeScheduleId' => $prefillFeeScheduleId,
                'targetMode' => $prefillTargetMode,
                'openAssign' => $prefillOpenAssign,
            ],
        ]);
    }

    public function previewAssessment(
        PreviewDuesAssessmentRequest $request,
        AssignDuesAssessments $assignDuesAssessments,
    ): JsonResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('assign', Obligation::class);

        return response()->json(
            $assignDuesAssessments->preview($request->previewPayload()),
        );
    }

    public function assignDues(
        StoreDuesAssessmentRequest $request,
        AssignDuesAssessments $assignDuesAssessments,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('assign', Obligation::class);

        $created = $assignDuesAssessments->execute($user, $request->assignmentPayload());
        $count = $created->count();

        return redirect()
            ->back(fallback: route('staff.finance.assessments.index'))
            ->with(
                'status',
                $count === 1
                    ? 'Assigned 1 dues assessment.'
                    : sprintf('Assigned %d dues assessments.', $count),
            );
    }

    public function encodeBalance(
        StoreHistoricalBalanceRequest $request,
        EncodeHistoricalBalance $encodeHistoricalBalance,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('encodeBalance', Obligation::class);

        $encodeHistoricalBalance->execute($user, $request->balancePayload());

        return redirect()
            ->back(fallback: route('staff.finance.assessments.index'))
            ->with('status', 'Historical balance has been recorded.');
    }

    public function dismissReview(
        DismissObligationReviewRequest $request,
        string $obligation,
        DismissObligationReviewFlag $dismissReviewFlag,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('viewAny', Obligation::class);

        $record = $this->findObligationOrFail($obligation);

        Gate::forUser($user)->authorize('dismissReview', $record);

        $dismissReviewFlag->execute(
            $user,
            $record,
            $request->reason(),
            $request->externalApprovalReference(),
        );

        return redirect()
            ->back(fallback: route('staff.finance.assessments.index'))
            ->with('status', 'Review flag has been dismissed.');
    }

    public function revise(
        ReviseObligationRequest $request,
        string $obligation,
        ReviseUnpaidObligation $reviseUnpaidObligation,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('viewAny', Obligation::class);

        $record = $this->findObligationOrFail($obligation);

        Gate::forUser($user)->authorize('revise', $record);

        $reviseUnpaidObligation->execute($user, $record, $request->revisionPayload());

        return redirect()
            ->back(fallback: route('staff.finance.assessments.index'))
            ->with('status', 'Obligation has been revised.');
    }

    public function void(
        VoidObligationRequest $request,
        string $obligation,
        VoidUnpaidObligation $voidUnpaidObligation,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('viewAny', Obligation::class);

        $record = $this->findObligationOrFail($obligation);

        Gate::forUser($user)->authorize('void', $record);

        $voidUnpaidObligation->execute(
            $user,
            $record,
            $request->reason(),
            $request->externalApprovalReference(),
        );

        return redirect()
            ->back(fallback: route('staff.finance.assessments.index'))
            ->with('status', 'Obligation has been voided.');
    }

    private function escapeLikePattern(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }

    private function findObligationOrFail(string $obligation): Obligation
    {
        $obligationId = filter_var($obligation, FILTER_VALIDATE_INT);

        if ($obligationId === false || $obligationId <= 0) {
            abort(404);
        }

        return Obligation::query()->findOrFail($obligationId);
    }
}
