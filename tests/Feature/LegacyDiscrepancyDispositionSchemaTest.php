<?php

namespace Tests\Feature;

use App\Enums\LegacyDiscrepancyClassification;
use App\Enums\LegacyDiscrepancyDispositionStatus;
use App\Models\LegacyDiscrepancyDisposition;
use App\Models\LegacyImportBatch;
use App\Models\LegacyReconciliationDiscrepancy;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

class LegacyDiscrepancyDispositionSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_persists_attributable_disposition_event_and_enforces_immutability(): void
    {
        $actor = User::factory()->create();
        $batch = LegacyImportBatch::factory()->create();
        $discrepancy = LegacyReconciliationDiscrepancy::factory()->create([
            'batch_id' => $batch->id,
        ]);

        $occurredAt = CarbonImmutable::parse('2026-12-10T10:15:30Z');

        $event = LegacyDiscrepancyDisposition::query()->create([
            'discrepancy_id' => $discrepancy->id,
            'actor_user_id' => $actor->id,
            'occurred_at' => $occurredAt,
            'previous_classification' => LegacyDiscrepancyClassification::Unclassified,
            'new_classification' => LegacyDiscrepancyClassification::SourceGap,
            'previous_status' => LegacyDiscrepancyDispositionStatus::Open,
            'new_status' => LegacyDiscrepancyDispositionStatus::AcceptedSourceGap,
            'rationale' => 'Historical sentinel zero date confirmed unrecoverable in legacy export.',
            'external_authority_reference' => 'Q27-BOARD-2026-01',
        ]);

        $fresh = LegacyDiscrepancyDisposition::query()->findOrFail($event->id);

        $this->assertSame($discrepancy->id, $fresh->discrepancy_id);
        $this->assertSame($actor->id, $fresh->actor_user_id);
        $this->assertSame('2026-12-10T10:15:30+00:00', $fresh->occurred_at->utc()->toIso8601String());
        $this->assertSame(LegacyDiscrepancyClassification::Unclassified, $fresh->previous_classification);
        $this->assertSame(LegacyDiscrepancyClassification::SourceGap, $fresh->new_classification);
        $this->assertSame(LegacyDiscrepancyDispositionStatus::Open, $fresh->previous_status);
        $this->assertSame(LegacyDiscrepancyDispositionStatus::AcceptedSourceGap, $fresh->new_status);
        $this->assertSame('Q27-BOARD-2026-01', $fresh->external_authority_reference);

        $this->assertCount(1, $discrepancy->dispositions()->get());

        try {
            $fresh->update(['rationale' => 'Mutated rationale']);
            $this->fail('Expected LogicException when attempting to update an immutable disposition event.');
        } catch (LogicException) {
            $this->assertSame(
                'Historical sentinel zero date confirmed unrecoverable in legacy export.',
                $fresh->fresh()?->rationale,
            );
        }

        try {
            $fresh->delete();
            $this->fail('Expected LogicException when attempting to delete an immutable disposition event.');
        } catch (LogicException) {
            $this->assertNotNull($fresh->fresh());
        }
    }

    public function test_database_constraints_reject_conversion_defect_as_accepted_source_gap(): void
    {
        $actor = User::factory()->create();
        $discrepancy = LegacyReconciliationDiscrepancy::factory()->create();

        try {
            DB::table('legacy_discrepancy_dispositions')->insert([
                'discrepancy_id' => $discrepancy->id,
                'actor_user_id' => $actor->id,
                'occurred_at' => now()->utc(),
                'previous_classification' => LegacyDiscrepancyClassification::Unclassified->value,
                'new_classification' => LegacyDiscrepancyClassification::ConversionDefect->value,
                'previous_status' => LegacyDiscrepancyDispositionStatus::Open->value,
                'new_status' => LegacyDiscrepancyDispositionStatus::AcceptedSourceGap->value,
                'rationale' => 'Invalid Q25 combination.',
                'external_authority_reference' => null,
            ]);
            $this->fail('Expected QueryException for conversion_defect + accepted_source_gap.');
        } catch (QueryException $exception) {
            $this->assertSame('23514', (string) $exception->getCode());
        }
    }

    public function test_database_constraints_reject_unclassified_new_classification_and_blank_fields(): void
    {
        $actor = User::factory()->create();
        $discrepancy = LegacyReconciliationDiscrepancy::factory()->create();

        try {
            DB::transaction(static function () use ($discrepancy, $actor): void {
                DB::table('legacy_discrepancy_dispositions')->insert([
                    'discrepancy_id' => $discrepancy->id,
                    'actor_user_id' => $actor->id,
                    'occurred_at' => now()->utc(),
                    'previous_classification' => LegacyDiscrepancyClassification::Unclassified->value,
                    'new_classification' => LegacyDiscrepancyClassification::Unclassified->value,
                    'previous_status' => LegacyDiscrepancyDispositionStatus::Open->value,
                    'new_status' => LegacyDiscrepancyDispositionStatus::Open->value,
                    'rationale' => 'Must classify explicitly.',
                    'external_authority_reference' => null,
                ]);
            });
            $this->fail('Expected QueryException for unclassified new_classification.');
        } catch (QueryException $exception) {
            $this->assertSame('23514', (string) $exception->getCode());
        }

        try {
            DB::transaction(static function () use ($discrepancy, $actor): void {
                DB::table('legacy_discrepancy_dispositions')->insert([
                    'discrepancy_id' => $discrepancy->id,
                    'actor_user_id' => $actor->id,
                    'occurred_at' => now()->utc(),
                    'previous_classification' => LegacyDiscrepancyClassification::Unclassified->value,
                    'new_classification' => LegacyDiscrepancyClassification::SourceGap->value,
                    'previous_status' => LegacyDiscrepancyDispositionStatus::Open->value,
                    'new_status' => LegacyDiscrepancyDispositionStatus::AcceptedSourceGap->value,
                    'rationale' => '   ',
                    'external_authority_reference' => null,
                ]);
            });
            $this->fail('Expected QueryException for blank rationale.');
        } catch (QueryException $exception) {
            $this->assertSame('23514', (string) $exception->getCode());
        }

        try {
            DB::transaction(static function () use ($discrepancy, $actor): void {
                DB::table('legacy_discrepancy_dispositions')->insert([
                    'discrepancy_id' => $discrepancy->id,
                    'actor_user_id' => $actor->id,
                    'occurred_at' => now()->utc(),
                    'previous_classification' => LegacyDiscrepancyClassification::Unclassified->value,
                    'new_classification' => LegacyDiscrepancyClassification::SourceGap->value,
                    'previous_status' => LegacyDiscrepancyDispositionStatus::Open->value,
                    'new_status' => LegacyDiscrepancyDispositionStatus::AcceptedSourceGap->value,
                    'rationale' => 'Valid rationale.',
                    'external_authority_reference' => '   ',
                ]);
            });
            $this->fail('Expected QueryException for blank non-null external_authority_reference.');
        } catch (QueryException $exception) {
            $this->assertSame('23514', (string) $exception->getCode());
        }
    }

    public function test_foreign_key_restrict_protects_actor_and_discrepancy(): void
    {
        $actor = User::factory()->create();
        $discrepancy = LegacyReconciliationDiscrepancy::factory()->create();

        LegacyDiscrepancyDisposition::query()->create([
            'discrepancy_id' => $discrepancy->id,
            'actor_user_id' => $actor->id,
            'occurred_at' => now()->utc(),
            'previous_classification' => LegacyDiscrepancyClassification::Unclassified,
            'new_classification' => LegacyDiscrepancyClassification::ConversionDefect,
            'previous_status' => LegacyDiscrepancyDispositionStatus::Open,
            'new_status' => LegacyDiscrepancyDispositionStatus::Resolved,
            'rationale' => 'Staging parser defect fixed and re-verified.',
            'external_authority_reference' => null,
        ]);

        try {
            DB::transaction(static function () use ($actor): void {
                DB::table('users')->where('id', $actor->id)->delete();
            });
            $this->fail('Expected QueryException when deleting referenced actor user.');
        } catch (QueryException $exception) {
            $this->assertSame('23001', (string) $exception->getCode());
        }

        try {
            DB::transaction(static function () use ($discrepancy): void {
                DB::table('legacy_reconciliation_discrepancies')->where('id', $discrepancy->id)->delete();
            });
            $this->fail('Expected QueryException when deleting referenced discrepancy.');
        } catch (QueryException $exception) {
            $this->assertSame('23001', (string) $exception->getCode());
        }
    }
}
