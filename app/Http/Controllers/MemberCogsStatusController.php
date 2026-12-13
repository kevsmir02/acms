<?php

namespace App\Http\Controllers;

use App\Enums\HistoricalCogsEvidenceClassification;
use App\Http\Presenters\CogsEligibilityPresenter;
use App\Http\Presenters\HistoricalCogsPresenter;
use App\Models\CogsCertificate;
use App\Models\FiscalYear;
use App\Models\HistoricalCogsRecord;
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

        $historicalMemberPortalApproved = config('acms.historical_cogs.member_portal_visibility_gate_06_approved') === true;
        $historicalCertificates = [];
        $historicalVisibilityHoldNotice = HistoricalCogsPresenter::MEMBER_PORTAL_GATE_06_HOLD_NOTICE;

        if ($historicalMemberPortalApproved) {
            $historicalVisibilityHoldNotice = null;
            $historicalCertificates = HistoricalCogsRecord::query()
                ->with('fiscalYear:id,label')
                ->where('member_id', $member->id)
                ->where('evidence_classification', HistoricalCogsEvidenceClassification::IssuedOriginal->value)
                ->where('is_held', false)
                ->whereNotNull('artifact_disk')
                ->whereNotNull('artifact_storage_key')
                ->whereNotNull('artifact_sha256')
                ->orderByDesc('issued_date')
                ->orderByDesc('id')
                ->get()
                ->filter(static fn (HistoricalCogsRecord $record): bool => Gate::forUser($user)->allows('download', $record))
                ->map(static fn (HistoricalCogsRecord $record): array => [
                    'id' => (string) $record->id,
                    'controlNumberLiteral' => $record->control_number_literal,
                    'coveredPeriodLabel' => $record->covered_period_label,
                    'fiscalYearLabel' => $record->fiscalYear?->label,
                    'issuedDate' => $record->issued_date?->toDateString(),
                    'issuedDateUnknown' => $record->issued_date_unknown,
                    'originalFilename' => $record->artifact_original_filename,
                    'downloadUrl' => route('historical-cogs.download', ['historicalRecord' => $record->id]),
                ])
                ->values()
                ->all();
        }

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
            'historicalVisibilityHoldNotice' => $historicalVisibilityHoldNotice,
            'historicalCertificates' => $historicalCertificates,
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
