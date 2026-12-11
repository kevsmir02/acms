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

        $rawStatus = $request->query('status');
        $statusFilter = is_string($rawStatus) && in_array($rawStatus, ObligationStatus::values(), true)
            ? $rawStatus
            : null;

        $rawKind = $request->query('kind');
        $kindFilter = is_string($rawKind) && in_array($rawKind, ObligationKind::values(), true)
            ? $rawKind
            : null;

        $needsReviewOnly = $request->query('needs_review') === '1';

        $obligationsQuery = Obligation::query()
            ->with([
                'member.classification:id,name',
                'fiscalYear:id,label',
                'balanceDefinition:id,title',
                'assignedBy:id,email',
                'events.actor:id,email',
            ])
            ->orderByDesc('needs_review')
            ->orderByRaw('assigned_at DESC NULLS LAST')
            ->orderByDesc('id');

        if ($statusFilter !== null) {
            $obligationsQuery->where('status', $statusFilter);
        }

        if ($kindFilter !== null) {
            $obligationsQuery->where('obligation_kind', $kindFilter);
        }

        if ($needsReviewOnly) {
            $obligationsQuery->where('needs_review', true);
        }

        $obligations = $obligationsQuery
            ->get()
            ->map(static fn (Obligation $obligation): array => ObligationPresenter::row($obligation))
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

        $memberOptions = Member::query()
            ->with('classification:id,name')
            ->select([
                'id',
                'first_name',
                'middle_name',
                'last_name',
                'pma_number',
                'membership_classification_id',
                'membership_classification',
                'standing',
            ])
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->orderBy('middle_name')
            ->orderBy('id')
            ->get()
            ->map(static fn (Member $member): array => [
                'id' => (string) $member->id,
                'fullName' => $member->fullName(),
                'pmaNumber' => $member->pma_number,
                'membershipClassificationId' => (string) $member->membership_classification_id,
                'membershipClassification' => $member->membershipClassificationLabel(),
                'standing' => $member->standing->value,
            ])
            ->all();

        return Inertia::render('staff/finance/assessments/index', [
            'obligations' => $obligations,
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
                'status' => $statusFilter,
                'kind' => $kindFilter,
                'needsReview' => $needsReviewOnly,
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

    private function findObligationOrFail(string $obligation): Obligation
    {
        $obligationId = filter_var($obligation, FILTER_VALIDATE_INT);

        if ($obligationId === false || $obligationId <= 0) {
            abort(404);
        }

        return Obligation::query()->findOrFail($obligationId);
    }
}
