<?php

namespace Tests\Feature;

use App\Models\CogsControlNumberRequest;
use App\Models\CogsControlNumberRequestLink;
use App\Models\PmaRemittanceFiling;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CogsControlNumberRequestLinkSchemaAndRelationTest extends TestCase
{
    use RefreshDatabase;

    public function test_canonical_request_and_link_constraints_support_zero_filing_and_many_to_many_relationships(): void
    {
        $user = User::factory()->create(['member_id' => null]);
        $filingOne = PmaRemittanceFiling::factory()->create([
            'recorded_by_user_id' => $user->id,
        ]);
        $filingTwo = PmaRemittanceFiling::factory()->create([
            'recorded_by_user_id' => $user->id,
        ]);

        $zeroFilingRequest = CogsControlNumberRequest::query()->create([
            'request_reference' => 'COGS-REQ-2026-ZERO-001',
            'request_reference_normalized' => 'cogs-req-2026-zero-001',
            'external_custody_reference' => 'Secretariat Life-Member COGS Sheet 2026-07',
            'created_by_user_id' => $user->id,
        ]);

        $this->assertTrue($zeroFilingRequest->createdBy->is($user));
        $this->assertCount(0, $zeroFilingRequest->filingLinks);
        $this->assertCount(0, $zeroFilingRequest->filings);

        $requestOne = CogsControlNumberRequest::query()->create([
            'request_reference' => 'COGS-REQ-2026-07-001',
            'request_reference_normalized' => 'cogs-req-2026-07-001',
            'external_custody_reference' => 'Secretariat COGS Binder 2026-07 Tab 1',
            'created_by_user_id' => $user->id,
        ]);

        $requestTwo = CogsControlNumberRequest::query()->create([
            'request_reference' => 'COGS-REQ-2026-07-002',
            'request_reference_normalized' => 'cogs-req-2026-07-002',
            'external_custody_reference' => null,
            'created_by_user_id' => $user->id,
        ]);

        $linkOne = CogsControlNumberRequestLink::query()->create([
            'pma_remittance_filing_id' => $filingOne->id,
            'cogs_control_number_request_id' => $requestOne->id,
            'relationship_evidence_source' => 'PMA National acknowledgment email log #10',
            'relationship_evidence_basis' => 'Matched PMA National acknowledgment email dated July 3, 2026 for batch 1.',
            'relationship_confirmed' => true,
            'linked_by_user_id' => $user->id,
            'linked_at' => CarbonImmutable::parse('2026-07-03 10:00:00', 'UTC'),
            'idempotency_key' => 'cogs-link-key-1',
            'link_fingerprint' => str_repeat('a', 64),
        ]);

        $linkTwo = CogsControlNumberRequestLink::query()->create([
            'pma_remittance_filing_id' => $filingOne->id,
            'cogs_control_number_request_id' => $requestTwo->id,
            'relationship_evidence_source' => 'Secretariat COGS logbook page 14',
            'relationship_evidence_basis' => 'Matched Secretariat COGS logbook page 14 entry for July remittance.',
            'relationship_confirmed' => true,
            'linked_by_user_id' => $user->id,
            'linked_at' => CarbonImmutable::parse('2026-07-03 10:05:00', 'UTC'),
            'idempotency_key' => null,
            'link_fingerprint' => str_repeat('b', 64),
        ]);

        $linkThree = CogsControlNumberRequestLink::query()->create([
            'pma_remittance_filing_id' => $filingTwo->id,
            'cogs_control_number_request_id' => $requestOne->id,
            'relationship_evidence_source' => 'PMA National acknowledgment email log #11',
            'relationship_evidence_basis' => 'Same consolidated COGS request covers July supplemental remittance filing.',
            'relationship_confirmed' => true,
            'linked_by_user_id' => $user->id,
            'linked_at' => CarbonImmutable::parse('2026-07-03 10:10:00', 'UTC'),
            'idempotency_key' => null,
            'link_fingerprint' => str_repeat('c', 64),
        ]);

        $this->assertTrue($linkOne->filing->is($filingOne));
        $this->assertTrue($linkOne->request->is($requestOne));
        $this->assertTrue($linkOne->linkedBy->is($user));
        $this->assertCount(2, $filingOne->fresh()->cogsRequestLinks);
        $this->assertCount(2, $requestOne->fresh()->filingLinks);
        $this->assertCount(2, $requestOne->fresh()->filings);
        $this->assertSame($linkTwo->id, $filingOne->cogsRequestLinks()->orderByDesc('id')->firstOrFail()->id);
        $this->assertTrue($linkThree->request->is($requestOne));

        $baseRequestRow = [
            'request_reference' => 'COGS-REQ-2026-07-999',
            'request_reference_normalized' => 'cogs-req-2026-07-999',
            'external_custody_reference' => null,
            'created_by_user_id' => $user->id,
            'created_at' => now('UTC')->toDateTimeString(),
            'updated_at' => now('UTC')->toDateTimeString(),
        ];

        $invalidRequestRows = [
            array_merge($baseRequestRow, ['request_reference' => '   ', 'request_reference_normalized' => 'cogs-req-bad-1']),
            array_merge($baseRequestRow, ['request_reference_normalized' => '   ']),
            array_merge($baseRequestRow, ['external_custody_reference' => '   ', 'request_reference_normalized' => 'cogs-req-bad-2']),
            array_merge($baseRequestRow, ['request_reference_normalized' => 'cogs-req-2026-07-001']),
        ];

        foreach ($invalidRequestRows as $invalidRequestRow) {
            try {
                DB::table('cogs_control_number_requests')->insert($invalidRequestRow);
                $this->fail('Expected QueryException for invalid cogs_control_number_requests row.');
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }

        $baseLinkRow = [
            'pma_remittance_filing_id' => $filingTwo->id,
            'cogs_control_number_request_id' => $requestTwo->id,
            'relationship_evidence_source' => 'Secretariat COGS logbook entry #99',
            'relationship_evidence_basis' => 'Valid relationship evidence basis description.',
            'relationship_confirmed' => true,
            'linked_by_user_id' => $user->id,
            'linked_at' => now('UTC')->toDateTimeString(),
            'idempotency_key' => null,
            'link_fingerprint' => str_repeat('d', 64),
            'created_at' => now('UTC')->toDateTimeString(),
            'updated_at' => now('UTC')->toDateTimeString(),
        ];

        $invalidLinkRows = [
            array_merge($baseLinkRow, ['relationship_evidence_source' => '   ']),
            array_merge($baseLinkRow, ['relationship_evidence_basis' => '   ']),
            array_merge($baseLinkRow, ['relationship_confirmed' => false]),
            array_merge($baseLinkRow, ['idempotency_key' => '   ']),
            array_merge($baseLinkRow, ['link_fingerprint' => 'short']),
            array_merge($baseLinkRow, [
                'pma_remittance_filing_id' => $filingOne->id,
                'cogs_control_number_request_id' => $requestOne->id,
            ]),
            array_merge($baseLinkRow, ['idempotency_key' => 'cogs-link-key-1']),
        ];

        foreach ($invalidLinkRows as $invalidLinkRow) {
            try {
                DB::table('cogs_control_number_request_links')->insert($invalidLinkRow);
                $this->fail('Expected QueryException for invalid cogs_control_number_request_links row.');
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
