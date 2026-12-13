<?php

namespace App\Models;

use App\Enums\Permission;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use Notifiable;

    protected $fillable = [
        'email',
        'password',
        'email_verified_at',
        'activated_at',
        'member_id',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'activated_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /** @return BelongsTo<Member, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'member_id');
    }

    /** @return HasMany<UserPermission, $this> */
    public function permissions(): HasMany
    {
        return $this->hasMany(UserPermission::class, 'user_id');
    }

    public function isActivated(): bool
    {
        return $this->activated_at !== null;
    }

    public function hasPermission(Permission $permission): bool
    {
        return $this->permissions()
            ->where('permission', $permission->value)
            ->exists();
    }

    public function grantPermission(Permission $permission): void
    {
        $this->permissions()->firstOrCreate(
            ['permission' => $permission->value],
            ['granted_at' => now()],
        );
    }

    public function hasAnyStaffPermission(): bool
    {
        return $this->permissions()
            ->whereIn(
                'permission',
                array_map(
                    static fn (Permission $permission): string => $permission->value,
                    Permission::cases(),
                ),
            )
            ->exists();
    }

    public function permittedHomeRouteName(): ?string
    {
        return $this->permittedHomeDestination()['route'] ?? null;
    }

    public function permittedHomeLabel(): ?string
    {
        return $this->permittedHomeDestination()['label'] ?? null;
    }

    public function defaultHomeRouteName(): string
    {
        return $this->permittedHomeRouteName() ?? 'member.profile.show';
    }

    /**
     * @return array{route: string, label: string}|null
     */
    private function permittedHomeDestination(): ?array
    {
        $grantedPermissions = array_map(
            static fn (Permission|string $permission): string => $permission instanceof Permission
                ? $permission->value
                : $permission,
            $this->permissions()->pluck('permission')->all(),
        );

        $staffPrecedence = [
            [Permission::BrowseRoster->value, 'staff.members.index', 'Members'],
            [Permission::ManageMembers->value, 'staff.members.create', 'Enroll Member'],
            [Permission::ManageClassifications->value, 'staff.classifications.index', 'Classifications'],
            [Permission::ManageFinanceSchedules->value, 'staff.finance.fee-schedules.index', 'Finance Setup'],
            [Permission::ManageFinanceAssessments->value, 'staff.finance.assessments.index', 'Assessments & Balances'],
            [Permission::VerifyPayments->value, 'staff.finance.verifications.index', 'Payment Verification'],
            [Permission::CorrectPaidAllocations->value, 'staff.finance.verifications.index', 'Payment Verification'],
            [Permission::SubmitPaymentsOnBehalf->value, 'staff.finance.payment-submissions.index', 'Payment Entry'],
            [Permission::ViewFinancialReports->value, 'staff.finance.reports.verified-collections', 'Financial Reports'],
            [Permission::ViewMigrationReconciliation->value, 'staff.migration.reconciliation.index', 'Migration Reconciliation'],
            [Permission::ViewPmaRemittanceFilings->value, 'staff.pma.remittance-filings.index', 'PMA Filings'],
            [Permission::RecordPmaRemittanceFilings->value, 'staff.pma.remittance-filings.create', 'Record PMA Filing'],
            [Permission::ViewCogsCertificates->value, 'staff.cogs.certificates.index', 'COGS Certificates'],
            [Permission::IssueCogsCertificates->value, 'staff.cogs.certificates.create', 'Issue COGS'],
            [Permission::ViewReturnedControlNumbers->value, 'staff.pma.returned-controls.index', 'Returned Controls'],
            [Permission::RecordReturnedControlNumbers->value, 'staff.pma.returned-controls.create', 'Record Returned Control'],
            [Permission::ViewCogsEligibility->value, 'staff.cogs.eligibility.index', 'COGS Eligibility'],
            [Permission::ViewElections->value, 'staff.elections.index', 'Elections'],
            [Permission::ManageElectionSetup->value, 'staff.elections.index', 'Elections'],
            [Permission::ManageElectionVoterRoll->value, 'staff.elections.index', 'Elections'],
            [Permission::ViewElectionParticipation->value, 'staff.elections.index', 'Elections'],
            [Permission::ViewElectionCounts->value, 'staff.elections.index', 'Elections'],
            [Permission::ViewElectionInterimCounts->value, 'staff.elections.index', 'Elections'],
            [Permission::CertifyElectionResults->value, 'staff.elections.index', 'Elections'],
            [Permission::ViewElectionArchives->value, 'staff.elections.archives.index', 'Election Archives'],
        ];

        foreach ($staffPrecedence as [$permissionValue, $routeName, $label]) {
            if (in_array($permissionValue, $grantedPermissions, true)) {
                return [
                    'route' => $routeName,
                    'label' => $label,
                ];
            }
        }

        if ($this->member_id !== null) {
            return [
                'route' => 'member.profile.show',
                'label' => 'My Profile',
            ];
        }

        return null;
    }
}
