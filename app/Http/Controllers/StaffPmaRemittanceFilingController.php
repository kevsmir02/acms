<?php

namespace App\Http\Controllers;

use App\Actions\Pma\RecordPmaRemittanceFiling;
use App\Enums\ObligationStatus;
use App\Enums\Permission;
use App\Enums\PmaFilingEvidenceMode;
use App\Enums\PmaFilingKind;
use App\Http\Controllers\Concerns\ResolvesPmaRemittanceFiling;
use App\Http\Presenters\PmaRemittanceFilingPresenter;
use App\Http\Requests\StorePmaRemittanceFilingRequest;
use App\Models\Obligation;
use App\Models\PmaRemittanceFiling;
use App\Support\Pma\PmaRemittanceFilingArtifactStorage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StaffPmaRemittanceFilingController
{
    use ResolvesPmaRemittanceFiling;

    public function index(Request $request): Response
    {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('viewAny', PmaRemittanceFiling::class);

        $rawSearch = $request->query('search');
        $search = is_string($rawSearch) ? mb_substr(trim($rawSearch), 0, 128) : '';

        $rawEvidenceMode = $request->query('evidence_mode');
        $evidenceModeFilter = is_string($rawEvidenceMode)
            && in_array($rawEvidenceMode, array_map(
                static fn (PmaFilingEvidenceMode $mode): string => $mode->value,
                PmaFilingEvidenceMode::cases(),
            ), true)
            ? $rawEvidenceMode
            : 'all';

        $rawFilingKind = $request->query('filing_kind');
        $filingKindFilter = is_string($rawFilingKind)
            && in_array($rawFilingKind, array_map(
                static fn (PmaFilingKind $kind): string => $kind->value,
                PmaFilingKind::cases(),
            ), true)
            ? $rawFilingKind
            : 'all';

        $holdsOnly = filter_var($request->query('holds_only', false), FILTER_VALIDATE_BOOLEAN);

        $query = PmaRemittanceFiling::query()
            ->with([
                'recordedBy:id,email',
                'amendsFiling:id,report_reference',
            ])
            ->withCount([
                'cogsRequestLinks',
                'adjustments',
                'reconciledCoverages',
                'heldCoverages',
            ]);

        if ($search !== '') {
            $pattern = '%'.$this->escapeLikePattern($search).'%';

            $query->where(static function (Builder $builder) use ($pattern): void {
                $builder
                    ->whereRaw("report_reference ILIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("external_custody_location ILIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("external_evidence_reference ILIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("external_reference_attribution ILIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("artifact_original_filename ILIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("adjustment_authority_reference ILIKE ? ESCAPE '\\'", [$pattern]);
            });
        }

        if ($evidenceModeFilter !== 'all') {
            $query->where('evidence_mode', $evidenceModeFilter);
        }

        if ($filingKindFilter !== 'all') {
            $query->where('filing_kind', $filingKindFilter);
        }

        if ($holdsOnly) {
            $query->whereHas('heldCoverages');
        }

        $paginator = $query
            ->orderByDesc('recorded_at')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        $filings = $paginator->getCollection()
            ->map(static fn (PmaRemittanceFiling $filing): array => PmaRemittanceFilingPresenter::summaryRow($filing))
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

        return Inertia::render('staff/pma/remittance-filings/index', [
            'filings' => $filings,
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
                'evidenceMode' => $evidenceModeFilter,
                'filingKind' => $filingKindFilter,
                'holdsOnly' => $holdsOnly,
            ],
            'evidenceModeOptions' => PmaRemittanceFilingPresenter::evidenceModeOptions(),
            'filingKindOptions' => PmaRemittanceFilingPresenter::filingKindOptions(),
        ]);
    }

    public function create(
        Request $request,
        PmaRemittanceFilingArtifactStorage $artifactStorage,
    ): Response {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('create', PmaRemittanceFiling::class);

        $rawAmendsId = $request->query('amends_filing_id');
        $requestedAmendsId = is_string($rawAmendsId) && ctype_digit(trim($rawAmendsId))
            ? (int) trim($rawAmendsId)
            : null;

        $amendableFilings = PmaRemittanceFiling::query()
            ->select(['id', 'report_reference', 'filing_kind', 'filing_date', 'recorded_at'])
            ->orderByDesc('recorded_at')
            ->orderByDesc('id')
            ->limit(200)
            ->get();

        $preselectedAmendsFilingId = null;

        if ($requestedAmendsId !== null && $amendableFilings->contains('id', $requestedAmendsId)) {
            $preselectedAmendsFilingId = (string) $requestedAmendsId;
        }

        return Inertia::render('staff/pma/remittance-filings/create', [
            'evidenceModeOptions' => PmaRemittanceFilingPresenter::evidenceModeOptions(),
            'filingKindOptions' => PmaRemittanceFilingPresenter::filingKindOptions(),
            'amendableFilings' => $amendableFilings
                ->map(static fn (PmaRemittanceFiling $filing): array => [
                    'id' => (string) $filing->id,
                    'reportReference' => $filing->report_reference,
                    'filingKind' => $filing->filing_kind->value,
                    'filingKindLabel' => $filing->filing_kind->label(),
                ])
                ->values()
                ->all(),
            'preselectedAmendsFilingId' => $preselectedAmendsFilingId,
            'maxArtifactSizeBytes' => $artifactStorage->maxSizeBytes(),
        ]);
    }

    public function store(
        StorePmaRemittanceFilingRequest $request,
        RecordPmaRemittanceFiling $recordFiling,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        $result = $recordFiling->execute(
            actor: $user,
            reportReference: $request->reportReference(),
            evidenceMode: $request->evidenceMode(),
            remittanceDate: $request->remittanceDate(),
            remittanceDateUnknown: $request->remittanceDateUnknown(),
            filingDate: $request->filingDate(),
            filingDateUnknown: $request->filingDateUnknown(),
            artifactFile: $request->artifactFile(),
            externalCustodyLocation: $request->externalCustodyLocation(),
            externalEvidenceReference: $request->externalEvidenceReference(),
            externalReferenceAttribution: $request->externalReferenceAttribution(),
            provenanceNotes: $request->provenanceNotes(),
            idempotencyKey: $request->idempotencyKey(),
            filingKind: $request->filingKind(),
            amendsFilingId: $request->amendsFilingId(),
            adjustmentReason: $request->adjustmentReason(),
            adjustmentAuthorityReference: $request->adjustmentAuthorityReference(),
        );

        if ($result->wasReplay) {
            $statusMessage = 'Matching PMA remittance filing evidence was already recorded.';
        } elseif ($result->filing->filing_kind === PmaFilingKind::ExternalAdjustment) {
            $statusMessage = 'External PMA remittance adjustment recorded.';
        } else {
            $statusMessage = 'Filed PMA remittance report recorded.';
        }

        if (! $user->hasPermission(Permission::ViewPmaRemittanceFilings)) {
            return redirect()
                ->route('staff.pma.remittance-filings.create')
                ->with('status', $statusMessage);
        }

        return redirect()
            ->route('staff.pma.remittance-filings.show', ['filing' => $result->filing->id])
            ->with('status', $statusMessage);
    }

    public function show(Request $request, string $filing): Response
    {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('viewAny', PmaRemittanceFiling::class);

        $filingModel = $this->findFilingOrFail($filing);

        Gate::forUser($user)->authorize('view', $filingModel);

        $filingModel->load([
            'recordedBy:id,email',
            'amendsFiling:id,report_reference,filing_kind',
            'adjustments' => static function ($query): void {
                $query->with('recordedBy:id,email')
                    ->withCount(['reconciledCoverages', 'heldCoverages'])
                    ->orderBy('recorded_at')
                    ->orderBy('id');
            },
            'coverages' => static function ($query): void {
                $query->with([
                    'member:id,first_name,middle_name,last_name,pma_number,membership_classification',
                    'fiscalYear:id,label,starts_on,ends_on',
                    'confirmedPayment:id,confirmed_amount,approved_at',
                    'adjustsCoverage.filing:id,report_reference',
                    'recordedBy:id,email',
                    'transfers',
                ])
                    ->orderBy('recorded_at')
                    ->orderBy('id');
            },
            'cogsRequestLinks' => static function ($query): void {
                $query->with([
                    'request.filingLinks' => static function ($linkQuery): void {
                        $linkQuery->with([
                            'filing:id,report_reference,filing_kind,evidence_mode',
                            'linkedBy:id,email',
                        ])
                            ->orderBy('linked_at')
                            ->orderBy('id');
                    },
                    'linkedBy:id,email',
                ])
                    ->orderByDesc('linked_at')
                    ->orderByDesc('id');
            },
        ]);

        $coverableObligations = [];

        if ($user->hasPermission(Permission::RecordPmaRemittanceFilings)) {
            $coverableObligations = Obligation::query()
                ->where('status', ObligationStatus::Active->value)
                ->with([
                    'member:id,first_name,middle_name,last_name,pma_number,membership_classification',
                    'fiscalYear:id,label,starts_on,ends_on',
                    'paymentAllocation.confirmedPayment.transfers',
                    'pmaRemittanceCoverages.filing:id,report_reference',
                ])
                ->orderByDesc('id')
                ->limit(250)
                ->get()
                ->map(static fn (Obligation $obligation): array => PmaRemittanceFilingPresenter::coverableObligationOption($obligation))
                ->values()
                ->all();
        }

        return Inertia::render('staff/pma/remittance-filings/show', [
            'filing' => PmaRemittanceFilingPresenter::detail($filingModel),
            'adjustments' => $filingModel->adjustments
                ->map(static fn (PmaRemittanceFiling $adjustment): array => PmaRemittanceFilingPresenter::adjustmentSummary($adjustment))
                ->values()
                ->all(),
            'coverages' => $filingModel->coverages
                ->map(static fn ($coverage): array => PmaRemittanceFilingPresenter::coverage($coverage))
                ->values()
                ->all(),
            'coverableObligations' => $coverableObligations,
            'cogsRequestLinks' => $filingModel->cogsRequestLinks
                ->map(static fn ($link): array => PmaRemittanceFilingPresenter::cogsRequestLink($link))
                ->values()
                ->all(),
        ]);
    }

    public function artifact(
        Request $request,
        string $filing,
        PmaRemittanceFilingArtifactStorage $artifactStorage,
    ): StreamedResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('viewAny', PmaRemittanceFiling::class);

        $filingModel = $this->findFilingOrFail($filing);

        Gate::forUser($user)->authorize('downloadArtifact', $filingModel);

        return $artifactStorage->streamResponse($filingModel);
    }

    private function escapeLikePattern(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
