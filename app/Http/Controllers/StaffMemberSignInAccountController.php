<?php

namespace App\Http\Controllers;

use App\Actions\Members\ProvisionSyntheticSignInAccount;
use App\Enums\Permission;
use App\Http\Requests\StoreMemberSignInAccountRequest;
use App\Models\Member;
use App\Support\SyntheticFixtures\SyntheticAccountProvisioningGuard;
use App\Support\SyntheticFixtures\SyntheticAccountProvisioningGuardException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

class StaffMemberSignInAccountController
{
    public function store(
        StoreMemberSignInAccountRequest $request,
        string $member,
        SyntheticAccountProvisioningGuard $guard,
        ProvisionSyntheticSignInAccount $provisionAccount,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('provisionSignInAccount', Member::class);

        try {
            $guard->assertAllowed();
        } catch (SyntheticAccountProvisioningGuardException) {
            abort(403);
        }

        $memberId = filter_var($member, FILTER_VALIDATE_INT);

        if ($memberId === false || $memberId <= 0) {
            abort(404);
        }

        $record = Member::query()->findOrFail($memberId);

        Gate::forUser($user)->authorize('provisionSignInAccount', $record);

        /** @var array{email: string, password: string} $validated */
        $validated = $request->validated();

        $provisionAccount->execute($user, $record, $validated['email'], $validated['password']);

        if ($user->hasPermission(Permission::BrowseRoster)) {
            return redirect()
                ->route('staff.members.show', ['member' => $record->id])
                ->with('status', 'Synthetic Sign-in account has been linked to this member.');
        }

        if ($user->hasPermission(Permission::ManageMembers)) {
            return redirect()
                ->route('staff.members.edit', ['member' => $record->id])
                ->with('status', 'Synthetic Sign-in account has been linked to this member.');
        }

        return redirect()
            ->route('home')
            ->with('status', 'Synthetic Sign-in account has been linked to this member.');
    }
}
