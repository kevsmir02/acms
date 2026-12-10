<?php

namespace App\Models;

use Database\Factories\BalanceDefinitionFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BalanceDefinition extends Model
{
    /** @use HasFactory<BalanceDefinitionFactory> */
    use HasFactory;

    protected $fillable = [
        'title',
        'description',
        'is_active',
        'deactivated_at',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'deactivated_at' => 'datetime',
    ];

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
            ->orderByRaw('LOWER(BTRIM(title))')
            ->orderBy('id');
    }

    /** @return Collection<int, self> */
    public static function selectableOptions(?string $connection = null): Collection
    {
        return self::on($connection)
            ->active()
            ->orderByRaw('LOWER(BTRIM(title))')
            ->orderBy('id')
            ->get();
    }

    public static function findByCanonicalTitle(string $title, ?string $connection = null): ?self
    {
        return self::on($connection)
            ->whereRaw('LOWER(BTRIM(title)) = LOWER(BTRIM(?))', [$title])
            ->first();
    }
}
