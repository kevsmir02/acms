<?php

namespace App\Models;

use App\Enums\ElectionCertificationHoldStatus;
use App\Enums\ElectionPreparationStatus;
use App\Enums\ElectionVoterRollVersionStatus;
use App\Enums\ElectionVotingStatus;
use Carbon\CarbonImmutable;
use Database\Factories\ElectionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property CarbonImmutable $voting_opens_at
 * @property CarbonImmutable $voting_closes_at
 * @property ElectionPreparationStatus $preparation_status
 * @property ElectionVotingStatus $voting_status
 * @property bool $is_synthetic_rehearsal
 * @property int $ballot_max_selections
 * @property int $ballot_min_selections
 * @property bool $interim_counts_authorized
 * @property string|null $interim_counts_authority_reference
 * @property CarbonImmutable|null $prepared_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
class Election extends Model
{
    /** @use HasFactory<ElectionFactory> */
    use HasFactory;

    protected $fillable = [
        'election_code',
        'title',
        'scope_label',
        'authority_source',
        'authority_reference',
        'setup_notes',
        'voting_opens_at',
        'voting_closes_at',
        'preparation_status',
        'voting_status',
        'is_synthetic_rehearsal',
        'ballot_max_selections',
        'ballot_min_selections',
        'interim_counts_authorized',
        'interim_counts_authority_reference',
        'prepared_at',
        'prepared_by_user_id',
        'created_by_user_id',
        'updated_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'voting_opens_at' => 'immutable_datetime',
            'voting_closes_at' => 'immutable_datetime',
            'preparation_status' => ElectionPreparationStatus::class,
            'voting_status' => ElectionVotingStatus::class,
            'is_synthetic_rehearsal' => 'boolean',
            'ballot_max_selections' => 'integer',
            'ballot_min_selections' => 'integer',
            'interim_counts_authorized' => 'boolean',
            'prepared_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** @return HasMany<ElectionPosition, $this> */
    public function positions(): HasMany
    {
        return $this->hasMany(ElectionPosition::class, 'election_id')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    /** @return HasMany<ElectionCandidate, $this> */
    public function candidates(): HasMany
    {
        return $this->hasMany(ElectionCandidate::class, 'election_id')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    /** @return HasMany<ElectionSetupEvent, $this> */
    public function setupEvents(): HasMany
    {
        return $this->hasMany(ElectionSetupEvent::class, 'election_id')
            ->orderByDesc('occurred_at')
            ->orderByDesc('id');
    }

    /** @return HasMany<ElectionVoterRollVersion, $this> */
    public function voterRollVersions(): HasMany
    {
        return $this->hasMany(ElectionVoterRollVersion::class, 'election_id')
            ->orderByDesc('version_number');
    }

    /** @return HasOne<ElectionVoterRollVersion, $this> */
    public function currentVoterRollVersion(): HasOne
    {
        return $this->hasOne(ElectionVoterRollVersion::class, 'election_id')
            ->where('is_current', true);
    }

    /** @return HasOne<ElectionVoterRollVersion, $this> */
    public function draftVoterRollVersion(): HasOne
    {
        return $this->hasOne(ElectionVoterRollVersion::class, 'election_id')
            ->where('status', ElectionVoterRollVersionStatus::Draft->value);
    }

    /** @return HasMany<ElectionVoterRollEvent, $this> */
    public function voterRollEvents(): HasMany
    {
        return $this->hasMany(ElectionVoterRollEvent::class, 'election_id')
            ->orderByDesc('occurred_at')
            ->orderByDesc('id');
    }

    /** @return HasMany<ElectionVoterParticipation, $this> */
    public function voterParticipations(): HasMany
    {
        return $this->hasMany(ElectionVoterParticipation::class, 'election_id');
    }

    /** @return HasMany<ElectionBallot, $this> */
    public function ballots(): HasMany
    {
        return $this->hasMany(ElectionBallot::class, 'election_id');
    }

    /** @return HasMany<CertifiedElectionResult, $this> */
    public function certifiedResults(): HasMany
    {
        return $this->hasMany(CertifiedElectionResult::class, 'election_id')
            ->orderByDesc('version_number');
    }

    /** @return HasOne<CertifiedElectionResult, $this> */
    public function currentCertifiedResult(): HasOne
    {
        return $this->hasOne(CertifiedElectionResult::class, 'election_id')
            ->where('is_current', true);
    }

    /** @return HasMany<ElectionCertificationHold, $this> */
    public function certificationHolds(): HasMany
    {
        return $this->hasMany(ElectionCertificationHold::class, 'election_id')
            ->orderByDesc('opened_at')
            ->orderByDesc('id');
    }

    /** @return HasMany<ElectionCertificationHold, $this> */
    public function openCertificationHolds(): HasMany
    {
        return $this->hasMany(ElectionCertificationHold::class, 'election_id')
            ->where('status', ElectionCertificationHoldStatus::Open->value);
    }

    /** @return BelongsTo<User, $this> */
    public function preparedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prepared_by_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }

    public function isDraft(): bool
    {
        return $this->preparation_status === ElectionPreparationStatus::Draft;
    }

    public function isPrepared(): bool
    {
        return $this->preparation_status === ElectionPreparationStatus::Prepared;
    }

    public function manilaYear(): int
    {
        return (int) $this->voting_opens_at->setTimezone('Asia/Manila')->format('Y');
    }

    public static function existsWithCanonicalCode(string $code, ?int $ignoreElectionId = null): bool
    {
        $normalized = mb_strtolower(trim($code));

        $query = static::query()
            ->whereRaw('LOWER(BTRIM(election_code)) = ?', [$normalized]);

        if ($ignoreElectionId !== null) {
            $query->where('id', '!=', $ignoreElectionId);
        }

        return $query->exists();
    }
}
