<?php

namespace App\Models;

use App\Enums\MemberIdentityClassification;
use App\Enums\MemberIdentityDecisionOutcome;
use App\Enums\MemberIdentityDecisionReviewStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * @property CarbonImmutable $decided_at
 * @property CarbonImmutable|null $reviewed_at
 * @property CarbonImmutable|null $applied_at
 * @property MemberIdentityClassification $identity_classification
 * @property MemberIdentityDecisionOutcome $decision_outcome
 * @property MemberIdentityDecisionReviewStatus $review_status
 * @property array<string, mixed> $source_references
 * @property array<string, mixed>|null $application_snapshot
 */
class MemberIdentityDecision extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'identity_candidate_id',
        'decision_sequence',
        'supersedes_decision_id',
        'identity_classification',
        'decision_outcome',
        'target_member_id',
        'corrected_pma_number',
        'corrected_prc_number',
        'actor_user_id',
        'decided_at',
        'rationale',
        'evidence_reference',
        'source_references',
        'requires_review',
        'review_status',
        'reviewed_by_user_id',
        'reviewed_at',
        'review_notes',
        'review_authority_reference',
        'applied_at',
        'applied_by_user_id',
        'is_active_application',
        'application_snapshot',
    ];

    protected $casts = [
        'identity_classification' => MemberIdentityClassification::class,
        'decision_outcome' => MemberIdentityDecisionOutcome::class,
        'review_status' => MemberIdentityDecisionReviewStatus::class,
        'decided_at' => 'immutable_datetime',
        'reviewed_at' => 'immutable_datetime',
        'applied_at' => 'immutable_datetime',
        'requires_review' => 'boolean',
        'is_active_application' => 'boolean',
        'source_references' => 'array',
        'application_snapshot' => 'array',
    ];

    private const array MUTABLE_TRANSITION_COLUMNS = [
        'review_status',
        'reviewed_by_user_id',
        'reviewed_at',
        'review_notes',
        'review_authority_reference',
        'applied_at',
        'applied_by_user_id',
        'is_active_application',
        'application_snapshot',
    ];

    protected static function booted(): void
    {
        static::updating(static function (self $decision): void {
            $dirtyKeys = array_keys($decision->getDirty());

            foreach ($dirtyKeys as $column) {
                if (! in_array($column, self::MUTABLE_TRANSITION_COLUMNS, true)) {
                    throw new LogicException(sprintf(
                        'Member identity decision attribute "%s" is immutable and cannot be modified.',
                        $column,
                    ));
                }
            }

            if ($decision->isDirty('review_status') && $decision->getRawOriginal('review_status') !== MemberIdentityDecisionReviewStatus::PendingReview->value) {
                throw new LogicException('Finalized member identity decision review status cannot be overwritten.');
            }

            if ($decision->isDirty('applied_at') && $decision->getRawOriginal('applied_at') !== null) {
                throw new LogicException('Applied member identity mapping timestamp cannot be overwritten.');
            }
        });

        static::deleting(static function (): never {
            throw new LogicException('Member identity decision audit entries are immutable and cannot be deleted.');
        });
    }

    /** @return BelongsTo<LegacyIdentityCandidate, $this> */
    public function candidate(): BelongsTo
    {
        return $this->belongsTo(LegacyIdentityCandidate::class, 'identity_candidate_id');
    }

    /** @return BelongsTo<self, $this> */
    public function supersedesDecision(): BelongsTo
    {
        return $this->belongsTo(self::class, 'supersedes_decision_id');
    }

    /** @return BelongsTo<Member, $this> */
    public function targetMember(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'target_member_id');
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function appliedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'applied_by_user_id');
    }
}
