<?php

namespace App\Http\Controllers;

use App\Enums\HistoricalCogsEvidenceClassification;
use App\Enums\Permission;
use App\Http\Presenters\HistoricalCogsPresenter;
use App\Models\HistoricalCogsImportRun;
use App\Models\HistoricalCogsRecord;
use App\Support\Certificates\HistoricalCogsArtifactStorage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class StaffHistoricalCogsController
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('viewAny', HistoricalCogsRecord::class);

        $rawSearch = $request->query('search');
        $search = is_string($rawSearch) ? mb_substr(trim($rawSearch), 0, 128) : '';

        $rawClassification = $request->query('classification');
        $allowedClassifications = HistoricalCogsEvidenceClassification::values();
        $classification = is_string($rawClassification) && in_array($rawClassification, $allowedClassifications, true)
            ? $rawClassification
            : 'all';

        $rawPeriod = $request->query('period');
        $period = is_string($rawPeriod) && trim($rawPeriod) !== '' && mb_strlen(trim($rawPeriod)) <= 128
            ? trim($rawPeriod)
            : 'all';

        $query = HistoricalCogsRecord::query()
            ->with([
                'member:id,first_name,middle_name,last_name,pma_number,prc_number',
                'fiscalYear:id,label',
            ]);

        if ($search !== '') {
            $pattern = '%'.$this->escapeLikePattern($search).'%';

            $query->where(static function (Builder $builder) use ($pattern): void {
                $builder
                    ->whereRaw("control_number_literal ILIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("historical_member_name ILIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("historical_pma_number ILIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("historical_prc_number ILIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("legacy_source_record_ref ILIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("send_reference ILIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereHas('member', static function (Builder $memberQuery) use ($pattern): void {
                        $memberQuery
                            ->whereRaw("first_name ILIKE ? ESCAPE '\\'", [$pattern])
                            ->orWhereRaw("last_name ILIKE ? ESCAPE '\\'", [$pattern])
                            ->orWhereRaw("pma_number ILIKE ? ESCAPE '\\'", [$pattern])
                            ->orWhereRaw("prc_number ILIKE ? ESCAPE '\\'", [$pattern]);
                    });
            });
        }

        if ($classification !== 'all') {
            $query->where('evidence_classification', $classification);
        }

        if ($period !== 'all') {
            $query->where('covered_period_label', $period);
        }

        $paginator = $query
            ->orderByDesc('covered_period_label')
            ->orderBy('id')
            ->paginate(25)
            ->withQueryString();

        $records = $paginator->getCollection()
            ->map(static fn (HistoricalCogsRecord $record): array => HistoricalCogsPresenter::summaryRow($record))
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

        $countsByClass = HistoricalCogsRecord::query()
            ->selectRaw('evidence_classification, COUNT(*)::int AS aggregate_count')
            ->groupBy('evidence_classification')
            ->pluck('aggregate_count', 'evidence_classification');

        $issuedOriginalCount = (int) ($countsByClass[HistoricalCogsEvidenceClassification::IssuedOriginal->value] ?? 0);
        $missingDocumentCount = (int) ($countsByClass[HistoricalCogsEvidenceClassification::MissingDocument->value] ?? 0);
        $conflictingNumberCount = (int) ($countsByClass[HistoricalCogsEvidenceClassification::ConflictingNumber->value] ?? 0);
        $communicationOnlyCount = (int) ($countsByClass[HistoricalCogsEvidenceClassification::CommunicationOnly->value] ?? 0);

        $periodOptions = HistoricalCogsRecord::query()
            ->select('covered_period_label')
            ->distinct()
            ->orderByDesc('covered_period_label')
            ->pluck('covered_period_label')
            ->values()
            ->all();

        $recentImportRuns = HistoricalCogsImportRun::query()
            ->with('initiatedBy:id,email')
            ->orderByDesc('id')
            ->limit(10)
            ->get()
            ->map(static fn (HistoricalCogsImportRun $run): array => HistoricalCogsPresenter::importRunSummary($run))
            ->values()
            ->all();

        return Inertia::render('staff/cogs/historical/index', [
            'records' => $records,
            'summaryCounts' => [
                'total' => $issuedOriginalCount + $missingDocumentCount + $conflictingNumberCount + $communicationOnlyCount,
                'issuedOriginal' => $issuedOriginalCount,
                'missingDocument' => $missingDocumentCount,
                'conflictingNumber' => $conflictingNumberCount,
                'communicationOnly' => $communicationOnlyCount,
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
                'classification' => $classification,
                'period' => $period,
            ],
            'classificationOptions' => HistoricalCogsPresenter::classificationFilterOptions(),
            'periodOptions' => $periodOptions,
            'recentImportRuns' => $recentImportRuns,
            'gate06HoldNotice' => HistoricalCogsPresenter::GATE_06_HOLD_NOTICE,
        ]);
    }

    public function show(
        Request $request,
        string $historicalRecord,
        HistoricalCogsArtifactStorage $artifactStorage,
    ): Response {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('viewAny', HistoricalCogsRecord::class);

        $recordId = filter_var($historicalRecord, FILTER_VALIDATE_INT);

        if ($recordId === false || $recordId <= 0) {
            abort(404);
        }

        $record = HistoricalCogsRecord::query()
            ->with([
                'member:id,first_name,middle_name,last_name,pma_number,prc_number',
                'fiscalYear:id,label',
                'importRun.initiatedBy:id,email',
            ])
            ->findOrFail($recordId);

        Gate::forUser($user)->authorize('view', $record);

        $storageStatus = $artifactStorage->verifyAvailabilityForRecord($record);

        return Inertia::render('staff/cogs/historical/show', [
            'record' => HistoricalCogsPresenter::detail(
                record: $record,
                storageStatus: $storageStatus,
                canBrowseRoster: $user->hasPermission(Permission::BrowseRoster),
            ),
            'gate06HoldNotice' => HistoricalCogsPresenter::GATE_06_HOLD_NOTICE,
        ]);
    }

    private function escapeLikePattern(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
