<?php

namespace App\Http\Controllers;

use App\Actions\Pma\RecordReturnedControlNumber;
use App\Actions\Pma\RetireReturnedControlNumber;
use App\Enums\Permission;
use App\Enums\PmaReturnedControlLinkageMode;
use App\Enums\ReturnedControlStagingStatus;
use App\Http\Presenters\ReturnedControlNumberPresenter;
use App\Http\Requests\RetireReturnedControlNumberRequest;
use App\Http\Requests\StoreReturnedControlNumberRequest;
use App\Models\CogsControlNumberRequest;
use App\Models\CogsControlNumberRequestLink;
use App\Models\FiscalYear;
use App\Models\Member;
use App\Models\PmaRemittanceFiling;
use App\Models\ReturnedControlNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class StaffReturnedControlNumberController
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('viewAny', ReturnedControlNumber::class);

        $rawSearch = $request->query('search');
        $search = is_string($rawSearch) ? mb_substr(trim($rawSearch), 0, 128) : '';

        $rawStatus = $request->query('staging_status');
        $statusFilter = is_string($rawStatus)
            && in_array($rawStatus, array_map(
                static fn (ReturnedControlStagingStatus $status): string => $status->value,
                ReturnedControlStagingStatus::cases(),
            ), true)
            ? $rawStatus
            : 'all';

        $rawLinkage = $request->query('linkage_mode');
        $linkageFilter = is_string($rawLinkage)
            && in_array($rawLinkage, array_map(
                static fn (PmaReturnedControlLinkageMode $mode): string => $mode->value,
                PmaReturnedControlLinkageMode::cases(),
            ), true)
            ? $rawLinkage
            : 'all';

        $rawFiscalYear = $request->query('fiscal_year_id');
        $fiscalYearFilter = is_string($rawFiscalYear) && ($rawFiscalYear === 'missing' || ctype_digit($rawFiscalYear))
            ? $rawFiscalYear
            : 'all';

        $query = ReturnedControlNumber::query()
            ->with([
                'member:id,first_name,middle_name,last_name,pma_number',
                'fiscalYear:id,label',
                'filing:id,report_reference',
                'cogsRequest:id,request_reference',
                'encodedBy:id,email',
            ]);

        if ($search !== '') {
            $pattern = '%'.$this->escapeLikePattern($search).'%';

            $query->where(static function (Builder $builder) use ($pattern): void {
                $builder
                    ->whereRaw("control_number_literal ILIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("return_source ILIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("reported_member_name ILIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("reported_pma_number ILIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereHas('member', static function (Builder $memberQuery) use ($pattern): void {
                        $memberQuery
                            ->whereRaw("first_name ILIKE ? ESCAPE '\\'", [$pattern])
                            ->orWhereRaw("last_name ILIKE ? ESCAPE '\\'", [$pattern])
                            ->orWhereRaw("pma_number ILIKE ? ESCAPE '\\'", [$pattern]);
                    });
            });
        }

        if ($statusFilter !== 'all') {
            $query->where('staging_status', $statusFilter);
        }

        if ($linkageFilter !== 'all') {
            $query->where('remittance_linkage_mode', $linkageFilter);
        }

        if ($fiscalYearFilter === 'missing') {
            $query->whereNull('fiscal_year_id');
        } elseif ($fiscalYearFilter !== 'all') {
            $query->where('fiscal_year_id', (int) $fiscalYearFilter);
        }

        $paginator = $query
            ->orderByDesc('encoded_at')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        $records = $paginator->getCollection()
            ->map(static fn (ReturnedControlNumber $record): array => ReturnedControlNumberPresenter::summaryRow($record))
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

        $totalCount = ReturnedControlNumber::query()->count();
        $stagedCount = ReturnedControlNumber::query()
            ->where('staging_status', ReturnedControlStagingStatus::StagedForReview->value)
            ->count();
        $heldCount = ReturnedControlNumber::query()
            ->where('staging_status', ReturnedControlStagingStatus::Held->value)
            ->count();

        $fiscalYearOptions = FiscalYear::selectableOptions()
            ->map(static fn (FiscalYear $fy): array => [
                'id' => (string) $fy->id,
                'label' => $fy->label,
            ])
            ->values()
            ->all();

        return Inertia::render('staff/pma/returned-controls/index', [
            'returnedControls' => $records,
            'summaryCounts' => [
                'total' => $totalCount,
                'stagedForReview' => $stagedCount,
                'held' => $heldCount,
            ],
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
                'stagingStatus' => $statusFilter,
                'linkageMode' => $linkageFilter,
                'fiscalYearId' => $fiscalYearFilter,
            ],
            'stagingStatusOptions' => ReturnedControlNumberPresenter::stagingStatusOptions(),
            'linkageModeOptions' => ReturnedControlNumberPresenter::linkageModeOptions(),
            'fiscalYearOptions' => $fiscalYearOptions,
        ]);
    }

    public function create(Request $request): Response
    {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('create', ReturnedControlNumber::class);

        $memberOptions = Member::query()
            ->with('classification:id,name')
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->orderBy('id')
            ->get()
            ->map(static fn (Member $member): array => [
                'id' => (string) $member->id,
                'fullName' => $member->fullName(),
                'pmaNumber' => $member->pma_number,
                'prcNumber' => $member->prc_number,
                'membershipClassification' => $member->membershipClassificationLabel(),
                'standing' => $member->standing->value,
            ])
            ->values()
            ->all();

        $fiscalYearOptions = FiscalYear::selectableOptions()
            ->map(static fn (FiscalYear $fy): array => [
                'id' => (string) $fy->id,
                'label' => $fy->label,
            ])
            ->values()
            ->all();

        $requestLinkOptions = CogsControlNumberRequestLink::query()
            ->with(['filing:id,report_reference', 'request:id,request_reference'])
            ->orderByDesc('linked_at')
            ->orderByDesc('id')
            ->get()
            ->map(static function (CogsControlNumberRequestLink $link): array {
                $request = $link->request;
                $filing = $link->filing;

                return [
                    'id' => (string) $link->id,
                    'filingId' => (string) $link->pma_remittance_filing_id,
                    'requestId' => (string) $link->cogs_control_number_request_id,
                    'label' => ($request !== null ? $request->request_reference : 'Request #'.$link->cogs_control_number_request_id)
                        .' · '
                        .($filing !== null ? $filing->report_reference : 'Filing #'.$link->pma_remittance_filing_id),
                ];
            })
            ->values()
            ->all();

        $filingOptions = PmaRemittanceFiling::query()
            ->orderByDesc('recorded_at')
            ->orderByDesc('id')
            ->get(['id', 'report_reference'])
            ->map(static fn (PmaRemittanceFiling $filing): array => [
                'id' => (string) $filing->id,
                'label' => $filing->report_reference,
            ])
            ->values()
            ->all();

        $cogsRequestOptions = CogsControlNumberRequest::query()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get(['id', 'request_reference'])
            ->map(static fn (CogsControlNumberRequest $cogsRequest): array => [
                'id' => (string) $cogsRequest->id,
                'label' => $cogsRequest->request_reference,
            ])
            ->values()
            ->all();

        return Inertia::render('staff/pma/returned-controls/create', [
            'memberOptions' => $memberOptions,
            'fiscalYearOptions' => $fiscalYearOptions,
            'requestLinkOptions' => $requestLinkOptions,
            'filingOptions' => $filingOptions,
            'cogsRequestOptions' => $cogsRequestOptions,
            'linkageModeOptions' => ReturnedControlNumberPresenter::linkageModeOptions(),
            'noRemittanceReasonOptions' => ReturnedControlNumberPresenter::noRemittanceReasonOptions(),
        ]);
    }

    public function store(
        StoreReturnedControlNumberRequest $request,
        RecordReturnedControlNumber $recordReturnedControl,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        $result = $recordReturnedControl->execute(
            actor: $user,
            controlNumberLiteral: $request->controlNumberLiteral(),
            returnSource: $request->returnSource(),
            returnSourceReference: $request->returnSourceReference(),
            memberId: $request->memberId(),
            reportedMemberName: $request->reportedMemberName(),
            reportedPmaNumber: $request->reportedPmaNumber(),
            fiscalYearId: $request->fiscalYearId(),
            reportedFiscalPeriod: $request->reportedFiscalPeriod(),
            externalReturnDate: $request->externalReturnDate(),
            externalReturnDateUnknown: $request->externalReturnDateUnknown(),
            externalIssuanceDate: $request->externalIssuanceDate(),
            externalIssuanceDateUnknown: $request->externalIssuanceDateUnknown(),
            remittanceLinkageMode: $request->remittanceLinkageMode(),
            pmaRemittanceFilingId: $request->pmaRemittanceFilingId(),
            cogsControlNumberRequestId: $request->cogsControlNumberRequestId(),
            cogsControlNumberRequestLinkId: $request->cogsControlNumberRequestLinkId(),
            noRemittanceReason: $request->noRemittanceReason(),
            noRemittanceEvidenceSource: $request->noRemittanceEvidenceSource(),
            noRemittanceEvidenceBasis: $request->noRemittanceEvidenceBasis(),
            noRemittanceConfirmed: $request->noRemittanceConfirmed(),
            provenanceNotes: $request->provenanceNotes(),
            idempotencyKey: $request->idempotencyKey(),
        );

        if ($result->wasReplay) {
            $statusMessage = 'Matching returned PMA control number was already recorded (idempotent retry; existing record preserved).';
        } elseif ($result->returnedControl->staging_status === ReturnedControlStagingStatus::Held) {
            $statusMessage = 'Returned PMA control number recorded and held for review before assignment.';
        } else {
            $statusMessage = 'Returned PMA control number recorded and staged for pre-assignment review (not assigned or issued).';
        }

        if (! $user->hasPermission(Permission::ViewReturnedControlNumbers)) {
            return redirect()
                ->route('staff.pma.returned-controls.create')
                ->with('status', $statusMessage);
        }

        return redirect()
            ->route('staff.pma.returned-controls.show', ['returnedControl' => $result->returnedControl->id])
            ->with('status', $statusMessage);
    }

    public function show(Request $request, string $returnedControl): Response
    {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('viewAny', ReturnedControlNumber::class);

        $recordId = filter_var($returnedControl, FILTER_VALIDATE_INT);

        if ($recordId === false || $recordId <= 0) {
            abort(404);
        }

        $record = ReturnedControlNumber::query()
            ->with([
                'member.classification:id,name',
                'fiscalYear:id,label',
                'filing:id,report_reference',
                'cogsRequest:id,request_reference',
                'cogsRequestLink:id,pma_remittance_filing_id,cogs_control_number_request_id',
                'encodedBy:id,email',
                'retiredBy:id,email',
                'cogsCertificate.release',
            ])
            ->findOrFail($recordId);

        Gate::forUser($user)->authorize('view', $record);

        $candidateMembers = $this->loadCandidateMembers($record);
        $conflictingControls = $this->loadRelatedConflictingControls($record);

        return Inertia::render('staff/pma/returned-controls/show', [
            'returnedControl' => ReturnedControlNumberPresenter::detail(
                record: $record,
                candidateMembers: $candidateMembers,
                conflictingControls: $conflictingControls,
                canViewFilings: $user->hasPermission(Permission::ViewPmaRemittanceFilings),
                canBrowseRoster: $user->hasPermission(Permission::BrowseRoster),
                canViewCertificates: $user->hasPermission(Permission::ViewCogsCertificates),
                canIssueCertificates: $user->hasPermission(Permission::IssueCogsCertificates),
                canRetireControls: $user->hasPermission(Permission::RecordReturnedControlNumbers),
            ),
        ]);
    }

    public function retire(
        RetireReturnedControlNumberRequest $request,
        string $returnedControl,
        RetireReturnedControlNumber $retireReturnedControlNumber,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        $recordId = filter_var($returnedControl, FILTER_VALIDATE_INT);

        if ($recordId === false || $recordId <= 0) {
            abort(404);
        }

        $record = ReturnedControlNumber::query()->findOrFail($recordId);

        Gate::forUser($user)->authorize('retire', $record);

        $retired = $retireReturnedControlNumber->execute(
            actor: $user,
            returnedControl: $record,
            retirementReason: $request->retirementReason(),
        );

        return redirect()
            ->route('staff.pma.returned-controls.show', ['returnedControl' => $retired->id])
            ->with('status', sprintf(
                'Returned control number %s retired without deleting history.',
                $retired->control_number_literal,
            ));
    }

    /**
     * @return Collection<int, Member>
     */
    private function loadCandidateMembers(ReturnedControlNumber $record): Collection
    {
        $rawIds = $record->match_diagnostics['candidate_member_ids'] ?? [];

        if (! is_array($rawIds) || $rawIds === []) {
            return collect();
        }

        $memberIds = array_values(array_unique(array_filter(
            array_map(static fn (mixed $id): int => is_numeric($id) ? (int) $id : 0, $rawIds),
            static fn (int $id): bool => $id > 0,
        )));

        if ($memberIds === []) {
            return collect();
        }

        return Member::query()
            ->with('classification:id,name')
            ->whereIn('id', $memberIds)
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->orderBy('id')
            ->get();
    }

    /**
     * @return Collection<int, ReturnedControlNumber>
     */
    private function loadRelatedConflictingControls(ReturnedControlNumber $record): Collection
    {
        $lookupTokens = [$record->control_number_normalized];
        $compoundTokens = $record->match_diagnostics['detected_compound_tokens'] ?? [];

        if (is_array($compoundTokens)) {
            foreach ($compoundTokens as $token) {
                if (is_string($token) && $token !== '') {
                    $lookupTokens[] = $token;
                }
            }
        }

        $lookupTokens = array_values(array_unique($lookupTokens));
        $placeholders = implode(', ', array_fill(0, count($lookupTokens), '?'));

        return ReturnedControlNumber::query()
            ->with(['member:id,first_name,middle_name,last_name', 'fiscalYear:id,label'])
            ->where('id', '!=', $record->id)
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

    private function escapeLikePattern(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
