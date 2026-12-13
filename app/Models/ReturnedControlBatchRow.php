<?php

namespace App\Models;

use App\Enums\PmaNoRemittanceReason;
use App\Enums\PmaReturnedControlLinkageMode;
use App\Enums\ReturnedControlBatchRowEligibility;
use Carbon\CarbonImmutable;
use Database\Factories\ReturnedControlBatchRowFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property bool $is_compound_reference
 * @property bool $is_multi_report_reference
 * @property CarbonImmutable|null $external_return_date
 * @property bool $external_return_date_unknown
 * @property CarbonImmutable|null $external_issuance_date
 * @property bool $external_issuance_date_unknown
 * @property PmaReturnedControlLinkageMode $remittance_linkage_mode
 * @property list<int> $matched_filing_ids
 * @property list<int> $matched_request_ids
 * @property list<int> $matched_request_link_ids
 * @property list<string> $reported_filing_references
 * @property list<string> $reported_request_references
 * @property PmaNoRemittanceReason|null $no_remittance_reason
 * @property bool $no_remittance_confirmed
 * @property ReturnedControlBatchRowEligibility $review_eligibility
 * @property list<string> $conflict_reasons
 * @property array<string, mixed> $match_evidence
 * @property array<string, mixed> $raw_row_payload
 */
class ReturnedControlBatchRow extends Model
{
    /** @use HasFactory<ReturnedControlBatchRowFactory> */
    use HasFactory;

    protected $fillable = [
        'batch_id',
        'row_sequence',
        'source_tab',
        'source_row_number',
        'row_kind',
        'control_number_literal',
        'control_number_normalized',
        'is_compound_reference',
        'is_multi_report_reference',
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
        'matched_filing_ids',
        'matched_request_ids',
        'matched_request_link_ids',
        'reported_filing_references',
        'reported_request_references',
        'no_remittance_reason',
        'no_remittance_evidence_source',
        'no_remittance_evidence_basis',
        'no_remittance_confirmed',
        'review_eligibility',
        'conflict_reasons',
        'match_evidence',
        'raw_row_payload',
        'provenance_notes',
    ];

    protected $casts = [
        'row_sequence' => 'integer',
        'source_row_number' => 'integer',
        'is_compound_reference' => 'boolean',
        'is_multi_report_reference' => 'boolean',
        'external_return_date' => 'immutable_date',
        'external_return_date_unknown' => 'boolean',
        'external_issuance_date' => 'immutable_date',
        'external_issuance_date_unknown' => 'boolean',
        'remittance_linkage_mode' => PmaReturnedControlLinkageMode::class,
        'matched_filing_ids' => 'array',
        'matched_request_ids' => 'array',
        'matched_request_link_ids' => 'array',
        'reported_filing_references' => 'array',
        'reported_request_references' => 'array',
        'no_remittance_reason' => PmaNoRemittanceReason::class,
        'no_remittance_confirmed' => 'boolean',
        'review_eligibility' => ReturnedControlBatchRowEligibility::class,
        'conflict_reasons' => 'array',
    ];

    /** @return Attribute<array<string, mixed>, array<string, mixed>> */
    protected function matchEvidence(): Attribute
    {
        return $this->jsonObjectAttribute();
    }

    /** @return Attribute<array<string, mixed>, array<string, mixed>> */
    protected function rawRowPayload(): Attribute
    {
        return $this->jsonObjectAttribute();
    }

    /** @return Attribute<array<string, mixed>, array<string, mixed>> */
    private function jsonObjectAttribute(): Attribute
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

    /** @return BelongsTo<ReturnedControlBatch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(ReturnedControlBatch::class, 'batch_id');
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

    /** @return HasMany<ReturnedControlBatchApplyItem, $this> */
    public function applyItems(): HasMany
    {
        return $this->hasMany(ReturnedControlBatchApplyItem::class, 'batch_row_id')
            ->orderByDesc('processed_at')
            ->orderByDesc('id');
    }

    /** @return HasOne<ReturnedControlBatchApplyItem, $this> */
    public function latestApplyItem(): HasOne
    {
        return $this->hasOne(ReturnedControlBatchApplyItem::class, 'batch_row_id')
            ->latestOfMany('id');
    }
}
