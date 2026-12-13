<?php

namespace App\Models;

use App\Enums\PmaNoRemittanceReason;
use App\Enums\PmaReturnedControlLinkageMode;
use App\Enums\ReturnedControlStagingStatus;
use Carbon\CarbonImmutable;
use Database\Factories\ReturnedControlNumberFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property bool $is_compound_reference
 * @property CarbonImmutable|null $external_return_date
 * @property bool $external_return_date_unknown
 * @property CarbonImmutable|null $external_issuance_date
 * @property bool $external_issuance_date_unknown
 * @property PmaReturnedControlLinkageMode $remittance_linkage_mode
 * @property PmaNoRemittanceReason|null $no_remittance_reason
 * @property bool $no_remittance_confirmed
 * @property ReturnedControlStagingStatus $staging_status
 * @property list<string> $hold_reasons
 * @property array<string, mixed> $match_diagnostics
 * @property CarbonImmutable $encoded_at
 * @property CarbonImmutable|null $retired_at
 */
class ReturnedControlNumber extends Model
{
    /** @use HasFactory<ReturnedControlNumberFactory> */
    use HasFactory;

    protected $fillable = [
        'control_number_literal',
        'control_number_normalized',
        'is_compound_reference',
        'return_source',
        'return_source_reference',
        'member_id',
        'reported_member_name',
        'reported_pma_number',
        'fiscal_year_id',
        'reported_fiscal_period',
        'external_return_date',
        'external_return_date_unknown',
        'external_issuance_date',
        'external_issuance_date_unknown',
        'remittance_linkage_mode',
        'pma_remittance_filing_id',
        'cogs_control_number_request_id',
        'cogs_control_number_request_link_id',
        'no_remittance_reason',
        'no_remittance_evidence_source',
        'no_remittance_evidence_basis',
        'no_remittance_confirmed',
        'staging_status',
        'hold_reasons',
        'match_diagnostics',
        'provenance_notes',
        'encoded_by_user_id',
        'encoded_at',
        'retired_at',
        'retired_by_user_id',
        'retirement_reason',
        'idempotency_key',
        'submission_fingerprint',
    ];

    protected $casts = [
        'is_compound_reference' => 'boolean',
        'external_return_date' => 'immutable_date',
        'external_return_date_unknown' => 'boolean',
        'external_issuance_date' => 'immutable_date',
        'external_issuance_date_unknown' => 'boolean',
        'remittance_linkage_mode' => PmaReturnedControlLinkageMode::class,
        'no_remittance_reason' => PmaNoRemittanceReason::class,
        'no_remittance_confirmed' => 'boolean',
        'staging_status' => ReturnedControlStagingStatus::class,
        'hold_reasons' => 'array',
        'encoded_at' => 'immutable_datetime',
        'retired_at' => 'immutable_datetime',
    ];

    /** @return Attribute<array<string, mixed>, array<string, mixed>> */
    protected function matchDiagnostics(): Attribute
    {
        return Attribute::make(
            get: static function (mixed $value): array {
                if (is_array($value)) {
                    return $value;
                }

                if (! is_string($value) || trim($value) === '') {
                    return [];
                }

                $decoded = json_decode($value, true);

                return is_array($decoded) ? $decoded : [];
            },
            set: static function (mixed $value): string {
                if (! is_array($value) || $value === []) {
                    return '{}';
                }

                return json_encode($value, JSON_THROW_ON_ERROR);
            },
        );
    }

    /** @return BelongsTo<Member, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'member_id');
    }

    /** @return BelongsTo<FiscalYear, $this> */
    public function fiscalYear(): BelongsTo
    {
        return $this->belongsTo(FiscalYear::class, 'fiscal_year_id');
    }

    /** @return BelongsTo<PmaRemittanceFiling, $this> */
    public function filing(): BelongsTo
    {
        return $this->belongsTo(PmaRemittanceFiling::class, 'pma_remittance_filing_id');
    }

    /** @return BelongsTo<CogsControlNumberRequest, $this> */
    public function cogsRequest(): BelongsTo
    {
        return $this->belongsTo(CogsControlNumberRequest::class, 'cogs_control_number_request_id');
    }

    /** @return BelongsTo<CogsControlNumberRequestLink, $this> */
    public function cogsRequestLink(): BelongsTo
    {
        return $this->belongsTo(CogsControlNumberRequestLink::class, 'cogs_control_number_request_link_id');
    }

    /** @return BelongsTo<User, $this> */
    public function encodedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'encoded_by_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function retiredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'retired_by_user_id');
    }

    /** @return HasOne<CogsCertificate, $this> */
    public function cogsCertificate(): HasOne
    {
        return $this->hasOne(CogsCertificate::class, 'returned_control_number_id');
    }
}
