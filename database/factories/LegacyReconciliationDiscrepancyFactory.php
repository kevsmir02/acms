<?php

namespace Database\Factories;

use App\Enums\LegacyDiscrepancyClassification;
use App\Enums\LegacyDiscrepancyCode;
use App\Enums\LegacyDiscrepancyDispositionStatus;
use App\Enums\LegacySourceCollection;
use App\Models\LegacyImportBatch;
use App\Models\LegacyReconciliationDiscrepancy;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<LegacyReconciliationDiscrepancy> */
class LegacyReconciliationDiscrepancyFactory extends Factory
{
    protected $model = LegacyReconciliationDiscrepancy::class;

    public function definition(): array
    {
        return [
            'batch_id' => LegacyImportBatch::factory(),
            'staged_record_id' => null,
            'legacy_source_collection' => LegacySourceCollection::Users,
            'legacy_source_record_ref' => null,
            'discrepancy_code' => LegacyDiscrepancyCode::SentinelZeroDate,
            'classification' => LegacyDiscrepancyClassification::Unclassified,
            'disposition_status' => LegacyDiscrepancyDispositionStatus::Open,
            'summary' => 'Synthetic anomaly detected during legacy staging rehearsal.',
            'details' => ['signal' => 'synthetic'],
            'detected_at' => now()->utc(),
        ];
    }
}
