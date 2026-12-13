<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\PaidAllocationCorrectionDisposition;
use App\Enums\PaidAllocationCorrectionScope;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * @property PaidAllocationCorrectionDisposition $correction_disposition
 * @property PaidAllocationCorrectionScope $correction_scope
 * @property CarbonImmutable $effective_date_local
 * @property CarbonImmutable $occurred_at
 * @property list<array{
 *     obligationId: string,
 *     title: string,
 *     obligationKind: string,
 *     fiscalYearLabel: string|null,
 *     coveredPeriodLabel: string|null,
 *     allocatedAmount: string,
 * }> $before_allocations_snapshot
 * @property list<array{
 *     obligationId: string,
 *     title: string,
 *     obligationKind: string,
 *     fiscalYearLabel: string|null,
 *     coveredPeriodLabel: string|null,
 *     allocatedAmount: string,
 * }> $after_allocations_snapshot
 * @property Money $before_allocated_total
 * @property Money $after_allocated_total
 */
class PaidAllocationCorrection extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'confirmed_payment_id',
        'actor_user_id',
        'correction_disposition',
        'correction_scope',
        'external_authority_reference',
        'reason',
        'effective_date_local',
        'occurred_at',
        'expected_allocation_version',
        'resulting_allocation_version',
        'before_allocations_snapshot',
        'after_allocations_snapshot',
        'before_allocated_total',
        'after_allocated_total',
        'idempotency_key',
    ];

    protected $casts = [
        'correction_disposition' => PaidAllocationCorrectionDisposition::class,
        'correction_scope' => PaidAllocationCorrectionScope::class,
        'effective_date_local' => 'immutable_date',
        'occurred_at' => 'immutable_datetime',
        'expected_allocation_version' => 'integer',
        'resulting_allocation_version' => 'integer',
        'before_allocations_snapshot' => 'array',
        'after_allocations_snapshot' => 'array',
        'before_allocated_total' => MoneyCast::class,
        'after_allocated_total' => MoneyCast::class,
    ];

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new LogicException('Paid allocation correction audit entries are immutable and cannot be updated.');
        });

        static::deleting(static function (): never {
            throw new LogicException('Paid allocation correction audit entries are immutable and cannot be deleted.');
        });
    }

    /** @return BelongsTo<ConfirmedPayment, $this> */
    public function confirmedPayment(): BelongsTo
    {
        return $this->belongsTo(ConfirmedPayment::class, 'confirmed_payment_id');
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
