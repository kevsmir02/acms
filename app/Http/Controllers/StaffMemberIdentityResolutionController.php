<?php

namespace App\Http\Controllers;

use App\Actions\LegacyStaging\ApplyApprovedMemberIdentityMapping;
use App\Actions\LegacyStaging\BlockExistingAccountMergeUntilGate05;
use App\Actions\LegacyStaging\RecordMemberIdentityDecision;
use App\Actions\LegacyStaging\ReviewChangedMemberIdentityDecision;
use App\Enums\MemberIdentityClassification;
use App\Enums\MemberIdentityDecisionReviewStatus;
use App\Enums\MemberIdentityResolutionStatus;
use App\Enums\Permission;
use App\Http\Presenters\MemberIdentityResolutionPresenter;
use App\Http\Requests\ApplyMemberIdentityMappingRequest;
use App\Http\Requests\AttemptExistingAccountMergeRequest;
use App\Http\Requests\RecordMemberIdentityDecisionRequest;
use App\Http\Requests\ReviewMemberIdentityDecisionRequest;
use App\Models\LegacyIdentityCandidate;
use App\Models\Member;
use App\Models\MemberIdentityDecision;
use App\Support\LegacyStaging\MemberIdentityConflictClassifier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class StaffMemberIdentityResolutionController
{
    public function index(
        Request $request,
        MemberIdentityConflictClassifier $classifier,
    ): Response {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('viewAny', LegacyIdentityCandidate::class);

        $rawSearch = $request->query('search');
        $search = is_string($rawSearch) ? mb_substr(trim($rawSearch), 0, 128) : '';

        $classificationFilter = $this->resolveFilter(
            $request->query('classification'),
            MemberIdentityClassification::values(),
        );
        $statusFilter = $this->resolveFilter(
            $request->query('status'),
            MemberIdentityResolutionStatus::values(),
        );

        /** @var list<string> $datasetOptions */
        $datasetOptions = LegacyIdentityCandidate::query()
            ->select('legacy_source_dataset')
            ->distinct()
            ->orderBy('legacy_source_dataset')
            ->pluck('legacy_source_dataset')
            ->filter(static fn (mixed $value): bool => is_string($value) && $value !== '')
            ->values()
            ->all();

        $datasetFilter = $this->resolveFilter(
            $request->query('dataset'),
            $datasetOptions,
        );

        $allCandidates = LegacyIdentityCandidate::query()
            ->select(['id', 'identity_classification', 'resolution_status', 'pending_review_decision_id'])
            ->get();

        $summaryCounts = [
            'total' => $allCandidates->count(),
            'heldForReview' => $allCandidates->where('resolution_status', MemberIdentityResolutionStatus::HeldForReview)->count(),
            'pendingDecisionReview' => $allCandidates->where('resolution_status', MemberIdentityResolutionStatus::PendingDecisionReview)->count(),
            'confirmedPlaceholder' => $allCandidates->where('resolution_status', MemberIdentityResolutionStatus::ConfirmedPlaceholder)->count(),
            'confirmedDualRole' => $allCandidates->where('resolution_status', MemberIdentityResolutionStatus::ConfirmedDualRole)->count(),
            'keptSeparate' => $allCandidates->where('resolution_status', MemberIdentityResolutionStatus::KeptSeparate)->count(),
            'mappingAuthorized' => $allCandidates->where('resolution_status', MemberIdentityResolutionStatus::MappingAuthorized)->count(),
            'mappingApplied' => $allCandidates->where('resolution_status', MemberIdentityResolutionStatus::MappingApplied)->count(),
            'mergeHeldGate05' => $allCandidates->where('resolution_status', MemberIdentityResolutionStatus::MergeHeldGate05)->count(),
        ];

        $query = LegacyIdentityCandidate::query()
            ->with([
                'resolvedMember:id,first_name,middle_name,last_name,pma_number,prc_number,standing',
                'activeDecision.actor:id,email',
                'pendingReviewDecision.actor:id,email',
            ]);

        if ($search !== '') {
            $pattern = '%'.$this->escapeLikePattern($search).'%';

            $query->where(static function (Builder $builder) use ($pattern): void {
                $builder
                    ->whereRaw("first_name ILIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("middle_name ILIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("last_name ILIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("pma_number ILIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("prc_number ILIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("legacy_source_record_ref ILIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("legacy_source_dataset ILIKE ? ESCAPE '\\'", [$pattern]);
            });
        }

        if ($classificationFilter !== 'all') {
            $query->where('identity_classification', $classificationFilter);
        }

        if ($statusFilter !== 'all') {
            $query->where('resolution_status', $statusFilter);
        }

        if ($datasetFilter !== 'all') {
            $query->where('legacy_source_dataset', $datasetFilter);
        }

        $candidates = $query
            ->orderBy('legacy_source_dataset')
            ->orderBy('legacy_source_collection')
            ->orderBy('legacy_source_record_ref')
            ->orderBy('id')
            ->get();

        return Inertia::render(
            'staff/migration/identities/index',
            MemberIdentityResolutionPresenter::indexPage(
                candidates: $candidates,
                classifier: $classifier,
                summaryCounts: $summaryCounts,
                datasetOptions: $datasetOptions,
                filters: [
                    'search' => $search,
                    'classification' => $classificationFilter,
                    'status' => $statusFilter,
                    'dataset' => $datasetFilter,
                ],
                canRecordDecisions: Gate::forUser($user)->allows('recordDecision', LegacyIdentityCandidate::class),
                canApplyMappings: Gate::forUser($user)->allows('applyMapping', LegacyIdentityCandidate::class),
                canBrowseRoster: $user->hasPermission(Permission::BrowseRoster),
            ),
        );
    }

    public function show(
        Request $request,
        string $candidate,
        MemberIdentityConflictClassifier $classifier,
    ): Response {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        $candidateRecord = $this->findCandidateOrFail($candidate);

        Gate::forUser($user)->authorize('view', $candidateRecord);

        $candidateRecord->load([
            'resolvedMember:id,first_name,middle_name,last_name,pma_number,prc_number,standing',
            'activeDecision.actor:id,email',
            'activeDecision.reviewedBy:id,email',
            'activeDecision.appliedBy:id,email',
            'activeDecision.targetMember:id,first_name,middle_name,last_name,pma_number,prc_number',
            'pendingReviewDecision.actor:id,email',
            'pendingReviewDecision.reviewedBy:id,email',
            'pendingReviewDecision.appliedBy:id,email',
            'pendingReviewDecision.targetMember:id,first_name,middle_name,last_name,pma_number,prc_number',
            'decisions.actor:id,email',
            'decisions.reviewedBy:id,email',
            'decisions.appliedBy:id,email',
            'decisions.targetMember:id,first_name,middle_name,last_name,pma_number,prc_number',
        ]);

        $selectableMembers = Member::query()
            ->with(['signInAccount.permissions'])
            ->select([
                'id',
                'first_name',
                'middle_name',
                'last_name',
                'pma_number',
                'prc_number',
                'standing',
            ])
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->orderBy('id')
            ->get();

        return Inertia::render(
            'staff/migration/identities/show',
            MemberIdentityResolutionPresenter::detailPage(
                candidate: $candidateRecord,
                classifier: $classifier,
                selectableMembers: $selectableMembers,
                currentUserId: $user->id,
                canRecordDecisions: Gate::forUser($user)->allows('recordDecision', $candidateRecord),
                canReviewChangedDecisions: Gate::forUser($user)->allows('reviewChangedDecision', $candidateRecord),
                canApplyMappings: Gate::forUser($user)->allows('applyMapping', $candidateRecord),
                canBrowseRoster: $user->hasPermission(Permission::BrowseRoster),
            ),
        );
    }

    public function recordDecision(
        RecordMemberIdentityDecisionRequest $request,
        string $candidate,
        RecordMemberIdentityDecision $action,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        $candidateRecord = $this->findCandidateOrFail($candidate);

        Gate::forUser($user)->authorize('recordDecision', $candidateRecord);

        $decision = $action->execute(
            actor: $user,
            candidate: $candidateRecord,
            classification: $request->classification(),
            outcome: $request->outcome(),
            rationale: $request->rationale(),
            evidenceReference: $request->evidenceReference(),
            targetMemberId: $request->targetMemberId(),
            correctedPmaNumber: $request->correctedPmaNumber(),
            correctedPrcNumber: $request->correctedPrcNumber(),
        );

        $statusMessage = $decision->review_status === MemberIdentityDecisionReviewStatus::PendingReview
            ? 'Changed identity decision recorded and held pending independent review.'
            : 'Identity resolution decision recorded in immutable audit history.';

        return redirect()
            ->route('staff.migration.reconciliation.identities.show', ['candidate' => $candidateRecord->id])
            ->with('status', $statusMessage);
    }

    public function reviewDecision(
        ReviewMemberIdentityDecisionRequest $request,
        string $candidate,
        string $decision,
        ReviewChangedMemberIdentityDecision $action,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        $candidateRecord = $this->findCandidateOrFail($candidate);
        $decisionRecord = $this->findDecisionForCandidateOrFail($candidateRecord, $decision);

        Gate::forUser($user)->authorize('reviewChangedDecision', $candidateRecord);

        $reviewed = $action->execute(
            reviewer: $user,
            candidate: $candidateRecord,
            decision: $decisionRecord,
            approve: $request->approves(),
            reviewNotes: $request->reviewNotes(),
            reviewAuthorityReference: $request->reviewAuthorityReference(),
        );

        $statusMessage = $reviewed->review_status === MemberIdentityDecisionReviewStatus::Approved
            ? 'Changed identity decision approved after independent review.'
            : 'Changed identity decision rejected; previous active decision restored.';

        return redirect()
            ->route('staff.migration.reconciliation.identities.show', ['candidate' => $candidateRecord->id])
            ->with('status', $statusMessage);
    }

    public function applyMapping(
        ApplyMemberIdentityMappingRequest $request,
        string $candidate,
        ApplyApprovedMemberIdentityMapping $action,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        $candidateRecord = $this->findCandidateOrFail($candidate);

        Gate::forUser($user)->authorize('applyMapping', $candidateRecord);

        $action->execute(
            actor: $user,
            candidate: $candidateRecord,
        );

        return redirect()
            ->route('staff.migration.reconciliation.identities.show', ['candidate' => $candidateRecord->id])
            ->with('status', 'Approved nonconflicting identity mapping applied cleanly without modifying sign-in accounts or duplicating postings.');
    }

    public function attemptExistingAccountMerge(
        AttemptExistingAccountMergeRequest $request,
        BlockExistingAccountMergeUntilGate05 $action,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('attemptExistingAccountMerge', LegacyIdentityCandidate::class);

        $action->execute(
            primaryMemberId: $request->primaryMemberId(),
            secondaryMemberId: $request->secondaryMemberId(),
        );
    }

    private function findCandidateOrFail(string $candidate): LegacyIdentityCandidate
    {
        $candidateId = filter_var($candidate, FILTER_VALIDATE_INT);

        if ($candidateId === false || $candidateId <= 0) {
            abort(404);
        }

        return LegacyIdentityCandidate::query()->findOrFail($candidateId);
    }

    private function findDecisionForCandidateOrFail(
        LegacyIdentityCandidate $candidate,
        string $decision,
    ): MemberIdentityDecision {
        $decisionId = filter_var($decision, FILTER_VALIDATE_INT);

        if ($decisionId === false || $decisionId <= 0) {
            abort(404);
        }

        return MemberIdentityDecision::query()
            ->where('identity_candidate_id', $candidate->id)
            ->findOrFail($decisionId);
    }

    /**
     * @param  list<string>  $allowedValues
     */
    private function resolveFilter(mixed $rawValue, array $allowedValues): string
    {
        if (is_string($rawValue) && in_array($rawValue, $allowedValues, true)) {
            return $rawValue;
        }

        return 'all';
    }

    private function escapeLikePattern(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
