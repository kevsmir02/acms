<?php

namespace Tests\Feature;

use App\Enums\LegacyConversionRunStatus;
use App\Enums\LegacyConversionScope;
use App\Enums\LegacyMediaCategory;
use App\Enums\LegacyMediaDisposition;
use App\Models\LegacyConversionRun;
use App\Models\LegacyImportBatch;
use App\Models\LegacyMediaArtifact;
use App\Models\Member;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LegacyMediaSchemaConstraintsTest extends TestCase
{
    use RefreshDatabase;

    public function test_allows_media_scope_and_enforces_active_scope_uniqueness_on_conversion_runs(): void
    {
        $batch = LegacyImportBatch::factory()->create();

        $activeMediaRun = LegacyConversionRun::factory()->create([
            'batch_id' => $batch->id,
            'conversion_scope' => LegacyConversionScope::Media,
            'mapping_version' => 'media-v1',
            'status' => LegacyConversionRunStatus::Running,
        ]);

        $this->assertSame(LegacyConversionScope::Media, $activeMediaRun->conversion_scope);

        $this->expectException(QueryException::class);

        LegacyConversionRun::factory()->create([
            'batch_id' => $batch->id,
            'conversion_scope' => LegacyConversionScope::Media,
            'mapping_version' => 'media-v1',
            'status' => LegacyConversionRunStatus::Running,
        ]);
    }

    public function test_enforces_restriction_owner_storage_and_hash_invariants_on_legacy_media_artifacts(): void
    {
        $batch = LegacyImportBatch::factory()->create();
        $run = LegacyConversionRun::factory()->create([
            'batch_id' => $batch->id,
            'conversion_scope' => LegacyConversionScope::Media,
            'mapping_version' => 'media-v1',
            'status' => LegacyConversionRunStatus::Completed,
            'completed_at' => CarbonImmutable::now('UTC'),
        ]);
        $member = Member::factory()->create();

        try {
            DB::transaction(static function () use ($batch, $run): void {
                LegacyMediaArtifact::factory()->create([
                    'batch_id' => $batch->id,
                    'last_conversion_run_id' => $run->id,
                    'disposition' => LegacyMediaDisposition::Recovered,
                    'is_restricted' => false,
                    'owner_member_id' => null,
                ]);
            });
            $this->fail('Expected QueryException for recovered artifact without owner_member_id.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        try {
            DB::transaction(static function () use ($batch, $run, $member): void {
                LegacyMediaArtifact::factory()->create([
                    'batch_id' => $batch->id,
                    'last_conversion_run_id' => $run->id,
                    'owner_member_id' => $member->id,
                    'disposition' => LegacyMediaDisposition::Unbound,
                    'is_restricted' => false,
                ]);
            });
            $this->fail('Expected QueryException for unbound artifact marked unrestricted.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        try {
            DB::transaction(static function () use ($batch, $run): void {
                LegacyMediaArtifact::factory()->corruptPayload()->create([
                    'batch_id' => $batch->id,
                    'last_conversion_run_id' => $run->id,
                    'storage_disk' => 'legacy_media',
                    'storage_key' => 'restricted/proof/corrupt.png',
                ]);
            });
            $this->fail('Expected QueryException for corrupt payload referencing private storage.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        try {
            DB::transaction(static function () use ($batch, $run, $member): void {
                LegacyMediaArtifact::factory()->create([
                    'batch_id' => $batch->id,
                    'last_conversion_run_id' => $run->id,
                    'owner_member_id' => $member->id,
                    'media_category' => LegacyMediaCategory::Portrait,
                    'detected_mime_type' => 'application/pdf',
                ]);
            });
            $this->fail('Expected QueryException for PDF portrait media.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        try {
            DB::transaction(static function () use ($batch, $run, $member): void {
                LegacyMediaArtifact::factory()->create([
                    'batch_id' => $batch->id,
                    'last_conversion_run_id' => $run->id,
                    'owner_member_id' => $member->id,
                    'actual_sha256' => 'not-a-valid-sha256',
                ]);
            });
            $this->fail('Expected QueryException for invalid SHA-256 format.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        $first = LegacyMediaArtifact::factory()->create([
            'batch_id' => $batch->id,
            'last_conversion_run_id' => $run->id,
            'legacy_source_dataset' => $batch->dataset_id,
            'manifest_entry_key' => 'dup-entry-key',
            'owner_member_id' => $member->id,
            'storage_disk' => 'legacy_media',
            'storage_key' => 'recovered/proof/unique-key-1.png',
        ]);

        $this->assertNotNull($first->id);

        try {
            DB::transaction(static function () use ($batch, $run, $member): void {
                LegacyMediaArtifact::factory()->create([
                    'batch_id' => $batch->id,
                    'last_conversion_run_id' => $run->id,
                    'legacy_source_dataset' => $batch->dataset_id,
                    'manifest_entry_key' => 'dup-entry-key',
                    'owner_member_id' => $member->id,
                    'storage_disk' => 'legacy_media',
                    'storage_key' => 'recovered/proof/unique-key-2.png',
                ]);
            });
            $this->fail('Expected QueryException for duplicate manifest_entry_key in same dataset.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        try {
            DB::transaction(static function () use ($batch, $run, $member): void {
                LegacyMediaArtifact::factory()->create([
                    'batch_id' => $batch->id,
                    'last_conversion_run_id' => $run->id,
                    'legacy_source_dataset' => $batch->dataset_id,
                    'manifest_entry_key' => 'other-entry-key',
                    'owner_member_id' => $member->id,
                    'storage_disk' => 'legacy_media',
                    'storage_key' => 'recovered/proof/unique-key-1.png',
                ]);
            });
            $this->fail('Expected QueryException for duplicate storage_key.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
    }
}
