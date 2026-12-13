<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\PmaRemittanceCoverageHoldReason;
use App\Enums\PmaRemittanceCoverageRole;
use App\Enums\PmaRemittanceCoverageStatus;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Database\Factories\PmaRemittanceFilingCoverageFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * @property PmaRemittanceCoverageRole $coverage_role
 * @property PmaRemittanceCoverageStatus $reconciliation_status
 * @property PmaRemittanceCoverageHoldReason|null $hold_reason
 * @property Money $reported_remittance_amount
 * @property Money|null $expected_pma_dues_amount
 * @property Money $settled_obligation_amount
 * @property bool $post_cutoff_consolidated_transfers
 * @property CarbonImmutable $recorded_at
 */
class PmaRemittanceFilingCoverage extends Model
{
    /** @use HasFactory<PmaRemittanceFilingCoverageFactory> */
    use HasFactory;

    protected $fillable = [
        'pma_remittance_filing_id',
        'member_id',
        'obligation_id',
        'fiscal_year_id',
        'covered_period_label',
        'confirmed_payment_id',
        'coverage_role',
        'adjusts_coverage_id',
        'reported_line_reference',
        'reported_remittance_amount',
        'expected_pma_dues_amount',
        'settled_obligation_amount',
        'post_cutoff_consolidated_transfers',
        'member_classification_snapshot',
        'reconciliation_status',
        'hold_reason',
        'hold_details',
        'coverage_notes',
        'recorded_by_user_id',
        'recorded_at',
        'idempotency_key',
        'coverage_fingerprint',
    ];

    protected $casts = [
        'coverage_role' => PmaRemittanceCoverageRole::class,
        'reconciliation_status' => PmaRemittanceCoverageStatus::class,
        'hold_reason' => PmaRemittanceCoverageHoldReason::class,
        'reported_remittance_amount' => MoneyCast::class,
        'expected_pma_dues_amount' => MoneyCast::class,
        'settled_obligation_amount' => MoneyCast::class,
        'post_cutoff_consolidated_transfers' => 'boolean',
        'recorded_at' => 'immutable_datetime',
    ];

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new LogicException('PMA remittance filing coverage records are immutable; record an evidenced external adjustment instead.');
        });

        static::deleting(static function (): never {
            throw new LogicException('PMA remittance filing coverage records are immutable and cannot be deleted.');
        });
    }

    /** @return BelongsTo<PmaRemittanceFiling, $this> */
    public function filing(): BelongsTo
    {
        return $this->belongsTo(PmaRemittanceFiling::class, 'pma_remittance_filing_id');
    }

    /** @return BelongsTo<Member, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'member_id');
    }

    /** @return BelongsTo<Obligation, $this> */
    public function obligation(): BelongsTo
    {
        return $this->belongsTo(Obligation::class, 'obligation_id');
    }

    /** @return BelongsTo<FiscalYear, $this> */
    public function fiscalYear(): BelongsTo
    {
        return $this->belongsTo(FiscalYear::class, 'fiscal_year_id');
    }

    /** @return BelongsTo<ConfirmedPayment, $this> */
    public function confirmedPayment(): BelongsTo
    {
        return $this->belongsTo(ConfirmedPayment::class, 'confirmed_payment_id');
    }

    /** @return BelongsTo<self, $this> */
    public function adjustsCoverage(): BelongsTo
    {
        return $this->belongsTo(self::class, 'adjusts_coverage_id');
    }

    /** @return HasMany<self, $this> */
    public function adjustedByCoverages(): HasMany
    {
        return $this->hasMany(self::class, 'adjusts_coverage_id')
            ->orderBy('recorded_at')
            ->orderBy('id');
    }

    /** @return BelongsTo<User, $this> */
    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_user_id');
    }

    /** @return HasMany<PmaRemittanceFilingCoverageTransfer, $this> */
    public function transfers(): HasMany
    {
        return $this->hasMany(PmaRemittanceFilingCoverageTransfer::class, 'pma_remittance_filing_coverage_id')
            ->orderBy('transfer_date')
            ->orderBy('id');
    }
}
