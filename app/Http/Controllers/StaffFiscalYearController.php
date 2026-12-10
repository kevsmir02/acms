<?php

namespace App\Http\Controllers;

use App\Actions\Finance\CreateFiscalYear;
use App\Http\Presenters\FiscalYearPresenter;
use App\Http\Requests\StoreFiscalYearRequest;
use App\Models\FiscalYear;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class StaffFiscalYearController
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('viewAny', FiscalYear::class);

        $fiscalYears = FiscalYear::query()
            ->withCount('feeSchedules')
            ->orderedLatestFirst()
            ->get()
            ->map(static fn (FiscalYear $fiscalYear): array => FiscalYearPresenter::row($fiscalYear))
            ->all();

        return Inertia::render('staff/finance/fiscal-years/index', [
            'fiscalYears' => $fiscalYears,
        ]);
    }

    public function store(
        StoreFiscalYearRequest $request,
        CreateFiscalYear $createFiscalYear,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('create', FiscalYear::class);

        $created = $createFiscalYear->execute($request->fiscalYearAttributes());

        return redirect()
            ->route('staff.finance.fiscal-years.index')
            ->with('status', sprintf('Fiscal year "%s" has been created.', $created->label));
    }
}
