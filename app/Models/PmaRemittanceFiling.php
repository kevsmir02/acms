<?php

namespace App\Models;

use App\Enums\PmaFilingEvidenceMode;
use Carbon\CarbonImmutable;
use Database\Factories\PmaRemittanceFilingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property PmaFilingEvidenceMode $evidence_mode
 * @property CarbonImmutable|null $remittance_date
 * @property CarbonImmutable|null $filing_date
 * @property CarbonImmutable $recorded_at
 */
class PmaRemittanceFiling extends Model
{
    /** @use HasFactory<PmaRemittanceFilingFactory> */
    use HasFactory;

    protected $fillable = [
        'evidence_mode',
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
        'remittance_date' => 'immutable_date',
        'remittance_date_unknown' => 'boolean',
        'filing_date' => 'immutable_date',
        'filing_date_unknown' => 'boolean',
        'artifact_size_bytes' => 'integer',
        'recorded_at' => 'immutable_datetime',
    ];

    /** @return BelongsTo<User, $this> */
    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_user_id');
    }

    /** @return HasMany<CogsControlNumberRequestLink, $this> */
    public function cogsRequestLinks(): HasMany
    {
        return $this->hasMany(CogsControlNumberRequestLink::class, 'pma_remittance_filing_id');
    }
}
