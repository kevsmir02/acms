<?php

namespace App\Http\Controllers;

use App\Actions\Pma\LinkCogsControlNumberRequest;
use App\Enums\Permission;
use App\Http\Controllers\Concerns\ResolvesPmaRemittanceFiling;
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
    use ResolvesPmaRemittanceFiling;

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
            relationshipEvidenceSource: $request->relationshipEvidenceSource(),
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

        $filingModel->load([
            'recordedBy:id,email',
            'amendsFiling:id,report_reference,filing_kind',
        ]);
        $requestLinkModel->load([
            'request.filingLinks' => static function ($query): void {
                $query->with([
                    'filing:id,report_reference,filing_kind,evidence_mode',
                    'linkedBy:id,email',
                ])
                    ->orderBy('linked_at')
                    ->orderBy('id');
            },
            'linkedBy:id,email',
        ]);

        $presentedLink = PmaRemittanceFilingPresenter::cogsRequestLink($requestLinkModel);

        return Inertia::render('staff/pma/remittance-filings/cogs-requests/show', [
            'filing' => PmaRemittanceFilingPresenter::detail($filingModel),
            'requestLink' => $presentedLink,
            'allLinkedFilings' => $presentedLink['linkedFilings'],
        ]);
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
