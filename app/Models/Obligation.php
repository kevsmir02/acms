<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\FeeScheduleComponentType;
use App\Enums\ObligationKind;
use App\Enums\ObligationProvenanceSource;
use App\Enums\ObligationStatus;
use App\Support\Money\Money;
use Database\Factories\ObligationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property Money $original_amount_owed
 * @property Money $amount_owed
 * @property list<array{componentType: string, label: string, amount: string, isExempt: bool, sortOrder: int}>|null $original_component_breakdown
 * @property list<array{componentType: string, label: string, amount: string, isExempt: bool, sortOrder: int}>|null $component_breakdown
 * @property array{ruleLabel: string|null, notes: string|null, exemptComponents: list<string>}|null $original_exemption_basis
 * @property array{ruleLabel: string|null, notes: string|null, exemptComponents: list<string>}|null $exemption_basis
 * @property array{
 *     feeScheduleId: string,
 *     name: string,
 *     description: string|null,
 *     kind: string,
 *     fiscalYearId: string|null,
 *     fiscalYearLabel: string|null,
 *     membershipClassificationId: string|null,
 *     membershipClassificationName: string|null,
 *     targetDesignation?: string|null,
 *     effectiveFrom?: string|null,
 *     effectiveUntil?: string|null,
 *     evidenceReference?: string|null,
 *     nominalTotal: string,
 * }|null $original_schedule_snapshot
 * @property array{
 *     membershipClassificationId: string,
 *     membershipClassificationName: string,
 *     designations: list<string>,
 *     standing: string,
 * }|null $original_member_classification_snapshot
 */
class Obligation extends Model
{
    /** @use HasFactory<ObligationFactory> */
    use HasFactory;

    protected $fillable = [
        'member_id',
        'obligation_kind',
        'fiscal_year_id',
        'fee_schedule_id',
        'balance_definition_id',
        'assigned_by_user_id',
        'original_amount_owed',
        'original_component_breakdown',
        'original_exemption_basis',
        'original_schedule_snapshot',
        'original_member_classification_snapshot',
        'amount_owed',
        'component_breakdown',
        'exemption_basis',
        'status',
        'voided_at',
        'needs_review',
        'review_flagged_at',
        'review_flag_reason',
        'assigned_at',
        'assigned_date_unknown',
        'covered_period_label',
        'provenance_source',
        'provenance_notes',
        'legacy_source_dataset',
        'legacy_source_collection',
        'legacy_source_record_ref',
    ];

    protected $casts = [
        'obligation_kind' => ObligationKind::class,
        'original_amount_owed' => MoneyCast::class,
        'original_component_breakdown' => 'array',
        'original_exemption_basis' => 'array',
        'original_schedule_snapshot' => 'array',
        'original_member_classification_snapshot' => 'array',
        'amount_owed' => MoneyCast::class,
        'component_breakdown' => 'array',
        'exemption_basis' => 'array',
        'status' => ObligationStatus::class,
        'voided_at' => 'immutable_datetime',
        'needs_review' => 'boolean',
        'review_flagged_at' => 'immutable_datetime',
        'assigned_at' => 'immutable_datetime',
        'assigned_date_unknown' => 'boolean',
        'provenance_source' => ObligationProvenanceSource::class,
    ];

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

    /** @return BelongsTo<FeeSchedule, $this> */
    public function feeSchedule(): BelongsTo
    {
        return $this->belongsTo(FeeSchedule::class, 'fee_schedule_id');
    }

    /** @return BelongsTo<BalanceDefinition, $this> */
    public function balanceDefinition(): BelongsTo
    {
        return $this->belongsTo(BalanceDefinition::class, 'balance_definition_id');
    }

    /** @return BelongsTo<User, $this> */
    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by_user_id');
    }

    /** @return HasMany<ObligationEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(ObligationEvent::class, 'obligation_id')
            ->orderByDesc('occurred_at')
            ->orderByDesc('id');
    }

    /** @return HasMany<PaymentSubmissionObligation, $this> */
    public function paymentSubmissionLinks(): HasMany
    {
        return $this->hasMany(PaymentSubmissionObligation::class, 'obligation_id');
    }

    /** @return BelongsToMany<PaymentSubmission, $this> */
    public function paymentSubmissions(): BelongsToMany
    {
        return $this->belongsToMany(
            PaymentSubmission::class,
            'payment_submission_obligations',
            'obligation_id',
            'payment_submission_id',
        )->withTimestamps();
    }

    /** @return HasOne<PaymentAllocation, $this> */
    public function paymentAllocation(): HasOne
    {
        return $this->hasOne(PaymentAllocation::class, 'obligation_id');
    }

    /** @return HasMany<PmaRemittanceFilingCoverage, $this> */
    public function pmaRemittanceCoverages(): HasMany
    {
        return $this->hasMany(PmaRemittanceFilingCoverage::class, 'obligation_id')
            ->orderBy('recorded_at')
            ->orderBy('id');
    }

    public function containsAnnualDuesComponents(): bool
    {
        if (! is_array($this->component_breakdown)) {
            return false;
        }

        foreach ($this->component_breakdown as $component) {
            $type = FeeScheduleComponentType::tryFrom($component['componentType']);

            if ($type !== null && $type->isAnnualDuesComponent()) {
                return true;
            }
        }

        return false;
    }

    public function isClassificationDerived(): bool
    {
        if ($this->obligation_kind->isDuesAssessment() || $this->containsAnnualDuesComponents()) {
            return true;
        }

        if ($this->obligation_kind === ObligationKind::SpecialAssessment) {
            return ($this->original_schedule_snapshot['membershipClassificationId'] ?? null) !== null;
        }

        return false;
    }
}
