<?php

namespace App\Models;

use Database\Factories\LegacyIdentityCandidateFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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
        'resolved_member_id',
    ];

    /** @return BelongsTo<Member, $this> */
    public function resolvedMember(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'resolved_member_id');
    }
}
