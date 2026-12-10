<?php

namespace App\Http\Controllers;

use App\Actions\Classifications\CreateMembershipClassification;
use App\Actions\Classifications\DeactivateMembershipClassification;
use App\Actions\Classifications\UpdateMembershipClassification;
use App\Http\Presenters\MembershipClassificationPresenter;
use App\Http\Requests\StoreMembershipClassificationRequest;
use App\Http\Requests\UpdateMembershipClassificationRequest;
use App\Models\MembershipClassification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class StaffMembershipClassificationController
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('viewAny', MembershipClassification::class);

        $classifications = MembershipClassification::query()
            ->withCount('members')
            ->orderedForCatalogue()
            ->get()
            ->map(static fn (MembershipClassification $classification): array => MembershipClassificationPresenter::catalogueRow($classification))
            ->all();

        return Inertia::render('staff/classifications/index', [
            'classifications' => $classifications,
        ]);
    }

    public function store(
        StoreMembershipClassificationRequest $request,
        CreateMembershipClassification $createClassification,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('create', MembershipClassification::class);

        $created = $createClassification->execute($request->classificationAttributes());

        return redirect()
            ->route('staff.classifications.index')
            ->with('status', sprintf('Classification "%s" has been created.', $created->name));
    }

    public function update(
        UpdateMembershipClassificationRequest $request,
        string $classification,
        UpdateMembershipClassification $updateClassification,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('viewAny', MembershipClassification::class);

        $record = $this->findClassificationOrFail($classification);

        Gate::forUser($user)->authorize('update', $record);

        $updated = $updateClassification->execute($record, $request->classificationAttributes());

        return redirect()
            ->route('staff.classifications.index')
            ->with('status', sprintf('Classification "%s" has been updated.', $updated->name));
    }

    public function deactivate(
        Request $request,
        string $classification,
        DeactivateMembershipClassification $deactivateClassification,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('viewAny', MembershipClassification::class);

        $record = $this->findClassificationOrFail($classification);

        Gate::forUser($user)->authorize('deactivate', $record);

        $deactivated = $deactivateClassification->execute($record);

        return redirect()
            ->route('staff.classifications.index')
            ->with(
                'status',
                $deactivated
                    ? sprintf('Classification "%s" has been deactivated.', $record->name)
                    : sprintf('Classification "%s" is already inactive.', $record->name),
            );
    }

    private function findClassificationOrFail(string $classification): MembershipClassification
    {
        $classificationId = filter_var($classification, FILTER_VALIDATE_INT);

        if ($classificationId === false || $classificationId <= 0) {
            abort(404);
        }

        return MembershipClassification::query()->findOrFail($classificationId);
    }
}
