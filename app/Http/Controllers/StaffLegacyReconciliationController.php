<?php

namespace App\Http\Controllers;

use App\Actions\LegacyStaging\RecordLegacyDiscrepancyDisposition;
use App\Enums\LegacyDiscrepancyClassification;
use App\Enums\LegacyDiscrepancyCode;
use App\Enums\LegacyDiscrepancyDispositionStatus;
use App\Enums\LegacySourceCollection;
use App\Enums\Permission;
use App\Http\Presenters\LegacyReconciliationPresenter;
use App\Http\Requests\RecordLegacyDiscrepancyDispositionRequest;
use App\Models\LegacyImportBatch;
use App\Models\LegacyReconciliationDiscrepancy;
use App\Support\LegacyStaging\LegacyReconciliationReportBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class StaffLegacyReconciliationController
{
    public function index(
        Request $request,
        LegacyReconciliationReportBuilder $reportBuilder,
    ): Response {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('viewAny', LegacyImportBatch::class);

        $batches = LegacyImportBatch::query()
            ->with('initiatedByUser:id,email')
            ->orderByDesc('staged_at')
            ->orderByDesc('id')
            ->get();

        return Inertia::render('staff/migration/reconciliation/index', [
            'batches' => LegacyReconciliationPresenter::batchIndexRows($batches, $reportBuilder),
        ]);
    }

    public function show(
        Request $request,
        string $batch,
        LegacyReconciliationReportBuilder $reportBuilder,
    ): Response {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('viewAny', LegacyImportBatch::class);

        $batchRecord = $this->findBatchOrFail($batch);

        Gate::forUser($user)->authorize('view', $batchRecord);

        $batchRecord->load('initiatedByUser:id,email');

        $collectionFilter = $this->resolveFilter(
            $request->query('collection'),
            LegacySourceCollection::values(),
        );
        $codeFilter = $this->resolveFilter(
            $request->query('code'),
            LegacyDiscrepancyCode::values(),
        );
        $classificationFilter = $this->resolveFilter(
            $request->query('classification'),
            array_map(
                static fn (LegacyDiscrepancyClassification $classification): string => $classification->value,
                LegacyDiscrepancyClassification::cases(),
            ),
        );
        $statusFilter = $this->resolveFilter(
            $request->query('status'),
            array_map(
                static fn (LegacyDiscrepancyDispositionStatus $status): string => $status->value,
                LegacyDiscrepancyDispositionStatus::cases(),
            ),
        );

        $discrepanciesQuery = LegacyReconciliationDiscrepancy::query()
            ->with([
                'stagedRecord',
                'dispositions.actor:id,email',
            ])
            ->where('batch_id', $batchRecord->id);

        if ($collectionFilter !== 'all') {
            $discrepanciesQuery->where('legacy_source_collection', $collectionFilter);
        }

        if ($codeFilter !== 'all') {
            $discrepanciesQuery->where('discrepancy_code', $codeFilter);
        }

        if ($classificationFilter !== 'all') {
            $discrepanciesQuery->where('classification', $classificationFilter);
        }

        if ($statusFilter !== 'all') {
            $discrepanciesQuery->where('disposition_status', $statusFilter);
        }

        $paginator = $discrepanciesQuery
            ->orderBy('legacy_source_collection')
            ->orderBy('discrepancy_code')
            ->orderBy('legacy_source_record_ref')
            ->orderBy('id')
            ->paginate(20)
            ->withQueryString();

        $links = array_values(
            $paginator->linkCollection()
                ->map(static fn (array $link): array => [
                    'url' => is_string($link['url'] ?? null) ? $link['url'] : null,
                    'label' => is_string($link['label'] ?? null) ? $link['label'] : '',
                    'active' => (bool) ($link['active'] ?? false),
                ])
                ->all(),
        );

        $pagination = [
            'currentPage' => $paginator->currentPage(),
            'lastPage' => $paginator->lastPage(),
            'perPage' => $paginator->perPage(),
            'total' => $paginator->total(),
            'from' => $paginator->firstItem(),
            'to' => $paginator->lastItem(),
            'prevPageUrl' => $paginator->previousPageUrl(),
            'nextPageUrl' => $paginator->nextPageUrl(),
            'links' => $links,
        ];

        return Inertia::render(
            'staff/migration/reconciliation/show',
            LegacyReconciliationPresenter::batchDetailPage(
                batch: $batchRecord,
                reportBuilder: $reportBuilder,
                discrepancies: $paginator->getCollection(),
                pagination: $pagination,
                filters: [
                    'collection' => $collectionFilter,
                    'code' => $codeFilter,
                    'classification' => $classificationFilter,
                    'status' => $statusFilter,
                ],
                canRecordDispositions: Gate::forUser($user)->allows('recordDisposition', LegacyReconciliationDiscrepancy::class),
                canBrowseRoster: $user->hasPermission(Permission::BrowseRoster),
            ),
        );
    }

    public function recordDisposition(
        RecordLegacyDiscrepancyDispositionRequest $request,
        string $batch,
        string $discrepancy,
        RecordLegacyDiscrepancyDisposition $recordDisposition,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        $batchRecord = $this->findBatchOrFail($batch);
        $discrepancyRecord = $this->findDiscrepancyForBatchOrFail($batchRecord, $discrepancy);

        Gate::forUser($user)->authorize('recordDisposition', $discrepancyRecord);

        $recordDisposition->execute(
            actor: $user,
            discrepancy: $discrepancyRecord,
            classification: $request->classification(),
            dispositionStatus: $request->dispositionStatus(),
            rationale: $request->rationale(),
            externalAuthorityReference: $request->externalAuthorityReference(),
        );

        return redirect()
            ->back(fallback: route('staff.migration.reconciliation.show', ['batch' => $batchRecord->id]))
            ->with('status', 'Discrepancy disposition recorded in audit history.');
    }

    private function findBatchOrFail(string $batch): LegacyImportBatch
    {
        $batchId = filter_var($batch, FILTER_VALIDATE_INT);

        if ($batchId === false || $batchId <= 0) {
            abort(404);
        }

        return LegacyImportBatch::query()->findOrFail($batchId);
    }

    private function findDiscrepancyForBatchOrFail(
        LegacyImportBatch $batch,
        string $discrepancy,
    ): LegacyReconciliationDiscrepancy {
        $discrepancyId = filter_var($discrepancy, FILTER_VALIDATE_INT);

        if ($discrepancyId === false || $discrepancyId <= 0) {
            abort(404);
        }

        return LegacyReconciliationDiscrepancy::query()
            ->where('batch_id', $batch->id)
            ->findOrFail($discrepancyId);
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
}
