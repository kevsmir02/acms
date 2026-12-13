<?php

namespace Tests\Feature;

use App\Enums\LegacyMediaDisposition;
use App\Enums\MemberStanding;
use App\Enums\ObligationStatus;
use App\Enums\Permission;
use App\Models\Election;
use App\Models\ElectionCandidate;
use App\Models\ElectionPosition;
use App\Models\LegacyImportBatch;
use App\Models\LegacyMediaArtifact;
use App\Models\Member;
use App\Models\Obligation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LegacyMediaRetrievalAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_enforces_staff_workspace_access_and_private_retrieval_authorization_across_all_categories_and_dispositions(): void
    {
        Storage::fake('legacy_media');

        $custodian = User::factory()->create(['email' => 'custodian.auth@synthetic.acms.test']);
        $custodian->grantPermission(Permission::ViewMigrationReconciliation);
        $custodian->grantPermission(Permission::RecordMigrationDispositions);

        $readOnlyCustodian = User::factory()->create(['email' => 'custodian.viewer@synthetic.acms.test']);
        $readOnlyCustodian->grantPermission(Permission::ViewMigrationReconciliation);

        $paymentVerifier = User::factory()->create(['email' => 'verifier.h5@synthetic.acms.test']);
        $paymentVerifier->grantPermission(Permission::VerifyPayments);

        $unauthorizedStaff = User::factory()->create(['email' => 'roster.only@synthetic.acms.test']);
        $unauthorizedStaff->grantPermission(Permission::BrowseRoster);

        $outsider = User::factory()->create(['email' => 'outsider.h5@synthetic.acms.test']);

        $batch = $this->stageConvertAndRecover($custodian);

        $alphaMember = Member::query()
            ->where('legacy_source_dataset', $batch->dataset_id)
            ->where('legacy_source_collection', 'users')
            ->where('legacy_source_record_ref', '101')
            ->sole();
        $etaMember = Member::query()
            ->where('legacy_source_dataset', $batch->dataset_id)
            ->where('legacy_source_collection', 'users')
            ->where('legacy_source_record_ref', '107')
            ->sole();

        $election = Election::factory()->create();
        $position = ElectionPosition::factory()->create(['election_id' => $election->id]);
        ElectionCandidate::factory()->create([
            'election_id' => $election->id,
            'election_position_id' => $position->id,
            'member_id' => $alphaMember->id,
            'candidate_code' => 'SYN-CAND-2024-101',
        ]);

        $this->artisan('acms:recover-legacy-media', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => $custodian->email,
            '--authorization-ref' => 'SYN-H5-AUTH-CAND',
        ])->assertSuccessful();

        $alphaUser = User::factory()->create([
            'email' => 'alpha.member@synthetic.acms.test',
            'member_id' => $alphaMember->id,
        ]);
        $etaUser = User::factory()->create([
            'email' => 'eta.member@synthetic.acms.test',
            'member_id' => $etaMember->id,
        ]);

        $proofV1 = LegacyMediaArtifact::query()->where('manifest_entry_key', 'proof-5001-receipt-v1')->sole();
        $proofV2 = LegacyMediaArtifact::query()->where('manifest_entry_key', 'proof-5001-receipt-same-basename-v2')->sole();
        $gifProof = LegacyMediaArtifact::query()->where('manifest_entry_key', 'proof-5001-historical-gif')->sole();
        $portraitAlpha = LegacyMediaArtifact::query()->where('manifest_entry_key', 'portrait-101-alpha')->sole();
        $candidateMediaAlpha = LegacyMediaArtifact::query()->where('manifest_entry_key', 'candidate-media-101-unbound')->sole();

        $unboundProof = LegacyMediaArtifact::query()->where('manifest_entry_key', 'proof-5002-unbound-no-payment')->sole();
        $absentOriginal = LegacyMediaArtifact::query()->where('manifest_entry_key', 'proof-5003-absent-original')->sole();
        $wrongOwner = LegacyMediaArtifact::query()->where('manifest_entry_key', 'proof-5001-wrong-owner')->sole();
        $conflictingOwner = LegacyMediaArtifact::query()->where('manifest_entry_key', 'portrait-104-conflicting-owner')->sole();
        $corruptPayload = LegacyMediaArtifact::query()->where('manifest_entry_key', 'proof-5005-corrupt-payload')->sole();

        $this->assertSame(LegacyMediaDisposition::Recovered, $candidateMediaAlpha->disposition);

        $this->get(route('staff.migration.reconciliation.media.index'))->assertRedirect(route('login'));
        $this->get(route('legacy-media.show', ['artifact' => $proofV1->id]))->assertRedirect(route('login'));
        $this->actingAs($outsider)->get(route('staff.migration.reconciliation.media.index'))->assertForbidden();
        $this->actingAs($unauthorizedStaff)->get(route('staff.migration.reconciliation.media.index'))->assertForbidden();
        $this->actingAs($alphaUser)->get(route('staff.migration.reconciliation.media.index'))->assertForbidden();

        $this->actingAs($readOnlyCustodian)
            ->get(route('staff.migration.reconciliation.media.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('staff/migration/media/index')
                ->where('summary.total', 11)
                ->where('summary.recovered', 6)
                ->where('summary.unbound', 1)
                ->where('summary.absentOriginal', 1)
                ->where('summary.wrongOwner', 1)
                ->where('summary.conflictingOwner', 1)
                ->where('summary.corruptPayload', 1)
                ->where('summary.historicalGifs', 2)
                ->where('summary.versionedCollisions', 1));

        $this->actingAs($readOnlyCustodian)
            ->get(route('staff.migration.reconciliation.media.show', ['artifact' => $gifProof->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('staff/migration/media/show')
                ->where('artifact.disposition', 'recovered')
                ->where('artifact.isHistoricalGif', true)
                ->where('artifact.privateIntegrityVerified', true));

        $this->actingAs($readOnlyCustodian)
            ->get(route('staff.migration.reconciliation.media.show', ['artifact' => $unboundProof->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('staff/migration/media/show')
                ->where('artifact.disposition', 'unbound')
                ->where('artifact.isRestricted', true)
                ->where('artifact.inlineUrl', null)
                ->where('artifact.downloadUrl', null));

        $v1Response = $this->actingAs($readOnlyCustodian)
            ->get(route('legacy-media.show', ['artifact' => $proofV1->id]));
        $v1Response->assertOk();
        $v1Response->assertHeader('Content-Type', 'image/png');
        $v1Response->assertHeader('X-Content-Type-Options', 'nosniff');
        $v1Response->assertHeader('X-ACMS-Media-SHA256', (string) $proofV1->actual_sha256);
        $v1Response->assertHeader('X-ACMS-Media-Version', 'v1');
        $v1Bytes = $v1Response->streamedContent();

        $v2Response = $this->actingAs($readOnlyCustodian)
            ->get(route('legacy-media.show', ['artifact' => $proofV2->id]));
        $v2Response->assertOk();
        $v2Response->assertHeader('X-ACMS-Media-Version', 'v2');
        $v2Response->assertHeader('X-ACMS-Media-SHA256', (string) $proofV2->actual_sha256);
        $v2Bytes = $v2Response->streamedContent();
        $this->assertNotSame($v1Bytes, $v2Bytes);
        $this->assertSame($proofV1->actual_sha256, hash('sha256', $v1Bytes));
        $this->assertSame($proofV2->actual_sha256, hash('sha256', $v2Bytes));

        $gifResponse = $this->actingAs($readOnlyCustodian)
            ->get(route('legacy-media.show', ['artifact' => $gifProof->id, 'download' => 1]));
        $gifResponse->assertOk();
        $gifResponse->assertHeader('Content-Type', 'image/gif');
        $gifResponse->assertHeader('X-ACMS-Media-Read-Only', 'true');
        $gifBytes = $gifResponse->streamedContent();
        $this->assertTrue(str_starts_with($gifBytes, 'GIF87a') || str_starts_with($gifBytes, 'GIF89a'));
        $this->assertSame($gifProof->actual_sha256, hash('sha256', $gifBytes));

        $this->actingAs($readOnlyCustodian)
            ->get(route('legacy-media.show', ['artifact' => $candidateMediaAlpha->id]))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');

        $this->actingAs($paymentVerifier)
            ->get(route('legacy-media.show', ['artifact' => $proofV1->id]))
            ->assertOk();
        $this->actingAs($paymentVerifier)
            ->get(route('legacy-media.show', ['artifact' => $portraitAlpha->id]))
            ->assertForbidden();
        $this->actingAs($paymentVerifier)
            ->get(route('legacy-media.show', ['artifact' => $candidateMediaAlpha->id]))
            ->assertForbidden();

        $this->actingAs($alphaUser)
            ->get(route('legacy-media.show', ['artifact' => $proofV1->id]))
            ->assertOk();
        $this->actingAs($alphaUser)
            ->get(route('legacy-media.show', ['artifact' => $portraitAlpha->id]))
            ->assertOk();

        $this->actingAs($etaUser)
            ->get(route('legacy-media.show', ['artifact' => $proofV1->id]))
            ->assertForbidden();
        $this->actingAs($etaUser)
            ->get(route('legacy-media.show', ['artifact' => $portraitAlpha->id]))
            ->assertForbidden();

        $this->actingAs($outsider)->get(route('legacy-media.show', ['artifact' => $proofV1->id]))->assertForbidden();
        $this->actingAs($unauthorizedStaff)->get(route('legacy-media.show', ['artifact' => $proofV1->id]))->assertForbidden();

        foreach ([$unboundProof, $absentOriginal, $wrongOwner, $conflictingOwner, $corruptPayload] as $restrictedArtifact) {
            $this->actingAs($custodian)
                ->get(route('legacy-media.show', ['artifact' => $restrictedArtifact->id]))
                ->assertForbidden();
            $this->actingAs($alphaUser)
                ->get(route('legacy-media.show', ['artifact' => $restrictedArtifact->id]))
                ->assertForbidden();
            $this->actingAs($etaUser)
                ->get(route('legacy-media.show', ['artifact' => $restrictedArtifact->id]))
                ->assertForbidden();
        }

        $alphaMember->update(['standing' => MemberStanding::Inactive]);
        $this->actingAs($alphaUser)
            ->get(route('legacy-media.show', ['artifact' => $proofV1->id]))
            ->assertForbidden();

        $this->actingAs($outsider)->get(route('legacy-media.show', ['artifact' => 999999]))->assertForbidden();
        $this->actingAs($readOnlyCustodian)->get(route('legacy-media.show', ['artifact' => 999999]))->assertNotFound();
    }

    public function test_private_storage_missing_or_tampered_file_fails_safely_without_500_or_raw_path_leakage(): void
    {
        Storage::fake('legacy_media');

        $custodian = User::factory()->create(['email' => 'custodian.storage@synthetic.acms.test']);
        $custodian->grantPermission(Permission::ViewMigrationReconciliation);
        $custodian->grantPermission(Permission::RecordMigrationDispositions);

        $this->stageConvertAndRecover($custodian);

        $proofV1 = LegacyMediaArtifact::query()->where('manifest_entry_key', 'proof-5001-receipt-v1')->sole();
        $proofV2 = LegacyMediaArtifact::query()->where('manifest_entry_key', 'proof-5001-receipt-same-basename-v2')->sole();

        Storage::disk('legacy_media')->delete((string) $proofV1->storage_key);

        $missingResponse = $this->actingAs($custodian)
            ->get(route('legacy-media.show', ['artifact' => $proofV1->id]));
        $missingResponse->assertNotFound();
        $this->assertStringNotContainsString((string) $proofV1->storage_key, $missingResponse->getContent());
        $this->assertStringNotContainsString(storage_path(), $missingResponse->getContent());

        Storage::disk('legacy_media')->put((string) $proofV2->storage_key, 'TAMPERED-CORRUPTED-BYTES');

        $tamperedResponse = $this->actingAs($custodian)
            ->get(route('legacy-media.show', ['artifact' => $proofV2->id]));
        $tamperedResponse->assertNotFound();
        $this->assertStringNotContainsString('TAMPERED-CORRUPTED-BYTES', $tamperedResponse->getContent());
        $this->assertStringNotContainsString((string) $proofV2->storage_key, $tamperedResponse->getContent());
    }

    public function test_new_member_payment_proof_upload_still_strictly_rejects_historical_gif(): void
    {
        Storage::fake('payment_proofs');

        $member = Member::factory()->create();
        $memberUser = User::factory()->create(['member_id' => $member->id]);
        $obligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'status' => ObligationStatus::Active,
        ]);

        $gifFixturePath = database_path('fixtures/legacy/media/proofs/legacy-gif/slip-5001-legacy.gif');
        $gifUpload = new UploadedFile($gifFixturePath, 'slip-5001-legacy.gif', 'image/gif', null, true);

        $response = $this->actingAs($memberUser)
            ->post(route('member.payment-submissions.store'), [
                'obligation_ids' => [$obligation->id],
                'submitted_amount' => $obligation->amount_owed->toDecimalString(),
                'transfer_date' => '2026-01-15',
                'proof_file' => $gifUpload,
            ]);

        $response->assertSessionHasErrors('proof_file');
        $this->assertSame([], Storage::disk('payment_proofs')->allFiles());
    }

    private function stageConvertAndRecover(User $operator): LegacyImportBatch
    {
        $this->artisan('acms:stage-legacy-dataset', ['--synthetic' => true])->assertSuccessful();
        $batch = LegacyImportBatch::query()->where('dataset_id', 'synthetic-legacy-rehearsal-v1')->sole();

        $this->artisan('acms:convert-legacy-members', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => $operator->email,
            '--authorization-ref' => 'SYN-H2-AUTH',
        ])->assertSuccessful();

        $this->artisan('acms:convert-legacy-obligations', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => $operator->email,
            '--authorization-ref' => 'SYN-H3-AUTH',
        ])->assertSuccessful();

        $this->artisan('acms:convert-legacy-payments', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => $operator->email,
            '--authorization-ref' => 'SYN-H4-AUTH',
        ])->assertSuccessful();

        $this->artisan('acms:recover-legacy-media', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => $operator->email,
            '--authorization-ref' => 'SYN-H5-AUTH',
        ])->assertSuccessful();

        return $batch;
    }
}
