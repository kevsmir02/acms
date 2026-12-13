<?php

namespace App\Http\Controllers;

use App\Http\Presenters\CogsEligibilityPresenter;
use App\Http\Presenters\HistoricalCogsPresenter;
use App\Models\CogsCertificate;
use App\Models\FiscalYear;
use App\Models\Member;
use App\Queries\Certificates\EvaluateCogsEligibility;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class MemberCogsStatusController
{
    public function show(
        Request $request,
        EvaluateCogsEligibility $evaluator,
    ): Response {
        $user = $request->user();
        $member = $user?->member;

        if ($user === null || ! $member instanceof Member) {
            abort(403);
        }

        Gate::forUser($user)->authorize('viewOwnCogsStatus', $member);

        $member->loadMissing('classification:id,name');

        $fiscalYears = FiscalYear::selectableOptions();
        $selectedFiscalYear = $this->resolveSelectedFiscalYear($request, $fiscalYears);

        $certificate = $selectedFiscalYear !== null
            ? CogsCertificate::query()
                ->with(['release', 'disposition'])
                ->where('member_id', $member->id)
                ->where('fiscal_year_id', $selectedFiscalYear->id)
                ->orderByDesc('version_number')
                ->orderByDesc('id')
                ->first()
            : null;

        $evaluation = $selectedFiscalYear !== null
            ? CogsEligibilityPresenter::memberEvaluation(
                $evaluator->evaluate($member, $selectedFiscalYear),
                $certificate,
            )
            : null;

        return Inertia::render('member/cogs-status', [
            'member' => [
                'id' => (string) $member->id,
                'fullName' => $member->fullName(),
                'membershipClassification' => $member->membershipClassificationLabel(),
                'standing' => $member->standing->value,
                'standingLabel' => $member->standing->label(),
            ],
            'fiscalYearOptions' => $fiscalYears
                ->map(static fn (FiscalYear $fy): array => CogsEligibilityPresenter::fiscalYearOption($fy))
                ->values()
                ->all(),
            'selectedFiscalYear' => $selectedFiscalYear !== null
                ? CogsEligibilityPresenter::fiscalYearOption($selectedFiscalYear)
                : null,
            'evaluation' => $evaluation,
            'historicalVisibilityHoldNotice' => HistoricalCogsPresenter::MEMBER_PORTAL_GATE_06_HOLD_NOTICE,
        ]);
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
}
