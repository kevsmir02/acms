<?php

namespace Tests\Feature;

use App\Enums\HistoricalCogsEvidenceClassification;
use App\Models\HistoricalCogsRecord;
use App\Models\Member;
use App\Models\User;
use App\Support\SyntheticFixtures\SyntheticFixtureSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HistoricalCogsRetrievalAndAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('historical_cogs_artifacts');
        $this->seedAndImportSyntheticHistory();
    }

    public function test_authorized_custodian_can_browse_filter_inspect_and_download_identical_original_pdf_before_and_after_member_profile_change(): void
    {
        $custodian = User::query()
            ->where('email', SyntheticFixtureSeeder::STAFF_COGS_AUTHORITY_EMAIL)
            ->firstOrFail();

        $indexResponse = $this->actingAs($custodian)
            ->get(route('staff.cogs.historical.index'));

        $indexResponse->assertOk();
        $indexResponse->assertInertia(static fn (Assert $page): Assert => $page
            ->component('staff/cogs/historical/index')
            ->where('summaryCounts.total', 6)
            ->where('summaryCounts.issuedOriginal', 1)
            ->where('summaryCounts.missingDocument', 1)
            ->where('summaryCounts.conflictingNumber', 3)
            ->where('summaryCounts.communicationOnly', 1)
            ->has('records', 6)
            ->where('gate06HoldNotice', static fn (string $value): bool => str_contains($value, 'GATE-06')));

        $filteredResponse = $this->actingAs($custodian)
            ->get(route('staff.cogs.historical.index', [
                'classification' => HistoricalCogsEvidenceClassification::CommunicationOnly->value,
            ]));

        $filteredResponse->assertOk();
        $filteredResponse->assertInertia(static fn (Assert $page): Assert => $page
            ->component('staff/cogs/historical/index')
            ->has('records', 1)
            ->where('records.0.evidenceClassification', 'communication_only')
            ->where('records.0.downloadUrl', null));

        $issuedRecord = HistoricalCogsRecord::query()
            ->where('legacy_source_record_ref', 'hist-cogs-1001')
            ->sole();

        $detailResponse = $this->actingAs($custodian)
            ->get(route('staff.cogs.historical.show', ['historicalRecord' => $issuedRecord->id]));

        $detailResponse->assertOk();
        $detailResponse->assertInertia(static fn (Assert $page): Assert => $page
            ->component('staff/cogs/historical/show')
            ->where('record.id', (string) $issuedRecord->id)
            ->where('record.evidenceClassification', 'issued_original')
            ->where('record.artifact.sha256', $issuedRecord->artifact_sha256)
            ->where('record.artifact.storageStatus', 'verified'));

        $firstDownload = $this->actingAs($custodian)
            ->get(route('historical-cogs.download', ['historicalRecord' => $issuedRecord->id]));

        $firstDownload->assertOk();
        $firstDownload->assertHeader('Content-Type', 'application/pdf');
        $firstDownload->assertHeader('X-Content-Type-Options', 'nosniff');
        $firstDownload->assertHeader('X-ACMS-Artifact-SHA256', (string) $issuedRecord->artifact_sha256);
        $firstBytes = $firstDownload->streamedContent();
        $firstSha256 = hash('sha256', $firstBytes);
        $this->assertSame($issuedRecord->artifact_sha256, $firstSha256);
        $this->assertStringContainsString('Elena Cruz Santos', $firstBytes);

        $member = Member::query()->findOrFail($issuedRecord->member_id);
        $member->update([
            'first_name' => 'Helena',
            'last_name' => 'Updated-Navarro',
            'contact_email' => 'helena.updated@synthetic.acms.test',
            'prc_number' => '0099999',
        ]);

        $afterProfileDetail = $this->actingAs($custodian)
            ->get(route('staff.cogs.historical.show', ['historicalRecord' => $issuedRecord->id]));

        $afterProfileDetail->assertOk();
        $afterProfileDetail->assertInertia(static fn (Assert $page): Assert => $page
            ->component('staff/cogs/historical/show')
            ->where('record.member.id', (string) $member->id)
            ->where('record.member.currentFullName', 'Helena Cruz Updated-Navarro')
            ->where('record.member.historicalMemberName', 'Elena Cruz Santos'));

        $secondDownload = $this->actingAs($custodian)
            ->get(route('historical-cogs.download', ['historicalRecord' => $issuedRecord->id]));

        $secondDownload->assertOk();
        $secondBytes = $secondDownload->streamedContent();
        $secondSha256 = hash('sha256', $secondBytes);

        $this->assertSame($firstBytes, $secondBytes);
        $this->assertSame($firstSha256, $secondSha256);
        $this->assertStringContainsString('Elena Cruz Santos', $secondBytes);
        $this->assertStringNotContainsString('Updated-Navarro', $secondBytes);
    }

    public function test_denies_downloads_safely_for_missing_conflicting_and_communication_only_records_and_handles_missing_or_corrupted_storage(): void
    {
        $custodian = User::query()
            ->where('email', SyntheticFixtureSeeder::STAFF_COGS_ISSUER_EMAIL)
            ->firstOrFail();

        $nonDownloadableRefs = ['hist-cogs-1002', 'hist-cogs-1003', 'hist-cogs-1005', 'hist-cogs-1006'];

        foreach ($nonDownloadableRefs as $ref) {
            $record = HistoricalCogsRecord::query()
                ->where('legacy_source_record_ref', $ref)
                ->sole();

            $response = $this->actingAs($custodian)
                ->get(route('historical-cogs.download', ['historicalRecord' => $record->id]));

            $response->assertNotFound();
        }

        $issued = HistoricalCogsRecord::query()
            ->where('legacy_source_record_ref', 'hist-cogs-1001')
            ->sole();

        $storageKey = (string) $issued->artifact_storage_key;
        $disk = Storage::disk((string) $issued->artifact_disk);

        $disk->put($storageKey, "%PDF-1.4\ntampered corrupt bytes\n%%EOF\n");

        $corruptedResponse = $this->actingAs($custodian)
            ->get(route('historical-cogs.download', ['historicalRecord' => $issued->id]));

        $corruptedResponse->assertStatus(409);
        $this->assertStringNotContainsString($storageKey, $corruptedResponse->getContent());
        $this->assertStringNotContainsString('historical-cogs-artifacts', $corruptedResponse->getContent());

        $disk->delete($storageKey);

        $missingFileResponse = $this->actingAs($custodian)
            ->get(route('historical-cogs.download', ['historicalRecord' => $issued->id]));

        $missingFileResponse->assertNotFound();
        $this->assertStringNotContainsString($storageKey, $missingFileResponse->getContent());
    }

    public function test_denies_unauthorized_staff_guests_outsiders_and_members_including_owner_while_gate_06_holds(): void
    {
        $issued = HistoricalCogsRecord::query()
            ->where('legacy_source_record_ref', 'hist-cogs-1001')
            ->sole();

        $this->get(route('staff.cogs.historical.index'))->assertRedirect(route('login'));
        $this->get(route('staff.cogs.historical.show', ['historicalRecord' => $issued->id]))->assertRedirect(route('login'));
        $this->get(route('historical-cogs.download', ['historicalRecord' => $issued->id]))->assertRedirect(route('login'));

        $deniedEmails = [
            SyntheticFixtureSeeder::PRIMARY_MEMBER_EMAIL,
            SyntheticFixtureSeeder::SECOND_MEMBER_EMAIL,
            SyntheticFixtureSeeder::OUTSIDER_EMAIL,
            SyntheticFixtureSeeder::STAFF_OPERATOR_EMAIL,
            SyntheticFixtureSeeder::STAFF_RECONCILIATION_VIEWER_EMAIL,
            SyntheticFixtureSeeder::STAFF_COGS_ELIGIBILITY_VIEWER_EMAIL,
            SyntheticFixtureSeeder::STAFF_FINANCE_SCHEDULES_EMAIL,
        ];

        foreach ($deniedEmails as $email) {
            $user = User::query()->where('email', $email)->firstOrFail();

            $this->actingAs($user)
                ->get(route('staff.cogs.historical.index'))
                ->assertForbidden();

            $this->actingAs($user)
                ->get(route('staff.cogs.historical.show', ['historicalRecord' => $issued->id]))
                ->assertForbidden();

            $this->actingAs($user)
                ->get(route('historical-cogs.download', ['historicalRecord' => $issued->id]))
                ->assertForbidden();
        }

        $owningMemberUser = User::query()
            ->where('email', SyntheticFixtureSeeder::PRIMARY_MEMBER_EMAIL)
            ->firstOrFail();

        $memberStatusResponse = $this->actingAs($owningMemberUser)
            ->get(route('member.cogs-status.show'));

        $memberStatusResponse->assertOk();
        $memberStatusResponse->assertInertia(static fn (Assert $page): Assert => $page
            ->component('member/cogs-status')
            ->where('historicalVisibilityHoldNotice', static fn (string $value): bool => str_contains($value, 'GATE-06')));
        $this->assertStringNotContainsString('PMA-HIST-2024-0001', $memberStatusResponse->getContent());
    }

    public function test_ownership_and_clean_original_status_are_still_enforced_if_gate_06_is_enabled(): void
    {
        config()->set('acms.historical_cogs.member_portal_visibility_gate_06_approved', true);

        $santosUser = User::query()
            ->where('email', SyntheticFixtureSeeder::PRIMARY_MEMBER_EMAIL)
            ->firstOrFail();
        $reyesUser = User::query()
            ->where('email', SyntheticFixtureSeeder::SECOND_MEMBER_EMAIL)
            ->firstOrFail();

        $santosIssued = HistoricalCogsRecord::query()
            ->where('legacy_source_record_ref', 'hist-cogs-1001')
            ->sole();
        $santosHeld = HistoricalCogsRecord::query()
            ->where('legacy_source_record_ref', 'hist-cogs-1003')
            ->sole();
        $reyesCommOnly = HistoricalCogsRecord::query()
            ->where('legacy_source_record_ref', 'hist-cogs-1006')
            ->sole();

        $this->actingAs($santosUser)
            ->get(route('historical-cogs.download', ['historicalRecord' => $santosIssued->id]))
            ->assertOk();

        $this->actingAs($reyesUser)
            ->get(route('historical-cogs.download', ['historicalRecord' => $santosIssued->id]))
            ->assertForbidden();

        $this->actingAs($santosUser)
            ->get(route('historical-cogs.download', ['historicalRecord' => $santosHeld->id]))
            ->assertForbidden();

        $this->actingAs($reyesUser)
            ->get(route('historical-cogs.download', ['historicalRecord' => $reyesCommOnly->id]))
            ->assertForbidden();
    }

    public function test_download_endpoint_returns_403_for_unauthorized_actors_and_non_staff_members_on_nonexistent_ids_while_custodians_receive_404(): void
    {
        $custodian = User::query()
            ->where('email', SyntheticFixtureSeeder::STAFF_COGS_AUTHORITY_EMAIL)
            ->firstOrFail();
        $unauthorizedStaff = User::query()
            ->where('email', SyntheticFixtureSeeder::STAFF_COGS_ELIGIBILITY_VIEWER_EMAIL)
            ->firstOrFail();
        $outsider = User::query()
            ->where('email', SyntheticFixtureSeeder::OUTSIDER_EMAIL)
            ->firstOrFail();
        $memberUser = User::query()
            ->where('email', SyntheticFixtureSeeder::PRIMARY_MEMBER_EMAIL)
            ->firstOrFail();

        $nonexistentUrl = route('historical-cogs.download', ['historicalRecord' => 999999]);

        foreach ([$unauthorizedStaff, $outsider, $memberUser] as $actor) {
            $this->actingAs($actor)->get($nonexistentUrl)->assertForbidden();
        }

        $this->actingAs($custodian)->get($nonexistentUrl)->assertNotFound();

        config()->set('acms.historical_cogs.member_portal_visibility_gate_06_approved', true);

        foreach ([$unauthorizedStaff, $outsider, $memberUser] as $actor) {
            $this->actingAs($actor)->get($nonexistentUrl)->assertForbidden();
        }

        $this->actingAs($custodian)->get($nonexistentUrl)->assertNotFound();
    }

    private function seedAndImportSyntheticHistory(): void
    {
        config()->set('acms.synthetic_fixtures.enabled', true);
        config()->set('acms.synthetic_fixtures.allowed_databases', [
            (string) config('database.connections.pgsql.database'),
        ]);
        app(SyntheticFixtureSeeder::class)->seed();

        $exitCode = Artisan::call('acms:import-historical-cogs', [
            '--synthetic' => true,
            '--operator' => SyntheticFixtureSeeder::STAFF_RECONCILIATION_REVIEWER_EMAIL,
            '--authorization-ref' => 'SYN-H6-RETRIEVAL-TEST',
        ]);

        $this->assertSame(0, $exitCode, Artisan::output());
    }
}
