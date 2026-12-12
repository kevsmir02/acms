<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\PmaFilingEvidenceMode;
use App\Models\PmaRemittanceFiling;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PmaRemittanceFilingRetrievalTest extends TestCase
{
    use RefreshDatabase;

    public function test_authorized_viewer_can_search_filter_and_inspect_filing_provenance_and_artifact_metadata(): void
    {
        Storage::fake('pma_remittance_filings');

        $recorder = User::factory()->create([
            'email' => 'pma.recorder@synthetic.acms.test',
            'member_id' => null,
        ]);
        $reviewer = User::factory()->create([
            'email' => 'pma.reviewer@synthetic.acms.test',
            'member_id' => null,
        ]);
        $reviewer->grantPermission(Permission::ViewPmaRemittanceFilings);

        $pdfBytes = "%PDF-1.4\n%retrieval-test-bytes\n%%EOF\n";
        $pdfKey = '33333333-4444-4555-8666-777777777777.pdf';
        Storage::disk('pma_remittance_filings')->put($pdfKey, $pdfBytes);

        $artifactFiling = PmaRemittanceFiling::query()->create([
            'evidence_mode' => PmaFilingEvidenceMode::PrivateArtifact,
            'report_reference' => 'PMA-2026-06-ALPHA',
            'remittance_date' => '2026-06-15',
            'remittance_date_unknown' => false,
            'filing_date' => '2026-06-18',
            'filing_date_unknown' => false,
            'artifact_disk' => 'pma_remittance_filings',
            'artifact_storage_key' => $pdfKey,
            'artifact_original_filename' => 'alpha-june-2026.pdf',
            'artifact_mime_type' => 'application/pdf',
            'artifact_size_bytes' => strlen($pdfBytes),
            'artifact_sha256' => hash('sha256', $pdfBytes),
            'external_custody_location' => null,
            'external_evidence_reference' => null,
            'external_reference_attribution' => null,
            'provenance_notes' => 'Stamped portal acknowledgment.',
            'recorded_by_user_id' => $recorder->id,
            'recorded_at' => CarbonImmutable::parse('2026-06-20 04:00:00', 'UTC'),
            'idempotency_key' => null,
            'evidence_fingerprint' => str_repeat('a', 64),
        ]);

        $externalFiling = PmaRemittanceFiling::query()->create([
            'evidence_mode' => PmaFilingEvidenceMode::ExternalReference,
            'report_reference' => 'PMA-2025-11-BETA',
            'remittance_date' => null,
            'remittance_date_unknown' => true,
            'filing_date' => null,
            'filing_date_unknown' => true,
            'artifact_disk' => null,
            'artifact_storage_key' => null,
            'artifact_original_filename' => null,
            'artifact_mime_type' => null,
            'artifact_size_bytes' => null,
            'artifact_sha256' => null,
            'external_custody_location' => 'ACMS Vault Shelf 3',
            'external_evidence_reference' => 'https://archive.invalid/pma/2025-11',
            'external_reference_attribution' => 'Treasurer Archive Log',
            'provenance_notes' => null,
            'recorded_by_user_id' => $recorder->id,
            'recorded_at' => CarbonImmutable::parse('2026-06-21 05:30:00', 'UTC'),
            'idempotency_key' => null,
            'evidence_fingerprint' => str_repeat('b', 64),
        ]);

        $this->actingAs($reviewer)
            ->get('/staff/pma/remittance-filings')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/pma/remittance-filings/index')
                ->has('filings', 2)
                ->where('filings.0.id', (string) $externalFiling->id)
                ->where('filings.1.id', (string) $artifactFiling->id)
            );

        $this->actingAs($reviewer)
            ->get('/staff/pma/remittance-filings?search=ALPHA')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/pma/remittance-filings/index')
                ->has('filings', 1)
                ->where('filings.0.reportReference', 'PMA-2026-06-ALPHA')
            );

        $this->actingAs($reviewer)
            ->get('/staff/pma/remittance-filings?evidence_mode=external_reference')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/pma/remittance-filings/index')
                ->has('filings', 1)
                ->where('filings.0.reportReference', 'PMA-2025-11-BETA')
            );

        $this->actingAs($reviewer)
            ->get("/staff/pma/remittance-filings/{$artifactFiling->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/pma/remittance-filings/show')
                ->where('filing.id', (string) $artifactFiling->id)
                ->where('filing.reportReference', 'PMA-2026-06-ALPHA')
                ->where('filing.remittanceDate', '2026-06-15')
                ->where('filing.remittanceDateUnknown', false)
                ->where('filing.filingDate', '2026-06-18')
                ->where('filing.filingDateUnknown', false)
                ->where('filing.recordedByEmail', 'pma.recorder@synthetic.acms.test')
                ->where('filing.artifact.sha256', hash('sha256', $pdfBytes))
                ->where('filing.artifact.originalFilename', 'alpha-june-2026.pdf')
                ->where('filing.externalReference', null)
            );

        $this->actingAs($reviewer)
            ->get("/staff/pma/remittance-filings/{$externalFiling->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/pma/remittance-filings/show')
                ->where('filing.id', (string) $externalFiling->id)
                ->where('filing.remittanceDate', null)
                ->where('filing.remittanceDateUnknown', true)
                ->where('filing.filingDate', null)
                ->where('filing.filingDateUnknown', true)
                ->where('filing.artifact', null)
                ->where('filing.externalReference.custodyLocation', 'ACMS Vault Shelf 3')
                ->where('filing.externalReference.evidenceReference', 'https://archive.invalid/pma/2025-11')
                ->where('filing.externalReference.attribution', 'Treasurer Archive Log')
            );
    }
}
