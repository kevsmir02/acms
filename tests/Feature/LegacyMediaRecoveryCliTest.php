<?php

namespace Tests\Feature;

use App\Enums\LegacyConversionRunStatus;
use App\Enums\LegacyConversionScope;
use App\Enums\LegacyMediaCategory;
use App\Enums\LegacyMediaDisposition;
use App\Enums\LegacyMediaRunAction;
use App\Enums\Permission;
use App\Models\Election;
use App\Models\ElectionCandidate;
use App\Models\ElectionPosition;
use App\Models\LegacyConversionRun;
use App\Models\LegacyImportBatch;
use App\Models\LegacyMediaArtifact;
use App\Models\LegacyMediaRecoveryItem;
use App\Models\Member;
use App\Models\PaymentSubmission;
use App\Models\User;
use App\Support\Finance\PaymentProofStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class LegacyMediaRecoveryCliTest extends TestCase
{
    use RefreshDatabase;

    public function test_recovers_all_media_categories_preserves_historical_gifs_versions_same_basenames_and_reports_every_disposition(): void
    {
        Storage::fake('legacy_media');

        $operator = User::factory()->create(['email' => 'custodian.h5@synthetic.acms.test']);
        $operator->grantPermission(Permission::ViewMigrationReconciliation);
        $operator->grantPermission(Permission::RecordMigrationDispositions);

        $batch = $this->stageAndConvertLegacyBaseline($operator);

        $paymentsBefore = PaymentSubmission::query()->count();
        $candidatesBefore = ElectionCandidate::query()->count();
        $membersBefore = Member::query()->count();

        $exitCode = Artisan::call('acms:recover-legacy-media', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => $operator->email,
            '--authorization-ref' => 'SYN-H5-RECOVER-01',
        ]);
        $output = Artisan::output();

        $this->assertSame(0, $exitCode, $output);
        $this->assertStringContainsString('recovered=5', $output);
        $this->assertStringContainsString('unbound=2', $output);
        $this->assertStringContainsString('absent_original=1', $output);
        $this->assertStringContainsString('wrong_owner=1', $output);
        $this->assertStringContainsString('conflicting_owner=1', $output);
        $this->assertStringContainsString('corrupt_payload=1', $output);
        $this->assertStringContainsString('proof=7', $output);
        $this->assertStringContainsString('portrait=3', $output);
        $this->assertStringContainsString('candidate_media=1', $output);
        $this->assertStringContainsString('Historical read-only GIFs recovered: 2', $output);
        $this->assertStringContainsString('Same-basename versioned entries (v2+): 1', $output);
        $this->assertStringContainsString('Production migration readiness: not_ready', $output);

        $this->assertSame($paymentsBefore, PaymentSubmission::query()->count());
        $this->assertSame($candidatesBefore, ElectionCandidate::query()->count());
        $this->assertSame($membersBefore, Member::query()->count());

        $run = LegacyConversionRun::query()
            ->where('batch_id', $batch->id)
            ->where('conversion_scope', LegacyConversionScope::Media)
            ->sole();

        $this->assertSame(LegacyConversionRunStatus::Completed, $run->status);
        $this->assertSame('media-v1', $run->mapping_version);
        $this->assertSame(11, $run->total_units_count);
        $this->assertSame(5, $run->converted_units_count);
        $this->assertSame(0, $run->reused_units_count);
        $this->assertSame(5, $run->held_units_count);
        $this->assertSame(1, $run->failed_units_count);

        $receiptV1 = LegacyMediaArtifact::query()
            ->where('manifest_entry_key', 'proof-5001-receipt-v1')
            ->sole();
        $receiptV2 = LegacyMediaArtifact::query()
            ->where('manifest_entry_key', 'proof-5001-receipt-same-basename-v2')
            ->sole();

        $this->assertSame(LegacyMediaDisposition::Recovered, $receiptV1->disposition);
        $this->assertSame(LegacyMediaDisposition::Recovered, $receiptV2->disposition);
        $this->assertSame('receipt.png', $receiptV1->original_basename);
        $this->assertSame('receipt.png', $receiptV2->original_basename);
        $this->assertSame(1, $receiptV1->content_version);
        $this->assertSame(2, $receiptV2->content_version);
        $this->assertNotSame($receiptV1->storage_key, $receiptV2->storage_key);
        $this->assertNotSame($receiptV1->actual_sha256, $receiptV2->actual_sha256);
        $this->assertNotNull($receiptV1->linked_payment_submission_id);
        $this->assertNotNull($receiptV2->linked_payment_submission_id);
        $this->assertFalse($receiptV1->is_restricted);
        $this->assertFalse($receiptV2->is_restricted);

        Storage::disk('legacy_media')->assertExists((string) $receiptV1->storage_key);
        Storage::disk('legacy_media')->assertExists((string) $receiptV2->storage_key);
        $this->assertNotSame(
            Storage::disk('legacy_media')->get((string) $receiptV1->storage_key),
            Storage::disk('legacy_media')->get((string) $receiptV2->storage_key),
        );

        $gifProof = LegacyMediaArtifact::query()
            ->where('manifest_entry_key', 'proof-5001-historical-gif')
            ->sole();
        $gifPortrait = LegacyMediaArtifact::query()
            ->where('manifest_entry_key', 'portrait-107-historical-gif')
            ->sole();

        $this->assertSame(LegacyMediaDisposition::Recovered, $gifProof->disposition);
        $this->assertSame('image/gif', $gifProof->detected_mime_type);
        $this->assertTrue($gifProof->is_historical_read_only);
        $this->assertFalse($gifProof->is_restricted);
        Storage::disk('legacy_media')->assertExists((string) $gifProof->storage_key);

        $this->assertSame(LegacyMediaDisposition::Recovered, $gifPortrait->disposition);
        $this->assertSame(LegacyMediaCategory::Portrait, $gifPortrait->media_category);
        $this->assertSame('image/gif', $gifPortrait->detected_mime_type);
        $this->assertTrue($gifPortrait->is_historical_read_only);

        $gifFixturePath = database_path('fixtures/legacy/media/proofs/legacy-gif/slip-5001-legacy.gif');
        $uploadedGif = new UploadedFile($gifFixturePath, 'slip-5001-legacy.gif', 'image/gif', null, true);

        try {
            app(PaymentProofStorage::class)->validate($uploadedGif);
            $this->fail('Expected new upload rules in PaymentProofStorage to continue rejecting GIF files.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('proof_file', $exception->errors());
        }

        $unboundProof = LegacyMediaArtifact::query()
            ->where('manifest_entry_key', 'proof-5002-unbound-no-payment')
            ->sole();
        $this->assertSame(LegacyMediaDisposition::Unbound, $unboundProof->disposition);
        $this->assertTrue($unboundProof->is_restricted);
        $this->assertNotNull($unboundProof->owner_member_id);
        $this->assertNull($unboundProof->linked_payment_submission_id);
        $this->assertSame('application/pdf', $unboundProof->detected_mime_type);
        $this->assertStringStartsWith('restricted/proof/', (string) $unboundProof->storage_key);
        Storage::disk('legacy_media')->assertExists((string) $unboundProof->storage_key);

        $unboundCandidate = LegacyMediaArtifact::query()
            ->where('manifest_entry_key', 'candidate-media-101-unbound')
            ->sole();
        $this->assertSame(LegacyMediaCategory::CandidateMedia, $unboundCandidate->media_category);
        $this->assertSame(LegacyMediaDisposition::Unbound, $unboundCandidate->disposition);
        $this->assertTrue($unboundCandidate->is_restricted);
        $this->assertNotNull($unboundCandidate->owner_member_id);
        $this->assertNull($unboundCandidate->linked_election_candidate_id);
        $this->assertStringStartsWith('restricted/candidate_media/', (string) $unboundCandidate->storage_key);
        Storage::disk('legacy_media')->assertExists((string) $unboundCandidate->storage_key);

        $absentOriginal = LegacyMediaArtifact::query()
            ->where('manifest_entry_key', 'proof-5003-absent-original')
            ->sole();
        $this->assertSame(LegacyMediaDisposition::AbsentOriginal, $absentOriginal->disposition);
        $this->assertTrue($absentOriginal->is_restricted);
        $this->assertNull($absentOriginal->storage_key);
        $this->assertNull($absentOriginal->verified_at);

        $wrongOwner = LegacyMediaArtifact::query()
            ->where('manifest_entry_key', 'proof-5001-wrong-owner')
            ->sole();
        $this->assertSame(LegacyMediaDisposition::WrongOwner, $wrongOwner->disposition);
        $this->assertTrue($wrongOwner->is_restricted);
        $this->assertNull($wrongOwner->owner_member_id);
        $this->assertStringStartsWith('restricted/proof/', (string) $wrongOwner->storage_key);

        $conflictingOwner = LegacyMediaArtifact::query()
            ->where('manifest_entry_key', 'portrait-104-conflicting-owner')
            ->sole();
        $this->assertSame(LegacyMediaDisposition::ConflictingOwner, $conflictingOwner->disposition);
        $this->assertTrue($conflictingOwner->is_restricted);
        $this->assertNull($conflictingOwner->owner_member_id);

        $corruptPayload = LegacyMediaArtifact::query()
            ->where('manifest_entry_key', 'proof-5005-corrupt-payload')
            ->sole();
        $this->assertSame(LegacyMediaDisposition::CorruptPayload, $corruptPayload->disposition);
        $this->assertTrue($corruptPayload->is_restricted);
        $this->assertNull($corruptPayload->storage_disk);
        $this->assertNull($corruptPayload->storage_key);
        $this->assertNull($corruptPayload->verified_at);
        $this->assertSame('sha256_mismatch', $corruptPayload->disposition_reason_code);

        $storedFilesBeforeRetry = Storage::disk('legacy_media')->allFiles();
        $this->assertCount(9, $storedFilesBeforeRetry);

        $retryExitCode = Artisan::call('acms:recover-legacy-media', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => $operator->email,
            '--authorization-ref' => 'SYN-H5-RECOVER-RETRY',
        ]);
        $retryOutput = Artisan::output();

        $this->assertSame(0, $retryExitCode, $retryOutput);
        $this->assertStringContainsString('reused=11', $retryOutput);
        $this->assertSame(11, LegacyMediaArtifact::query()->count());
        $this->assertSame(22, LegacyMediaRecoveryItem::query()->count());
        $this->assertSame($storedFilesBeforeRetry, Storage::disk('legacy_media')->allFiles());

        $retryRun = LegacyConversionRun::query()
            ->where('batch_id', $batch->id)
            ->where('conversion_scope', LegacyConversionScope::Media)
            ->latest('id')
            ->firstOrFail();

        $this->assertSame(11, $retryRun->reused_units_count);
        $this->assertSame(0, $retryRun->converted_units_count);
        $this->assertSame(
            11,
            LegacyMediaRecoveryItem::query()
                ->where('conversion_run_id', $retryRun->id)
                ->where('run_action', LegacyMediaRunAction::Reused)
                ->count(),
        );
    }

    public function test_promotes_unbound_candidate_media_to_recovered_when_matching_operational_candidate_exists_without_fabricating_one(): void
    {
        Storage::fake('legacy_media');

        $operator = User::factory()->create(['email' => 'custodian.cand@synthetic.acms.test']);
        $operator->grantPermission(Permission::ViewMigrationReconciliation);
        $operator->grantPermission(Permission::RecordMigrationDispositions);

        $batch = $this->stageAndConvertLegacyBaseline($operator);

        $this->artisan('acms:recover-legacy-media', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => $operator->email,
            '--authorization-ref' => 'SYN-H5-CAND-01',
        ])->assertSuccessful();

        $candidateArtifact = LegacyMediaArtifact::query()
            ->where('manifest_entry_key', 'candidate-media-101-unbound')
            ->sole();

        $this->assertSame(LegacyMediaDisposition::Unbound, $candidateArtifact->disposition);
        $this->assertTrue($candidateArtifact->is_restricted);
        $oldRestrictedKey = (string) $candidateArtifact->storage_key;
        Storage::disk('legacy_media')->assertExists($oldRestrictedKey);

        $alphaMember = Member::query()
            ->where('legacy_source_dataset', $batch->dataset_id)
            ->where('legacy_source_collection', 'users')
            ->where('legacy_source_record_ref', '101')
            ->sole();

        $election = Election::factory()->create();
        $position = ElectionPosition::factory()->create(['election_id' => $election->id]);
        $candidate = ElectionCandidate::factory()->create([
            'election_id' => $election->id,
            'election_position_id' => $position->id,
            'member_id' => $alphaMember->id,
            'candidate_code' => 'SYN-CAND-2024-101',
        ]);

        $this->artisan('acms:recover-legacy-media', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => $operator->email,
            '--authorization-ref' => 'SYN-H5-CAND-02',
        ])->assertSuccessful();

        $candidateArtifact->refresh();

        $this->assertSame(LegacyMediaDisposition::Recovered, $candidateArtifact->disposition);
        $this->assertFalse($candidateArtifact->is_restricted);
        $this->assertSame($candidate->id, $candidateArtifact->linked_election_candidate_id);
        $this->assertSame($alphaMember->id, $candidateArtifact->owner_member_id);
        $this->assertStringStartsWith('recovered/candidate_media/', (string) $candidateArtifact->storage_key);
        Storage::disk('legacy_media')->assertExists((string) $candidateArtifact->storage_key);
        Storage::disk('legacy_media')->assertMissing($oldRestrictedKey);
    }

    private function stageAndConvertLegacyBaseline(User $operator): LegacyImportBatch
    {
        $this->artisan('acms:stage-legacy-dataset', ['--synthetic' => true])
            ->assertSuccessful();

        $batch = LegacyImportBatch::query()
            ->where('dataset_id', 'synthetic-legacy-rehearsal-v1')
            ->sole();

        $this->artisan('acms:convert-legacy-members', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => $operator->email,
            '--authorization-ref' => 'SYN-H2-PRE-H5',
        ])->assertSuccessful();

        $this->artisan('acms:convert-legacy-obligations', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => $operator->email,
            '--authorization-ref' => 'SYN-H3-PRE-H5',
        ])->assertSuccessful();

        $this->artisan('acms:convert-legacy-payments', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => $operator->email,
            '--authorization-ref' => 'SYN-H4-PRE-H5',
        ])->assertSuccessful();

        return $batch;
    }
}
