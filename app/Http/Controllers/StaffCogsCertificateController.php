<?php

namespace App\Http\Controllers;

use App\Actions\Certificates\IssueCogsCertificate;
use App\Actions\Certificates\ReleaseCogsCertificate;
use App\Enums\Permission;
use App\Enums\ReturnedControlStagingStatus;
use App\Http\Presenters\CogsCertificatePresenter;
use App\Http\Requests\ReleaseCogsCertificateRequest;
use App\Http\Requests\StoreCogsCertificateRequest;
use App\Models\CogsCertificate;
use App\Models\FiscalYear;
use App\Models\Member;
use App\Models\ReturnedControlNumber;
use App\Queries\Certificates\EvaluateCogsEligibility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class StaffCogsCertificateController
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('viewAny', CogsCertificate::class);

        $rawSearch = $request->query('search');
        $search = is_string($rawSearch) ? mb_substr(trim($rawSearch), 0, 128) : '';

        $rawReleaseStatus = $request->query('release_status');
        $releaseStatus = is_string($rawReleaseStatus) && in_array($rawReleaseStatus, ['all', 'released', 'unreleased'], true)
            ? $rawReleaseStatus
            : 'all';

        $rawFiscalYear = $request->query('fiscal_year_id');
        $fiscalYearFilter = is_string($rawFiscalYear) && ctype_digit($rawFiscalYear)
            ? $rawFiscalYear
            : 'all';

        $query = CogsCertificate::query()
            ->with([
                'member:id,first_name,middle_name,last_name,pma_number,prc_number',
                'fiscalYear:id,label',
                'issuedBy:id,email',
                'release.releasedBy:id,email',
            ]);

        if ($search !== '') {
            $pattern = '%'.$this->escapeLikePattern($search).'%';

            $query->where(static function (Builder $builder) use ($pattern): void {
                $builder
                    ->whereRaw("control_number_literal ILIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereHas('member', static function (Builder $memberQuery) use ($pattern): void {
                        $memberQuery
                            ->whereRaw("first_name ILIKE ? ESCAPE '\\'", [$pattern])
                            ->orWhereRaw("last_name ILIKE ? ESCAPE '\\'", [$pattern])
                            ->orWhereRaw("pma_number ILIKE ? ESCAPE '\\'", [$pattern])
                            ->orWhereRaw("prc_number ILIKE ? ESCAPE '\\'", [$pattern]);
                    });
            });
        }

        if ($releaseStatus === 'released') {
            $query->whereHas('release');
        } elseif ($releaseStatus === 'unreleased') {
            $query->whereDoesntHave('release');
        }

        if ($fiscalYearFilter !== 'all') {
            $query->where('fiscal_year_id', (int) $fiscalYearFilter);
        }

        $paginator = $query
            ->orderByDesc('issued_at')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        $certificates = $paginator->getCollection()
            ->map(static fn (CogsCertificate $cert): array => CogsCertificatePresenter::summaryRow($cert))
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

        $totalIssued = CogsCertificate::query()->count();
        $releasedCount = CogsCertificate::query()->whereHas('release')->count();

        $fiscalYearOptions = FiscalYear::selectableOptions()
            ->map(static fn (FiscalYear $fy): array => [
                'id' => (string) $fy->id,
                'label' => $fy->label,
            ])
            ->values()
            ->all();

        return Inertia::render('staff/cogs/certificates/index', [
            'certificates' => $certificates,
            'summaryCounts' => [
                'totalIssued' => $totalIssued,
                'released' => $releasedCount,
                'awaitingRelease' => max(0, $totalIssued - $releasedCount),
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
                'releaseStatus' => $releaseStatus,
                'fiscalYearId' => $fiscalYearFilter,
            ],
            'fiscalYearOptions' => $fiscalYearOptions,
            'authorityLimitsNotice' => CogsCertificatePresenter::SYNTHETIC_SPECIMEN_NOTICE,
        ]);
    }

    public function create(
        Request $request,
        EvaluateCogsEligibility $evaluator,
    ): Response {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('issue', CogsCertificate::class);

        $stagedControls = ReturnedControlNumber::query()
            ->with(['member.classification:id,name', 'fiscalYear'])
            ->where('staging_status', ReturnedControlStagingStatus::StagedForReview->value)
            ->whereDoesntHave('cogsCertificate')
            ->whereNotNull('member_id')
            ->whereNotNull('fiscal_year_id')
            ->orderByDesc('encoded_at')
            ->orderByDesc('id')
            ->limit(150)
            ->get();

        $assignableControls = [];

        foreach ($stagedControls as $control) {
            $member = $control->member;
            $fiscalYear = $control->fiscalYear;

            if (! $member instanceof Member || ! $fiscalYear instanceof FiscalYear) {
                continue;
            }

            $evaluation = $evaluator->evaluate($member, $fiscalYear);
            $assignableControls[] = CogsCertificatePresenter::assignableControlOption($control, $evaluation);
        }

        $rawSelected = $request->query('returned_control');
        $preselectedControlId = is_string($rawSelected) && ctype_digit($rawSelected)
            ? $rawSelected
            : null;

        return Inertia::render('staff/cogs/certificates/create', [
            'assignableControls' => $assignableControls,
            'preselectedControlId' => $preselectedControlId,
            'canAuthorizeRelease' => $user->hasPermission(Permission::ReleaseCogsCertificates),
            'authorityLimitsNotice' => CogsCertificatePresenter::SYNTHETIC_SPECIMEN_NOTICE,
        ]);
    }

    public function store(
        StoreCogsCertificateRequest $request,
        IssueCogsCertificate $issueCertificate,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        $returnedControl = ReturnedControlNumber::query()
            ->findOrFail($request->returnedControlNumberId());

        $result = $issueCertificate->execute(
            actor: $user,
            returnedControl: $returnedControl,
            certificateDate: $request->certificateDate(),
            authorizeRelease: $request->authorizeRelease(),
            releaseReason: $request->releaseReason(),
            releaseAuthorityReference: $request->releaseAuthorityReference(),
            idempotencyKey: $request->idempotencyKey(),
        );

        if ($result->wasReplay) {
            $statusMessage = 'Matching COGS certificate issuance was already committed (idempotent retry; preserved PDF unchanged).';
        } elseif ($result->certificate->isReleased()) {
            $statusMessage = 'COGS synthetic specimen preserved, control number assigned, and Member Portal release explicitly authorized.';
        } else {
            $statusMessage = 'COGS synthetic specimen preserved and control number assigned (awaiting separate release authorization).';
        }

        if (! $user->hasPermission(Permission::ViewCogsCertificates)) {
            return redirect()
                ->route('staff.cogs.certificates.create')
                ->with('status', $statusMessage);
        }

        return redirect()
            ->route('staff.cogs.certificates.show', ['certificate' => $result->certificate->id])
            ->with('status', $statusMessage);
    }

    public function show(Request $request, string $certificate): Response
    {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('viewAny', CogsCertificate::class);

        $certificateId = filter_var($certificate, FILTER_VALIDATE_INT);

        if ($certificateId === false || $certificateId <= 0) {
            abort(404);
        }

        $record = CogsCertificate::query()
            ->with([
                'member.classification:id,name',
                'fiscalYear',
                'issuedBy:id,email',
                'release.releasedBy:id,email',
            ])
            ->findOrFail($certificateId);

        Gate::forUser($user)->authorize('view', $record);

        return Inertia::render('staff/cogs/certificates/show', [
            'certificate' => CogsCertificatePresenter::detail(
                certificate: $record,
                canViewReturnedControls: $user->hasPermission(Permission::ViewReturnedControlNumbers),
                canViewCogsEligibility: $user->hasPermission(Permission::ViewCogsEligibility),
                canBrowseRoster: $user->hasPermission(Permission::BrowseRoster),
            ),
            'canAuthorizeRelease' => $user->hasPermission(Permission::ReleaseCogsCertificates),
            'authorityLimitsNotice' => CogsCertificatePresenter::SYNTHETIC_SPECIMEN_NOTICE,
        ]);
    }

    public function release(
        ReleaseCogsCertificateRequest $request,
        string $certificate,
        ReleaseCogsCertificate $releaseCertificate,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        $certificateId = filter_var($certificate, FILTER_VALIDATE_INT);

        if ($certificateId === false || $certificateId <= 0) {
            abort(404);
        }

        $record = CogsCertificate::query()->findOrFail($certificateId);
        Gate::forUser($user)->authorize('release', $record);

        $result = $releaseCertificate->execute(
            actor: $user,
            certificate: $record,
            releaseReason: $request->releaseReason(),
            releaseAuthorityReference: $request->releaseAuthorityReference(),
            idempotencyKey: $request->idempotencyKey(),
        );

        $statusMessage = $result->wasReplay
            ? 'Matching COGS release authorization was already recorded.'
            : 'COGS certificate release explicitly authorized. Preserved PDF is now available in the Member Portal.';

        if (! $user->hasPermission(Permission::ViewCogsCertificates)) {
            return redirect()
                ->route($user->defaultHomeRouteName())
                ->with('status', $statusMessage);
        }

        return redirect()
            ->route('staff.cogs.certificates.show', ['certificate' => $record->id])
            ->with('status', $statusMessage);
    }

    private function escapeLikePattern(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
