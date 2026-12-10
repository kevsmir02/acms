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

    public function defaultHomeRouteName(): string
    {
        if ($this->member_id !== null) {
            return 'member.profile.show';
        }

        if ($this->hasPermission(Permission::BrowseRoster)) {
            return 'staff.members.index';
        }

        if ($this->hasPermission(Permission::ManageMembers)) {
            return 'staff.members.create';
        }

        if ($this->hasPermission(Permission::ManageClassifications)) {
            return 'staff.classifications.index';
        }

        if ($this->hasPermission(Permission::ManageFinanceSchedules)) {
            return 'staff.finance.fee-schedules.index';
        }

        if ($this->hasPermission(Permission::ManageFinanceAssessments)) {
            return 'staff.finance.assessments.index';
        }

        if ($this->hasPermission(Permission::VerifyPayments)) {
            return 'staff.finance.verifications.index';
        }

        if ($this->hasPermission(Permission::SubmitPaymentsOnBehalf)) {
            return 'staff.finance.payment-submissions.index';
        }

        if ($this->hasPermission(Permission::ViewFinancialReports)) {
            return 'staff.finance.reports.verified-collections';
        }

        if ($this->hasPermission(Permission::ViewMigrationReconciliation)) {
            return 'staff.migration.reconciliation.index';
        }

        return 'member.profile.show';
    }
}
