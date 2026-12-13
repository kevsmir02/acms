<?php

namespace App\Models;

use App\Enums\MemberStanding;
use Database\Factories\MemberFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Member extends Model
{
    /** @use HasFactory<MemberFactory> */
    use HasFactory;

    protected $fillable = [
        'first_name',
        'middle_name',
        'last_name',
        'pma_number',
        'prc_number',
        'contact_email',
        'phone',
        'mailing_address',
        'birth_date',
        'field_of_practice',
        'licence_expiry_date',
        'membership_classification_id',
        'membership_classification',
        'historical_classification',
        'designations',
        'standing',
        'closed_at',
        'closed_by_user_id',
        'closure_reason',
        'closure_approval_reference',
        'legacy_source_dataset',
        'legacy_source_collection',
        'legacy_source_record_ref',
    ];

    protected $attributes = [
        'standing' => MemberStanding::Active->value,
    ];

    protected $casts = [
        'birth_date' => 'date',
        'licence_expiry_date' => 'date',
        'designations' => 'array',
        'standing' => MemberStanding::class,
        'closed_at' => 'immutable_datetime',
    ];

    protected static function booted(): void
    {
        static::creating(static function (self $member): void {
            $member->syncClassificationAttributes();
        });

        static::updating(static function (self $member): void {
            if ($member->isDirty('membership_classification_id') || $member->isDirty('membership_classification')) {
                $member->syncClassificationAttributes();
            }
        });
    }

    /** @return BelongsTo<MembershipClassification, $this> */
    public function classification(): BelongsTo
    {
        return $this->belongsTo(MembershipClassification::class, 'membership_classification_id');
    }

    /** @return HasOne<User, $this> */
    public function signInAccount(): HasOne
    {
        return $this->hasOne(User::class, 'member_id');
    }

    /** @return BelongsTo<User, $this> */
    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by_user_id');
    }

    /** @return HasMany<LegacyIdentityCandidate, $this> */
    public function resolvedLegacyCandidates(): HasMany
    {
        return $this->hasMany(LegacyIdentityCandidate::class, 'resolved_member_id');
    }

    /** @return HasMany<MemberProfileEvent, $this> */
    public function profileEvents(): HasMany
    {
        return $this->hasMany(MemberProfileEvent::class, 'member_id');
    }

    /** @return HasMany<MemberAdminEvent, $this> */
    public function adminEvents(): HasMany
    {
        return $this->hasMany(MemberAdminEvent::class, 'member_id');
    }

    /** @return HasMany<Obligation, $this> */
    public function obligations(): HasMany
    {
        return $this->hasMany(Obligation::class, 'member_id');
    }

    /** @return HasMany<PaymentSubmission, $this> */
    public function paymentSubmissions(): HasMany
    {
        return $this->hasMany(PaymentSubmission::class, 'member_id');
    }

    /** @return HasMany<AccountVerificationDecision, $this> */
    public function accountVerificationDecisions(): HasMany
    {
        return $this->hasMany(AccountVerificationDecision::class, 'member_id');
    }

    /** @return HasMany<PrcLicenceVerification, $this> */
    public function prcLicenceVerifications(): HasMany
    {
        return $this->hasMany(PrcLicenceVerification::class, 'member_id')
            ->orderByDesc('verified_at')
            ->orderByDesc('id');
    }

    /** @return HasOne<PrcLicenceVerification, $this> */
    public function latestPrcLicenceVerification(): HasOne
    {
        return $this->hasOne(PrcLicenceVerification::class, 'member_id')
            ->ofMany(
                [
                    'verified_at' => 'max',
                    'id' => 'max',
                ],
            );
    }

    public function membershipClassificationLabel(): string
    {
        if ($this->relationLoaded('classification') && $this->classification !== null) {
            return $this->classification->name;
        }

        return $this->membership_classification;
    }

    public function fullName(): string
    {
        return implode(' ', array_filter([
            $this->first_name,
            $this->middle_name,
            $this->last_name,
        ], static fn (?string $part): bool => $part !== null && $part !== ''));
    }

    /** @return HasMany<CogsCertificate, $this> */
    public function cogsCertificates(): HasMany
    {
        return $this->hasMany(CogsCertificate::class, 'member_id');
    }

    /** @return HasMany<HistoricalCogsRecord, $this> */
    public function historicalCogsRecords(): HasMany
    {
        return $this->hasMany(HistoricalCogsRecord::class, 'member_id');
    }

    /** @return HasMany<ElectionVoterRollEntry, $this> */
    public function electionVoterRollEntries(): HasMany
    {
        return $this->hasMany(ElectionVoterRollEntry::class, 'member_id');
    }

    private function syncClassificationAttributes(): void
    {
        $connection = $this->getConnectionName();

        if ($this->membership_classification_id !== null && (! $this->exists || $this->isDirty('membership_classification_id'))) {
            $classification = MembershipClassification::on($connection)->find($this->membership_classification_id);

            if ($classification !== null) {
                $this->membership_classification = $classification->name;
            }

            return;
        }

        $targetName = trim((string) ($this->attributes['membership_classification'] ?? ''));

        if ($targetName === '') {
            $default = MembershipClassification::activeDefault($connection);
            $this->membership_classification_id = $default->id;
            $this->membership_classification = $default->name;

            return;
        }

        $existing = MembershipClassification::findByCanonicalName($targetName, $connection);

        if ($existing === null) {
            $existing = MembershipClassification::on($connection)->create([
                'name' => $targetName,
                'description' => null,
                'is_active' => true,
                'is_default' => false,
            ]);
        }

        $this->membership_classification_id = $existing->id;
        $this->membership_classification = $existing->name;
    }
}
