<?php

namespace App\Http\Controllers;

use App\Actions\Pma\RecordPmaRemittanceFiling;
use App\Enums\Permission;
use App\Enums\PmaFilingEvidenceMode;
use App\Http\Presenters\PmaRemittanceFilingPresenter;
use App\Http\Requests\StorePmaRemittanceFilingRequest;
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

        $query = PmaRemittanceFiling::query()
            ->with('recordedBy:id,email')
            ->withCount('cogsRequestLinks');

        if ($search !== '') {
            $pattern = '%'.$this->escapeLikePattern($search).'%';

            $query->where(static function (Builder $builder) use ($pattern): void {
                $builder
                    ->whereRaw("report_reference ILIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("external_custody_location ILIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("external_evidence_reference ILIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("external_reference_attribution ILIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("artifact_original_filename ILIKE ? ESCAPE '\\'", [$pattern]);
            });
        }

        if ($evidenceModeFilter !== 'all') {
            $query->where('evidence_mode', $evidenceModeFilter);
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
            ],
            'evidenceModeOptions' => PmaRemittanceFilingPresenter::evidenceModeOptions(),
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

        return Inertia::render('staff/pma/remittance-filings/create', [
            'evidenceModeOptions' => PmaRemittanceFilingPresenter::evidenceModeOptions(),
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
        );

        $statusMessage = $result->wasReplay
            ? 'Matching PMA remittance filing evidence was already recorded.'
            : 'Filed PMA remittance report recorded.';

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
            'cogsRequestLinks' => static function ($query): void {
                $query->with('linkedBy:id,email')
                    ->orderByDesc('linked_at')
                    ->orderByDesc('id');
            },
        ]);

        return Inertia::render('staff/pma/remittance-filings/show', [
            'filing' => PmaRemittanceFilingPresenter::detail($filingModel),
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

    private function findFilingOrFail(string $filing): PmaRemittanceFiling
    {
        $filingId = filter_var($filing, FILTER_VALIDATE_INT);

        if ($filingId === false || $filingId <= 0) {
            abort(404);
        }

        return PmaRemittanceFiling::query()->findOrFail($filingId);
    }

    private function escapeLikePattern(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
