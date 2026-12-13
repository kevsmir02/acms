<?php

namespace App\Http\Controllers;

use App\Actions\Members\CreateMemberByStaff;
use App\Actions\Members\MemberAdministrationFailedException;
use App\Actions\Members\UpdateMemberByStaff;
use App\Enums\MemberAdminEventType;
use App\Enums\MemberStanding;
use App\Enums\Permission;
use App\Enums\SocietyDesignation;
use App\Http\Presenters\MemberPresenter;
use App\Http\Presenters\MembershipClassificationPresenter;
use App\Http\Requests\StoreMemberRequest;
use App\Http\Requests\UpdateMemberRequest;
use App\Models\Member;
use App\Models\MembershipClassification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class StaffMemberManagementController
{
    public function create(Request $request): Response
    {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('create', Member::class);

        $defaultClassification = MembershipClassification::activeDefault();
        $classifications = MembershipClassification::selectableOptions()
            ->map(static fn (MembershipClassification $classification): array => MembershipClassificationPresenter::option($classification))
            ->all();

        return Inertia::render('staff/members/create', [
            'defaultClassificationId' => (string) $defaultClassification->id,
            'classifications' => $classifications,
            'designations' => SocietyDesignation::values(),
        ]);
    }

    public function store(StoreMemberRequest $request, CreateMemberByStaff $createMember): RedirectResponse
    {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        try {
            $member = $createMember->execute(
                $user,
                $request->memberAttributes(),
                $request->externalApprovalReference(),
            );
        } catch (MemberAdministrationFailedException) {
            return redirect()
                ->route('staff.members.create')
                ->withErrors(['member' => 'We could not enroll the member right now. Please try again.']);
        }

        $targetRoute = $user->hasPermission(Permission::BrowseRoster)
            ? 'staff.members.show'
            : 'staff.members.edit';

        return redirect()
            ->route($targetRoute, ['member' => $member->id])
            ->with('status', 'Member record has been created.');
    }

    public function edit(Request $request, string $member): Response
    {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('update', Member::class);

        $record = $this->findMemberOrFail($member);

        Gate::forUser($user)->authorize('update', $record);

        $selectableClassifications = MembershipClassification::selectableOptions();

        if (
            $record->classification !== null
            && ! $record->classification->is_active
            && ! $selectableClassifications->contains('id', $record->classification->id)
        ) {
            $selectableClassifications->push($record->classification);
        }

        return Inertia::render('staff/members/edit', [
            'member' => MemberPresenter::staffEdit($record),
            'classifications' => $selectableClassifications
                ->map(static fn (MembershipClassification $classification): array => MembershipClassificationPresenter::option($classification))
                ->values()
                ->all(),
            'designations' => SocietyDesignation::values(),
            'standings' => MemberStanding::options(),
        ]);
    }

    public function update(
        UpdateMemberRequest $request,
        string $member,
        UpdateMemberByStaff $updateMember,
    ): RedirectResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        $record = $this->findMemberOrFail($member);

        Gate::forUser($user)->authorize('update', $record);

        try {
            $event = $updateMember->execute(
                $user,
                $record,
                $request->memberAttributes(),
                $request->externalApprovalReference(),
                $request->changeReason(),
                $request->isDisputed(),
            );
        } catch (MemberAdministrationFailedException) {
            return redirect()
                ->route('staff.members.edit', ['member' => $record->id])
                ->withErrors(['member' => 'We could not save member changes right now. Please try again.']);
        }

        $targetRoute = $user->hasPermission(Permission::BrowseRoster)
            ? 'staff.members.show'
            : 'staff.members.edit';

        $statusMessage = match (true) {
            $event === null => 'No member changes were recorded.',
            $event->event_type === MemberAdminEventType::MembershipClosed => 'Member record has been closed (deceased).',
            default => 'Member record has been updated.',
        };

        return redirect()
            ->route($targetRoute, ['member' => $record->id])
            ->with('status', $statusMessage);
    }

    private function findMemberOrFail(string $member): Member
    {
        $memberId = filter_var($member, FILTER_VALIDATE_INT);

        if ($memberId === false || $memberId <= 0) {
            abort(404);
        }

        return Member::query()
            ->with(['classification:id,name,is_active,is_default', 'closedBy:id,email'])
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
                'membership_classification_id',
                'membership_classification',
                'historical_classification',
                'designations',
                'standing',
                'closed_at',
                'closed_by_user_id',
                'closure_reason',
                'closure_approval_reference',
            ])
            ->findOrFail($memberId);
    }
}
