<?php

namespace App\Models;

use Database\Factories\MembershipClassificationFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MembershipClassification extends Model
{
    /** @use HasFactory<MembershipClassificationFactory> */
    use HasFactory;

    public const string DEFAULT_NAME = 'Regular Member';

    protected $fillable = [
        'name',
        'description',
        'is_active',
        'is_default',
        'legacy_source_dataset',
        'legacy_source_collection',
        'legacy_source_record_ref',
        'legacy_source_created_at',
        'legacy_source_updated_at',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_default' => 'boolean',
        ];
    }

    /** @return HasMany<Member, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(Member::class, 'membership_classification_id');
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
            ->orderByDesc('is_default')
            ->orderByDesc('is_active')
            ->orderByRaw('LOWER(BTRIM(name))')
            ->orderBy('id');
    }

    /** @param Builder<self> $query */
    public function scopeSelectableForNewRecords(Builder $query): void
    {
        $query
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->orderByRaw('LOWER(BTRIM(name))')
            ->orderBy('id');
    }

    public static function activeDefault(?string $connection = null): self
    {
        return self::on($connection)
            ->where('is_default', true)
            ->where('is_active', true)
            ->firstOrFail();
    }

    /** @return Collection<int, self> */
    public static function selectableOptions(?string $connection = null): Collection
    {
        return self::on($connection)
            ->selectableForNewRecords()
            ->get();
    }

    /** @return Collection<int, self> */
    public static function filterOptions(?string $connection = null): Collection
    {
        return self::on($connection)
            ->orderedForCatalogue()
            ->get();
    }

    public static function findByCanonicalName(string $name, ?string $connection = null): ?self
    {
        return self::on($connection)
            ->whereRaw('LOWER(BTRIM(name)) = LOWER(BTRIM(?))', [$name])
            ->first();
    }

    public function isActiveDefault(): bool
    {
        return $this->is_default && $this->is_active;
    }
}
