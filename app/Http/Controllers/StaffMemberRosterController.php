<?php

namespace App\Http\Controllers;

use App\Enums\ObligationProvenanceSource;
use App\Enums\Permission;
use App\Enums\SocietyDesignation;
use App\Http\Presenters\AccountActivationPresenter;
use App\Http\Presenters\BalanceDefinitionPresenter;
use App\Http\Presenters\FeeSchedulePresenter;
use App\Http\Presenters\MemberPresenter;
use App\Http\Presenters\MembershipClassificationPresenter;
use App\Http\Presenters\ObligationPresenter;
use App\Models\BalanceDefinition;
use App\Models\FeeSchedule;
use App\Models\Member;
use App\Models\MembershipClassification;
use App\Models\Obligation;
use App\Support\Accounts\AccountActivationGateGuard;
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
                'standing',
                'designations',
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

        $paginator = $query
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->orderBy('middle_name')
            ->orderBy('id')
            ->paginate(25)
            ->withQueryString();

        $members = $paginator->getCollection()
            ->map(static fn (Member $member): array => MemberPresenter::rosterRow($member))
            ->values()
            ->all();

        $links = $paginator->linkCollection()
            ->map(static fn (array $link): array => [
                'url' => is_string($link['url'] ?? null) ? $link['url'] : null,
                'label' => is_string($link['label'] ?? null) ? $link['label'] : '',
                'active' => (bool) ($link['active'] ?? false),
            ])
            ->values()
            ->all();

        $classificationOptions = MembershipClassification::filterOptions()
            ->map(static fn (MembershipClassification $classification): array => MembershipClassificationPresenter::option($classification))
            ->all();

        return Inertia::render('staff/members/index', [
            'members' => $members,
            'pagination' => [
                'currentPage' => $paginator->currentPage(),
                'lastPage' => $paginator->lastPage(),
                'perPage' => $paginator->perPage(),
                'total' => $paginator->total(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
                'prevPageUrl' => $paginator->previousPageUrl(),
                'nextPageUrl' => $paginator->nextPageUrl(),
                'links' => $links,
            ],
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
        AccountActivationGateGuard $accountActivationGateGuard,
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

        $accountActivation = $user->hasPermission(Permission::ProvisionAccounts)
            ? AccountActivationPresenter::staffMemberState($record, $accountActivationGateGuard, $request)
            : null;

        $obligations = $record->obligations()
            ->with([
                'member.classification:id,name',
                'fiscalYear:id,label',
                'balanceDefinition:id,title',
                'assignedBy:id,email',
                'events.actor:id,email',
            ])
            ->orderByDesc('needs_review')
            ->orderByRaw('assigned_at DESC NULLS LAST')
            ->orderByDesc('id')
            ->get()
            ->map(static fn (Obligation $obligation): array => ObligationPresenter::row($obligation))
            ->all();

        $obligationManagement = $user->hasPermission(Permission::ManageFinanceAssessments)
            ? [
                'feeScheduleOptions' => FeeSchedule::selectableOptions()
                    ->map(static fn (FeeSchedule $schedule): array => FeeSchedulePresenter::row($schedule))
                    ->all(),
                'balanceDefinitionOptions' => BalanceDefinition::selectableOptions()
                    ->map(static fn (BalanceDefinition $definition): array => BalanceDefinitionPresenter::row($definition))
                    ->all(),
                'provenanceSources' => array_map(
                    static fn (ObligationProvenanceSource $source): array => [
                        'value' => $source->value,
                        'label' => $source->label(),
                    ],
                    ObligationProvenanceSource::cases(),
                ),
            ]
            : null;

        $rosterReturnQuery = $this->resolveRosterReturnQuery($request);

        return Inertia::render('staff/members/show', [
            'member' => MemberPresenter::staffDetail($record),
            'accountProvisioning' => $accountProvisioning,
            'accountActivation' => $accountActivation,
            'obligations' => $obligations,
            'obligationManagement' => $obligationManagement,
            'rosterReturnQuery' => $rosterReturnQuery,
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function resolveRosterReturnQuery(Request $request): array
    {
        $query = [];

        $rawSearch = $request->query('search');

        if (is_string($rawSearch) && trim($rawSearch) !== '') {
            $query['search'] = mb_substr(trim($rawSearch), 0, 128);
        }

        $rawClassification = $request->query('classification');
        $classificationId = is_string($rawClassification)
            ? filter_var($rawClassification, FILTER_VALIDATE_INT)
            : false;

        if ($classificationId !== false && $classificationId > 0) {
            $query['classification'] = (string) $classificationId;
        }

        $rawDesignation = $request->query('designation');

        if (is_string($rawDesignation) && trim($rawDesignation) !== '') {
            $query['designation'] = mb_substr(trim($rawDesignation), 0, 128);
        }

        $rawPage = $request->query('page');
        $page = is_string($rawPage) ? filter_var($rawPage, FILTER_VALIDATE_INT) : false;

        if ($page !== false && $page > 1) {
            $query['page'] = (string) $page;
        }

        return $query;
    }

    private function escapeLikePattern(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
