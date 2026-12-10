<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Enums\SocietyDesignation;
use App\Http\Presenters\MemberPresenter;
use App\Http\Presenters\MembershipClassificationPresenter;
use App\Models\Member;
use App\Models\MembershipClassification;
use App\Support\SyntheticFixtures\SyntheticAccountProvisioningGuard;
use Illuminate\Database\Eloquent\Builder;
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

        $rawSearch = $request->query('search');
        $search = is_string($rawSearch) ? mb_substr(trim($rawSearch), 0, 128) : '';

        $rawClassification = $request->query('classification');
        $classificationId = is_string($rawClassification)
            ? filter_var($rawClassification, FILTER_VALIDATE_INT)
            : false;
        $selectedClassificationId = $classificationId !== false && $classificationId > 0
            ? $classificationId
            : null;

        $rawDesignation = $request->query('designation');
        $designation = is_string($rawDesignation) && trim($rawDesignation) !== ''
            ? mb_substr(trim($rawDesignation), 0, 128)
            : null;

        $query = Member::query()
            ->with('classification:id,name')
            ->select([
                'id',
                'first_name',
                'middle_name',
                'last_name',
                'pma_number',
                'membership_classification_id',
                'membership_classification',
            ]);

        if ($search !== '') {
            $pattern = '%'.$this->escapeLikePattern($search).'%';

            $query->where(static function (Builder $builder) use ($pattern): void {
                $builder
                    ->whereRaw("first_name ILIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("middle_name ILIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("last_name ILIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("CONCAT_WS(' ', first_name, NULLIF(middle_name, ''), last_name) ILIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("CONCAT_WS(' ', first_name, last_name) ILIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("CONCAT_WS(', ', last_name, CONCAT_WS(' ', first_name, NULLIF(middle_name, ''))) ILIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("pma_number ILIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("prc_number ILIKE ? ESCAPE '\\'", [$pattern]);
            });
        }

        if ($selectedClassificationId !== null) {
            $query->where('membership_classification_id', $selectedClassificationId);
        }

        if ($designation !== null) {
            $query->whereRaw(
                'designations @> ?::jsonb',
                [json_encode([$designation], JSON_THROW_ON_ERROR)],
            );
        }

        $members = $query
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->orderBy('middle_name')
            ->orderBy('id')
            ->get()
            ->map(static fn (Member $member): array => MemberPresenter::rosterRow($member))
            ->all();

        $classificationOptions = MembershipClassification::filterOptions()
            ->map(static fn (MembershipClassification $classification): array => MembershipClassificationPresenter::option($classification))
            ->all();

        return Inertia::render('staff/members/index', [
            'members' => $members,
            'filters' => [
                'search' => $search,
                'classification' => $selectedClassificationId !== null ? (string) $selectedClassificationId : null,
                'designation' => $designation,
            ],
            'filterOptions' => [
                'classifications' => $classificationOptions,
                'designations' => SocietyDesignation::values(),
            ],
        ]);
    }

    public function show(
        Request $request,
        string $member,
        SyntheticAccountProvisioningGuard $accountProvisioningGuard,
    ): Response {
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
            ->with('classification:id,name')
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
            ])
            ->findOrFail($memberId);

        Gate::forUser($user)->authorize('view', $record);

        $accountProvisioning = $user->hasPermission(Permission::ProvisionAccounts)
            ? [
                'enabled' => $accountProvisioningGuard->isAllowed(),
                'hasSignInAccount' => $record->signInAccount()->exists(),
            ]
            : null;

        return Inertia::render('staff/members/show', [
            'member' => MemberPresenter::staffDetail($record),
            'accountProvisioning' => $accountProvisioning,
        ]);
    }

    private function escapeLikePattern(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
