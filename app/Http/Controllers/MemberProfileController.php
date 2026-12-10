<?php

namespace App\Http\Controllers;

use App\Actions\Members\UpdateOwnMemberProfile;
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

        return Inertia::render('member/profile', [
            'member' => [
                'id' => (string) $member->id,
                'firstName' => $member->first_name,
                'middleName' => $member->middle_name,
                'lastName' => $member->last_name,
                'fullName' => $member->fullName(),
                'pmaNumber' => $member->pma_number,
                'prcNumber' => $member->prc_number,
                'contactEmail' => $member->contact_email,
                'phone' => $member->phone,
                'mailingAddress' => $member->mailing_address,
                'birthDate' => $member->birth_date?->format('Y-m-d'),
                'fieldOfPractice' => $member->field_of_practice,
                'licenceExpiryDate' => $member->licence_expiry_date?->format('Y-m-d'),
                'membershipClassification' => $member->membership_classification,
                'historicalClassification' => $member->historical_classification,
                'designations' => array_values(array_filter(
                    $member->designations ?? [],
                    static fn (mixed $item): bool => is_string($item),
                )),
            ],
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
