<?php

namespace Database\Factories;

use App\Enums\LegacyConversionScope;
use App\Enums\LegacyMediaCategory;
use App\Enums\LegacyMediaDisposition;
use App\Models\LegacyConversionRun;
use App\Models\LegacyImportBatch;
use App\Models\LegacyMediaArtifact;
use App\Models\Member;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<LegacyMediaArtifact>
 */
class LegacyMediaArtifactFactory extends Factory
{
    protected $model = LegacyMediaArtifact::class;

    public function definition(): array
    {
        $entryKey = 'syn-entry-'.Str::lower(Str::random(10));
        $sha = hash('sha256', $entryKey);

        return [
            'batch_id' => LegacyImportBatch::factory(),
            'last_conversion_run_id' => LegacyConversionRun::factory()->state([
                'conversion_scope' => LegacyConversionScope::Media,
                'mapping_version' => 'media-v1',
            ]),
            'legacy_source_dataset' => 'synthetic-legacy-rehearsal-v1',
            'manifest_entry_key' => $entryKey,
            'media_category' => LegacyMediaCategory::Proof,
            'source_collection' => 'user_payments',
            'source_record_ref' => '5001',
            'source_relative_path' => 'proofs/2025/receipt.png',
            'original_basename' => 'receipt.png',
            'normalized_basename' => 'receipt.png',
            'content_version' => 1,
            'source_version' => 'synthetic-media-v1',
            'claimed_owner_legacy_ref' => '101',
            'owner_member_id' => Member::factory(),
            'owner_identity_candidate_id' => null,
            'linked_payment_submission_id' => null,
            'linked_payment_review_attempt_id' => null,
            'linked_election_candidate_id' => null,
            'disposition' => LegacyMediaDisposition::Recovered,
            'is_restricted' => false,
            'is_historical_read_only' => true,
            'expected_sha256' => $sha,
            'actual_sha256' => $sha,
            'storage_disk' => 'legacy_media',
            'storage_key' => 'recovered/proof/'.Str::uuid()->toString().'.png',
            'detected_mime_type' => 'image/png',
            'size_bytes' => 128,
            'disposition_reason_code' => 'verified_original_recovered',
            'disposition_summary' => 'Verified synthetic original archived to private storage.',
            'provenance_metadata' => [],
            'verified_at' => CarbonImmutable::now('UTC'),
        ];
    }

    public function absentOriginal(): static
    {
        return $this->state(fn (): array => [
            'disposition' => LegacyMediaDisposition::AbsentOriginal,
            'is_restricted' => true,
            'owner_member_id' => null,
            'actual_sha256' => null,
            'storage_disk' => null,
            'storage_key' => null,
            'detected_mime_type' => null,
            'size_bytes' => null,
            'verified_at' => null,
            'disposition_reason_code' => 'source_original_absent',
            'disposition_summary' => 'Source media original was not present at the declared manifest path.',
        ]);
    }

    public function corruptPayload(): static
    {
        return $this->state(fn (): array => [
            'disposition' => LegacyMediaDisposition::CorruptPayload,
            'is_restricted' => true,
            'owner_member_id' => null,
            'storage_disk' => null,
            'storage_key' => null,
            'detected_mime_type' => null,
            'size_bytes' => null,
            'verified_at' => null,
            'disposition_reason_code' => 'corrupt_payload',
            'disposition_summary' => 'Source payload failed integrity or content verification.',
        ]);
    }

    public function unbound(): static
    {
        return $this->state(fn (): array => [
            'disposition' => LegacyMediaDisposition::Unbound,
            'is_restricted' => true,
            'storage_key' => 'restricted/proof/'.Str::uuid()->toString().'.png',
            'disposition_reason_code' => 'archived_without_operational_target',
            'disposition_summary' => 'Archived in restricted private custody without a matched operational target.',
        ]);
    }
}
