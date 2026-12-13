<?php

namespace App\Http\Controllers;

use App\Actions\Elections\CreateElection;
use App\Actions\Elections\PrepareElection;
use App\Actions\Elections\ReturnElectionToDraft;
use App\Actions\Elections\UpdateElection;
use App\Actions\Elections\UpdateElectionInterimCountsAuthorization;
use App\Enums\ElectionCandidateStatus;
use App\Enums\ElectionPreparationStatus;
use App\Enums\Permission;
use App\Http\Controllers\Concerns\ResolvesElection;
use App\Http\Presenters\ElectionPresenter;
use App\Http\Presenters\ElectionVoterRollPresenter;
use App\Http\Requests\ReturnElectionToDraftRequest;
use App\Http\Requests\StoreElectionRequest;
use App\Http\Requests\UpdateElectionInterimCountsAuthorizationRequest;
use App\Http\Requests\UpdateElectionRequest;
use App\Models\Election;
use App\Models\Member;
use App\Support\Elections\ElectionLiveVotingGuard;
use App\Support\Elections\ElectionSyntheticBallotRehearsalGuard;
use App\Support\Elections\ElectionWindowParser;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class StaffElectionController
{
    use ResolvesElection;

    public function index(
        Request $request,
        ElectionLiveVotingGuard $liveVotingGuard,
    ): Response {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('viewAny', Election::class);

        $rawSearch = $request->query('search');
        $search = is_string($rawSearch) ? mb_substr(trim($rawSearch), 0, 128) : '';

        $rawStatus = $request->query('preparation_status');
        $statusFilter = is_string($rawStatus)
            && in_array($rawStatus, array_map(
                static fn (ElectionPreparationStatus $status): string => $status->value,
                ElectionPreparationStatus::cases(),
            ), true)
            ? $rawStatus
            : 'all';

        $query = Election::query()
            ->with([
                'updatedBy:id,email',
                'currentVoterRollVersion:id,election_id,version_number,status,is_current,effective_changes_snapshot,frozen_at',
                'draftVoterRollVersion:id,election_id,version_number,status',
            ])
            ->withCount([
                'positions as active_positions_count' => static function (Builder $builder): void {
                    $builder->where('is_active', true);
                },
                'candidates as active_candidates_count' => static function (Builder $builder): void {
                    $builder->where('status', ElectionCandidateStatus::Active->value);
                },
            ]);

        if ($search !== '') {
            $pattern = '%'.$this->escapeLikePattern($search).'%';

            $query->where(static function (Builder $builder) use ($pattern): void {
                $builder
                    ->whereRaw("election_code ILIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("title ILIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("scope_label ILIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("authority_source ILIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("authority_reference ILIKE ? ESCAPE '\\'", [$pattern]);
            });
        }

        if ($statusFilter !== 'all') {
            $query->where('preparation_status', $statusFilter);
        }

        $paginator = $query
            ->orderByDesc('voting_opens_at')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        $elections = $paginator->getCollection()
            ->map(static fn (Election $election): array => ElectionPresenter::summaryRow($election))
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

        return Inertia::render('staff/elections/index', [
            'elections' => $elections,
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
            'filters' => [
                'search' => $search,
                'preparationStatus' => $statusFilter,
            ],
            'preparationStatusOptions' => ElectionPresenter::preparationStatusOptions(),
            'liveVotingClearance' => $liveVotingGuard->statusSummary(),
        ]);
    }

    public function create(
        Request $request,
        ElectionLiveVotingGuard $liveVotingGuard,
        ElectionSyntheticBallotRehearsalGuard $rehearsalGuard,
    ): Response {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('create', Election::class);

        return Inertia::render('staff/elections/create', [
            'liveVotingClearance' => $liveVotingGuard->statusSummary(),
            'canConfigureSyntheticRehearsal' => $rehearsalGuard->isEnvironmentRehearsalEnabled(),
        ]);
    }

    public function store(
        StoreElectionRequest $request,
        CreateElection $createElection,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        $election = $createElection->execute(
            actor: $user,
            electionCode: $request->electionCode(),
            title: $request->electionTitle(),
            scopeLabel: $request->scopeLabel(),
            authoritySource: $request->authoritySource(),
            authorityReference: $request->authorityReference(),
            votingOpensAt: $request->votingOpensAt(),
            votingClosesAt: $request->votingClosesAt(),
            setupNotes: $request->setupNotes(),
            ballotMinSelections: $request->ballotMinSelections(),
            ballotMaxSelections: $request->ballotMaxSelections(),
            isSyntheticRehearsal: $request->isSyntheticRehearsal(),
        );

        return redirect()
            ->route('staff.elections.show', ['election' => $election->id])
            ->with('status', 'Election setup created in draft. Live voting remains disabled pending independent clearance.');
    }

    public function show(
        Request $request,
        string $election,
        ElectionWindowParser $windowParser,
        ElectionLiveVotingGuard $liveVotingGuard,
    ): Response {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('viewAny', Election::class);

        $electionModel = $this->findElectionOrFail($election);

        Gate::forUser($user)->authorize('view', $electionModel);

        $electionModel->load([
            'createdBy:id,email',
            'updatedBy:id,email',
            'preparedBy:id,email',
            'positions',
            'candidates' => static function ($query): void {
                $query->with([
                    'position:id,title',
                    'member:id,first_name,middle_name,last_name,pma_number',
                    'replacedByCandidate:id,display_name',
                    'createdBy:id,email',
                ])
                    ->orderBy('sort_order')
                    ->orderBy('id');
            },
            'setupEvents' => static function ($query): void {
                $query->with('actor:id,email')
                    ->orderByDesc('occurred_at')
                    ->orderByDesc('id');
            },
            'voterRollVersions' => static function ($query): void {
                $query->select([
                    'id',
                    'election_id',
                    'version_number',
                    'status',
                    'is_current',
                    'effective_changes_snapshot',
                    'frozen_at',
                ])->orderByDesc('version_number');
            },
            'currentCertifiedResult:id,election_id,version_number,is_current,certified_at,certification_date_local,snapshot_sha256,authority_reference',
        ]);

        $electionModel->loadCount([
            'certifiedResults',
            'openCertificationHolds',
        ]);

        $canManageSetup = Gate::forUser($user)->allows('manageSetup', $electionModel);
        $canViewVoterRoll = Gate::forUser($user)->allows('viewVoterRoll', $electionModel);
        $canManageVoterRoll = Gate::forUser($user)->allows('manageVoterRoll', $electionModel);
        $canViewParticipation = Gate::forUser($user)->allows('viewParticipation', $electionModel);
        $canViewCounts = Gate::forUser($user)->allows('viewCounts', $electionModel);
        $canViewInterimCounts = Gate::forUser($user)->allows('viewInterimCounts', $electionModel);
        $isWindowClosed = CarbonImmutable::now('UTC')->greaterThan($electionModel->voting_closes_at->utc());
        $canOpenCountsFiling = $canViewCounts && ($isWindowClosed || $canViewInterimCounts);
        $canCertifyResults = Gate::forUser($user)->allows('certifyResults', $electionModel);
        $hasCertificationPermission = $user->hasPermission(Permission::CertifyElectionResults);

        $memberOptions = $canManageSetup
            ? ElectionPresenter::memberOptions(
                Member::query()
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
                    ->get(),
            )
            : [];

        $positions = $electionModel->positions;
        $candidates = $electionModel->candidates;

        return Inertia::render('staff/elections/show', [
            'election' => ElectionPresenter::detail($electionModel, $positions, $candidates, $windowParser),
            'positions' => $positions
                ->map(static fn ($position): array => ElectionPresenter::position($position, $candidates))
                ->values()
                ->all(),
            'candidates' => $candidates
                ->map(static fn ($candidate): array => ElectionPresenter::candidate($candidate))
                ->values()
                ->all(),
            'setupEvents' => $electionModel->setupEvents
                ->map(static fn ($event): array => ElectionPresenter::setupEvent($event))
                ->values()
                ->all(),
            'canManageSetup' => $canManageSetup,
            'canViewVoterRoll' => $canViewVoterRoll,
            'canManageVoterRoll' => $canManageVoterRoll,
            'canViewParticipation' => $canViewParticipation,
            'canViewCounts' => $canViewCounts,
            'canViewInterimCounts' => $canViewInterimCounts,
            'canOpenCountsFiling' => $canOpenCountsFiling,
            'canCertifyResults' => $canCertifyResults,
            'hasCertificationPermission' => $hasCertificationPermission,
            'certificationSummary' => [
                'currentResultId' => $electionModel->currentCertifiedResult !== null
                    ? (string) $electionModel->currentCertifiedResult->id
                    : null,
                'currentVersionNumber' => $electionModel->currentCertifiedResult?->version_number,
                'certificationDateLocal' => $electionModel->currentCertifiedResult?->certification_date_local->toDateString(),
                'authorityReference' => $electionModel->currentCertifiedResult?->authority_reference,
                'totalVersionsCount' => (int) ($electionModel->getAttribute('certified_results_count') ?? 0),
                'openHoldsCount' => (int) ($electionModel->getAttribute('open_certification_holds_count') ?? 0),
            ],
            'voterRollSummary' => ElectionVoterRollPresenter::electionRollSummary($electionModel->voterRollVersions),
            'memberOptions' => $memberOptions,
            'liveVotingClearance' => $liveVotingGuard->statusSummary(),
        ]);
    }

    public function update(
        UpdateElectionRequest $request,
        string $election,
        UpdateElection $updateElection,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        $electionModel = $this->findElectionOrFail($election);
        Gate::forUser($user)->authorize('manageSetup', $electionModel);

        $updateElection->execute(
            actor: $user,
            election: $electionModel,
            electionCode: $request->electionCode(),
            title: $request->electionTitle(),
            scopeLabel: $request->scopeLabel(),
            authoritySource: $request->authoritySource(),
            authorityReference: $request->authorityReference(),
            votingOpensAt: $request->votingOpensAt(),
            votingClosesAt: $request->votingClosesAt(),
            setupNotes: $request->setupNotes(),
            changeReason: $request->changeReason(),
        );

        return redirect()
            ->route('staff.elections.show', ['election' => $electionModel->id])
            ->with('status', 'Election setup details updated and recorded in the audit trail.');
    }

    public function prepare(
        Request $request,
        string $election,
        PrepareElection $prepareElection,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('create', Election::class);

        $electionModel = $this->findElectionOrFail($election);
        Gate::forUser($user)->authorize('manageSetup', $electionModel);

        $prepareElection->execute($user, $electionModel);

        return redirect()
            ->route('staff.elections.show', ['election' => $electionModel->id])
            ->with('status', 'Election preparation marked complete. Live voting remains disabled pending independent clearance.');
    }

    public function returnToDraft(
        ReturnElectionToDraftRequest $request,
        string $election,
        ReturnElectionToDraft $returnElectionToDraft,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        $electionModel = $this->findElectionOrFail($election);
        Gate::forUser($user)->authorize('manageSetup', $electionModel);

        $returnElectionToDraft->execute(
            actor: $user,
            election: $electionModel,
            authorityReference: $request->authorityReference(),
            changeReason: $request->changeReason(),
        );

        return redirect()
            ->route('staff.elections.show', ['election' => $electionModel->id])
            ->with('status', 'Election returned to draft for authorized setup revisions.');
    }

    public function updateInterimCountsAuthorization(
        UpdateElectionInterimCountsAuthorizationRequest $request,
        string $election,
        UpdateElectionInterimCountsAuthorization $updateInterimAuthorization,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        $electionModel = $this->findElectionOrFail($election);
        Gate::forUser($user)->authorize('manageSetup', $electionModel);

        $updated = $updateInterimAuthorization->execute(
            actor: $user,
            election: $electionModel,
            authorized: $request->isAuthorized(),
            authorityReference: $request->authorityReference(),
            changeReason: $request->changeReason(),
        );

        return redirect()
            ->route('staff.elections.show', ['election' => $updated->id])
            ->with(
                'status',
                $updated->interim_counts_authorized
                    ? 'Interim aggregate counts authorization recorded with authority reference.'
                    : 'Interim aggregate counts authorization revoked.',
            );
    }

    private function escapeLikePattern(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
