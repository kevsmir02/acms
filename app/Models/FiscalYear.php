<?php

namespace App\Models;

use Database\Factories\FiscalYearFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FiscalYear extends Model
{
    /** @use HasFactory<FiscalYearFactory> */
    use HasFactory;

    protected $fillable = [
        'label',
        'starts_on',
        'ends_on',
    ];

    protected $casts = [
        'starts_on' => 'date',
        'ends_on' => 'date',
    ];

    /** @return HasMany<FeeSchedule, $this> */
    public function feeSchedules(): HasMany
    {
        return $this->hasMany(FeeSchedule::class, 'fiscal_year_id');
    }

    /** @param Builder<self> $query */
    public function scopeOrderedLatestFirst(Builder $query): void
    {
        $query
            ->orderByDesc('starts_on')
            ->orderByDesc('id');
    }

    /** @return Collection<int, self> */
    public static function selectableOptions(?string $connection = null): Collection
    {
        return self::on($connection)
            ->orderedLatestFirst()
            ->get();
    }
}
