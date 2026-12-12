<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\FeeScheduleComponentType;
use App\Enums\FeeScheduleKind;
use App\Enums\SocietyDesignation;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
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
 * @property CarbonImmutable|null $effective_from
 * @property CarbonImmutable|null $effective_until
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
        'target_designation',
        'nominal_total',
        'exemption_metadata',
        'effective_from',
        'effective_until',
        'evidence_reference',
        'is_active',
        'deactivated_at',
    ];

    protected $casts = [
        'kind' => FeeScheduleKind::class,
        'nominal_total' => MoneyCast::class,
        'exemption_metadata' => 'array',
        'effective_from' => 'immutable_date',
        'effective_until' => 'immutable_date',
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

    public function targetDesignationEnum(): ?SocietyDesignation
    {
        if (! is_string($this->target_designation) || trim($this->target_designation) === '') {
            return null;
        }

        return SocietyDesignation::tryFrom($this->target_designation);
    }

    public function effectiveWindowViolationMessage(string $manilaDate): ?string
    {
        if ($this->effective_from !== null && $manilaDate < $this->effective_from->toDateString()) {
            return sprintf(
                'Fee schedule "%s" is not effective until %s (current Asia/Manila date: %s).',
                $this->name,
                $this->effective_from->toDateString(),
                $manilaDate,
            );
        }

        if ($this->effective_until !== null && $manilaDate > $this->effective_until->toDateString()) {
            return sprintf(
                'Fee schedule "%s" expired on %s and cannot be assigned on %s (Asia/Manila).',
                $this->name,
                $this->effective_until->toDateString(),
                $manilaDate,
            );
        }

        return null;
    }

    public function hasDocumentedExemptionBasis(): bool
    {
        $metadata = $this->exemption_metadata;

        if (! is_array($metadata)) {
            return false;
        }

        $ruleLabel = $metadata['ruleLabel'] ?? null;

        if (is_string($ruleLabel) && trim($ruleLabel) !== '') {
            return true;
        }

        $notes = $metadata['notes'] ?? null;

        return is_string($notes) && trim($notes) !== '';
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
