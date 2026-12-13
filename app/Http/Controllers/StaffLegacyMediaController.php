<?php

namespace App\Http\Controllers;

use App\Enums\LegacyMediaCategory;
use App\Enums\LegacyMediaDisposition;
use App\Enums\Permission;
use App\Http\Presenters\LegacyMediaPresenter;
use App\Models\LegacyImportBatch;
use App\Models\LegacyMediaArtifact;
use App\Support\LegacyStaging\LegacyMediaArtifactStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class StaffLegacyMediaController
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('viewAny', LegacyMediaArtifact::class);

        $search = is_string($request->query('search')) ? trim($request->query('search')) : '';
        $categoryFilter = $this->resolveFilter($request->query('category'), LegacyMediaCategory::values());
        $dispositionFilter = $this->resolveFilter($request->query('disposition'), LegacyMediaDisposition::values());
        $rawBatch = $request->query('batch');
        $batchFilter = is_string($rawBatch) && ctype_digit(trim($rawBatch)) ? trim($rawBatch) : 'all';

        $baseQuery = LegacyMediaArtifact::query();

        if ($batchFilter !== 'all') {
            $baseQuery->where('batch_id', (int) $batchFilter);
        }

        $summaryCounts = [
            'total' => (clone $baseQuery)->count(),
            'recovered' => (clone $baseQuery)->where('disposition', LegacyMediaDisposition::Recovered->value)->count(),
            'unbound' => (clone $baseQuery)->where('disposition', LegacyMediaDisposition::Unbound->value)->count(),
            'absentOriginal' => (clone $baseQuery)->where('disposition', LegacyMediaDisposition::AbsentOriginal->value)->count(),
            'wrongOwner' => (clone $baseQuery)->where('disposition', LegacyMediaDisposition::WrongOwner->value)->count(),
            'conflictingOwner' => (clone $baseQuery)->where('disposition', LegacyMediaDisposition::ConflictingOwner->value)->count(),
            'corruptPayload' => (clone $baseQuery)->where('disposition', LegacyMediaDisposition::CorruptPayload->value)->count(),
            'historicalGifs' => (clone $baseQuery)
                ->where('disposition', LegacyMediaDisposition::Recovered->value)
                ->where('detected_mime_type', 'image/gif')
                ->count(),
            'versionedCollisions' => (clone $baseQuery)->where('content_version', '>', 1)->count(),
        ];

        $query = LegacyMediaArtifact::query()
            ->with([
                'ownerMember:id,first_name,middle_name,last_name,pma_number,prc_number,standing',
            ]);

        if ($batchFilter !== 'all') {
            $query->where('batch_id', (int) $batchFilter);
        }

        if ($categoryFilter !== 'all') {
            $query->where('media_category', $categoryFilter);
        }

        if ($dispositionFilter !== 'all') {
            $query->where('disposition', $dispositionFilter);
        }

        if ($search !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], strtolower($search));
            $pattern = '%'.$escaped.'%';

            $query->where(static function ($builder) use ($pattern): void {
                $builder
                    ->whereRaw('LOWER(manifest_entry_key) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(original_basename) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(source_relative_path) LIKE ?', [$pattern])
                    ->orWhereRaw("LOWER(COALESCE(source_record_ref, '')) LIKE ?", [$pattern])
                    ->orWhereRaw("LOWER(COALESCE(claimed_owner_legacy_ref, '')) LIKE ?", [$pattern]);
            });
        }

        $paginator = $query
            ->orderBy('media_category')
            ->orderBy('disposition')
            ->orderBy('manifest_entry_key')
            ->orderBy('id')
            ->paginate(25)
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

        $batches = LegacyImportBatch::query()
            ->orderByDesc('staged_at')
            ->orderByDesc('id')
            ->get(['id', 'dataset_id', 'source_label']);

        return Inertia::render(
            'staff/migration/media/index',
            LegacyMediaPresenter::indexPage(
                artifacts: $paginator->getCollection(),
                batches: $batches,
                summary: $summaryCounts,
                pagination: $pagination,
                filters: [
                    'search' => $search,
                    'category' => $categoryFilter,
                    'disposition' => $dispositionFilter,
                    'batch' => $batchFilter,
                ],
                canBrowseRoster: $user->hasPermission(Permission::BrowseRoster),
            ),
        );
    }

    public function show(
        Request $request,
        string $artifact,
        LegacyMediaArtifactStorage $artifactStorage,
    ): Response {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('viewAny', LegacyMediaArtifact::class);

        $artifactId = filter_var($artifact, FILTER_VALIDATE_INT);

        if ($artifactId === false || $artifactId <= 0) {
            abort(404);
        }

        $record = LegacyMediaArtifact::query()
            ->with([
                'batch:id,dataset_id,source_label,is_synthetic',
                'lastConversionRun:id,mapping_version,authorization_reference,status',
                'ownerMember:id,first_name,middle_name,last_name,pma_number,prc_number,standing',
                'linkedPaymentSubmission:id,status,submitted_amount',
                'linkedElectionCandidate:id,election_id,display_name,candidate_code,status',
                'recoveryItems',
            ])
            ->findOrFail($artifactId);

        Gate::forUser($user)->authorize('view', $record);

        return Inertia::render(
            'staff/migration/media/show',
            LegacyMediaPresenter::showPage(
                artifact: $record,
                artifactStorage: $artifactStorage,
                canBrowseRoster: $user->hasPermission(Permission::BrowseRoster),
            ),
        );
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
