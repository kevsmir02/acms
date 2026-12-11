<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\CogsControlNumberRequestLinkFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property bool $relationship_confirmed
 * @property CarbonImmutable $linked_at
 */
class CogsControlNumberRequestLink extends Model
{
    /** @use HasFactory<CogsControlNumberRequestLinkFactory> */
    use HasFactory;

    protected $fillable = [
        'pma_remittance_filing_id',
        'request_reference',
        'request_reference_normalized',
        'relationship_evidence_source',
        'relationship_evidence_basis',
        'external_custody_reference',
        'relationship_confirmed',
        'linked_by_user_id',
        'linked_at',
        'idempotency_key',
        'link_fingerprint',
    ];

    protected $casts = [
        'relationship_confirmed' => 'boolean',
        'linked_at' => 'immutable_datetime',
    ];

    /** @return BelongsTo<PmaRemittanceFiling, $this> */
    public function filing(): BelongsTo
    {
        return $this->belongsTo(PmaRemittanceFiling::class, 'pma_remittance_filing_id');
    }

    /** @return BelongsTo<User, $this> */
    public function linkedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'linked_by_user_id');
    }
}
