<?php

namespace App\Http\Controllers;

use App\Enums\LegacyElectionRosterDisposition;
use App\Http\Presenters\LegacyElectionArchivePresenter;
use App\Models\LegacyElectionArchive;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class StaffElectionArchiveController
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('viewAny', LegacyElectionArchive::class);

        $search = is_string($request->query('search')) ? trim($request->query('search')) : '';
        $rawYear = $request->query('year');
        $yearFilter = is_string($rawYear) && ctype_digit(trim($rawYear)) ? trim($rawYear) : 'all';
        $rawDisposition = $request->query('roster_disposition');
        $dispositionFilter = is_string($rawDisposition) && in_array($rawDisposition, LegacyElectionRosterDisposition::values(), true)
            ? $rawDisposition
            : 'all';

        $summary = [
            'totalArchives' => LegacyElectionArchive::query()->count(),
            'preservedRosterCount' => LegacyElectionArchive::query()
                ->where('roster_disposition', LegacyElectionRosterDisposition::Preserved->value)
                ->count(),
            'absentRosterCount' => LegacyElectionArchive::query()
                ->where('roster_disposition', LegacyElectionRosterDisposition::Absent->value)
                ->count(),
            'unresolvedCandidateCount' => (int) LegacyElectionArchive::query()->sum('unresolved_candidate_count'),
            'repeatedGroupCount' => (int) LegacyElectionArchive::query()->sum('repeated_group_count'),
            'sealedBallotCount' => (int) LegacyElectionArchive::query()->sum('recorded_ballot_count'),
        ];

        $query = LegacyElectionArchive::query();

        if ($yearFilter !== 'all') {
            $query->where('election_year', (int) $yearFilter);
        }

        if ($dispositionFilter !== 'all') {
            $query->where('roster_disposition', $dispositionFilter);
        }

        if ($search !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], strtolower($search));
            $pattern = '%'.$escaped.'%';

            $query->where(static function ($builder) use ($pattern): void {
                $builder
                    ->whereRaw('LOWER(stable_election_key) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(title) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(source_election_ref) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(source_dataset_id) LIKE ?', [$pattern]);
            });
        }

        $archives = $query
            ->orderByDesc('election_year')
            ->orderBy('stable_election_key')
            ->orderBy('id')
            ->get();

        /** @var list<int> $availableYears */
        $availableYears = LegacyElectionArchive::query()
            ->distinct()
            ->orderByDesc('election_year')
            ->pluck('election_year')
            ->map(static fn (mixed $year): int => (int) $year)
            ->values()
            ->all();

        return Inertia::render(
            'staff/elections/archives/index',
            LegacyElectionArchivePresenter::indexPage(
                archives: $archives,
                availableYears: $availableYears,
                summary: $summary,
                filters: [
                    'search' => $search,
                    'year' => $yearFilter,
                    'roster_disposition' => $dispositionFilter,
                ],
            ),
        );
    }

    public function show(Request $request, string $archive): Response
    {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('viewAny', LegacyElectionArchive::class);

        $record = $this->resolveArchive($archive);

        Gate::forUser($user)->authorize('view', $record);

        return Inertia::render(
            'staff/elections/archives/show',
            LegacyElectionArchivePresenter::showPage($record),
        );
    }

    public function custodyDossier(Request $request, string $archive): HttpResponse
    {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('viewAny', LegacyElectionArchive::class);

        $record = $this->resolveArchive($archive);

        Gate::forUser($user)->authorize('downloadCustodyDossier', $record);

        $payload = json_encode(
            LegacyElectionArchivePresenter::custodyDossier($record),
            JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );

        $safeKey = preg_replace('/[^a-zA-Z0-9._-]+/', '-', $record->stable_election_key);
        $filename = sprintf('%s-aggregate-custody-dossier.json', is_string($safeKey) && $safeKey !== '' ? $safeKey : 'election-archive');

        return response($payload, 200, [
            'Content-Type' => 'application/json; charset=UTF-8',
            'Content-Disposition' => sprintf('attachment; filename="%s"', $filename),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    private function resolveArchive(string $archive): LegacyElectionArchive
    {
        $archiveId = filter_var($archive, FILTER_VALIDATE_INT);

        if ($archiveId === false || $archiveId <= 0) {
            abort(404);
        }

        return LegacyElectionArchive::query()
            ->with([
                'lastConversionRun:id,mapping_version,authorization_reference,status',
                'candidates',
                'rosterEntries',
                'counts',
                'ballotEvidences',
                'runItems',
            ])
            ->findOrFail($archiveId);
    }
}
