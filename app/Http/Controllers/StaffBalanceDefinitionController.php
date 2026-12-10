<?php

namespace App\Http\Controllers;

use App\Actions\Finance\CreateBalanceDefinition;
use App\Actions\Finance\DeactivateBalanceDefinition;
use App\Actions\Finance\UpdateBalanceDefinition;
use App\Http\Presenters\BalanceDefinitionPresenter;
use App\Http\Requests\StoreBalanceDefinitionRequest;
use App\Http\Requests\UpdateBalanceDefinitionRequest;
use App\Models\BalanceDefinition;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class StaffBalanceDefinitionController
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('viewAny', BalanceDefinition::class);

        $balanceDefinitions = BalanceDefinition::query()
            ->orderedForCatalogue()
            ->get()
            ->map(static fn (BalanceDefinition $definition): array => BalanceDefinitionPresenter::row($definition))
            ->all();

        return Inertia::render('staff/finance/balance-definitions/index', [
            'balanceDefinitions' => $balanceDefinitions,
        ]);
    }

    public function store(
        StoreBalanceDefinitionRequest $request,
        CreateBalanceDefinition $createBalanceDefinition,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('create', BalanceDefinition::class);

        $created = $createBalanceDefinition->execute($request->balanceDefinitionAttributes());

        return redirect()
            ->route('staff.finance.balance-definitions.index')
            ->with('status', sprintf('Balance definition "%s" has been created.', $created->title));
    }

    public function update(
        UpdateBalanceDefinitionRequest $request,
        string $balanceDefinition,
        UpdateBalanceDefinition $updateBalanceDefinition,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('viewAny', BalanceDefinition::class);

        $record = $this->findBalanceDefinitionOrFail($balanceDefinition);

        Gate::forUser($user)->authorize('update', $record);

        $updated = $updateBalanceDefinition->execute($record, $request->balanceDefinitionAttributes());

        return redirect()
            ->route('staff.finance.balance-definitions.index')
            ->with('status', sprintf('Balance definition "%s" has been updated.', $updated->title));
    }

    public function deactivate(
        Request $request,
        string $balanceDefinition,
        DeactivateBalanceDefinition $deactivateBalanceDefinition,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('viewAny', BalanceDefinition::class);

        $record = $this->findBalanceDefinitionOrFail($balanceDefinition);

        Gate::forUser($user)->authorize('deactivate', $record);

        $deactivated = $deactivateBalanceDefinition->execute($record);

        return redirect()
            ->route('staff.finance.balance-definitions.index')
            ->with(
                'status',
                $deactivated
                    ? sprintf('Balance definition "%s" has been deactivated.', $record->title)
                    : sprintf('Balance definition "%s" is already inactive.', $record->title),
            );
    }

    private function findBalanceDefinitionOrFail(string $balanceDefinition): BalanceDefinition
    {
        $definitionId = filter_var($balanceDefinition, FILTER_VALIDATE_INT);

        if ($definitionId === false || $definitionId <= 0) {
            abort(404);
        }

        return BalanceDefinition::query()->findOrFail($definitionId);
    }
}
