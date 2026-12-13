<?php

namespace App\Models;

use App\Enums\PmaFilingEvidenceMode;
use App\Enums\PmaFilingKind;
use App\Enums\PmaRemittanceCoverageStatus;
use Carbon\CarbonImmutable;
use Database\Factories\PmaRemittanceFilingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * @property PmaFilingEvidenceMode $evidence_mode
 * @property PmaFilingKind $filing_kind
 * @property CarbonImmutable|null $remittance_date
 * @property CarbonImmutable|null $filing_date
 * @property CarbonImmutable $recorded_at
 */
class PmaRemittanceFiling extends Model
{
    /** @use HasFactory<PmaRemittanceFilingFactory> */
    use HasFactory;

    protected $attributes = [
        'filing_kind' => 'original',
    ];

    protected $fillable = [
        'evidence_mode',
        'filing_kind',
        'amends_filing_id',
        'adjustment_reason',
        'adjustment_authority_reference',
        'report_reference',
        'remittance_date',
        'remittance_date_unknown',
        'filing_date',
        'filing_date_unknown',
        'artifact_disk',
        'artifact_storage_key',
        'artifact_original_filename',
        'artifact_mime_type',
        'artifact_size_bytes',
        'artifact_sha256',
        'external_custody_location',
        'external_evidence_reference',
        'external_reference_attribution',
        'provenance_notes',
        'recorded_by_user_id',
        'recorded_at',
        'idempotency_key',
        'evidence_fingerprint',
    ];

    protected $casts = [
        'evidence_mode' => PmaFilingEvidenceMode::class,
        'filing_kind' => PmaFilingKind::class,
        'remittance_date' => 'immutable_date',
        'remittance_date_unknown' => 'boolean',
        'filing_date' => 'immutable_date',
        'filing_date_unknown' => 'boolean',
        'artifact_size_bytes' => 'integer',
        'recorded_at' => 'immutable_datetime',
    ];

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new LogicException('Filed PMA remittance reports are immutable and cannot be overwritten; record an evidenced external adjustment instead.');
        });

        static::deleting(static function (): never {
            throw new LogicException('Filed PMA remittance reports are immutable and cannot be deleted.');
        });
    }

    /** @return BelongsTo<User, $this> */
    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_user_id');
    }

    /** @return BelongsTo<self, $this> */
    public function amendsFiling(): BelongsTo
    {
        return $this->belongsTo(self::class, 'amends_filing_id');
    }

    /** @return HasMany<self, $this> */
    public function adjustments(): HasMany
    {
        return $this->hasMany(self::class, 'amends_filing_id')
            ->orderBy('recorded_at')
            ->orderBy('id');
    }

    /** @return HasMany<CogsControlNumberRequestLink, $this> */
    public function cogsRequestLinks(): HasMany
    {
        return $this->hasMany(CogsControlNumberRequestLink::class, 'pma_remittance_filing_id');
    }

    /** @return HasMany<PmaRemittanceFilingCoverage, $this> */
    public function coverages(): HasMany
    {
        return $this->hasMany(PmaRemittanceFilingCoverage::class, 'pma_remittance_filing_id')
            ->orderBy('id');
    }

    /** @return HasMany<PmaRemittanceFilingCoverage, $this> */
    public function reconciledCoverages(): HasMany
    {
        return $this->hasMany(PmaRemittanceFilingCoverage::class, 'pma_remittance_filing_id')
            ->where('reconciliation_status', PmaRemittanceCoverageStatus::Reconciled->value)
            ->orderBy('id');
    }

    /** @return HasMany<PmaRemittanceFilingCoverage, $this> */
    public function heldCoverages(): HasMany
    {
        return $this->hasMany(PmaRemittanceFilingCoverage::class, 'pma_remittance_filing_id')
            ->where('reconciliation_status', PmaRemittanceCoverageStatus::HeldForPmaFinance->value)
            ->orderBy('id');
    }
}
