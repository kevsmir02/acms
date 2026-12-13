<?php

namespace App\Models;

use App\Enums\MigrationRehearsalMode;
use App\Enums\MigrationRehearsalStatus;
use App\Enums\MigrationRepairPolicyMode;
use App\Enums\MigrationReverseTransferStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property MigrationRehearsalMode $run_mode
 * @property MigrationRehearsalStatus $status
 * @property MigrationRepairPolicyMode $repair_policy_mode
 * @property MigrationReverseTransferStatus $reverse_transfer_status
 * @property bool $is_synthetic
 * @property bool $live_cutover_authorized
 * @property bool $final_delta_applied
 * @property bool $operational_writes_started
 * @property array<string, mixed> $checkpoint_state
 * @property array<string, mixed> $stage_results
 * @property array<string, mixed> $reconciliation_snapshot
 * @property list<string> $authority_holds
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable|null $source_frozen_at
 * @property CarbonImmutable|null $final_delta_applied_at
 * @property CarbonImmutable|null $operational_writes_started_at
 * @property CarbonImmutable|null $interrupted_at
 * @property CarbonImmutable|null $completed_at
 * @property CarbonImmutable|null $failed_at
 */
class MigrationRehearsalRun extends Model
{
    protected $fillable = [
        'rehearsal_key',
        'dataset_id',
        'batch_id',
        'parent_rehearsal_run_id',
        'run_mode',
        'status',
        'is_synthetic',
        'live_cutover_authorized',
        'authorization_reference',
        'initiated_by_user_id',
        'election_custodian_user_id',
        'source_manifest_sha256',
        'media_manifest_sha256',
        'historical_cogs_manifest_sha256',
        'election_archive_manifest_sha256',
        'source_frozen_at',
        'source_freeze_digest_sha256',
        'source_frozen_by_user_id',
        'final_delta_applied',
        'final_delta_manifest_sha256',
        'final_delta_applied_at',
        'operational_writes_started',
        'operational_writes_started_at',
        'repair_policy_mode',
        'reverse_transfer_status',
        'checkpoint_stage',
        'checkpoint_state',
        'stage_results',
        'manifest_source_total_count',
        'manifest_operational_targets_count',
        'manifest_restricted_archives_count',
        'manifest_approved_exclusions_count',
        'manifest_unresolved_items_count',
        'manifest_unaccounted_count',
        'reconciliation_snapshot',
        'authority_holds',
        'failure_summary',
        'started_at',
        'interrupted_at',
        'completed_at',
        'failed_at',
    ];

    protected $casts = [
        'run_mode' => MigrationRehearsalMode::class,
        'status' => MigrationRehearsalStatus::class,
        'repair_policy_mode' => MigrationRepairPolicyMode::class,
        'reverse_transfer_status' => MigrationReverseTransferStatus::class,
        'is_synthetic' => 'boolean',
        'live_cutover_authorized' => 'boolean',
        'final_delta_applied' => 'boolean',
        'operational_writes_started' => 'boolean',
        'manifest_source_total_count' => 'integer',
        'manifest_operational_targets_count' => 'integer',
        'manifest_restricted_archives_count' => 'integer',
        'manifest_approved_exclusions_count' => 'integer',
        'manifest_unresolved_items_count' => 'integer',
        'manifest_unaccounted_count' => 'integer',
        'authority_holds' => 'array',
        'source_frozen_at' => 'immutable_datetime',
        'final_delta_applied_at' => 'immutable_datetime',
        'operational_writes_started_at' => 'immutable_datetime',
        'started_at' => 'immutable_datetime',
        'interrupted_at' => 'immutable_datetime',
        'completed_at' => 'immutable_datetime',
        'failed_at' => 'immutable_datetime',
    ];

    /** @return Attribute<array<string, mixed>, array<string, mixed>> */
    protected function checkpointState(): Attribute
    {
        return $this->jsonObjectAttribute();
    }

    /** @return Attribute<array<string, mixed>, array<string, mixed>> */
    protected function stageResults(): Attribute
    {
        return $this->jsonObjectAttribute();
    }

    /** @return Attribute<array<string, mixed>, array<string, mixed>> */
    protected function reconciliationSnapshot(): Attribute
    {
        return $this->jsonObjectAttribute();
    }

    /** @return Attribute<array<string, mixed>, array<string, mixed>> */
    private function jsonObjectAttribute(): Attribute
    {
        return Attribute::make(
            get: static function (mixed $value): array {
                if (is_array($value)) {
                    return $value;
                }

                if (! is_string($value) || trim($value) === '') {
                    return [];
                }

                $decoded = json_decode($value, true);

                return is_array($decoded) ? $decoded : [];
            },
            set: static function (mixed $value): string {
                if (! is_array($value) || $value === []) {
                    return '{}';
                }

                return json_encode($value, JSON_THROW_ON_ERROR);
            },
        );
    }

    /** @return BelongsTo<LegacyImportBatch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(LegacyImportBatch::class, 'batch_id');
    }

    /** @return BelongsTo<self, $this> */
    public function parentRun(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_rehearsal_run_id');
    }

    /** @return BelongsTo<User, $this> */
    public function initiatedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'initiated_by_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function electionCustodianUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'election_custodian_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function sourceFrozenByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'source_frozen_by_user_id');
    }

    /** @return HasMany<MigrationRecoveryRehearsal, $this> */
    public function recoveryRehearsals(): HasMany
    {
        return $this->hasMany(MigrationRecoveryRehearsal::class, 'rehearsal_run_id')
            ->orderByDesc('captured_at')
            ->orderByDesc('id');
    }
}
