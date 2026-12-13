<?php

namespace Database\Factories;

use App\Enums\HistoricalCogsConflictReason;
use App\Enums\HistoricalCogsEvidenceClassification;
use App\Models\HistoricalCogsImportRun;
use App\Models\HistoricalCogsRecord;
use App\Models\Member;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HistoricalCogsRecord>
 */
class HistoricalCogsRecordFactory extends Factory
{
    protected $model = HistoricalCogsRecord::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        $control = 'PMA-HIST-'.$this->faker->unique()->numerify('2024-####');
        $ref = 'hist-cogs-'.$this->faker->unique()->numerify('######');

        return [
            'import_run_id' => HistoricalCogsImportRun::factory()->completed(),
            'legacy_source_dataset' => 'synthetic-historical-cogs-v1',
            'legacy_source_collection' => 'legacy_cogs_history',
            'legacy_source_record_ref' => $ref,
            'record_fingerprint' => hash('sha256', $ref.'-'.$control),
            'is_synthetic' => true,
            'evidence_classification' => HistoricalCogsEvidenceClassification::IssuedOriginal,
            'is_held' => false,
            'conflict_reason' => null,
            'conflict_details' => [],
            'member_id' => Member::factory(),
            'historical_member_name' => 'Elena Cruz Santos',
            'historical_pma_number' => 'PMA-SYN-1001',
            'historical_prc_number' => '0091001',
            'fiscal_year_id' => null,
            'covered_period_label' => 'FY 2024-2025',
            'control_number_literal' => $control,
            'control_number_normalized' => strtoupper($control),
            'return_source_reference' => 'SYN-PMA-RETURN-2024-01',
            'return_date' => '2024-07-15',
            'return_date_unknown' => false,
            'issued_date' => '2024-07-20',
            'issued_date_unknown' => false,
            'send_channel' => 'email',
            'send_recipient_summary' => 'Synthetic recorded recipient',
            'send_reference' => 'SYN-SEND-'.$this->faker->numerify('####'),
            'sent_at' => CarbonImmutable::parse('2024-07-21T03:00:00Z'),
            'send_date_unknown' => false,
            'communication_notes' => null,
            'artifact_disk' => 'historical_cogs_artifacts',
            'artifact_storage_key' => 'preserved/'.$this->faker->uuid().'.pdf',
            'artifact_original_filename' => 'synthetic-historical-original.pdf',
            'artifact_mime_type' => 'application/pdf',
            'artifact_size_bytes' => 1024,
            'artifact_sha256' => hash('sha256', 'synthetic-pdf-'.$ref),
            'artifact_verified_at' => CarbonImmutable::now('UTC'),
            'provenance_notes' => 'Synthetic historical COGS fixture record.',
            'source_metadata' => [],
        ];
    }

    public function issuedOriginal(): static
    {
        return $this->state(fn (): array => [
            'evidence_classification' => HistoricalCogsEvidenceClassification::IssuedOriginal,
            'is_held' => false,
            'conflict_reason' => null,
            'conflict_details' => [],
        ]);
    }

    public function missingDocument(): static
    {
        return $this->state(fn (): array => [
            'evidence_classification' => HistoricalCogsEvidenceClassification::MissingDocument,
            'is_held' => false,
            'conflict_reason' => null,
            'conflict_details' => [],
            'artifact_disk' => null,
            'artifact_storage_key' => null,
            'artifact_original_filename' => null,
            'artifact_mime_type' => null,
            'artifact_size_bytes' => null,
            'artifact_sha256' => null,
            'artifact_verified_at' => null,
        ]);
    }

    public function conflictingNumber(
        HistoricalCogsConflictReason $reason = HistoricalCogsConflictReason::DuplicateControlInManifest,
    ): static {
        return $this->state(fn (): array => [
            'evidence_classification' => HistoricalCogsEvidenceClassification::ConflictingNumber,
            'is_held' => true,
            'conflict_reason' => $reason,
            'conflict_details' => ['reason' => $reason->value],
            'control_number_literal' => $reason === HistoricalCogsConflictReason::BlankControlNumber ? null : 'PMA-HIST-CONFLICT-01',
            'control_number_normalized' => $reason === HistoricalCogsConflictReason::BlankControlNumber ? null : 'PMA-HIST-CONFLICT-01',
            'artifact_disk' => null,
            'artifact_storage_key' => null,
            'artifact_original_filename' => null,
            'artifact_mime_type' => null,
            'artifact_size_bytes' => null,
            'artifact_sha256' => null,
            'artifact_verified_at' => null,
        ]);
    }

    public function communicationOnly(): static
    {
        return $this->state(fn (): array => [
            'evidence_classification' => HistoricalCogsEvidenceClassification::CommunicationOnly,
            'is_held' => false,
            'conflict_reason' => null,
            'conflict_details' => [],
            'control_number_literal' => null,
            'control_number_normalized' => null,
            'send_channel' => 'email',
            'send_recipient_summary' => 'Synthetic dispatch log entry',
            'send_reference' => 'SYN-COMM-2024-001',
            'sent_at' => CarbonImmutable::parse('2024-08-15T04:30:00Z'),
            'send_date_unknown' => false,
            'communication_notes' => 'Legacy email dispatch log recorded without an original certificate file.',
            'artifact_disk' => null,
            'artifact_storage_key' => null,
            'artifact_original_filename' => null,
            'artifact_mime_type' => null,
            'artifact_size_bytes' => null,
            'artifact_sha256' => null,
            'artifact_verified_at' => null,
        ]);
    }
}
