<?php

namespace App\Http\Controllers;

use App\Actions\Certificates\RecordPrcLicenceVerification;
use App\Enums\CogsEligibilityOverallStatus;
use App\Enums\Permission;
use App\Enums\PrcLicenceVerificationStatus;
use App\Http\Presenters\CogsEligibilityPresenter;
use App\Http\Requests\StorePrcLicenceVerificationRequest;
use App\Models\CogsCertificate;
use App\Models\FiscalYear;
use App\Models\Member;
use App\Queries\Certificates\EvaluateCogsEligibility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class StaffCogsEligibilityController
{
    public function index(
        Request $request,
        EvaluateCogsEligibility $evaluator,
    ): Response {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('viewCogsEligibility');

        $fiscalYears = FiscalYear::selectableOptions();
        $selectedFiscalYear = $this->resolveSelectedFiscalYear($request, $fiscalYears);

        $rawSearch = $request->query('search');
        $search = is_string($rawSearch) ? mb_substr(trim($rawSearch), 0, 128) : '';

        $rawStatus = $request->query('status');
        $statusFilter = is_string($rawStatus)
            && in_array($rawStatus, CogsEligibilityOverallStatus::values(), true)
            ? $rawStatus
            : 'all';

        $rows = [];
        $summaryCounts = [
            'total' => 0,
            'cleared' => 0,
            'requiresReview' => 0,
            'notEligible' => 0,
        ];

        if ($selectedFiscalYear !== null) {
            $memberQuery = Member::query()
                ->with('classification:id,name')
                ->orderBy('last_name')
                ->orderBy('first_name')
                ->orderBy('middle_name')
                ->orderBy('id');

            if ($search !== '') {
                $pattern = '%'.$this->escapeLikePattern($search).'%';

                $memberQuery->where(static function (Builder $builder) use ($pattern): void {
                    $builder
                        ->whereRaw("first_name ILIKE ? ESCAPE '\\'", [$pattern])
                        ->orWhereRaw("middle_name ILIKE ? ESCAPE '\\'", [$pattern])
                        ->orWhereRaw("last_name ILIKE ? ESCAPE '\\'", [$pattern])
                        ->orWhereRaw("CONCAT_WS(' ', first_name, NULLIF(middle_name, ''), last_name) ILIKE ? ESCAPE '\\'", [$pattern])
                        ->orWhereRaw("pma_number ILIKE ? ESCAPE '\\'", [$pattern])
                        ->orWhereRaw("prc_number ILIKE ? ESCAPE '\\'", [$pattern]);
                });
            }

            $members = $memberQuery->limit(200)->get();
            $evaluations = $evaluator->evaluateMany($members, $selectedFiscalYear);

            foreach ($members as $member) {
                $evaluation = $evaluations[$member->id];
                $summaryCounts['total']++;

                match ($evaluation->overallStatus) {
                    CogsEligibilityOverallStatus::ClearedForEligibility => $summaryCounts['cleared']++,
                    CogsEligibilityOverallStatus::RequiresReview => $summaryCounts['requiresReview']++,
                    CogsEligibilityOverallStatus::NotEligible => $summaryCounts['notEligible']++,
                };

                if ($statusFilter !== 'all' && $evaluation->overallStatus->value !== $statusFilter) {
                    continue;
                }

                $rows[] = CogsEligibilityPresenter::staffSummaryRow($evaluation);
            }
        }

        return Inertia::render('staff/cogs/eligibility/index', [
            'fiscalYearOptions' => $fiscalYears
                ->map(static fn (FiscalYear $fy): array => CogsEligibilityPresenter::fiscalYearOption($fy))
                ->values()
                ->all(),
            'selectedFiscalYear' => $selectedFiscalYear !== null
                ? CogsEligibilityPresenter::fiscalYearOption($selectedFiscalYear)
                : null,
            'rows' => $rows,
            'summary' => $summaryCounts,
            'filters' => [
                'fiscalYear' => $selectedFiscalYear !== null ? (string) $selectedFiscalYear->id : null,
                'search' => $search,
                'status' => $statusFilter,
            ],
            'authorityLimitsNotice' => CogsEligibilityPresenter::GATE_03_NOTICE,
        ]);
    }

    public function show(
        Request $request,
        string $member,
        EvaluateCogsEligibility $evaluator,
    ): Response {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('viewCogsEligibility');

        $memberId = filter_var($member, FILTER_VALIDATE_INT);

        if ($memberId === false || $memberId <= 0) {
            abort(404);
        }

        $memberModel = Member::query()
            ->with('classification:id,name')
            ->findOrFail($memberId);

        $fiscalYears = FiscalYear::selectableOptions();
        $selectedFiscalYear = $this->resolveSelectedFiscalYear($request, $fiscalYears);

        $evaluation = $selectedFiscalYear !== null
            ? CogsEligibilityPresenter::staffEvaluation(
                $evaluator->evaluate($memberModel, $selectedFiscalYear),
            )
            : null;

        $issuedCertificate = $selectedFiscalYear !== null
            ? CogsCertificate::query()
                ->with(['release', 'disposition'])
                ->where('member_id', $memberModel->id)
                ->where('fiscal_year_id', $selectedFiscalYear->id)
                ->orderByDesc('version_number')
                ->orderByDesc('id')
                ->first()
            : null;

        return Inertia::render('staff/cogs/eligibility/show', [
            'memberSummary' => [
                'id' => (string) $memberModel->id,
                'fullName' => $memberModel->fullName(),
                'pmaNumber' => $memberModel->pma_number,
                'prcNumber' => $memberModel->prc_number,
                'standing' => $memberModel->standing->value,
                'standingLabel' => $memberModel->standing->label(),
                'membershipClassification' => $memberModel->membershipClassificationLabel(),
                'profileLicenceExpiryDate' => $memberModel->licence_expiry_date?->toDateString(),
            ],
            'fiscalYearOptions' => $fiscalYears
                ->map(static fn (FiscalYear $fy): array => CogsEligibilityPresenter::fiscalYearOption($fy))
                ->values()
                ->all(),
            'selectedFiscalYear' => $selectedFiscalYear !== null
                ? CogsEligibilityPresenter::fiscalYearOption($selectedFiscalYear)
                : null,
            'evaluation' => $evaluation,
            'issuedCertificate' => $issuedCertificate !== null ? [
                'id' => (string) $issuedCertificate->id,
                'controlNumberLiteral' => $issuedCertificate->control_number_literal,
                'isReleased' => $issuedCertificate->isReleased(),
                'releaseStatusLabel' => $issuedCertificate->isReleased()
                    ? 'Released'
                    : 'Awaiting release authorization',
                'detailUrl' => $user->hasPermission(Permission::ViewCogsCertificates)
                    ? route('staff.cogs.certificates.show', ['certificate' => $issuedCertificate->id], false)
                    : null,
            ] : null,
            'prcVerificationStatusOptions' => PrcLicenceVerificationStatus::options(),
            'authorityLimitsNotice' => CogsEligibilityPresenter::GATE_03_NOTICE,
        ]);
    }

    public function storePrcVerification(
        StorePrcLicenceVerificationRequest $request,
        string $member,
        RecordPrcLicenceVerification $recordVerification,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        $memberId = filter_var($member, FILTER_VALIDATE_INT);

        if ($memberId === false || $memberId <= 0) {
            abort(404);
        }

        $memberModel = Member::query()->findOrFail($memberId);

        $result = $recordVerification->execute(
            actor: $user,
            member: $memberModel,
            status: $request->verificationStatus(),
            verifiedExpiryDate: $request->verifiedExpiryDate(),
            verifiedPrcNumber: $request->verifiedPrcNumber(),
            evidenceSource: $request->evidenceSource(),
            externalEvidenceReference: $request->externalEvidenceReference(),
            verificationNotes: $request->verificationNotes(),
            idempotencyKey: $request->idempotencyKey(),
        );

        $statusMessage = $result->wasReplay
            ? 'Matching PRC licence verification was already recorded.'
            : 'Verified PRC licence evidence recorded.';

        $routeParams = ['member' => $memberModel->id];

        if ($request->fiscalYearId() !== null) {
            $routeParams['fiscal_year'] = $request->fiscalYearId();
        }

        return redirect()
            ->route('staff.cogs.eligibility.show', $routeParams)
            ->with('status', $statusMessage);
    }

    /**
     * @param  Collection<int, FiscalYear>  $fiscalYears
     */
    private function resolveSelectedFiscalYear(
        Request $request,
        Collection $fiscalYears,
    ): ?FiscalYear {
        if ($fiscalYears->isEmpty()) {
            return null;
        }

        $rawFiscalYear = $request->query('fiscal_year');
        $fiscalYearId = is_string($rawFiscalYear)
            ? filter_var($rawFiscalYear, FILTER_VALIDATE_INT)
            : false;

        if ($fiscalYearId !== false && $fiscalYearId > 0) {
            $matched = $fiscalYears->firstWhere('id', $fiscalYearId);

            if ($matched instanceof FiscalYear) {
                return $matched;
            }
        }

        return $fiscalYears->first();
    }

    private function escapeLikePattern(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
