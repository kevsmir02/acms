<?php

namespace App\Http\Controllers;

use App\Actions\Finance\CreateFeeSchedule;
use App\Actions\Finance\DeactivateFeeSchedule;
use App\Actions\Finance\UpdateFeeSchedule;
use App\Http\Presenters\FeeSchedulePresenter;
use App\Http\Presenters\FiscalYearPresenter;
use App\Http\Presenters\MembershipClassificationPresenter;
use App\Http\Requests\StoreFeeScheduleRequest;
use App\Http\Requests\UpdateFeeScheduleRequest;
use App\Models\FeeSchedule;
use App\Models\FiscalYear;
use App\Models\MembershipClassification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class StaffFeeScheduleController
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('viewAny', FeeSchedule::class);

        $feeSchedules = FeeSchedule::query()
            ->with(['fiscalYear', 'membershipClassification', 'components'])
            ->orderedForCatalogue()
            ->get()
            ->map(static fn (FeeSchedule $schedule): array => FeeSchedulePresenter::row($schedule))
            ->all();

        $fiscalYearOptions = FiscalYear::selectableOptions()
            ->map(static fn (FiscalYear $fiscalYear): array => FiscalYearPresenter::option($fiscalYear))
            ->all();

        $classificationOptions = MembershipClassification::selectableOptions()
            ->map(static fn (MembershipClassification $classification): array => MembershipClassificationPresenter::option($classification))
            ->all();

        return Inertia::render('staff/finance/fee-schedules/index', [
            'feeSchedules' => $feeSchedules,
            'fiscalYearOptions' => $fiscalYearOptions,
            'classificationOptions' => $classificationOptions,
        ]);
    }

    public function store(
        StoreFeeScheduleRequest $request,
        CreateFeeSchedule $createFeeSchedule,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('create', FeeSchedule::class);

        $created = $createFeeSchedule->execute($request->feeScheduleAttributes());

        return redirect()
            ->route('staff.finance.fee-schedules.index')
            ->with('status', sprintf('Fee schedule "%s" has been created.', $created->name));
    }

    public function update(
        UpdateFeeScheduleRequest $request,
        string $feeSchedule,
        UpdateFeeSchedule $updateFeeSchedule,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('viewAny', FeeSchedule::class);

        $record = $this->findFeeScheduleOrFail($feeSchedule);

        Gate::forUser($user)->authorize('update', $record);

        $updated = $updateFeeSchedule->execute($record, $request->feeScheduleAttributes());

        return redirect()
            ->route('staff.finance.fee-schedules.index')
            ->with('status', sprintf('Fee schedule "%s" has been updated.', $updated->name));
    }

    public function deactivate(
        Request $request,
        string $feeSchedule,
        DeactivateFeeSchedule $deactivateFeeSchedule,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('viewAny', FeeSchedule::class);

        $record = $this->findFeeScheduleOrFail($feeSchedule);

        Gate::forUser($user)->authorize('deactivate', $record);

        $deactivated = $deactivateFeeSchedule->execute($record);

        return redirect()
            ->route('staff.finance.fee-schedules.index')
            ->with(
                'status',
                $deactivated
                    ? sprintf('Fee schedule "%s" has been deactivated.', $record->name)
                    : sprintf('Fee schedule "%s" is already inactive.', $record->name),
            );
    }

    private function findFeeScheduleOrFail(string $feeSchedule): FeeSchedule
    {
        $scheduleId = filter_var($feeSchedule, FILTER_VALIDATE_INT);

        if ($scheduleId === false || $scheduleId <= 0) {
            abort(404);
        }

        return FeeSchedule::query()->findOrFail($scheduleId);
    }
}
