<?php

namespace App\Models;

use App\Enums\MemberIdentityClassification;
use App\Enums\MemberIdentityResolutionStatus;
use Database\Factories\LegacyIdentityCandidateFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LegacyIdentityCandidate extends Model
{
    /** @use HasFactory<LegacyIdentityCandidateFactory> */
    use HasFactory;

    protected $fillable = [
        'legacy_source_dataset',
        'legacy_source_collection',
        'legacy_source_record_ref',
        'first_name',
        'middle_name',
        'last_name',
        'pma_number',
        'prc_number',
        'recorded_classification',
        'identity_classification',
        'resolution_status',
        'resolved_member_id',
        'active_decision_id',
        'pending_review_decision_id',
    ];

    protected $attributes = [
        'identity_classification' => MemberIdentityClassification::Unclassified->value,
        'resolution_status' => MemberIdentityResolutionStatus::HeldForReview->value,
    ];

    protected $casts = [
        'identity_classification' => MemberIdentityClassification::class,
        'resolution_status' => MemberIdentityResolutionStatus::class,
    ];

    /** @return BelongsTo<Member, $this> */
    public function resolvedMember(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'resolved_member_id');
    }

    /** @return BelongsTo<MemberIdentityDecision, $this> */
    public function activeDecision(): BelongsTo
    {
        return $this->belongsTo(MemberIdentityDecision::class, 'active_decision_id');
    }

    /** @return BelongsTo<MemberIdentityDecision, $this> */
    public function pendingReviewDecision(): BelongsTo
    {
        return $this->belongsTo(MemberIdentityDecision::class, 'pending_review_decision_id');
    }

    /** @return HasMany<MemberIdentityDecision, $this> */
    public function decisions(): HasMany
    {
        return $this->hasMany(MemberIdentityDecision::class, 'identity_candidate_id')
            ->orderByDesc('decision_sequence')
            ->orderByDesc('id');
    }

    public function fullName(): string
    {
        return implode(' ', array_filter([
            $this->first_name,
            $this->middle_name,
            $this->last_name,
        ], static fn (?string $part): bool => $part !== null && $part !== ''));
    }
}
