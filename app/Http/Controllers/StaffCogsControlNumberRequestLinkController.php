<?php

namespace App\Http\Controllers;

use App\Actions\Pma\LinkCogsControlNumberRequest;
use App\Enums\Permission;
use App\Http\Presenters\PmaRemittanceFilingPresenter;
use App\Http\Requests\StoreCogsControlNumberRequestLinkRequest;
use App\Models\CogsControlNumberRequestLink;
use App\Models\PmaRemittanceFiling;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class StaffCogsControlNumberRequestLinkController
{
    public function store(
        StoreCogsControlNumberRequestLinkRequest $request,
        string $filing,
        LinkCogsControlNumberRequest $linkRequest,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        $filingModel = $this->findFilingOrFail($filing);

        Gate::forUser($user)->authorize('linkRequest', $filingModel);

        $result = $linkRequest->execute(
            actor: $user,
            filing: $filingModel,
            requestReference: $request->requestReference(),
            relationshipEvidenceBasis: $request->relationshipEvidenceBasis(),
            externalCustodyReference: $request->externalCustodyReference(),
            relationshipConfirmed: $request->relationshipConfirmed(),
            idempotencyKey: $request->idempotencyKey(),
        );

        $statusMessage = $result->wasReplay
            ? 'Matching COGS control-number request link was already recorded.'
            : 'COGS control-number request linked to filing.';

        if (! $user->hasPermission(Permission::ViewPmaRemittanceFilings)) {
            return redirect()
                ->route($user->defaultHomeRouteName())
                ->with('status', $statusMessage);
        }

        return redirect()
            ->route('staff.pma.remittance-filings.show', ['filing' => $filingModel->id])
            ->with('status', $statusMessage);
    }

    public function show(
        Request $request,
        string $filing,
        string $requestLink,
    ): Response {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('viewAny', CogsControlNumberRequestLink::class);

        $filingModel = $this->findFilingOrFail($filing);
        $requestLinkModel = $this->findRequestLinkForFilingOrFail($filingModel, $requestLink);

        Gate::forUser($user)->authorize('view', $requestLinkModel);

        $filingModel->load('recordedBy:id,email');
        $requestLinkModel->load('linkedBy:id,email');

        return Inertia::render('staff/pma/remittance-filings/cogs-requests/show', [
            'filing' => PmaRemittanceFilingPresenter::detail($filingModel),
            'requestLink' => PmaRemittanceFilingPresenter::cogsRequestLink($requestLinkModel),
        ]);
    }

    private function findFilingOrFail(string $filing): PmaRemittanceFiling
    {
        $filingId = filter_var($filing, FILTER_VALIDATE_INT);

        if ($filingId === false || $filingId <= 0) {
            abort(404);
        }

        return PmaRemittanceFiling::query()->findOrFail($filingId);
    }

    private function findRequestLinkForFilingOrFail(
        PmaRemittanceFiling $filing,
        string $requestLink,
    ): CogsControlNumberRequestLink {
        $requestLinkId = filter_var($requestLink, FILTER_VALIDATE_INT);

        if ($requestLinkId === false || $requestLinkId <= 0) {
            abort(404);
        }

        return CogsControlNumberRequestLink::query()
            ->where('pma_remittance_filing_id', $filing->id)
            ->findOrFail($requestLinkId);
    }
}
