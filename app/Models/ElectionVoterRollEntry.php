<?php

namespace App\Models;

use App\Enums\ElectionVoterContactChannelStatus;
use App\Enums\ElectionVoterRollAdmissionBasis;
use App\Enums\ElectionVoterRollEntryStatus;
use Carbon\CarbonImmutable;
use Database\Factories\ElectionVoterRollEntryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property ElectionVoterRollEntryStatus $entry_status
 * @property ElectionVoterRollAdmissionBasis $admission_basis
 * @property bool $grants_roll_eligibility
 * @property ElectionVoterContactChannelStatus $contact_channel_status
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
class ElectionVoterRollEntry extends Model
{
    /** @use HasFactory<ElectionVoterRollEntryFactory> */
    use HasFactory;

    protected $fillable = [
        'election_id',
        'election_voter_roll_version_id',
        'member_id',
        'legacy_identity_candidate_id',
        'entry_status',
        'admission_basis',
        'grants_roll_eligibility',
        'source_reference',
        'authority_reference',
        'unresolved_identity_label',
        'unresolved_identifier_reference',
        'contact_channel_status',
        'exception_evidence',
        'exception_authority_reference',
        'change_reason',
        'previous_entry_id',
        'recorded_by_user_id',
        'updated_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'entry_status' => ElectionVoterRollEntryStatus::class,
            'admission_basis' => ElectionVoterRollAdmissionBasis::class,
            'grants_roll_eligibility' => 'boolean',
            'contact_channel_status' => ElectionVoterContactChannelStatus::class,
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Election, $this> */
    public function election(): BelongsTo
    {
        return $this->belongsTo(Election::class, 'election_id');
    }

    /** @return BelongsTo<ElectionVoterRollVersion, $this> */
    public function rollVersion(): BelongsTo
    {
        return $this->belongsTo(ElectionVoterRollVersion::class, 'election_voter_roll_version_id');
    }

    /** @return BelongsTo<Member, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'member_id');
    }

    /** @return BelongsTo<LegacyIdentityCandidate, $this> */
    public function legacyIdentityCandidate(): BelongsTo
    {
        return $this->belongsTo(LegacyIdentityCandidate::class, 'legacy_identity_candidate_id');
    }

    /** @return BelongsTo<self, $this> */
    public function previousEntry(): BelongsTo
    {
        return $this->belongsTo(self::class, 'previous_entry_id');
    }

    /** @return BelongsTo<User, $this> */
    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }

    public function isAdmitted(): bool
    {
        return $this->entry_status === ElectionVoterRollEntryStatus::Admitted && $this->grants_roll_eligibility;
    }

    public function isHeldUnresolved(): bool
    {
        return $this->entry_status === ElectionVoterRollEntryStatus::HeldUnresolved;
    }

    public function isRemoved(): bool
    {
        return $this->entry_status === ElectionVoterRollEntryStatus::Removed;
    }
}
