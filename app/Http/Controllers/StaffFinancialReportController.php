<?php

namespace App\Http\Controllers;

use App\Http\Requests\MonthlyFinancialReportRequest;
use App\Http\Requests\MonthlyOutstandingReportRequest;
use App\Queries\Finance\MonthlyOutstandingObligationsQuery;
use App\Queries\Finance\MonthlyRecordedFeeActivityQuery;
use App\Queries\Finance\MonthlyVerifiedCollectionsQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class StaffFinancialReportController
{
    public function index(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('viewFinancialReports');

        $query = [];
        $month = $request->query('month');

        if (is_string($month) && trim($month) !== '') {
            $query['month'] = trim($month);
        }

        return redirect()->route('staff.finance.reports.verified-collections', $query);
    }

    public function recordedActivity(
        MonthlyFinancialReportRequest $request,
        MonthlyRecordedFeeActivityQuery $query,
    ): Response {
        return Inertia::render(
            'staff/finance/reports/recorded-activity',
            $query->execute($request->reportMonth()),
        );
    }

    public function verifiedCollections(
        MonthlyFinancialReportRequest $request,
        MonthlyVerifiedCollectionsQuery $query,
    ): Response {
        return Inertia::render(
            'staff/finance/reports/verified-collections',
            $query->execute($request->reportMonth()),
        );
    }

    public function outstanding(
        MonthlyOutstandingReportRequest $request,
        MonthlyOutstandingObligationsQuery $query,
    ): Response {
        return Inertia::render(
            'staff/finance/reports/outstanding',
            $query->execute($request->reportMonth(), $request->statusFilter()),
        );
    }
}
