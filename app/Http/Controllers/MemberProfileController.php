<?php

namespace App\Http\Controllers;

use App\Actions\Members\UpdateOwnMemberProfile;
use App\Http\Presenters\MemberPresenter;
use App\Http\Requests\UpdateOwnMemberProfileRequest;
use App\Models\Member;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class MemberProfileController
{
    public function show(Request $request): Response
    {
        $user = $request->user();
        $member = $user?->member;

        if ($user === null || ! $member instanceof Member) {
            abort(403);
        }

        Gate::forUser($user)->authorize('viewOwnProfile', $member);

        $member->loadMissing('classification:id,name');

        return Inertia::render('member/profile', [
            'member' => MemberPresenter::profile($member),
        ]);
    }

    public function update(
        UpdateOwnMemberProfileRequest $request,
        UpdateOwnMemberProfile $updateOwnMemberProfile,
    ): RedirectResponse {
        $user = $request->user();
        $member = $user?->member;

        if ($user === null || ! $member instanceof Member) {
            abort(403);
        }

        Gate::forUser($user)->authorize('updateOwnProfile', $member);

        $event = $updateOwnMemberProfile->execute(
            $user,
            $member,
            $request->editableAttributes(),
        );

        return redirect()
            ->route('member.profile.show')
            ->with(
                'status',
                $event !== null
                    ? 'Your profile has been updated.'
                    : 'No profile changes were needed.',
            );
    }
}
