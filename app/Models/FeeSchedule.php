<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\FeeScheduleComponentType;
use App\Enums\FeeScheduleKind;
use App\Support\Money\Money;
use Database\Factories\FeeScheduleFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property Money $nominal_total
 * @property array{ruleLabel: string|null, notes: string|null, exemptComponents: list<string>}|null $exemption_metadata
 */
class FeeSchedule extends Model
{
    /** @use HasFactory<FeeScheduleFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'description',
        'kind',
        'fiscal_year_id',
        'membership_classification_id',
        'nominal_total',
        'exemption_metadata',
        'is_active',
        'deactivated_at',
    ];

    protected $casts = [
        'kind' => FeeScheduleKind::class,
        'nominal_total' => MoneyCast::class,
        'exemption_metadata' => 'array',
        'is_active' => 'boolean',
        'deactivated_at' => 'datetime',
    ];

    /** @return BelongsTo<FiscalYear, $this> */
    public function fiscalYear(): BelongsTo
    {
        return $this->belongsTo(FiscalYear::class, 'fiscal_year_id');
    }

    /** @return BelongsTo<MembershipClassification, $this> */
    public function membershipClassification(): BelongsTo
    {
        return $this->belongsTo(MembershipClassification::class, 'membership_classification_id');
    }

    /** @return HasMany<FeeScheduleComponent, $this> */
    public function components(): HasMany
    {
        return $this->hasMany(FeeScheduleComponent::class, 'fee_schedule_id')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function containsAnnualDuesComponents(): bool
    {
        if ($this->relationLoaded('components')) {
            return $this->components->contains(
                static fn (FeeScheduleComponent $component): bool => $component->component_type->isAnnualDuesComponent(),
            );
        }

        return $this->components()
            ->whereIn(
                'component_type',
                array_map(
                    static fn (FeeScheduleComponentType $type): string => $type->value,
                    FeeScheduleComponentType::annualDuesCases(),
                ),
            )
            ->exists();
    }

    public function requiresFiscalYear(): bool
    {
        return $this->kind->requiresFiscalYear() || $this->containsAnnualDuesComponents();
    }

    public function requiresDesignationSensitiveCohortSafeguard(): bool
    {
        return $this->requiresFiscalYear();
    }

    /** @param Builder<self> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /** @param Builder<self> $query */
    public function scopeOrderedForCatalogue(Builder $query): void
    {
        $query
            ->orderByDesc('is_active')
            ->orderByRaw('LOWER(BTRIM(name))')
            ->orderBy('id');
    }

    /** @return Collection<int, self> */
    public static function selectableOptions(?string $connection = null): Collection
    {
        return self::on($connection)
            ->active()
            ->with(['fiscalYear', 'membershipClassification', 'components'])
            ->orderByRaw('LOWER(BTRIM(name))')
            ->orderBy('id')
            ->get();
    }
}
