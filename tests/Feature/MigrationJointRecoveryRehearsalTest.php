<?php

namespace Tests\Feature;

use App\Enums\LegacyMediaDisposition;
use App\Enums\MigrationRehearsalMode;
use App\Enums\RecoveryRehearsalStatus;
use App\Models\ConfirmedPayment;
use App\Models\HistoricalCogsRecord;
use App\Models\LegacyElectionArchive;
use App\Models\LegacyMediaArtifact;
use App\Models\Member;
use App\Models\MigrationRecoveryRehearsal;
use App\Models\MigrationRehearsalRun;
use App\Models\Obligation;
use App\Models\User;
use App\Support\SyntheticFixtures\SyntheticFixtureSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MigrationJointRecoveryRehearsalTest extends TestCase
{
    use RefreshDatabase;

    public function test_captures_and_restores_database_and_private_objects_together_verifying_counts_totals_hashes_ownership_denials_and_rto(): void
    {
        Storage::fake('legacy_media');
        Storage::fake('historical_cogs_artifacts');
        Storage::fake('legacy_election_archives');
        Storage::fake('payment_proofs');
        Storage::fake('cogs_certificates');
        Storage::fake('pma_remittance_filings');
        Storage::fake('rehearsal_recovery_bundles');

        $this->artisan('acms:seed-synthetic-fixtures')->assertSuccessful();

        $rehearsalExit = Artisan::call('acms:rehearse-migration', [
            '--mode' => MigrationRehearsalMode::Clean->value,
            '--synthetic' => true,
            '--operator' => SyntheticFixtureSeeder::STAFF_RECONCILIATION_REVIEWER_EMAIL,
            '--election-custodian' => SyntheticFixtureSeeder::STAFF_ELECTION_ARCHIVE_CUSTODIAN_EMAIL,
            '--authorization-ref' => 'SYN-H8-RECOVERY-PRE',
        ]);
        $this->assertSame(0, $rehearsalExit, Artisan::output());

        $rehearsalRun = MigrationRehearsalRun::query()->latest('id')->firstOrFail();

        $captureExit = Artisan::call('acms:rehearsal-capture-recovery', [
            '--rehearsal' => (string) $rehearsalRun->id,
            '--synthetic' => true,
            '--operator' => SyntheticFixtureSeeder::STAFF_RECONCILIATION_REVIEWER_EMAIL,
            '--authorization-ref' => 'SYN-H8-CAPTURE-01',
        ]);
        $this->assertSame(0, $captureExit, Artisan::output());

        $recovery = MigrationRecoveryRehearsal::query()->latest('id')->firstOrFail();
        $this->assertSame(RecoveryRehearsalStatus::Captured, $recovery->status);
        $this->assertGreaterThan(0, $recovery->private_objects_count);
        $this->assertGreaterThan(0, $recovery->private_objects_total_bytes);

        $preMembersCount = Member::query()->count();
        $preObligationsCount = Obligation::query()->count();
        $prePaymentsCount = ConfirmedPayment::query()->count();

        $recoveredMedia = LegacyMediaArtifact::query()
            ->where('disposition', LegacyMediaDisposition::Recovered)
            ->whereNotNull('storage_key')
            ->firstOrFail();
        $restrictedMedia = LegacyMediaArtifact::query()
            ->where('is_restricted', true)
            ->firstOrFail();
        $historicalCogsOriginal = HistoricalCogsRecord::query()
            ->whereNotNull('artifact_storage_key')
            ->firstOrFail();
        $electionArchive = LegacyElectionArchive::query()->firstOrFail();

        $expectedMediaSha = (string) $recoveredMedia->actual_sha256;
        $expectedCogsSha = (string) $historicalCogsOriginal->artifact_sha256;

        DB::table('members')
            ->where('legacy_source_dataset', 'synthetic-legacy-rehearsal-v1')
            ->limit(1)
            ->update(['first_name' => 'CorruptedPostBackup']);
        DB::table('confirmed_payment_transfer_allocations')->delete();
        DB::table('confirmed_payment_transfers')->delete();
        DB::table('payment_allocations')->delete();
        DB::table('confirmed_payments')->delete();

        Storage::disk('legacy_media')->delete((string) $recoveredMedia->storage_key);
        Storage::disk('historical_cogs_artifacts')->put((string) $historicalCogsOriginal->artifact_storage_key, 'TAMPERED-BYTES');
        Storage::disk('legacy_election_archives')->put('rogue-post-backup-file.txt', 'DRIFT');

        $this->assertSame(0, ConfirmedPayment::query()->count());
        $this->assertFalse(Storage::disk('legacy_media')->exists((string) $recoveredMedia->storage_key));

        $restoreExit = Artisan::call('acms:rehearsal-restore-recovery', [
            '--recovery' => (string) $recovery->id,
            '--synthetic' => true,
            '--operator' => SyntheticFixtureSeeder::STAFF_RECONCILIATION_REVIEWER_EMAIL,
            '--authorization-ref' => 'SYN-H8-RESTORE-01',
        ]);
        $this->assertSame(0, $restoreExit, Artisan::output());

        $recovery->refresh();
        $this->assertSame(RecoveryRehearsalStatus::Verified, $recovery->status);
        $this->assertTrue($recovery->counts_match_100_percent);
        $this->assertTrue($recovery->signed_totals_match_100_percent);
        $this->assertTrue($recovery->artifact_hashes_match_100_percent);
        $this->assertTrue($recovery->ownership_and_denials_verified);
        $this->assertTrue($recovery->within_proposed_rto);
        $this->assertNotNull($recovery->restore_duration_ms);
        $this->assertGreaterThanOrEqual(0, $recovery->restore_duration_ms);

        $this->assertSame($preMembersCount, Member::query()->count());
        $this->assertSame($preObligationsCount, Obligation::query()->count());
        $this->assertSame($prePaymentsCount, ConfirmedPayment::query()->count());
        $this->assertSame(0, Member::query()->where('first_name', 'CorruptedPostBackup')->count());

        $this->assertTrue(Storage::disk('legacy_media')->exists((string) $recoveredMedia->storage_key));
        $restoredMediaBytes = Storage::disk('legacy_media')->get((string) $recoveredMedia->storage_key);
        $this->assertSame($expectedMediaSha, hash('sha256', (string) $restoredMediaBytes));

        $restoredCogsBytes = Storage::disk('historical_cogs_artifacts')->get((string) $historicalCogsOriginal->artifact_storage_key);
        $this->assertSame($expectedCogsSha, hash('sha256', (string) $restoredCogsBytes));
        $this->assertFalse(Storage::disk('legacy_election_archives')->exists('rogue-post-backup-file.txt'));

        $reconciliationViewer = User::query()->where('email', SyntheticFixtureSeeder::STAFF_RECONCILIATION_VIEWER_EMAIL)->firstOrFail();
        $cogsViewer = User::query()->where('email', SyntheticFixtureSeeder::STAFF_COGS_ISSUER_EMAIL)->firstOrFail();
        $electionCustodian = User::query()->where('email', SyntheticFixtureSeeder::STAFF_ELECTION_ARCHIVE_CUSTODIAN_EMAIL)->firstOrFail();
        $rosterStaff = User::query()->where('email', SyntheticFixtureSeeder::STAFF_OPERATOR_EMAIL)->firstOrFail();
        $memberUser = User::query()->where('email', SyntheticFixtureSeeder::PRIMARY_MEMBER_EMAIL)->firstOrFail();

        $this->actingAs($reconciliationViewer)
            ->get(route('legacy-media.show', ['artifact' => $recoveredMedia->id]))
            ->assertOk();

        $this->actingAs($reconciliationViewer)
            ->get(route('legacy-media.show', ['artifact' => $restrictedMedia->id]))
            ->assertForbidden();

        $this->actingAs($rosterStaff)
            ->get(route('legacy-media.show', ['artifact' => $recoveredMedia->id]))
            ->assertForbidden();

        $this->actingAs($cogsViewer)
            ->get(route('historical-cogs.download', ['historicalRecord' => $historicalCogsOriginal->id]))
            ->assertOk();

        $this->actingAs($memberUser)
            ->get(route('historical-cogs.download', ['historicalRecord' => $historicalCogsOriginal->id]))
            ->assertForbidden();

        $this->actingAs($electionCustodian)
            ->get(route('staff.elections.archives.show', ['archive' => $electionArchive->id]))
            ->assertOk();

        $this->actingAs($reconciliationViewer)
            ->get(route('staff.elections.archives.show', ['archive' => $electionArchive->id]))
            ->assertForbidden();
    }

    public function test_refuses_tampered_recovery_bundle_before_mutating_database_or_private_storage(): void
    {
        Storage::fake('legacy_media');
        Storage::fake('historical_cogs_artifacts');
        Storage::fake('legacy_election_archives');
        Storage::fake('payment_proofs');
        Storage::fake('cogs_certificates');
        Storage::fake('pma_remittance_filings');
        Storage::fake('rehearsal_recovery_bundles');

        $this->artisan('acms:seed-synthetic-fixtures')->assertSuccessful();

        $this->artisan('acms:rehearse-migration', [
            '--mode' => MigrationRehearsalMode::Clean->value,
            '--synthetic' => true,
            '--operator' => SyntheticFixtureSeeder::STAFF_RECONCILIATION_REVIEWER_EMAIL,
            '--election-custodian' => SyntheticFixtureSeeder::STAFF_ELECTION_ARCHIVE_CUSTODIAN_EMAIL,
            '--authorization-ref' => 'SYN-H8-TAMPER-PRE',
        ])->assertSuccessful();

        $rehearsalRun = MigrationRehearsalRun::query()->latest('id')->firstOrFail();

        $this->artisan('acms:rehearsal-capture-recovery', [
            '--rehearsal' => (string) $rehearsalRun->id,
            '--synthetic' => true,
            '--operator' => SyntheticFixtureSeeder::STAFF_RECONCILIATION_REVIEWER_EMAIL,
            '--authorization-ref' => 'SYN-H8-CAPTURE-TAMPER',
        ])->assertSuccessful();

        $recovery = MigrationRecoveryRehearsal::query()->latest('id')->firstOrFail();
        Storage::disk('rehearsal_recovery_bundles')->put($recovery->bundle_directory.'/database-snapshot.json', '{"tampered":true}');

        $memberCountBefore = Member::query()->count();

        $restoreExit = Artisan::call('acms:rehearsal-restore-recovery', [
            '--recovery' => (string) $recovery->id,
            '--synthetic' => true,
            '--operator' => SyntheticFixtureSeeder::STAFF_RECONCILIATION_REVIEWER_EMAIL,
            '--authorization-ref' => 'SYN-H8-RESTORE-TAMPER',
        ]);

        $this->assertSame(1, $restoreExit);
        $this->assertStringContainsString('sha-256', strtolower(Artisan::output()));
        $this->assertSame($memberCountBefore, Member::query()->count());
    }
}
