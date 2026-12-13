<?php

namespace Tests\Feature;

use App\Enums\LegacyDiscrepancyClassification;
use App\Enums\LegacyDiscrepancyCode;
use App\Enums\LegacyDiscrepancyDispositionStatus;
use App\Enums\LegacySourceCollection;
use App\Enums\Permission;
use App\Models\ConfirmedPayment;
use App\Models\LegacyDiscrepancyDisposition;
use App\Models\LegacyImportBatch;
use App\Models\LegacyReconciliationDiscrepancy;
use App\Models\LegacyStagedRecord;
use App\Models\Member;
use App\Models\Obligation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LegacyDiscrepancyDispositionWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_authorized_staff_records_attributable_q25_disposition_without_mutating_raw_staged_records_or_operational_tables(): void
    {
        $this->artisan('acms:stage-legacy-dataset', ['--synthetic' => true])
            ->assertSuccessful();

        $batch = LegacyImportBatch::query()->sole();
        $discrepancy = LegacyReconciliationDiscrepancy::query()
            ->where('batch_id', $batch->id)
            ->where('legacy_source_collection', LegacySourceCollection::Users)
            ->where('discrepancy_code', LegacyDiscrepancyCode::SentinelZeroDate)
            ->where('legacy_source_record_ref', '102')
            ->sole();

        $stagedRecordBefore = $discrepancy->stagedRecord;
        $this->assertNotNull($stagedRecordBefore);
        $rawPayloadBefore = $stagedRecordBefore->raw_payload;
        $recordedStatusBefore = $stagedRecordBefore->recorded_status;
        $recordedAmountBefore = $stagedRecordBefore->recorded_amount?->toDecimalString();
        $conversionStateBefore = $stagedRecordBefore->conversion_state;

        $operationalCountsBefore = [
            'members' => Member::query()->count(),
            'obligations' => Obligation::query()->count(),
            'confirmed_payments' => ConfirmedPayment::query()->count(),
        ];

        $reviewer = User::factory()->create(['email' => 'reviewer.q25@synthetic.acms.test']);
        $reviewer->grantPermission(Permission::ViewMigrationReconciliation);
        $reviewer->grantPermission(Permission::RecordMigrationDispositions);

        $response = $this->actingAs($reviewer)->post(
            '/staff/migration/reconciliation/'.$batch->id.'/discrepancies/'.$discrepancy->id.'/dispositions',
            [
                'classification' => LegacyDiscrepancyClassification::SourceGap->value,
                'disposition_status' => LegacyDiscrepancyDispositionStatus::AcceptedSourceGap->value,
                'rationale' => '  Legacy MariaDB stored 0000-00-00 for birth date; no historical birth date exists in source records.  ',
                'external_authority_reference' => '  Q27-GOV-2026-09  ',
            ],
        );

        $response
            ->assertRedirect('/staff/migration/reconciliation/'.$batch->id)
            ->assertSessionHas('status', 'Discrepancy disposition recorded in audit history.');

        $discrepancyAfter = $discrepancy->fresh();
        $this->assertNotNull($discrepancyAfter);
        $this->assertSame(LegacyDiscrepancyClassification::SourceGap, $discrepancyAfter->classification);
        $this->assertSame(LegacyDiscrepancyDispositionStatus::AcceptedSourceGap, $discrepancyAfter->disposition_status);

        $event = LegacyDiscrepancyDisposition::query()->sole();
        $this->assertSame($discrepancy->id, $event->discrepancy_id);
        $this->assertSame($reviewer->id, $event->actor_user_id);
        $this->assertSame('UTC', $event->occurred_at->utc()->getTimezone()->getName());
        $this->assertSame(LegacyDiscrepancyClassification::Unclassified, $event->previous_classification);
        $this->assertSame(LegacyDiscrepancyClassification::SourceGap, $event->new_classification);
        $this->assertSame(LegacyDiscrepancyDispositionStatus::Open, $event->previous_status);
        $this->assertSame(LegacyDiscrepancyDispositionStatus::AcceptedSourceGap, $event->new_status);
        $this->assertSame(
            'Legacy MariaDB stored 0000-00-00 for birth date; no historical birth date exists in source records.',
            $event->rationale,
        );
        $this->assertSame('Q27-GOV-2026-09', $event->external_authority_reference);

        $stagedRecordAfter = LegacyStagedRecord::query()->findOrFail($stagedRecordBefore->id);
        $this->assertSame($rawPayloadBefore, $stagedRecordAfter->raw_payload);
        $this->assertSame($recordedStatusBefore, $stagedRecordAfter->recorded_status);
        $this->assertSame($recordedAmountBefore, $stagedRecordAfter->recorded_amount?->toDecimalString());
        $this->assertSame($conversionStateBefore, $stagedRecordAfter->conversion_state);

        $this->assertSame($operationalCountsBefore, [
            'members' => Member::query()->count(),
            'obligations' => Obligation::query()->count(),
            'confirmed_payments' => ConfirmedPayment::query()->count(),
        ]);

        $this->actingAs($reviewer)
            ->get('/staff/migration/reconciliation/'.$batch->id.'?code=sentinel_zero_date&collection=users')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->has('discrepancies', 1)
                ->where('discrepancies.0.classification', 'source_gap')
                ->where('discrepancies.0.dispositionStatus', 'accepted_source_gap')
                ->has('discrepancies.0.dispositions', 1)
                ->where('discrepancies.0.dispositions.0.actorEmail', 'reviewer.q25@synthetic.acms.test')
                ->where('discrepancies.0.dispositions.0.previousClassification', 'unclassified')
                ->where('discrepancies.0.dispositions.0.newClassification', 'source_gap')
                ->where('discrepancies.0.dispositions.0.previousStatus', 'open')
                ->where('discrepancies.0.dispositions.0.newStatus', 'accepted_source_gap')
                ->where('discrepancies.0.dispositions.0.externalAuthorityReference', 'Q27-GOV-2026-09')
            );
    }

    public function test_rejects_classifying_conversion_defect_as_accepted_source_gap_with_clear_validation_feedback(): void
    {
        $batch = LegacyImportBatch::factory()->create();
        $discrepancy = LegacyReconciliationDiscrepancy::factory()->create([
            'batch_id' => $batch->id,
            'classification' => LegacyDiscrepancyClassification::Unclassified,
            'disposition_status' => LegacyDiscrepancyDispositionStatus::Open,
        ]);

        $reviewer = User::factory()->create();
        $reviewer->grantPermission(Permission::RecordMigrationDispositions);

        $response = $this->actingAs($reviewer)
            ->from('/staff/migration/reconciliation/'.$batch->id)
            ->post(
                '/staff/migration/reconciliation/'.$batch->id.'/discrepancies/'.$discrepancy->id.'/dispositions',
                [
                    'classification' => LegacyDiscrepancyClassification::ConversionDefect->value,
                    'disposition_status' => LegacyDiscrepancyDispositionStatus::AcceptedSourceGap->value,
                    'rationale' => 'Attempting to hide a conversion defect as an accepted source gap.',
                ],
            );

        $response
            ->assertRedirect('/staff/migration/reconciliation/'.$batch->id)
            ->assertSessionHasErrors('disposition_status');

        $errorMessage = (string) session('errors')->first('disposition_status');
        $this->assertStringContainsString('conversion_defect', $errorMessage);
        $this->assertStringContainsString('accepted_source_gap', $errorMessage);

        $this->assertSame(0, LegacyDiscrepancyDisposition::query()->count());
        $this->assertSame(LegacyDiscrepancyClassification::Unclassified, $discrepancy->fresh()?->classification);
        $this->assertSame(LegacyDiscrepancyDispositionStatus::Open, $discrepancy->fresh()?->disposition_status);

        $excludedDefectResponse = $this->actingAs($reviewer)
            ->from('/staff/migration/reconciliation/'.$batch->id)
            ->post(
                '/staff/migration/reconciliation/'.$batch->id.'/discrepancies/'.$discrepancy->id.'/dispositions',
                [
                    'classification' => LegacyDiscrepancyClassification::ConversionDefect->value,
                    'disposition_status' => LegacyDiscrepancyDispositionStatus::ExplicitlyExcluded->value,
                    'rationale' => 'Attempting to exclude a conversion defect without fixing it.',
                ],
            );

        $excludedDefectResponse
            ->assertRedirect('/staff/migration/reconciliation/'.$batch->id)
            ->assertSessionHasErrors('disposition_status');

        $excludedError = (string) session('errors')->first('disposition_status');
        $this->assertStringContainsString('conversion_defect', $excludedError);
        $this->assertStringContainsString('explicitly_excluded', $excludedError);
        $this->assertSame(0, LegacyDiscrepancyDisposition::query()->count());
        $this->assertSame(LegacyDiscrepancyClassification::Unclassified, $discrepancy->fresh()?->classification);
        $this->assertSame(LegacyDiscrepancyDispositionStatus::Open, $discrepancy->fresh()?->disposition_status);
    }

    public function test_records_explicitly_excluded_source_gap_disposition_without_mutating_staged_records_or_counting_as_converted(): void
    {
        $this->artisan('acms:stage-legacy-dataset', ['--synthetic' => true])
            ->assertSuccessful();

        $batch = LegacyImportBatch::query()->sole();
        $discrepancy = LegacyReconciliationDiscrepancy::query()
            ->where('batch_id', $batch->id)
            ->where('legacy_source_collection', LegacySourceCollection::PaymentsArchive2024)
            ->where('discrepancy_code', LegacyDiscrepancyCode::NegativeOrZeroArchiveAmount)
            ->where('legacy_source_record_ref', '1004')
            ->sole();

        $stagedBefore = $discrepancy->stagedRecord;
        $this->assertNotNull($stagedBefore);
        $conversionStateBefore = $stagedBefore->conversion_state;

        $reviewer = User::factory()->create(['email' => 'reviewer.exclude@synthetic.acms.test']);
        $reviewer->grantPermission(Permission::ViewMigrationReconciliation);
        $reviewer->grantPermission(Permission::RecordMigrationDispositions);

        $this->actingAs($reviewer)
            ->from('/staff/migration/reconciliation/'.$batch->id)
            ->post(
                '/staff/migration/reconciliation/'.$batch->id.'/discrepancies/'.$discrepancy->id.'/dispositions',
                [
                    'classification' => LegacyDiscrepancyClassification::SourceGap->value,
                    'disposition_status' => LegacyDiscrepancyDispositionStatus::ExplicitlyExcluded->value,
                    'rationale' => 'Archived credit reversal row explicitly excluded from live operational conversion pending finance sign-off.',
                    'external_authority_reference' => 'FIN-ARCHIVE-EXCL-01',
                ],
            )
            ->assertRedirect('/staff/migration/reconciliation/'.$batch->id)
            ->assertSessionHasNoErrors();

        $this->assertSame(LegacyDiscrepancyDispositionStatus::ExplicitlyExcluded, $discrepancy->fresh()?->disposition_status);
        $this->assertSame($conversionStateBefore, $stagedBefore->fresh()?->conversion_state);
        $this->assertSame(0, $batch->fresh()?->converted_record_count);
        $this->assertSame(0, Member::query()->count());
        $this->assertSame(0, Obligation::query()->count());
        $this->assertSame(0, ConfirmedPayment::query()->count());

        $this->actingAs($reviewer)
            ->get('/staff/migration/reconciliation/'.$batch->id)
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('conversionCompleteness.isStageOnly', true)
                ->where('conversionCompleteness.stagedCount', 35)
                ->where('conversionCompleteness.operationalCount', 0)
                ->where('conversionCompleteness.convertedCount', 0)
                ->where('conversionCompleteness.dispositionOnlyNotConvertedCount', 1)
                ->where('sourceInventory.totals.mappedCount', 0)
                ->where('sourceInventory.totals.explicitlyExcludedCount', 1)
                ->where('productionMigrationReadiness.discrepancySummary.explicitlyExcluded', 1)
                ->where('productionMigrationReadiness.status', 'not_ready')
            );
    }

    public function test_validates_required_rationale_explicit_classification_and_batch_ownership(): void
    {
        $batchA = LegacyImportBatch::factory()->create();
        $batchB = LegacyImportBatch::factory()->create();
        $discrepancy = LegacyReconciliationDiscrepancy::factory()->create([
            'batch_id' => $batchA->id,
        ]);

        $reviewer = User::factory()->create();
        $reviewer->grantPermission(Permission::RecordMigrationDispositions);

        $this->actingAs($reviewer)
            ->from('/staff/migration/reconciliation/'.$batchA->id)
            ->post(
                '/staff/migration/reconciliation/'.$batchA->id.'/discrepancies/'.$discrepancy->id.'/dispositions',
                [
                    'classification' => LegacyDiscrepancyClassification::Unclassified->value,
                    'disposition_status' => LegacyDiscrepancyDispositionStatus::Open->value,
                    'rationale' => '   ',
                ],
            )
            ->assertRedirect('/staff/migration/reconciliation/'.$batchA->id)
            ->assertSessionHasErrors(['classification', 'rationale']);

        $this->actingAs($reviewer)
            ->post(
                '/staff/migration/reconciliation/'.$batchB->id.'/discrepancies/'.$discrepancy->id.'/dispositions',
                [
                    'classification' => LegacyDiscrepancyClassification::SourceGap->value,
                    'disposition_status' => LegacyDiscrepancyDispositionStatus::AcceptedSourceGap->value,
                    'rationale' => 'Cross-batch tampering must fail.',
                ],
            )
            ->assertNotFound();

        $this->assertSame(0, LegacyDiscrepancyDisposition::query()->count());
    }

    public function test_sequential_dispositions_append_history_and_rerunning_staging_preserves_classifications_dispositions_and_audit_trail(): void
    {
        $this->artisan('acms:stage-legacy-dataset', ['--synthetic' => true])
            ->assertSuccessful();

        $batch = LegacyImportBatch::query()->sole();
        $discrepancy = LegacyReconciliationDiscrepancy::query()
            ->where('batch_id', $batch->id)
            ->where('legacy_source_collection', LegacySourceCollection::UserPayments)
            ->where('discrepancy_code', LegacyDiscrepancyCode::PrefilledPendingAmount)
            ->where('legacy_source_record_ref', '5002')
            ->sole();

        $reviewerOne = User::factory()->create(['email' => 'reviewer.one@synthetic.acms.test']);
        $reviewerOne->grantPermission(Permission::RecordMigrationDispositions);

        $reviewerTwo = User::factory()->create(['email' => 'reviewer.two@synthetic.acms.test']);
        $reviewerTwo->grantPermission(Permission::RecordMigrationDispositions);

        $this->actingAs($reviewerOne)->post(
            '/staff/migration/reconciliation/'.$batch->id.'/discrepancies/'.$discrepancy->id.'/dispositions',
            [
                'classification' => LegacyDiscrepancyClassification::ConversionDefect->value,
                'disposition_status' => LegacyDiscrepancyDispositionStatus::Open->value,
                'rationale' => 'Initial triage: verify whether staging mapper misread amount_paid on PENDING row.',
                'external_authority_reference' => null,
            ],
        )->assertRedirect();

        $this->actingAs($reviewerTwo)->post(
            '/staff/migration/reconciliation/'.$batch->id.'/discrepancies/'.$discrepancy->id.'/dispositions',
            [
                'classification' => LegacyDiscrepancyClassification::SourceGap->value,
                'disposition_status' => LegacyDiscrepancyDispositionStatus::RequiresExternalAdjudication->value,
                'rationale' => 'Confirmed raw legacy row itself prefilled amount_paid on PENDING status; escalated under Q27.',
                'external_authority_reference' => 'Q27-TREASURER-2026-14',
            ],
        )->assertRedirect();

        $initialDiscrepancyCount = LegacyReconciliationDiscrepancy::query()->where('batch_id', $batch->id)->count();
        $initialStagedCount = LegacyStagedRecord::query()->where('batch_id', $batch->id)->count();

        $this->artisan('acms:stage-legacy-dataset', ['--synthetic' => true])
            ->assertSuccessful();

        $this->assertSame($initialDiscrepancyCount, LegacyReconciliationDiscrepancy::query()->where('batch_id', $batch->id)->count());
        $this->assertSame($initialStagedCount, LegacyStagedRecord::query()->where('batch_id', $batch->id)->count());

        $discrepancyAfterRerun = $discrepancy->fresh();
        $this->assertNotNull($discrepancyAfterRerun);
        $this->assertSame(LegacyDiscrepancyClassification::SourceGap, $discrepancyAfterRerun->classification);
        $this->assertSame(LegacyDiscrepancyDispositionStatus::RequiresExternalAdjudication, $discrepancyAfterRerun->disposition_status);

        $history = $discrepancyAfterRerun->dispositions()->with('actor:id,email')->get();
        $this->assertCount(2, $history);

        $latest = $history[0];
        $earliest = $history[1];

        $this->assertSame('reviewer.two@synthetic.acms.test', $latest->actor?->email);
        $this->assertSame(LegacyDiscrepancyClassification::ConversionDefect, $latest->previous_classification);
        $this->assertSame(LegacyDiscrepancyClassification::SourceGap, $latest->new_classification);
        $this->assertSame(LegacyDiscrepancyDispositionStatus::Open, $latest->previous_status);
        $this->assertSame(LegacyDiscrepancyDispositionStatus::RequiresExternalAdjudication, $latest->new_status);
        $this->assertSame('Q27-TREASURER-2026-14', $latest->external_authority_reference);

        $this->assertSame('reviewer.one@synthetic.acms.test', $earliest->actor?->email);
        $this->assertSame(LegacyDiscrepancyClassification::Unclassified, $earliest->previous_classification);
        $this->assertSame(LegacyDiscrepancyClassification::ConversionDefect, $earliest->new_classification);
        $this->assertSame(LegacyDiscrepancyDispositionStatus::Open, $earliest->previous_status);
        $this->assertSame(LegacyDiscrepancyDispositionStatus::Open, $earliest->new_status);
        $this->assertNull($earliest->external_authority_reference);
    }
}
