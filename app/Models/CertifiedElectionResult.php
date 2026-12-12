<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\CertifiedElectionResultFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $election_id
 * @property int $version_number
 * @property bool $is_current
 * @property int|null $supersedes_result_id
 * @property int|null $superseded_by_result_id
 * @property CarbonImmutable|null $superseded_at
 * @property int $authoritative_roll_version_id
 * @property array<string, mixed> $turnout_basis_snapshot
 * @property array<string, mixed> $frozen_totals_snapshot
 * @property array<string, mixed> $adjudication_snapshot
 * @property string $snapshot_sha256
 * @property string $authority_reference
 * @property string|null $certification_notes
 * @property string|null $supersession_authority_reference
 * @property string|null $supersession_reason
 * @property int $certified_by_user_id
 * @property CarbonImmutable $certified_at
 * @property CarbonImmutable $certification_date_local
 * @property string|null $idempotency_key
 * @property CarbonImmutable $created_at
 */
class CertifiedElectionResult extends Model
{
    /** @use HasFactory<CertifiedElectionResultFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    protected $table = 'election_certified_results';

    protected $fillable = [
        'id',
        'election_id',
        'version_number',
        'is_current',
        'supersedes_result_id',
        'superseded_by_result_id',
        'superseded_at',
        'authoritative_roll_version_id',
        'turnout_basis_snapshot',
        'frozen_totals_snapshot',
        'adjudication_snapshot',
        'snapshot_sha256',
        'authority_reference',
        'certification_notes',
        'supersession_authority_reference',
        'supersession_reason',
        'certified_by_user_id',
        'certified_at',
        'certification_date_local',
        'idempotency_key',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'version_number' => 'integer',
            'is_current' => 'boolean',
            'superseded_at' => 'immutable_datetime',
            'turnout_basis_snapshot' => 'array',
            'frozen_totals_snapshot' => 'array',
            'adjudication_snapshot' => 'array',
            'certified_at' => 'immutable_datetime',
            'certification_date_local' => 'immutable_date',
            'created_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Election, $this> */
    public function election(): BelongsTo
    {
        return $this->belongsTo(Election::class, 'election_id');
    }

    /** @return BelongsTo<ElectionVoterRollVersion, $this> */
    public function authoritativeRollVersion(): BelongsTo
    {
        return $this->belongsTo(ElectionVoterRollVersion::class, 'authoritative_roll_version_id');
    }

    /** @return BelongsTo<CertifiedElectionResult, $this> */
    public function supersedesResult(): BelongsTo
    {
        return $this->belongsTo(self::class, 'supersedes_result_id');
    }

    /** @return BelongsTo<CertifiedElectionResult, $this> */
    public function supersededByResult(): BelongsTo
    {
        return $this->belongsTo(self::class, 'superseded_by_result_id');
    }

    /** @return BelongsTo<User, $this> */
    public function certifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'certified_by_user_id');
    }
}
