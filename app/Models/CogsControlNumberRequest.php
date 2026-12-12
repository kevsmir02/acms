<?php

namespace App\Models;

use Database\Factories\CogsControlNumberRequestFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CogsControlNumberRequest extends Model
{
    /** @use HasFactory<CogsControlNumberRequestFactory> */
    use HasFactory;

    protected $fillable = [
        'request_reference',
        'request_reference_normalized',
        'external_custody_reference',
        'created_by_user_id',
    ];

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /** @return HasMany<CogsControlNumberRequestLink, $this> */
    public function filingLinks(): HasMany
    {
        return $this->hasMany(CogsControlNumberRequestLink::class, 'cogs_control_number_request_id');
    }

    /** @return BelongsToMany<PmaRemittanceFiling, $this> */
    public function filings(): BelongsToMany
    {
        return $this->belongsToMany(
            PmaRemittanceFiling::class,
            'cogs_control_number_request_links',
            'cogs_control_number_request_id',
            'pma_remittance_filing_id',
        );
    }
}
