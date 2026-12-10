<?php

namespace App\Http\Controllers;

use App\Http\Presenters\MemberPresenter;
use App\Models\Member;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class StaffMemberRosterController
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('viewAny', Member::class);

        $members = Member::query()
            ->select([
                'id',
                'first_name',
                'middle_name',
                'last_name',
                'pma_number',
                'membership_classification',
            ])
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->orderBy('middle_name')
            ->orderBy('id')
            ->get()
            ->map(static fn (Member $member): array => MemberPresenter::rosterRow($member))
            ->all();

        return Inertia::render('staff/members/index', [
            'members' => $members,
        ]);
    }

    public function show(Request $request, string $member): Response
    {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('viewAny', Member::class);

        $memberId = filter_var($member, FILTER_VALIDATE_INT);

        if ($memberId === false || $memberId <= 0) {
            abort(404);
        }

        $record = Member::query()
            ->select([
                'id',
                'first_name',
                'middle_name',
                'last_name',
                'pma_number',
                'prc_number',
                'contact_email',
                'phone',
                'mailing_address',
                'birth_date',
                'field_of_practice',
                'licence_expiry_date',
                'membership_classification',
                'historical_classification',
                'designations',
            ])
            ->findOrFail($memberId);

        Gate::forUser($user)->authorize('view', $record);

        return Inertia::render('staff/members/show', [
            'member' => MemberPresenter::staffDetail($record),
        ]);
    }
}
