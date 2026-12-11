<?php

namespace Tests\Feature;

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

    public function test_database_constraints_enforce_normalized_reference_uniqueness_confirmation_and_relationships(): void
    {
        $user = User::factory()->create(['member_id' => null]);
        $filing = PmaRemittanceFiling::factory()->create([
            'recorded_by_user_id' => $user->id,
        ]);

        $linkOne = CogsControlNumberRequestLink::query()->create([
            'pma_remittance_filing_id' => $filing->id,
            'request_reference' => 'COGS-REQ-2026-07-001',
            'request_reference_normalized' => 'cogs-req-2026-07-001',
            'relationship_evidence_source' => 'PMA National acknowledgment email log #10',
            'relationship_evidence_basis' => 'Matched PMA National acknowledgment email dated July 3, 2026.',
            'external_custody_reference' => null,
            'relationship_confirmed' => true,
            'linked_by_user_id' => $user->id,
            'linked_at' => CarbonImmutable::parse('2026-07-03 10:00:00', 'UTC'),
            'idempotency_key' => 'cogs-link-key-1',
            'link_fingerprint' => str_repeat('a', 64),
        ]);

        $linkTwo = CogsControlNumberRequestLink::query()->create([
            'pma_remittance_filing_id' => $filing->id,
            'request_reference' => 'COGS-REQ-2026-07-002',
            'request_reference_normalized' => 'cogs-req-2026-07-002',
            'relationship_evidence_source' => 'Secretariat COGS logbook page 14',
            'relationship_evidence_basis' => 'Matched Secretariat COGS logbook page 14 entry for July remittance.',
            'external_custody_reference' => 'Secretariat COGS Binder 2026-07 Tab 2',
            'relationship_confirmed' => true,
            'linked_by_user_id' => $user->id,
            'linked_at' => CarbonImmutable::parse('2026-07-03 10:05:00', 'UTC'),
            'idempotency_key' => null,
            'link_fingerprint' => str_repeat('b', 64),
        ]);

        $this->assertTrue($linkOne->filing->is($filing));
        $this->assertTrue($linkOne->linkedBy->is($user));
        $this->assertCount(2, $filing->fresh()->cogsRequestLinks);
        $this->assertSame($linkTwo->id, $filing->cogsRequestLinks()->orderByDesc('id')->firstOrFail()->id);

        $baseRow = [
            'pma_remittance_filing_id' => $filing->id,
            'request_reference' => 'COGS-REQ-2026-07-999',
            'request_reference_normalized' => 'cogs-req-2026-07-999',
            'relationship_evidence_source' => 'Secretariat COGS logbook entry #99',
            'relationship_evidence_basis' => 'Valid relationship evidence basis description.',
            'external_custody_reference' => null,
            'relationship_confirmed' => true,
            'linked_by_user_id' => $user->id,
            'linked_at' => now('UTC')->toDateTimeString(),
            'idempotency_key' => null,
            'link_fingerprint' => str_repeat('c', 64),
            'created_at' => now('UTC')->toDateTimeString(),
            'updated_at' => now('UTC')->toDateTimeString(),
        ];

        $invalidRows = [
            array_merge($baseRow, ['request_reference' => '   ', 'request_reference_normalized' => 'cogs-req-bad-1']),
            array_merge($baseRow, ['request_reference_normalized' => '   ']),
            array_merge($baseRow, ['relationship_evidence_source' => '   ', 'request_reference_normalized' => 'cogs-req-bad-1b']),
            array_merge($baseRow, ['relationship_evidence_basis' => '   ', 'request_reference_normalized' => 'cogs-req-bad-2']),
            array_merge($baseRow, ['external_custody_reference' => '   ', 'request_reference_normalized' => 'cogs-req-bad-3']),
            array_merge($baseRow, ['relationship_confirmed' => false, 'request_reference_normalized' => 'cogs-req-bad-4']),
            array_merge($baseRow, ['idempotency_key' => '   ', 'request_reference_normalized' => 'cogs-req-bad-5']),
            array_merge($baseRow, ['link_fingerprint' => 'short', 'request_reference_normalized' => 'cogs-req-bad-6']),
            array_merge($baseRow, ['request_reference_normalized' => 'cogs-req-2026-07-001']),
            array_merge($baseRow, ['idempotency_key' => 'cogs-link-key-1', 'request_reference_normalized' => 'cogs-req-bad-7']),
        ];

        foreach ($invalidRows as $invalidRow) {
            try {
                DB::table('cogs_control_number_request_links')->insert($invalidRow);
                $this->fail('Expected QueryException for invalid cogs_control_number_request_links row.');
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
