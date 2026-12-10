<?php

namespace App\Models;

use Database\Factories\MemberFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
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
        'membership_classification',
        'historical_classification',
        'designations',
        'legacy_source_dataset',
        'legacy_source_collection',
        'legacy_source_record_ref',
    ];

    protected $casts = [
        'birth_date' => 'date',
        'licence_expiry_date' => 'date',
        'designations' => 'array',
    ];

    /** @return HasOne<User, $this> */
    public function signInAccount(): HasOne
    {
        return $this->hasOne(User::class, 'member_id');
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

    public function fullName(): string
    {
        return implode(' ', array_filter([
            $this->first_name,
            $this->middle_name,
            $this->last_name,
        ], static fn (?string $part): bool => $part !== null && $part !== ''));
    }
}
