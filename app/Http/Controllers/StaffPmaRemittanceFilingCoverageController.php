<?php

namespace App\Http\Controllers;

use App\Actions\Pma\RecordPmaRemittanceFilingCoverage;
use App\Enums\Permission;
use App\Enums\PmaRemittanceCoverageStatus;
use App\Http\Controllers\Concerns\ResolvesPmaRemittanceFiling;
use App\Http\Requests\StorePmaRemittanceFilingCoverageRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

class StaffPmaRemittanceFilingCoverageController
{
    use ResolvesPmaRemittanceFiling;

    public function store(
        StorePmaRemittanceFilingCoverageRequest $request,
        string $filing,
        RecordPmaRemittanceFilingCoverage $recordCoverage,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        $filingModel = $this->findFilingOrFail($filing);

        Gate::forUser($user)->authorize('recordCoverage', $filingModel);

        $result = $recordCoverage->execute(
            actor: $user,
            filing: $filingModel,
            obligationId: $request->obligationId(),
            confirmedPaymentId: $request->confirmedPaymentId(),
            reportedLineReference: $request->reportedLineReference(),
            reportedRemittanceAmount: $request->reportedRemittanceAmount(),
            adjustsCoverageId: $request->adjustsCoverageId(),
            coverageNotes: $request->coverageNotes(),
            idempotencyKey: $request->idempotencyKey(),
        );

        if ($result->wasReplay) {
            $statusMessage = 'Matching remittance coverage record was already recorded.';
        } elseif ($result->coverage->reconciliation_status === PmaRemittanceCoverageStatus::HeldForPmaFinance) {
            $statusMessage = 'Conflicting remittance row recorded and held for PMA/Finance review (GATE-04).';
        } else {
            $statusMessage = 'Covered member period and payment traced to filing.';
        }

        if (! $user->hasPermission(Permission::ViewPmaRemittanceFilings)) {
            return redirect()
                ->route($user->defaultHomeRouteName())
                ->with('status', $statusMessage);
        }

        return redirect()
            ->route('staff.pma.remittance-filings.show', ['filing' => $filingModel->id])
            ->with('status', $statusMessage);
    }
}
