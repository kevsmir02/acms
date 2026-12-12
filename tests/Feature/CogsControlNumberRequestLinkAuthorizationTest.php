<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Models\CogsControlNumberRequest;
use App\Models\CogsControlNumberRequestLink;
use App\Models\PmaRemittanceFiling;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CogsControlNumberRequestLinkAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_cogs_request_link_routes_enforce_permissions_before_lookup_and_scope_links_to_filing(): void
    {
        $recorder = User::factory()->create(['member_id' => null]);
        $recorder->grantPermission(Permission::RecordPmaRemittanceFilings);

        $filingOne = PmaRemittanceFiling::factory()->create([
            'report_reference' => 'PMA-SECRET-FILING-01',
            'recorded_by_user_id' => $recorder->id,
        ]);

        $filingTwo = PmaRemittanceFiling::factory()->create([
            'report_reference' => 'PMA-SECRET-FILING-02',
            'recorded_by_user_id' => $recorder->id,
        ]);

        $canonicalRequest = CogsControlNumberRequest::factory()->create([
            'request_reference' => 'COGS-CONFIDENTIAL-REQ-001',
            'request_reference_normalized' => 'cogs-confidential-req-001',
            'created_by_user_id' => $recorder->id,
        ]);

        $linkOnFilingOne = CogsControlNumberRequestLink::factory()->create([
            'pma_remittance_filing_id' => $filingOne->id,
            'cogs_control_number_request_id' => $canonicalRequest->id,
            'relationship_evidence_basis' => 'Confidential PMA National COGS acknowledgment match.',
            'linked_by_user_id' => $recorder->id,
        ]);

        $routes = [
            ['POST', "/staff/pma/remittance-filings/{$filingOne->id}/cogs-requests"],
            ['POST', '/staff/pma/remittance-filings/99999999/cogs-requests'],
            ['GET', "/staff/pma/remittance-filings/{$filingOne->id}/cogs-requests/{$linkOnFilingOne->id}"],
            ['GET', '/staff/pma/remittance-filings/99999999/cogs-requests/99999999'],
        ];

        foreach ($routes as [$method, $uri]) {
            $this->call($method, $uri)->assertRedirect('/login');
        }

        $outsider = User::factory()->create(['member_id' => null]);

        $rosterOnly = User::factory()->create(['member_id' => null]);
        $rosterOnly->grantPermission(Permission::BrowseRoster);

        $reportsOnly = User::factory()->create(['member_id' => null]);
        $reportsOnly->grantPermission(Permission::ViewFinancialReports);

        $verifierOnly = User::factory()->create(['member_id' => null]);
        $verifierOnly->grantPermission(Permission::VerifyPayments);

        foreach ([$outsider, $rosterOnly, $reportsOnly, $verifierOnly, $recorder] as $unauthorized) {
            foreach ($routes as [$method, $uri]) {
                $response = $this->actingAs($unauthorized)->call($method, $uri, [
                    'request_reference' => 'COGS-UNAUTH-TEST',
                    'relationship_evidence_source' => 'Secretariat COGS register',
                    'relationship_evidence_basis' => 'Unauthorized test attempt evidence description.',
                    'relationship_confirmed' => true,
                ]);
                $response->assertForbidden();
                $response->assertDontSee('PMA-SECRET-FILING-01');
                $response->assertDontSee('COGS-CONFIDENTIAL-REQ-001');
                $response->assertDontSee('Confidential PMA National COGS acknowledgment match.');
            }
        }

        $viewerOnly = User::factory()->create(['member_id' => null]);
        $viewerOnly->grantPermission(Permission::ViewPmaRemittanceFilings);

        $this->actingAs($viewerOnly)
            ->get("/staff/pma/remittance-filings/{$filingOne->id}/cogs-requests/{$linkOnFilingOne->id}")
            ->assertOk();

        $this->actingAs($viewerOnly)
            ->get("/staff/pma/remittance-filings/{$filingTwo->id}/cogs-requests/{$linkOnFilingOne->id}")
            ->assertNotFound();

        $this->actingAs($viewerOnly)
            ->get("/staff/pma/remittance-filings/{$filingOne->id}/cogs-requests/99999999")
            ->assertNotFound();

        $this->actingAs($viewerOnly)
            ->get('/staff/pma/remittance-filings/99999999/cogs-requests/99999999')
            ->assertNotFound();

        $this->actingAs($viewerOnly)
            ->post("/staff/pma/remittance-filings/{$filingOne->id}/cogs-requests", [
                'request_reference' => 'COGS-VIEWER-DENIED-001',
                'relationship_evidence_source' => 'Secretariat COGS register',
                'relationship_evidence_basis' => 'Viewer does not have link permission.',
                'relationship_confirmed' => true,
            ])
            ->assertForbidden();

        $this->actingAs($viewerOnly)
            ->post('/staff/pma/remittance-filings/99999999/cogs-requests', [
                'request_reference' => 'COGS-VIEWER-DENIED-002',
                'relationship_evidence_source' => 'Secretariat COGS register',
                'relationship_evidence_basis' => 'Viewer does not have link permission.',
                'relationship_confirmed' => true,
            ])
            ->assertForbidden();

        $linkerOnly = User::factory()->create(['member_id' => null]);
        $linkerOnly->grantPermission(Permission::LinkCogsControlNumberRequests);

        $this->actingAs($linkerOnly)
            ->get("/staff/pma/remittance-filings/{$filingOne->id}/cogs-requests/{$linkOnFilingOne->id}")
            ->assertForbidden();

        $this->actingAs($linkerOnly)
            ->post('/staff/pma/remittance-filings/99999999/cogs-requests', [
                'request_reference' => 'COGS-LINKER-MISSING-FILING',
                'relationship_evidence_source' => 'Secretariat COGS register',
                'relationship_evidence_basis' => 'Linker permission checks missing filing returns 404.',
                'relationship_confirmed' => true,
            ])
            ->assertNotFound();

        $this->actingAs($linkerOnly)
            ->post("/staff/pma/remittance-filings/{$filingOne->id}/cogs-requests", [
                'request_reference' => 'COGS-LINKER-ONLY-001',
                'relationship_evidence_source' => 'Secretariat COGS tracking binder',
                'relationship_evidence_basis' => 'Confirmed via Secretariat COGS tracking binder.',
                'relationship_confirmed' => true,
            ])
            ->assertRedirect();

        $createdRequest = CogsControlNumberRequest::query()
            ->where('request_reference', 'COGS-LINKER-ONLY-001')
            ->firstOrFail();

        $this->assertDatabaseHas('cogs_control_number_request_links', [
            'pma_remittance_filing_id' => $filingOne->id,
            'cogs_control_number_request_id' => $createdRequest->id,
            'linked_by_user_id' => $linkerOnly->id,
        ]);
    }
}
