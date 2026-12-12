<?php

namespace Tests\Feature;

use App\Actions\LegacyStaging\ConvertLegacyMembers;
use App\Console\Commands\ConvertLegacyMembersCommand;
use App\Enums\LegacyConversionRunStatus;
use App\Enums\LegacyConversionUnitStatus;
use App\Enums\LegacyDiscrepancyClassification;
use App\Enums\LegacyDiscrepancyCode;
use App\Enums\LegacyDiscrepancyDispositionStatus;
use App\Enums\LegacySourceCollection;
use App\Enums\Permission;
use App\Models\LegacyConversionRun;
use App\Models\LegacyConversionUnit;
use App\Models\LegacyImportBatch;
use App\Models\LegacyReconciliationDiscrepancy;
use App\Models\LegacyStagedRecord;
use App\Models\Member;
use App\Models\User;
use App\Support\LegacyStaging\LegacyConversionInterruptedException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class LegacyMemberConversionResumabilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_interrupts_resumably_with_max_units_and_resumes_to_stable_completion_without_duplicates(): void
    {
        $operator = $this->createAuthorizedOperator();

        $this->artisan('acms:stage-legacy-dataset', ['--synthetic' => true])
            ->assertSuccessful();
        $batch = LegacyImportBatch::query()->sole();

        $interruptExitCode = Artisan::call('acms:convert-legacy-members', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => $operator->email,
            '--authorization-ref' => 'SYN-H2-RESUME-01',
            '--max-units' => '2',
        ]);
        $interruptOutput = Artisan::output();

        $this->assertSame(ConvertLegacyMembersCommand::EXIT_INTERRUPTED, $interruptExitCode, $interruptOutput);

        $run = LegacyConversionRun::query()->sole();
        $this->assertSame(LegacyConversionRunStatus::Interrupted, $run->status);
        $this->assertNotNull($run->interrupted_at);
        $this->assertNull($run->completed_at);
        $this->assertSame(1, $run->converted_units_count);
        $this->assertSame(1, $run->held_units_count);
        $this->assertSame(0, $run->resumed_count);
        $this->assertSame('users::102', $run->last_processed_cursor);
        $this->assertSame(1, Member::query()->count());
        $this->assertSame(
            7,
            LegacyConversionUnit::query()
                ->where('conversion_run_id', $run->id)
                ->where('status', LegacyConversionUnitStatus::Pending)
                ->count(),
        );

        $firstMemberId = Member::query()->sole()->id;

        $resumeExitCode = Artisan::call('acms:convert-legacy-members', [
            '--resume-run' => (string) $run->id,
            '--synthetic' => true,
            '--operator' => $operator->email,
            '--authorization-ref' => 'SYN-H2-RESUME-01',
        ]);
        $resumeOutput = Artisan::output();

        $this->assertSame(0, $resumeExitCode, $resumeOutput);

        $completedRun = $run->fresh();
        $this->assertNotNull($completedRun);
        $this->assertSame(LegacyConversionRunStatus::Completed, $completedRun->status);
        $this->assertNull($completedRun->interrupted_at);
        $this->assertNotNull($completedRun->completed_at);
        $this->assertSame(1, $completedRun->resumed_count);
        $this->assertSame(3, $completedRun->converted_units_count);
        $this->assertSame(0, $completedRun->reused_units_count);
        $this->assertSame(6, $completedRun->held_units_count);
        $this->assertSame(0, $completedRun->failed_units_count);
        $this->assertSame('users::109', $completedRun->last_processed_cursor);

        $this->assertSame(3, Member::query()->count());
        $this->assertSame(
            $firstMemberId,
            Member::query()->where('legacy_source_record_ref', '101')->sole()->id,
        );
        $this->assertSame(3, $batch->fresh()?->converted_record_count);
    }

    public function test_interrupts_mid_run_via_interruption_hook_and_resumes_without_rewriting_committed_units(): void
    {
        $operator = $this->createAuthorizedOperator();

        $this->artisan('acms:stage-legacy-dataset', ['--synthetic' => true])
            ->assertSuccessful();
        $batch = LegacyImportBatch::query()->sole();

        $action = app(ConvertLegacyMembers::class);

        $firstResult = $action->execute(
            syntheticFlag: true,
            batchId: $batch->id,
            operatorIdentifier: $operator->email,
            authorizationReference: 'SYN-H2-HOOK-01',
            afterUnitCommitted: static function (LegacyConversionUnit $unit, int $processedCount): void {
                if ($processedCount === 1) {
                    throw new LegacyConversionInterruptedException('Simulated process termination after unit 1.');
                }
            },
        );

        $this->assertTrue($firstResult->isInterrupted);
        $this->assertSame(LegacyConversionRunStatus::Interrupted, $firstResult->run->status);
        $this->assertSame(1, Member::query()->count());

        $alphaBeforeResume = Member::query()->where('legacy_source_record_ref', '101')->sole();
        $alphaBeforeResume->update(['phone' => '+63 917 000 9999']);

        $resumedResult = $action->execute(
            syntheticFlag: true,
            resumeRunId: $firstResult->run->id,
            operatorIdentifier: $operator->email,
            authorizationReference: 'SYN-H2-HOOK-01',
        );

        $this->assertTrue($resumedResult->wasResumed);
        $this->assertFalse($resumedResult->isInterrupted);
        $this->assertSame(LegacyConversionRunStatus::Completed, $resumedResult->run->status);
        $this->assertSame(3, Member::query()->count());
        $this->assertSame('+63 917 000 9999', $alphaBeforeResume->fresh()?->phone);
    }

    public function test_idempotent_rerun_reuses_converted_members_without_duplicating_or_overwriting_operational_edits(): void
    {
        $operator = $this->createAuthorizedOperator();

        $this->artisan('acms:stage-legacy-dataset', ['--synthetic' => true])
            ->assertSuccessful();
        $batch = LegacyImportBatch::query()->sole();

        $this->artisan('acms:convert-legacy-members', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => $operator->email,
            '--authorization-ref' => 'SYN-H2-IDEM-01',
        ])->assertSuccessful();

        $alpha = Member::query()->where('legacy_source_record_ref', '101')->sole();
        $alpha->update([
            'mailing_address' => 'Updated Post-Conversion Clinic Address',
            'field_of_practice' => 'Cardiology',
        ]);
        $memberIdsBefore = Member::query()->orderBy('id')->pluck('id')->all();

        $this->artisan('acms:convert-legacy-members', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => $operator->email,
            '--authorization-ref' => 'SYN-H2-IDEM-02',
        ])->assertSuccessful();

        $runs = LegacyConversionRun::query()->orderBy('id')->get();
        $this->assertCount(2, $runs);

        $secondRun = $runs->last();
        $this->assertNotNull($secondRun);
        $this->assertSame(LegacyConversionRunStatus::Completed, $secondRun->status);
        $this->assertSame(0, $secondRun->converted_units_count);
        $this->assertSame(3, $secondRun->reused_units_count);
        $this->assertSame(6, $secondRun->held_units_count);
        $this->assertSame(0, $secondRun->failed_units_count);

        $this->assertSame($memberIdsBefore, Member::query()->orderBy('id')->pluck('id')->all());
        $alphaAfter = $alpha->fresh();
        $this->assertNotNull($alphaAfter);
        $this->assertSame('Updated Post-Conversion Clinic Address', $alphaAfter->mailing_address);
        $this->assertSame('Cardiology', $alphaAfter->field_of_practice);
    }

    public function test_rejects_resume_when_staged_input_or_dispositions_changed_after_interruption(): void
    {
        $operator = $this->createAuthorizedOperator();

        $this->artisan('acms:stage-legacy-dataset', ['--synthetic' => true])
            ->assertSuccessful();
        $batch = LegacyImportBatch::query()->sole();

        $exitCode = Artisan::call('acms:convert-legacy-members', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => $operator->email,
            '--authorization-ref' => 'SYN-H2-DRIFT-01',
            '--max-units' => '1',
        ]);
        $this->assertSame(ConvertLegacyMembersCommand::EXIT_INTERRUPTED, $exitCode);

        $run = LegacyConversionRun::query()->sole();
        $this->assertSame(1, Member::query()->count());

        $pendingStaged = LegacyStagedRecord::query()
            ->where('batch_id', $batch->id)
            ->where('legacy_source_collection', LegacySourceCollection::Users)
            ->where('legacy_source_record_ref', '106')
            ->sole();
        $mutatedPayload = $pendingStaged->raw_payload;
        $mutatedPayload['last_name'] = 'ZetaMutated';
        $pendingStaged->update(['raw_payload' => $mutatedPayload]);

        $driftExitCode = Artisan::call('acms:convert-legacy-members', [
            '--resume-run' => (string) $run->id,
            '--synthetic' => true,
            '--operator' => $operator->email,
            '--authorization-ref' => 'SYN-H2-DRIFT-01',
        ]);
        $driftOutput = Artisan::output();

        $this->assertSame(1, $driftExitCode);
        $this->assertStringContainsString('staged input snapshot changed', $driftOutput);
        $this->assertSame(LegacyConversionRunStatus::Failed, $run->fresh()?->status);
        $this->assertSame(1, Member::query()->count());

        $this->artisan('acms:stage-legacy-dataset', ['--synthetic' => true])
            ->assertSuccessful();

        $exitCode2 = Artisan::call('acms:convert-legacy-members', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => $operator->email,
            '--authorization-ref' => 'SYN-H2-DRIFT-02',
            '--max-units' => '1',
        ]);
        $this->assertSame(ConvertLegacyMembersCommand::EXIT_INTERRUPTED, $exitCode2);
        $run2 = LegacyConversionRun::query()->orderByDesc('id')->firstOrFail();

        LegacyReconciliationDiscrepancy::query()
            ->where('batch_id', $batch->id)
            ->where('legacy_source_collection', LegacySourceCollection::Users)
            ->where('discrepancy_code', LegacyDiscrepancyCode::SentinelZeroDate)
            ->where('legacy_source_record_ref', '102')
            ->update([
                'classification' => LegacyDiscrepancyClassification::SourceGap,
                'disposition_status' => LegacyDiscrepancyDispositionStatus::AcceptedSourceGap,
            ]);

        $dispositionDriftExit = Artisan::call('acms:convert-legacy-members', [
            '--resume-run' => (string) $run2->id,
            '--synthetic' => true,
            '--operator' => $operator->email,
            '--authorization-ref' => 'SYN-H2-DRIFT-02',
        ]);
        $dispositionDriftOutput = Artisan::output();

        $this->assertSame(1, $dispositionDriftExit);
        $this->assertStringContainsString('reconciliation dispositions changed', $dispositionDriftOutput);
        $this->assertSame(LegacyConversionRunStatus::Failed, $run2->fresh()?->status);
        $this->assertSame(1, Member::query()->count());
    }

    public function test_rejects_rerun_when_staged_input_changes_for_already_converted_member_without_rewriting_history(): void
    {
        $operator = $this->createAuthorizedOperator();

        $this->artisan('acms:stage-legacy-dataset', ['--synthetic' => true])
            ->assertSuccessful();
        $batch = LegacyImportBatch::query()->sole();

        $this->artisan('acms:convert-legacy-members', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => $operator->email,
            '--authorization-ref' => 'SYN-H2-CHG-01',
        ])->assertSuccessful();

        $alphaBefore = Member::query()->where('legacy_source_record_ref', '101')->sole();
        $this->assertSame('Alpha', $alphaBefore->last_name);

        $stagedAlpha = LegacyStagedRecord::query()
            ->where('batch_id', $batch->id)
            ->where('legacy_source_collection', LegacySourceCollection::Users)
            ->where('legacy_source_record_ref', '101')
            ->sole();
        $changedPayload = $stagedAlpha->raw_payload;
        $changedPayload['last_name'] = 'AlphaRewritten';
        $stagedAlpha->update(['raw_payload' => $changedPayload]);

        $exitCode = Artisan::call('acms:convert-legacy-members', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => $operator->email,
            '--authorization-ref' => 'SYN-H2-CHG-02',
        ]);
        $output = Artisan::output();

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('changed since previous conversion', $output);
        $this->assertSame(3, Member::query()->count());
        $this->assertSame('Alpha', $alphaBefore->fresh()?->last_name);

        $failedRun = LegacyConversionRun::query()->orderByDesc('id')->firstOrFail();
        $this->assertSame(LegacyConversionRunStatus::Failed, $failedRun->status);
        $this->assertSame(1, $failedRun->failed_units_count);

        $failedUnit = LegacyConversionUnit::query()
            ->where('conversion_run_id', $failedRun->id)
            ->where('legacy_source_record_ref', '101')
            ->sole();
        $this->assertSame(LegacyConversionUnitStatus::Failed, $failedUnit->status);
        $this->assertSame('input_changed_after_conversion', $failedUnit->hold_or_failure_code);
    }

    public function test_rejects_new_batch_for_same_dataset_when_already_converted_member_input_differs(): void
    {
        $operator = $this->createAuthorizedOperator();
        $tempRoot = sys_get_temp_dir().'/acms-h2-crossbatch-'.uniqid('', true);
        mkdir($tempRoot, 0755, true);
        $manifestV1 = $tempRoot.'/v1.json';
        $manifestV2 = $tempRoot.'/v2.json';

        file_put_contents($manifestV1, json_encode([
            'dataset_id' => 'synthetic-h2-crossbatch-v1',
            'source_label' => 'Synthetic Cross-Batch v1',
            'is_synthetic' => true,
            'collections' => [
                'member_category' => [
                    ['id' => 1, 'name' => 'Regular Member', 'status' => 'ACTIVE'],
                ],
                'users' => [
                    [
                        'id' => 501,
                        'username' => 'syn_cross_501',
                        'first_name' => 'Sample',
                        'last_name' => 'OriginalName',
                        'pma_number' => 'SYN-PMA-0501',
                        'prc_number' => 'SYN-PRC-0501',
                        'member_category_id' => 1,
                        'category_name' => 'Regular Member',
                        'status' => 'ACTIVE',
                    ],
                ],
            ],
        ], JSON_THROW_ON_ERROR));

        file_put_contents($manifestV2, json_encode([
            'dataset_id' => 'synthetic-h2-crossbatch-v1',
            'source_label' => 'Synthetic Cross-Batch v2 (Modified Input)',
            'is_synthetic' => true,
            'collections' => [
                'member_category' => [
                    ['id' => 1, 'name' => 'Regular Member', 'status' => 'ACTIVE'],
                ],
                'users' => [
                    [
                        'id' => 501,
                        'username' => 'syn_cross_501',
                        'first_name' => 'Sample',
                        'last_name' => 'ModifiedName',
                        'pma_number' => 'SYN-PMA-0501',
                        'prc_number' => 'SYN-PRC-0501',
                        'member_category_id' => 1,
                        'category_name' => 'Regular Member',
                        'status' => 'ACTIVE',
                    ],
                ],
            ],
        ], JSON_THROW_ON_ERROR));

        $originalRoot = config('acms.legacy_staging.approved_synthetic_root');
        config()->set('acms.legacy_staging.approved_synthetic_root', $tempRoot);

        try {
            $this->artisan('acms:stage-legacy-dataset', [
                'manifest' => $manifestV1,
                '--dataset' => 'synthetic-h2-crossbatch-v1',
                '--synthetic' => true,
            ])->assertSuccessful();

            $batch1 = LegacyImportBatch::query()
                ->where('dataset_id', 'synthetic-h2-crossbatch-v1')
                ->orderBy('id')
                ->firstOrFail();

            $this->artisan('acms:convert-legacy-members', [
                '--batch' => (string) $batch1->id,
                '--synthetic' => true,
                '--operator' => $operator->email,
                '--authorization-ref' => 'SYN-H2-CB-01',
            ])->assertSuccessful();

            $this->artisan('acms:stage-legacy-dataset', [
                'manifest' => $manifestV2,
                '--dataset' => 'synthetic-h2-crossbatch-v1',
                '--synthetic' => true,
            ])->assertSuccessful();

            $batch2 = LegacyImportBatch::query()
                ->where('dataset_id', 'synthetic-h2-crossbatch-v1')
                ->orderByDesc('id')
                ->firstOrFail();
            $this->assertNotSame($batch1->id, $batch2->id);

            $exitCode = Artisan::call('acms:convert-legacy-members', [
                '--batch' => (string) $batch2->id,
                '--synthetic' => true,
                '--operator' => $operator->email,
                '--authorization-ref' => 'SYN-H2-CB-02',
            ]);

            $this->assertSame(1, $exitCode);
            $this->assertSame(1, Member::query()->where('legacy_source_dataset', 'synthetic-h2-crossbatch-v1')->count());
            $this->assertSame(
                'OriginalName',
                Member::query()
                    ->where('legacy_source_dataset', 'synthetic-h2-crossbatch-v1')
                    ->where('legacy_source_record_ref', '501')
                    ->sole()
                    ->last_name,
            );
        } finally {
            config()->set('acms.legacy_staging.approved_synthetic_root', $originalRoot);
            @unlink($manifestV1);
            @unlink($manifestV2);
            @rmdir($tempRoot);
        }
    }

    private function createAuthorizedOperator(): User
    {
        $operator = User::factory()->create(['email' => 'operator.resumable@synthetic.acms.test']);
        $operator->grantPermission(Permission::ViewMigrationReconciliation);
        $operator->grantPermission(Permission::RecordMigrationDispositions);

        return $operator;
    }
}
