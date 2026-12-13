<?php

namespace App\Models;

use App\Enums\RecoveryRehearsalStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property RecoveryRehearsalStatus $status
 * @property bool $is_synthetic
 * @property int $private_objects_count
 * @property int $private_objects_total_bytes
 * @property int $capture_duration_ms
 * @property int|null $restore_duration_ms
 * @property int $proposed_rto_limit_seconds
 * @property int $proposed_rpo_limit_seconds
 * @property bool|null $within_proposed_rto
 * @property bool|null $counts_match_100_percent
 * @property bool|null $signed_totals_match_100_percent
 * @property bool|null $artifact_hashes_match_100_percent
 * @property bool|null $ownership_and_denials_verified
 * @property array<string, mixed> $pre_backup_verification
 * @property array<string, mixed> $post_restore_verification
 * @property list<string> $authority_holds
 * @property CarbonImmutable $captured_at
 * @property CarbonImmutable|null $restored_at
 * @property CarbonImmutable|null $verified_at
 */
class MigrationRecoveryRehearsal extends Model
{
    protected $fillable = [
        'recovery_key',
        'rehearsal_run_id',
        'dataset_id',
        'status',
        'is_synthetic',
        'authorization_reference',
        'initiated_by_user_id',
        'bundle_disk',
        'bundle_directory',
        'bundle_manifest_sha256',
        'database_snapshot_sha256',
        'private_objects_count',
        'private_objects_total_bytes',
        'capture_duration_ms',
        'restore_duration_ms',
        'proposed_rto_limit_seconds',
        'proposed_rpo_limit_seconds',
        'within_proposed_rto',
        'counts_match_100_percent',
        'signed_totals_match_100_percent',
        'artifact_hashes_match_100_percent',
        'ownership_and_denials_verified',
        'pre_backup_verification',
        'post_restore_verification',
        'authority_holds',
        'failure_summary',
        'captured_at',
        'restored_at',
        'verified_at',
    ];

    protected $casts = [
        'status' => RecoveryRehearsalStatus::class,
        'is_synthetic' => 'boolean',
        'private_objects_count' => 'integer',
        'private_objects_total_bytes' => 'integer',
        'capture_duration_ms' => 'integer',
        'restore_duration_ms' => 'integer',
        'proposed_rto_limit_seconds' => 'integer',
        'proposed_rpo_limit_seconds' => 'integer',
        'within_proposed_rto' => 'boolean',
        'counts_match_100_percent' => 'boolean',
        'signed_totals_match_100_percent' => 'boolean',
        'artifact_hashes_match_100_percent' => 'boolean',
        'ownership_and_denials_verified' => 'boolean',
        'authority_holds' => 'array',
        'captured_at' => 'immutable_datetime',
        'restored_at' => 'immutable_datetime',
        'verified_at' => 'immutable_datetime',
    ];

    /** @return Attribute<array<string, mixed>, array<string, mixed>> */
    protected function preBackupVerification(): Attribute
    {
        return $this->jsonObjectAttribute();
    }

    /** @return Attribute<array<string, mixed>, array<string, mixed>> */
    protected function postRestoreVerification(): Attribute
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

    /** @return BelongsTo<MigrationRehearsalRun, $this> */
    public function rehearsalRun(): BelongsTo
    {
        return $this->belongsTo(MigrationRehearsalRun::class, 'rehearsal_run_id');
    }

    /** @return BelongsTo<User, $this> */
    public function initiatedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'initiated_by_user_id');
    }
}
