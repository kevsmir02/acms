<?php

namespace App\Http\Controllers;

use App\Actions\Pma\ApplyReturnedControlBatchRows;
use App\Actions\Pma\StageReturnedControlBatch;
use App\Enums\Permission;
use App\Enums\ReturnedControlBatchApplyRunStatus;
use App\Enums\ReturnedControlBatchRowConflictReason;
use App\Enums\ReturnedControlBatchRowEligibility;
use App\Http\Presenters\ReturnedControlBatchPresenter;
use App\Http\Requests\ApplyReturnedControlBatchRowsRequest;
use App\Http\Requests\StoreReturnedControlBatchRequest;
use App\Models\CogsCertificate;
use App\Models\CogsControlNumberRequest;
use App\Models\CogsControlNumberRequestLink;
use App\Models\FiscalYear;
use App\Models\Member;
use App\Models\PmaRemittanceFiling;
use App\Models\ReturnedControlBatch;
use App\Models\ReturnedControlBatchApplyRun;
use App\Models\ReturnedControlBatchRow;
use App\Models\ReturnedControlNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class StaffReturnedControlBatchController
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('viewAny', ReturnedControlBatch::class);

        $rawSearch = $request->query('search');
        $search = is_string($rawSearch) ? mb_substr(trim($rawSearch), 0, 128) : '';

        $query = ReturnedControlBatch::query()
            ->with('stagedBy:id,email');

        if ($search !== '') {
            $pattern = '%'.$this->escapeLikePattern($search).'%';

            $query->where(static function (Builder $builder) use ($pattern): void {
                $builder
                    ->whereRaw("batch_label ILIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("return_source ILIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("source_filename ILIKE ? ESCAPE '\\'", [$pattern]);
            });
        }

        $paginator = $query
            ->orderByDesc('staged_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $batches = $paginator->getCollection()
            ->map(static fn (ReturnedControlBatch $batch): array => ReturnedControlBatchPresenter::summaryRow($batch))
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

        $aggregate = ReturnedControlBatch::query()
            ->selectRaw('COUNT(*) AS total_batches')
            ->selectRaw('COALESCE(SUM(total_row_count), 0) AS total_rows')
            ->selectRaw('COALESCE(SUM(ready_for_review_count), 0) AS ready_rows')
            ->selectRaw('COALESCE(SUM(held_count), 0) AS held_rows')
            ->selectRaw('COALESCE(SUM(unsupported_count), 0) AS unsupported_rows')
            ->first();

        return Inertia::render('staff/pma/returned-control-batches/index', [
            'batches' => $batches,
            'summaryCounts' => [
                'totalBatches' => (int) ($aggregate?->getAttribute('total_batches') ?? 0),
                'totalRows' => (int) ($aggregate?->getAttribute('total_rows') ?? 0),
                'readyForReviewRows' => (int) ($aggregate?->getAttribute('ready_rows') ?? 0),
                'heldRows' => (int) ($aggregate?->getAttribute('held_rows') ?? 0),
                'unsupportedRows' => (int) ($aggregate?->getAttribute('unsupported_rows') ?? 0),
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
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('create', ReturnedControlBatch::class);

        return Inertia::render('staff/pma/returned-control-batches/create', [
            'sourceFormatOptions' => ReturnedControlBatchPresenter::sourceFormatOptions(),
            'maxSizeBytes' => (int) config('acms.returned_control_batches.max_size_bytes', 2 * 1024 * 1024),
            'maxTabs' => (int) config('acms.returned_control_batches.max_tabs', 50),
            'maxRows' => (int) config('acms.returned_control_batches.max_rows', 2000),
            'schemaVersion' => 'pma_returned_controls_export_v1',
        ]);
    }

    public function store(
        StoreReturnedControlBatchRequest $request,
        StageReturnedControlBatch $stageBatch,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        $result = $stageBatch->execute(
            actor: $user,
            batchLabel: $request->batchLabel(),
            returnSource: $request->returnSource(),
            returnSourceReference: $request->returnSourceReference(),
            sourceFormat: $request->sourceFormat(),
            rawExportContent: $request->rawExportContent(),
            sourceFilename: $request->sourceFilename(),
            provenanceNotes: $request->provenanceNotes(),
            idempotencyKey: $request->idempotencyKey(),
            payloadErrorField: $request->payloadErrorField(),
        );

        $statusMessage = $result->wasReplay
            ? 'Matching returned control batch was already staged (idempotent replay; existing staged rows preserved).'
            : sprintf(
                'Returned control batch staged for inspection (%d rows: %d ready for review, %d held, %d unsupported; effective controls and certificates unchanged).',
                $result->batch->total_row_count,
                $result->batch->ready_for_review_count,
                $result->batch->held_count,
                $result->batch->unsupported_count,
            );

        if (! $user->hasPermission(Permission::ViewReturnedControlNumbers)) {
            return redirect()
                ->route('staff.pma.returned-control-batches.create')
                ->with('status', $statusMessage);
        }

        return redirect()
            ->route('staff.pma.returned-control-batches.show', ['batch' => $result->batch->id])
            ->with('status', $statusMessage);
    }

    public function show(Request $request, string $batch): Response
    {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('viewAny', ReturnedControlBatch::class);

        $batchId = filter_var($batch, FILTER_VALIDATE_INT);

        if ($batchId === false || $batchId <= 0) {
            abort(404);
        }

        $record = ReturnedControlBatch::query()
            ->with('stagedBy:id,email')
            ->findOrFail($batchId);

        Gate::forUser($user)->authorize('view', $record);

        $rawSearch = $request->query('search');
        $search = is_string($rawSearch) ? mb_substr(trim($rawSearch), 0, 128) : '';

        $rawTab = $request->query('source_tab');
        $sourceTabFilter = is_string($rawTab) && trim($rawTab) !== '' && trim($rawTab) !== 'all'
            ? trim($rawTab)
            : 'all';

        $rawEligibility = $request->query('review_eligibility');
        $eligibilityFilter = is_string($rawEligibility)
            && in_array($rawEligibility, array_map(
                static fn (ReturnedControlBatchRowEligibility $e): string => $e->value,
                ReturnedControlBatchRowEligibility::cases(),
            ), true)
            ? $rawEligibility
            : 'all';

        $rawFiscalYear = $request->query('fiscal_year_id');
        $fiscalYearFilter = is_string($rawFiscalYear) && ($rawFiscalYear === 'missing' || ctype_digit($rawFiscalYear))
            ? $rawFiscalYear
            : 'all';

        $multiReportOnly = filter_var($request->query('multi_report_only', false), FILTER_VALIDATE_BOOLEAN);
        $repeatedOnly = filter_var($request->query('repeated_only', false), FILTER_VALIDATE_BOOLEAN);

        $rowQuery = ReturnedControlBatchRow::query()
            ->with([
                'member.classification:id,name',
                'fiscalYear:id,label',
                'latestApplyItem.returnedControlNumber:id,control_number_literal',
                'latestApplyItem.cogsCertificate.release',
            ])
            ->where('batch_id', $record->id);

        if ($search !== '') {
            $pattern = '%'.$this->escapeLikePattern($search).'%';

            $rowQuery->where(static function (Builder $builder) use ($pattern): void {
                $builder
                    ->whereRaw("control_number_literal ILIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("source_tab ILIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("reported_member_name ILIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("reported_pma_number ILIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("reported_fiscal_period ILIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereHas('member', static function (Builder $memberQuery) use ($pattern): void {
                        $memberQuery
                            ->whereRaw("first_name ILIKE ? ESCAPE '\\'", [$pattern])
                            ->orWhereRaw("last_name ILIKE ? ESCAPE '\\'", [$pattern])
                            ->orWhereRaw("pma_number ILIKE ? ESCAPE '\\'", [$pattern]);
                    });
            });
        }

        if ($sourceTabFilter !== 'all') {
            $rowQuery->where('source_tab', $sourceTabFilter);
        }

        if ($eligibilityFilter !== 'all') {
            $rowQuery->where('review_eligibility', $eligibilityFilter);
        }

        if ($fiscalYearFilter === 'missing') {
            $rowQuery->whereNull('fiscal_year_id');
        } elseif ($fiscalYearFilter !== 'all') {
            $rowQuery->where('fiscal_year_id', (int) $fiscalYearFilter);
        }

        if ($multiReportOnly) {
            $rowQuery->where('is_multi_report_reference', true);
        }

        if ($repeatedOnly) {
            $repeatedCodes = [
                ReturnedControlBatchRowConflictReason::RepeatedControlNumberWithinBatch->value,
                ReturnedControlBatchRowConflictReason::RepeatedControlNumberAcrossMembers->value,
                ReturnedControlBatchRowConflictReason::RepeatedControlNumberConflict->value,
                ReturnedControlBatchRowConflictReason::RepeatedControlNumberIssuedCertificate->value,
            ];
            $placeholders = implode(', ', array_fill(0, count($repeatedCodes), '?'));
            $rowQuery->whereRaw(
                "EXISTS (SELECT 1 FROM jsonb_array_elements_text(conflict_reasons) AS r WHERE r IN ({$placeholders}))",
                $repeatedCodes,
            );
        }

        $paginator = $rowQuery
            ->orderBy('row_sequence')
            ->orderBy('id')
            ->paginate(50)
            ->withQueryString();

        /** @var Collection<int, ReturnedControlBatchRow> $pageRows */
        $pageRows = $paginator->getCollection();

        [$candidateMembersById, $filingsById, $requestsById, $requestLinksById, $returnedControlsById, $certificatesById] = $this->preloadRowReferences($pageRows);

        $canBrowseRoster = $user->hasPermission(Permission::BrowseRoster);
        $canViewFilings = $user->hasPermission(Permission::ViewPmaRemittanceFilings);
        $canViewReturnedControls = $user->hasPermission(Permission::ViewReturnedControlNumbers);
        $canViewCertificates = $user->hasPermission(Permission::ViewCogsCertificates);
        $canApplyBatchRows = Gate::forUser($user)->allows('apply', $record);

        $applyRunsCollection = ReturnedControlBatchApplyRun::query()
            ->with('appliedBy:id,email')
            ->where('batch_id', $record->id)
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->limit(20)
            ->get();

        $rawApplyRunId = $request->query('apply_run');
        $requestedApplyRunId = is_string($rawApplyRunId) && ctype_digit($rawApplyRunId)
            ? (int) $rawApplyRunId
            : null;

        $selectedRunModel = $requestedApplyRunId !== null
            ? ReturnedControlBatchApplyRun::query()
                ->with([
                    'appliedBy:id,email',
                    'items.batchRow.member:id,first_name,middle_name,last_name',
                    'items.batchRow.fiscalYear:id,label',
                    'items.returnedControlNumber:id,control_number_literal',
                    'items.cogsCertificate.release',
                ])
                ->where('batch_id', $record->id)
                ->whereKey($requestedApplyRunId)
                ->first()
            : null;

        if (! $selectedRunModel instanceof ReturnedControlBatchApplyRun && $applyRunsCollection->isNotEmpty()) {
            $latestRun = $applyRunsCollection->first();

            $selectedRunModel = ReturnedControlBatchApplyRun::query()
                ->with([
                    'appliedBy:id,email',
                    'items.batchRow.member:id,first_name,middle_name,last_name',
                    'items.batchRow.fiscalYear:id,label',
                    'items.returnedControlNumber:id,control_number_literal',
                    'items.cogsCertificate.release',
                ])
                ->find($latestRun->id);
        }

        $selectedApplyRun = null;

        if ($selectedRunModel instanceof ReturnedControlBatchApplyRun) {
            $conflictingCertIds = [];

            foreach ($selectedRunModel->items as $item) {
                $conflictId = $item->details['conflicting_cogs_certificate_id'] ?? null;

                if (is_numeric($conflictId) && (int) $conflictId > 0) {
                    $conflictingCertIds[(int) $conflictId] = (int) $conflictId;
                }
            }

            $conflictingCertsById = $conflictingCertIds !== []
                ? CogsCertificate::query()
                    ->whereIn('id', array_values($conflictingCertIds))
                    ->get(['id', 'control_number_literal'])
                    ->keyBy('id')
                : collect();

            $selectedApplyRun = ReturnedControlBatchPresenter::applyRunDetail(
                run: $selectedRunModel,
                conflictingCertificatesById: $conflictingCertsById,
                canViewReturnedControls: $canViewReturnedControls,
                canViewCertificates: $canViewCertificates,
            );
        }

        $applyRuns = $applyRunsCollection
            ->map(static fn (ReturnedControlBatchApplyRun $run): array => ReturnedControlBatchPresenter::applyRunSummary($run))
            ->values()
            ->all();

        $rows = $pageRows
            ->map(static fn (ReturnedControlBatchRow $row): array => ReturnedControlBatchPresenter::rowDetail(
                row: $row,
                candidateMembersById: $candidateMembersById,
                filingsById: $filingsById,
                requestsById: $requestsById,
                requestLinksById: $requestLinksById,
                returnedControlsById: $returnedControlsById,
                certificatesById: $certificatesById,
                canBrowseRoster: $canBrowseRoster,
                canViewFilings: $canViewFilings,
                canViewReturnedControls: $canViewReturnedControls,
                canViewCertificates: $canViewCertificates,
            ))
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

        $tabOptions = array_values(array_filter(array_map(
            static fn (array $tab): string => (string) ($tab['tab_name'] ?? ''),
            $record->tab_summaries,
        ), static fn (string $name): bool => $name !== ''));

        $fiscalYearOptions = FiscalYear::selectableOptions()
            ->map(static fn (FiscalYear $fy): array => [
                'id' => (string) $fy->id,
                'label' => $fy->label,
            ])
            ->values()
            ->all();

        return Inertia::render('staff/pma/returned-control-batches/show', [
            'batch' => ReturnedControlBatchPresenter::batchDetail($record),
            'rows' => $rows,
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
                'sourceTab' => $sourceTabFilter,
                'reviewEligibility' => $eligibilityFilter,
                'fiscalYearId' => $fiscalYearFilter,
                'multiReportOnly' => $multiReportOnly,
                'repeatedOnly' => $repeatedOnly,
            ],
            'tabOptions' => $tabOptions,
            'eligibilityOptions' => ReturnedControlBatchPresenter::eligibilityOptions(),
            'fiscalYearOptions' => $fiscalYearOptions,
            'canApplyBatchRows' => $canApplyBatchRows,
            'applyRuns' => $applyRuns,
            'selectedApplyRun' => $selectedApplyRun,
        ]);
    }

    public function apply(
        ApplyReturnedControlBatchRowsRequest $request,
        string $batch,
        ApplyReturnedControlBatchRows $applyBatchRows,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        $batchId = filter_var($batch, FILTER_VALIDATE_INT);

        if ($batchId === false || $batchId <= 0) {
            abort(404);
        }

        $record = ReturnedControlBatch::query()->findOrFail($batchId);
        Gate::forUser($user)->authorize('apply', $record);

        $result = $applyBatchRows->execute(
            actor: $user,
            batch: $record,
            selectedRowIds: $request->selectedRowIds(),
            idempotencyKey: $request->idempotencyKey(),
        );

        $run = $result->run;

        if ($result->wasReplay) {
            $statusMessage = sprintf(
                'Matching batch apply run #%d was already processed (idempotent replay; %d applied, %d unchanged, %d conflicted, %d failed; 0 releases).',
                $run->id,
                $run->applied_count,
                $run->unchanged_count,
                $run->conflicted_count,
                $run->failed_count,
            );
        } elseif ($run->status === ReturnedControlBatchApplyRunStatus::Interrupted) {
            $statusMessage = sprintf(
                'Batch apply run #%d interrupted after processing %d of %d selected rows (%d applied, %d unchanged, %d conflicted, %d failed; 0 releases). Committed certificates are preserved; retry safely without reissuing.',
                $run->id,
                $run->processed_row_count,
                $run->selected_row_count,
                $run->applied_count,
                $run->unchanged_count,
                $run->conflicted_count,
                $run->failed_count,
            );
        } else {
            $statusMessage = sprintf(
                'Batch apply run #%d completed (%d applied, %d unchanged, %d conflicted, %d failed; 0 releases — Member Portal release remains a separate affirmative milestone).',
                $run->id,
                $run->applied_count,
                $run->unchanged_count,
                $run->conflicted_count,
                $run->failed_count,
            );
        }

        if (! $user->hasPermission(Permission::ViewReturnedControlNumbers)) {
            return redirect()
                ->route($user->defaultHomeRouteName())
                ->with('status', $statusMessage);
        }

        return redirect()
            ->route('staff.pma.returned-control-batches.show', [
                'batch' => $record->id,
                'apply_run' => $run->id,
            ])
            ->with('status', $statusMessage);
    }

    /**
     * @param  Collection<int, ReturnedControlBatchRow>  $rows
     * @return array{
     *     0: Collection<int, Member>,
     *     1: Collection<int, PmaRemittanceFiling>,
     *     2: Collection<int, CogsControlNumberRequest>,
     *     3: Collection<int, CogsControlNumberRequestLink>,
     *     4: Collection<int, ReturnedControlNumber>,
     *     5: Collection<int, CogsCertificate>,
     * }
     */
    private function preloadRowReferences(Collection $rows): array
    {
        $candidateMemberIds = [];
        $filingIds = [];
        $requestIds = [];
        $requestLinkIds = [];
        $returnedControlIds = [];
        $certificateIds = [];

        foreach ($rows as $row) {
            foreach ($row->matched_filing_ids as $id) {
                $filingIds[$id] = $id;
            }

            foreach ($row->matched_request_ids as $id) {
                $requestIds[$id] = $id;
            }

            foreach ($row->matched_request_link_ids as $id) {
                $requestLinkIds[$id] = $id;
            }

            $evidence = $row->match_evidence;

            foreach ($this->extractPositiveIntIds($evidence['candidate_member_ids'] ?? null) as $id) {
                $candidateMemberIds[$id] = $id;
            }

            foreach ($this->extractPositiveIntIds($evidence['conflicting_returned_control_ids'] ?? null) as $id) {
                $returnedControlIds[$id] = $id;
            }

            foreach ($this->extractPositiveIntIds($evidence['conflicting_cogs_certificate_ids'] ?? null) as $id) {
                $certificateIds[$id] = $id;
            }
        }

        $candidateMembersById = $candidateMemberIds !== []
            ? Member::query()
                ->with('classification:id,name')
                ->whereIn('id', array_values($candidateMemberIds))
                ->get()
                ->keyBy('id')
            : collect();

        $filingsById = $filingIds !== []
            ? PmaRemittanceFiling::query()
                ->whereIn('id', array_values($filingIds))
                ->get(['id', 'report_reference'])
                ->keyBy('id')
            : collect();

        $requestsById = $requestIds !== []
            ? CogsControlNumberRequest::query()
                ->whereIn('id', array_values($requestIds))
                ->get(['id', 'request_reference'])
                ->keyBy('id')
            : collect();

        $requestLinksById = $requestLinkIds !== []
            ? CogsControlNumberRequestLink::query()
                ->whereIn('id', array_values($requestLinkIds))
                ->get(['id', 'pma_remittance_filing_id', 'cogs_control_number_request_id'])
                ->keyBy('id')
            : collect();

        $returnedControlsById = $returnedControlIds !== []
            ? ReturnedControlNumber::query()
                ->with('member:id,first_name,middle_name,last_name')
                ->whereIn('id', array_values($returnedControlIds))
                ->get(['id', 'control_number_literal', 'member_id', 'reported_member_name'])
                ->keyBy('id')
            : collect();

        $certificatesById = $certificateIds !== []
            ? CogsCertificate::query()
                ->with('member:id,first_name,middle_name,last_name')
                ->whereIn('id', array_values($certificateIds))
                ->get(['id', 'control_number_literal', 'member_id'])
                ->keyBy('id')
            : collect();

        return [
            $candidateMembersById,
            $filingsById,
            $requestsById,
            $requestLinksById,
            $returnedControlsById,
            $certificatesById,
        ];
    }

    /**
     * @return list<int>
     */
    private function extractPositiveIntIds(mixed $rawIds): array
    {
        if (! is_array($rawIds)) {
            return [];
        }

        $ids = [];

        foreach ($rawIds as $rawId) {
            if (is_numeric($rawId) && (int) $rawId > 0) {
                $ids[] = (int) $rawId;
            }
        }

        return $ids;
    }

    private function escapeLikePattern(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
