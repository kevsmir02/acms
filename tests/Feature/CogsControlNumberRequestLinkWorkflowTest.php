<?php

namespace Tests\Feature;

use App\Actions\Pma\CogsControlNumberRequestLinkPersistenceException;
use App\Enums\Permission;
use App\Enums\PmaFilingEvidenceMode;
use App\Models\CogsControlNumberRequest;
use App\Models\CogsControlNumberRequestLink;
use App\Models\ConfirmedPayment;
use App\Models\Member;
use App\Models\Obligation;
use App\Models\PaymentAllocation;
use App\Models\PaymentReviewAttempt;
use App\Models\PaymentSubmission;
use App\Models\PaymentSubmissionObligation;
use App\Models\PmaRemittanceFiling;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Tests\TestCase;

class CogsControlNumberRequestLinkWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_authorized_operator_links_evidenced_cogs_request_and_retrieves_provenance_without_external_http_or_mutations(): void
    {
        Http::preventStrayRequests();
        Storage::fake('pma_remittance_filings');

        $loggedMessages = [];
        Log::listen(static function (MessageLogged $event) use (&$loggedMessages): void {
            $loggedMessages[] = $event->message.' '.json_encode($event->context);
        });

        $recorder = User::factory()->create([
            'email' => 'pma.recorder@synthetic.acms.test',
            'member_id' => null,
        ]);
        $linker = User::factory()->create([
            'email' => 'pma.linker@synthetic.acms.test',
            'member_id' => null,
        ]);
        $linker->grantPermission(Permission::ViewPmaRemittanceFilings);
        $linker->grantPermission(Permission::LinkCogsControlNumberRequests);

        $member = Member::factory()->create();
        $memberUser = User::factory()->forMember($member)->create();
        $obligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
        ]);
        $submission = PaymentSubmission::factory()->confirmed()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_amount' => '2900.00',
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $submission->id,
            'obligation_id' => $obligation->id,
        ]);
        $attempt = PaymentReviewAttempt::factory()->approved()->create([
            'payment_submission_id' => $submission->id,
            'submitted_by_user_id' => $memberUser->id,
            'submitted_amount' => '2900.00',
        ]);
        $confirmedPayment = ConfirmedPayment::factory()->create([
            'payment_submission_id' => $submission->id,
            'payment_review_attempt_id' => $attempt->id,
            'member_id' => $member->id,
            'confirmed_amount' => '2900.00',
        ]);
        PaymentAllocation::factory()->create([
            'confirmed_payment_id' => $confirmedPayment->id,
            'obligation_id' => $obligation->id,
            'allocated_amount' => '2900.00',
        ]);

        $pdfBytes = "%PDF-1.4\n%filed-remittance-june\n%%EOF\n";
        $expectedSha256 = hash('sha256', $pdfBytes);

        $filing = PmaRemittanceFiling::factory()->create([
            'evidence_mode' => PmaFilingEvidenceMode::PrivateArtifact,
            'report_reference' => 'PMA-REM-2026-06-001',
            'remittance_date' => '2026-06-25',
            'remittance_date_unknown' => false,
            'filing_date' => '2026-06-28',
            'filing_date_unknown' => false,
            'artifact_disk' => 'pma_remittance_filings',
            'artifact_storage_key' => '11111111-1111-4111-8111-111111111111.pdf',
            'artifact_original_filename' => 'june-2026-remittance.pdf',
            'artifact_mime_type' => 'application/pdf',
            'artifact_size_bytes' => strlen($pdfBytes),
            'artifact_sha256' => $expectedSha256,
            'external_custody_location' => null,
            'external_evidence_reference' => null,
            'external_reference_attribution' => null,
            'recorded_by_user_id' => $recorder->id,
            'recorded_at' => CarbonImmutable::parse('2026-07-01 08:00:00', 'UTC'),
        ]);
        $originalFingerprint = $filing->evidence_fingerprint;

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-07-04 14:20:00', 'UTC'));

        try {
            $response = $this->actingAs($linker)
                ->from("/staff/pma/remittance-filings/{$filing->id}")
                ->post("/staff/pma/remittance-filings/{$filing->id}/cogs-requests", [
                    'request_reference' => 'COGS-REQ-2026-07-001',
                    'relationship_evidence_source' => 'PMA National acknowledgment email log #18',
                    'relationship_evidence_basis' => 'Matched PMA National acknowledgment email dated July 4, 2026 referencing PMA-REM-2026-06-001.',
                    'external_custody_reference' => 'https://external.invalid/secretariat/cogs-req-2026-07-001',
                    'relationship_confirmed' => true,
                    'idempotency_key' => 'cogs-link-op-001',
                ]);
        } finally {
            CarbonImmutable::setTestNow();
        }

        $link = CogsControlNumberRequestLink::query()->with('request')->firstOrFail();
        $canonicalRequest = $link->request;

        $response
            ->assertRedirect("/staff/pma/remittance-filings/{$filing->id}")
            ->assertSessionHasNoErrors();

        $this->assertSame($filing->id, $link->pma_remittance_filing_id);
        $this->assertSame($canonicalRequest->id, $link->cogs_control_number_request_id);
        $this->assertSame('COGS-REQ-2026-07-001', $canonicalRequest->request_reference);
        $this->assertSame('cogs-req-2026-07-001', $canonicalRequest->request_reference_normalized);
        $this->assertSame('https://external.invalid/secretariat/cogs-req-2026-07-001', $canonicalRequest->external_custody_reference);
        $this->assertSame($linker->id, $canonicalRequest->created_by_user_id);
        $this->assertSame('PMA National acknowledgment email log #18', $link->relationship_evidence_source);
        $this->assertSame(
            'Matched PMA National acknowledgment email dated July 4, 2026 referencing PMA-REM-2026-06-001.',
            $link->relationship_evidence_basis,
        );
        $this->assertTrue($link->relationship_confirmed);
        $this->assertSame($linker->id, $link->linked_by_user_id);
        $this->assertSame('2026-07-04T14:20:00+00:00', $link->linked_at->utc()->toIso8601String());

        $this->actingAs($linker)
            ->get("/staff/pma/remittance-filings/{$filing->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/pma/remittance-filings/show')
                ->where('filing.id', (string) $filing->id)
                ->where('filing.artifact.sha256', $expectedSha256)
                ->has('cogsRequestLinks', 1)
                ->where('cogsRequestLinks.0.id', (string) $link->id)
                ->where('cogsRequestLinks.0.requestId', (string) $canonicalRequest->id)
                ->where('cogsRequestLinks.0.requestReference', 'COGS-REQ-2026-07-001')
                ->where('cogsRequestLinks.0.relationshipEvidenceSource', 'PMA National acknowledgment email log #18')
                ->where('cogsRequestLinks.0.linkedByEmail', 'pma.linker@synthetic.acms.test')
                ->where('cogsRequestLinks.0.linkedAt', '2026-07-04T14:20:00+00:00')
                ->where('cogsRequestLinks.0.externalCustodyReference', 'https://external.invalid/secretariat/cogs-req-2026-07-001')
            );

        $this->actingAs($linker)
            ->get("/staff/pma/remittance-filings/{$filing->id}/cogs-requests/{$link->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/pma/remittance-filings/cogs-requests/show')
                ->where('filing.id', (string) $filing->id)
                ->where('filing.reportReference', 'PMA-REM-2026-06-001')
                ->where('requestLink.id', (string) $link->id)
                ->where('requestLink.requestId', (string) $canonicalRequest->id)
                ->where('requestLink.requestReference', 'COGS-REQ-2026-07-001')
                ->where('requestLink.relationshipEvidenceSource', 'PMA National acknowledgment email log #18')
                ->where('requestLink.relationshipConfirmed', true)
                ->where('requestLink.linkedByEmail', 'pma.linker@synthetic.acms.test')
            );

        Http::assertNothingSent();

        $freshFiling = $filing->fresh();
        $this->assertSame($expectedSha256, $freshFiling->artifact_sha256);
        $this->assertSame($originalFingerprint, $freshFiling->evidence_fingerprint);
        $this->assertSame('2026-07-01T08:00:00+00:00', $freshFiling->recorded_at->utc()->toIso8601String());
        $this->assertSame($recorder->id, $freshFiling->recorded_by_user_id);

        $this->assertSame('2900.00', $obligation->fresh()->amount_owed->toDecimalString());
        $this->assertSame('2900.00', $confirmedPayment->fresh()->confirmed_amount->toDecimalString());
        $this->assertSame(1, PaymentAllocation::query()->count());
        $this->assertSame(1, PaymentSubmission::query()->count());

        $combinedLogs = implode("\n", $loggedMessages);
        $this->assertStringNotContainsString('COGS-REQ-2026-07-001', $combinedLogs);
        $this->assertStringNotContainsString('PMA National acknowledgment email log #18', $combinedLogs);
        $this->assertStringNotContainsString('Matched PMA National acknowledgment', $combinedLogs);
        $this->assertStringNotContainsString('secretariat/cogs-req', $combinedLogs);
    }

    public function test_multiple_distinct_cogs_requests_can_be_linked_to_same_filing(): void
    {
        $actor = User::factory()->create(['member_id' => null]);
        $actor->grantPermission(Permission::ViewPmaRemittanceFilings);
        $actor->grantPermission(Permission::LinkCogsControlNumberRequests);

        $filing = PmaRemittanceFiling::factory()->create([
            'report_reference' => 'PMA-REM-2026-MULTI',
            'recorded_by_user_id' => $actor->id,
        ]);

        $this->actingAs($actor)
            ->post("/staff/pma/remittance-filings/{$filing->id}/cogs-requests", [
                'request_reference' => 'COGS-REQ-2026-M1',
                'relationship_evidence_source' => 'Secretariat COGS register batch #1',
                'relationship_evidence_basis' => 'Batch 1 COGS email request logged in Secretariat register.',
                'external_custody_reference' => null,
                'relationship_confirmed' => true,
            ])
            ->assertRedirect("/staff/pma/remittance-filings/{$filing->id}");

        $this->actingAs($actor)
            ->post("/staff/pma/remittance-filings/{$filing->id}/cogs-requests", [
                'request_reference' => 'COGS-REQ-2026-M2',
                'relationship_evidence_source' => 'Secretariat COGS register batch #2',
                'relationship_evidence_basis' => 'Batch 2 COGS supplemental email request referencing the June filing.',
                'external_custody_reference' => 'Secretariat Binder 2026-06 Tab 9',
                'relationship_confirmed' => true,
            ])
            ->assertRedirect("/staff/pma/remittance-filings/{$filing->id}");

        $this->assertSame(2, CogsControlNumberRequest::query()->count());
        $this->assertSame(2, CogsControlNumberRequestLink::query()->where('pma_remittance_filing_id', $filing->id)->count());

        $this->actingAs($actor)
            ->get("/staff/pma/remittance-filings/{$filing->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/pma/remittance-filings/show')
                ->has('cogsRequestLinks', 2)
            );
    }

    public function test_same_canonical_cogs_request_links_across_multiple_filings_preserving_custody_consistency_and_filing_specific_evidence(): void
    {
        $firstActor = User::factory()->create([
            'email' => 'cogs.first@synthetic.acms.test',
            'member_id' => null,
        ]);
        $firstActor->grantPermission(Permission::ViewPmaRemittanceFilings);
        $firstActor->grantPermission(Permission::LinkCogsControlNumberRequests);

        $secondActor = User::factory()->create([
            'email' => 'cogs.second@synthetic.acms.test',
            'member_id' => null,
        ]);
        $secondActor->grantPermission(Permission::ViewPmaRemittanceFilings);
        $secondActor->grantPermission(Permission::LinkCogsControlNumberRequests);

        $filingOne = PmaRemittanceFiling::factory()->create([
            'report_reference' => 'PMA-REM-2026-07-BATCH-1',
            'recorded_by_user_id' => $firstActor->id,
        ]);
        $filingTwo = PmaRemittanceFiling::factory()->create([
            'report_reference' => 'PMA-REM-2026-07-BATCH-2',
            'recorded_by_user_id' => $firstActor->id,
        ]);
        $filingThree = PmaRemittanceFiling::factory()->create([
            'report_reference' => 'PMA-REM-2026-07-BATCH-3',
            'recorded_by_user_id' => $firstActor->id,
        ]);
        $filingFour = PmaRemittanceFiling::factory()->create([
            'report_reference' => 'PMA-REM-2026-07-BATCH-4',
            'recorded_by_user_id' => $firstActor->id,
        ]);

        $this->actingAs($firstActor)
            ->post("/staff/pma/remittance-filings/{$filingOne->id}/cogs-requests", [
                'request_reference' => 'COGS-REQ-2026-07-CONSOL-01',
                'relationship_evidence_source' => 'PMA COGS Sheet FY 2026-2027 rows 1-18',
                'relationship_evidence_basis' => 'Rows 1-18 cite remittance report PMA-REM-2026-07-BATCH-1 for regular members.',
                'external_custody_reference' => 'Secretariat Shared COGS Workbook FY 2026-2027 Tab 1',
                'relationship_confirmed' => true,
            ])
            ->assertRedirect("/staff/pma/remittance-filings/{$filingOne->id}")
            ->assertSessionHasNoErrors();

        $canonicalRequest = CogsControlNumberRequest::query()->firstOrFail();

        $this->actingAs($secondActor)
            ->post("/staff/pma/remittance-filings/{$filingTwo->id}/cogs-requests", [
                'request_reference' => '  cogs-req-2026-07-consol-01  ',
                'relationship_evidence_source' => 'PMA COGS Sheet FY 2026-2027 rows 19-34',
                'relationship_evidence_basis' => 'Rows 19-34 cite supplemental remittance report PMA-REM-2026-07-BATCH-2.',
                'external_custody_reference' => null,
                'relationship_confirmed' => true,
            ])
            ->assertRedirect("/staff/pma/remittance-filings/{$filingTwo->id}")
            ->assertSessionHasNoErrors();

        $this->actingAs($secondActor)
            ->post("/staff/pma/remittance-filings/{$filingThree->id}/cogs-requests", [
                'request_reference' => 'COGS-REQ-2026-07-CONSOL-01',
                'relationship_evidence_source' => 'PMA COGS Sheet FY 2026-2027 rows 35-42',
                'relationship_evidence_basis' => 'Rows 35-42 cite late-payer remittance report PMA-REM-2026-07-BATCH-3.',
                'external_custody_reference' => '  Secretariat Shared   COGS Workbook FY 2026-2027 Tab 1 ',
                'relationship_confirmed' => true,
            ])
            ->assertRedirect("/staff/pma/remittance-filings/{$filingThree->id}")
            ->assertSessionHasNoErrors();

        $this->actingAs($secondActor)
            ->postJson("/staff/pma/remittance-filings/{$filingFour->id}/cogs-requests", [
                'request_reference' => 'COGS-REQ-2026-07-CONSOL-01',
                'relationship_evidence_source' => 'PMA COGS Sheet FY 2026-2027 rows 43-50',
                'relationship_evidence_basis' => 'Rows 43-50 cite remittance report PMA-REM-2026-07-BATCH-4.',
                'external_custody_reference' => 'Conflicting External Custody Binder 99',
                'relationship_confirmed' => true,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('external_custody_reference');

        $this->assertSame(1, CogsControlNumberRequest::query()->count());
        $this->assertSame(3, CogsControlNumberRequestLink::query()->count());
        $this->assertSame(
            'Secretariat Shared COGS Workbook FY 2026-2027 Tab 1',
            $canonicalRequest->fresh()->external_custody_reference,
        );

        $linkTwo = CogsControlNumberRequestLink::query()
            ->where('pma_remittance_filing_id', $filingTwo->id)
            ->firstOrFail();

        $this->assertSame($canonicalRequest->id, $linkTwo->cogs_control_number_request_id);

        $this->actingAs($secondActor)
            ->get("/staff/pma/remittance-filings/{$filingTwo->id}/cogs-requests/{$linkTwo->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/pma/remittance-filings/cogs-requests/show')
                ->where('requestLink.requestId', (string) $canonicalRequest->id)
                ->where('requestLink.requestReference', 'COGS-REQ-2026-07-CONSOL-01')
                ->where('requestLink.externalCustodyReference', 'Secretariat Shared COGS Workbook FY 2026-2027 Tab 1')
                ->where('requestLink.relationshipEvidenceSource', 'PMA COGS Sheet FY 2026-2027 rows 19-34')
                ->where('requestLink.linkedByEmail', 'cogs.second@synthetic.acms.test')
            );

        $this->actingAs($firstActor)
            ->post("/staff/pma/remittance-filings/{$filingOne->id}/cogs-requests", [
                'request_reference' => 'COGS-REQ-2026-07-NOCUSTODY',
                'relationship_evidence_source' => 'Secretariat email transmittal #51',
                'relationship_evidence_basis' => 'Confirmed email transmittal #51 referencing batch 1 remittance.',
                'external_custody_reference' => null,
                'relationship_confirmed' => true,
            ])
            ->assertRedirect("/staff/pma/remittance-filings/{$filingOne->id}")
            ->assertSessionHasNoErrors();

        $this->actingAs($secondActor)
            ->postJson("/staff/pma/remittance-filings/{$filingTwo->id}/cogs-requests", [
                'request_reference' => 'COGS-REQ-2026-07-NOCUSTODY',
                'relationship_evidence_source' => 'Secretariat email transmittal #52',
                'relationship_evidence_basis' => 'Confirmed email transmittal #52 referencing batch 2 remittance.',
                'external_custody_reference' => 'Should Not Mutate Null Custody',
                'relationship_confirmed' => true,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('external_custody_reference');

        $this->actingAs($secondActor)
            ->post("/staff/pma/remittance-filings/{$filingTwo->id}/cogs-requests", [
                'request_reference' => 'COGS-REQ-2026-07-NOCUSTODY',
                'relationship_evidence_source' => 'Secretariat email transmittal #52',
                'relationship_evidence_basis' => 'Confirmed email transmittal #52 referencing batch 2 remittance.',
                'external_custody_reference' => null,
                'relationship_confirmed' => true,
            ])
            ->assertRedirect("/staff/pma/remittance-filings/{$filingTwo->id}")
            ->assertSessionHasNoErrors();

        $noCustodyRequest = CogsControlNumberRequest::query()
            ->where('request_reference_normalized', 'cogs-req-2026-07-nocustody')
            ->firstOrFail();

        $this->assertNull($noCustodyRequest->external_custody_reference);
        $this->assertSame(2, $noCustodyRequest->filingLinks()->count());
    }

    public function test_invalid_ambiguous_container_date_only_bare_url_repetitive_unsafe_scheme_and_unconfirmed_inputs_are_rejected(): void
    {
        $actor = User::factory()->create(['member_id' => null]);
        $actor->grantPermission(Permission::ViewPmaRemittanceFilings);
        $actor->grantPermission(Permission::LinkCogsControlNumberRequests);

        $filing = PmaRemittanceFiling::factory()->create([
            'report_reference' => 'PMA-REM-2026-06-001',
            'recorded_by_user_id' => $actor->id,
        ]);

        $invalidCases = [
            [
                'payload' => [
                    'request_reference' => '   ',
                    'relationship_evidence_source' => 'Secretariat COGS logbook entry 14',
                    'relationship_evidence_basis' => 'Confirmed in Secretariat COGS logbook entry 14.',
                    'relationship_confirmed' => true,
                ],
                'errorKey' => 'request_reference',
            ],
            [
                'payload' => [
                    'request_reference' => 'https://external.invalid/cogs-request/123',
                    'relationship_evidence_source' => 'Secretariat COGS logbook entry 14',
                    'relationship_evidence_basis' => 'Confirmed in Secretariat COGS logbook entry 14.',
                    'relationship_confirmed' => true,
                ],
                'errorKey' => 'request_reference',
            ],
            [
                'payload' => [
                    'request_reference' => 'www.external.invalid/cogs/123',
                    'relationship_evidence_source' => 'Secretariat COGS logbook entry 14',
                    'relationship_evidence_basis' => 'Confirmed in Secretariat COGS logbook entry 14.',
                    'relationship_confirmed' => true,
                ],
                'errorKey' => 'request_reference',
            ],
            [
                'payload' => [
                    'request_reference' => '2026-2027',
                    'relationship_evidence_source' => 'Secretariat COGS logbook entry 14',
                    'relationship_evidence_basis' => 'Confirmed in Secretariat COGS logbook entry 14.',
                    'relationship_confirmed' => true,
                ],
                'errorKey' => 'request_reference',
            ],
            [
                'payload' => [
                    'request_reference' => 'FY 2026-2027',
                    'relationship_evidence_source' => 'Secretariat COGS logbook entry 14',
                    'relationship_evidence_basis' => 'Confirmed in Secretariat COGS logbook entry 14.',
                    'relationship_confirmed' => true,
                ],
                'errorKey' => 'request_reference',
            ],
            [
                'payload' => [
                    'request_reference' => '2026-09-28',
                    'relationship_evidence_source' => 'Secretariat COGS logbook entry 14',
                    'relationship_evidence_basis' => 'Confirmed in Secretariat COGS logbook entry 14.',
                    'relationship_confirmed' => true,
                ],
                'errorKey' => 'request_reference',
            ],
            [
                'payload' => [
                    'request_reference' => '09/28/2026',
                    'relationship_evidence_source' => 'Secretariat COGS logbook entry 14',
                    'relationship_evidence_basis' => 'Confirmed in Secretariat COGS logbook entry 14.',
                    'relationship_confirmed' => true,
                ],
                'errorKey' => 'request_reference',
            ],
            [
                'payload' => [
                    'request_reference' => '28-Sep-26',
                    'relationship_evidence_source' => 'Secretariat COGS logbook entry 14',
                    'relationship_evidence_basis' => 'Confirmed in Secretariat COGS logbook entry 14.',
                    'relationship_confirmed' => true,
                ],
                'errorKey' => 'request_reference',
            ],
            [
                'payload' => [
                    'request_reference' => 'Request for COGS Control Number 2026-2027',
                    'relationship_evidence_source' => 'Secretariat COGS logbook entry 14',
                    'relationship_evidence_basis' => 'Confirmed in Secretariat COGS logbook entry 14.',
                    'relationship_confirmed' => true,
                ],
                'errorKey' => 'request_reference',
            ],
            [
                'payload' => [
                    'request_reference' => 'REQUEST FOR COGS CONTROL NUMBER_ANGELES CITY.xlsx',
                    'relationship_evidence_source' => 'Secretariat COGS logbook entry 14',
                    'relationship_evidence_basis' => 'Confirmed in Secretariat COGS logbook entry 14.',
                    'relationship_confirmed' => true,
                ],
                'errorKey' => 'request_reference',
            ],
            [
                'payload' => [
                    'request_reference' => 'COGS-REQ-2026-07-009',
                    'relationship_evidence_source' => '   ',
                    'relationship_evidence_basis' => 'Confirmed in Secretariat COGS logbook entry 14.',
                    'relationship_confirmed' => true,
                ],
                'errorKey' => 'relationship_evidence_source',
            ],
            [
                'payload' => [
                    'request_reference' => 'COGS-REQ-2026-07-009B',
                    'relationship_evidence_source' => 'https://external.invalid/source/123',
                    'relationship_evidence_basis' => 'Confirmed in Secretariat COGS logbook entry 14.',
                    'relationship_confirmed' => true,
                ],
                'errorKey' => 'relationship_evidence_source',
            ],
            [
                'payload' => [
                    'request_reference' => 'COGS-REQ-2026-07-009C',
                    'relationship_evidence_source' => 'similar identifier',
                    'relationship_evidence_basis' => 'Confirmed in Secretariat COGS logbook entry 14.',
                    'relationship_confirmed' => true,
                ],
                'errorKey' => 'relationship_evidence_source',
            ],
            [
                'payload' => [
                    'request_reference' => 'COGS-REQ-2026-07-009D',
                    'relationship_evidence_source' => 'PMA-REM-2026-06-001',
                    'relationship_evidence_basis' => 'Confirmed in Secretariat COGS logbook entry 14.',
                    'relationship_confirmed' => true,
                ],
                'errorKey' => 'relationship_evidence_source',
            ],
            [
                'payload' => [
                    'request_reference' => 'COGS-REQ-2026-07-010',
                    'relationship_evidence_source' => 'Secretariat COGS logbook entry 14',
                    'relationship_evidence_basis' => 'Short',
                    'relationship_confirmed' => true,
                ],
                'errorKey' => 'relationship_evidence_basis',
            ],
            [
                'payload' => [
                    'request_reference' => 'COGS-REQ-2026-07-011',
                    'relationship_evidence_source' => 'Secretariat COGS logbook entry 14',
                    'relationship_evidence_basis' => 'https://external.invalid/cogs-evidence/123',
                    'relationship_confirmed' => true,
                ],
                'errorKey' => 'relationship_evidence_basis',
            ],
            [
                'payload' => [
                    'request_reference' => 'COGS-REQ-2026-07-012',
                    'relationship_evidence_source' => 'Secretariat COGS logbook entry 14',
                    'relationship_evidence_basis' => 'See https://external.invalid/cogs-evidence/123',
                    'relationship_confirmed' => true,
                ],
                'errorKey' => 'relationship_evidence_basis',
            ],
            [
                'payload' => [
                    'request_reference' => 'COGS-REQ-2026-07-013',
                    'relationship_evidence_source' => 'Secretariat COGS logbook entry 14',
                    'relationship_evidence_basis' => 'COGS-REQ-2026-07-013',
                    'relationship_confirmed' => true,
                ],
                'errorKey' => 'relationship_evidence_basis',
            ],
            [
                'payload' => [
                    'request_reference' => 'COGS-REQ-2026-07-014',
                    'relationship_evidence_source' => 'Secretariat COGS logbook entry 14',
                    'relationship_evidence_basis' => 'PMA-REM-2026-06-001',
                    'relationship_confirmed' => true,
                ],
                'errorKey' => 'relationship_evidence_basis',
            ],
            [
                'payload' => [
                    'request_reference' => 'COGS-REQ-2026-07-015',
                    'relationship_evidence_source' => 'Secretariat COGS logbook entry 14',
                    'relationship_evidence_basis' => 'PMA-REM-2026-06-001 / COGS-REQ-2026-07-015',
                    'relationship_confirmed' => true,
                ],
                'errorKey' => 'relationship_evidence_basis',
            ],
            [
                'payload' => [
                    'request_reference' => 'COGS-REQ-2026-07-016',
                    'relationship_evidence_source' => 'Secretariat COGS binder tab 4',
                    'relationship_evidence_basis' => 'Confirmed in Secretariat COGS binder tab 4.',
                    'external_custody_reference' => 'javascript:alert(1)',
                    'relationship_confirmed' => true,
                ],
                'errorKey' => 'external_custody_reference',
            ],
            [
                'payload' => [
                    'request_reference' => 'COGS-REQ-2026-07-017',
                    'relationship_evidence_source' => 'Secretariat COGS binder tab 4',
                    'relationship_evidence_basis' => 'Confirmed in Secretariat COGS binder tab 4.',
                    'external_custody_reference' => 'data:text/html,<script>alert(1)</script>',
                    'relationship_confirmed' => true,
                ],
                'errorKey' => 'external_custody_reference',
            ],
            [
                'payload' => [
                    'request_reference' => 'COGS-REQ-2026-07-018',
                    'relationship_evidence_source' => 'Secretariat COGS binder tab 4',
                    'relationship_evidence_basis' => 'Confirmed in Secretariat COGS binder tab 4.',
                    'external_custody_reference' => 'file:///etc/passwd',
                    'relationship_confirmed' => true,
                ],
                'errorKey' => 'external_custody_reference',
            ],
            [
                'payload' => [
                    'request_reference' => 'COGS-REQ-2026-07-019',
                    'relationship_evidence_source' => 'Secretariat COGS binder tab 4',
                    'relationship_evidence_basis' => 'Confirmed in Secretariat COGS binder tab 4.',
                    'external_custody_reference' => 'ftp://archive.invalid/cogs.pdf',
                    'relationship_confirmed' => true,
                ],
                'errorKey' => 'external_custody_reference',
            ],
            [
                'payload' => [
                    'request_reference' => 'COGS-REQ-2026-07-020',
                    'relationship_evidence_source' => 'Secretariat COGS binder tab 4',
                    'relationship_evidence_basis' => 'Confirmed in Secretariat COGS binder tab 4.',
                    'relationship_confirmed' => false,
                ],
                'errorKey' => 'relationship_confirmed',
            ],
        ];

        foreach ($invalidCases as $case) {
            $this->actingAs($actor)
                ->from("/staff/pma/remittance-filings/{$filing->id}")
                ->post("/staff/pma/remittance-filings/{$filing->id}/cogs-requests", $case['payload'])
                ->assertRedirect("/staff/pma/remittance-filings/{$filing->id}")
                ->assertSessionHasErrors($case['errorKey']);

            $this->actingAs($actor)
                ->postJson("/staff/pma/remittance-filings/{$filing->id}/cogs-requests", $case['payload'])
                ->assertStatus(422)
                ->assertJsonValidationErrors($case['errorKey']);
        }

        $this->assertSame(0, CogsControlNumberRequest::query()->count());
        $this->assertSame(0, CogsControlNumberRequestLink::query()->count());
    }

    public function test_non_attributable_placeholder_or_uncertainty_only_evidence_is_rejected_while_legitimate_operator_descriptions_are_accepted(): void
    {
        $actor = User::factory()->create(['member_id' => null]);
        $actor->grantPermission(Permission::ViewPmaRemittanceFilings);
        $actor->grantPermission(Permission::LinkCogsControlNumberRequests);

        $filing = PmaRemittanceFiling::factory()->create([
            'report_reference' => 'PMA-REM-2026-06-001',
            'recorded_by_user_id' => $actor->id,
        ]);

        $rejectedBases = [
            'PMA-REM-2026-06-999',
            'COGS-REQ-2026-07',
            'COGS-REQ-2026-06-002',
            'PMA-REM-2026-06-999 / COGS-REQ-2026-07',
            'Ref: PMA-REM-2026-06-999',
            'See PMA-REM-2026-06-999',
            'COGSREQ202607',
            'similar identifier',
            'Assumed match based on numbering sequence.',
            'Probably belongs to this filing based on identifier similarity alone.',
            'Just a guess pending confirmation.',
            'Unconfirmed match for this remittance batch.',
        ];

        foreach ($rejectedBases as $index => $basis) {
            $payload = [
                'request_reference' => sprintf('COGS-REQ-2026-07-3%02d', $index),
                'relationship_evidence_source' => 'PMA transmittal log entry #44',
                'relationship_evidence_basis' => $basis,
                'relationship_confirmed' => true,
            ];

            $this->actingAs($actor)
                ->from("/staff/pma/remittance-filings/{$filing->id}")
                ->post("/staff/pma/remittance-filings/{$filing->id}/cogs-requests", $payload)
                ->assertRedirect("/staff/pma/remittance-filings/{$filing->id}")
                ->assertSessionHasErrors('relationship_evidence_basis');

            $this->actingAs($actor)
                ->postJson("/staff/pma/remittance-filings/{$filing->id}/cogs-requests", $payload)
                ->assertStatus(422)
                ->assertJsonValidationErrors('relationship_evidence_basis');
        }

        $this->assertSame(0, CogsControlNumberRequest::query()->count());
        $this->assertSame(0, CogsControlNumberRequestLink::query()->count());

        $legitimateCases = [
            [
                'request_reference' => 'COGS-REQ-2026-06-001',
                'source' => 'PMA transmittal log entry #44',
                'basis' => 'PMA transmittal log entry #44 confirms COGS request COGS-REQ-2026-06-001 corresponds to filing PMA-REM-2026-06-001.',
            ],
            [
                'request_reference' => 'COGS-REQ-2026-06-002',
                'source' => 'PMA COGS Sheet FY 2026-2027 Column G',
                'basis' => 'PMA 2026-2027 COGS sheet Column G lists the matching reference PMA-REM-2026-06-001 for these 113 remitted members.',
            ],
            [
                'request_reference' => 'COGS-REQ-2026-06-003',
                'source' => 'Remittance Form 26-27 and PMA email reply',
                'basis' => 'Confirmed same number on Remittance Form 26-27 and PMA Secretariat email reply dated July 4, 2026.',
            ],
            [
                'request_reference' => 'COGS-REQ-2026-06-004',
                'source' => 'PMA COGS Sheet 2026-2027',
                'basis' => 'PMA 2026-2027 COGS sheet lists filing PMA-REM-2026-06-001 beside this batch request.',
            ],
            [
                'request_reference' => 'COGS-REQ-2026-06-005',
                'source' => 'PMA Email 2026-07-04',
                'basis' => 'PMA Secretariat email dated July 4, 2026 confirms the June filing covers this request.',
            ],
            [
                'request_reference' => 'COGS-REQ-2026-06-006',
                'source' => 'Binder 2026-07 Tab 4',
                'basis' => 'Secretariat binder tab 4 cross-references PMA-REM-2026-06-001 with this request.',
            ],
            [
                'request_reference' => 'COGS-REQ-2026-06-007',
                'source' => 'COGS Log #14',
                'basis' => 'COGS log entry 14 matches the June remittance filing receipt and batch list.',
            ],
        ];

        $rejectedSources = [
            'PMA-REM-2026-06-999',
            'COGS-REQ-2026-07',
            'Ref: PMA-REM-2026-06-999',
            'See PMA-REM-2026-06-999',
            'COGSREQ202607',
            'PMA-REM-2026-06-001 / COGS-REQ-2026-06-900',
        ];

        foreach ($rejectedSources as $index => $source) {
            $payload = [
                'request_reference' => sprintf('COGS-REQ-2026-07-4%02d', $index),
                'relationship_evidence_source' => $source,
                'relationship_evidence_basis' => 'Secretariat logbook entry 44 confirms this COGS request belongs to the filing.',
                'relationship_confirmed' => true,
            ];

            $this->actingAs($actor)
                ->from("/staff/pma/remittance-filings/{$filing->id}")
                ->post("/staff/pma/remittance-filings/{$filing->id}/cogs-requests", $payload)
                ->assertRedirect("/staff/pma/remittance-filings/{$filing->id}")
                ->assertSessionHasErrors('relationship_evidence_source');

            $this->actingAs($actor)
                ->postJson("/staff/pma/remittance-filings/{$filing->id}/cogs-requests", $payload)
                ->assertStatus(422)
                ->assertJsonValidationErrors('relationship_evidence_source');
        }

        foreach ($legitimateCases as $case) {
            $this->actingAs($actor)
                ->from("/staff/pma/remittance-filings/{$filing->id}")
                ->post("/staff/pma/remittance-filings/{$filing->id}/cogs-requests", [
                    'request_reference' => $case['request_reference'],
                    'relationship_evidence_source' => $case['source'],
                    'relationship_evidence_basis' => $case['basis'],
                    'relationship_confirmed' => true,
                ])
                ->assertRedirect("/staff/pma/remittance-filings/{$filing->id}")
                ->assertSessionHasNoErrors();
        }

        $this->assertSame(count($legitimateCases), CogsControlNumberRequest::query()->count());
        $this->assertSame(count($legitimateCases), CogsControlNumberRequestLink::query()->count());
    }

    public function test_sequential_replay_preserves_attribution_while_same_filing_conflicts_and_idempotency_reuse_are_rejected(): void
    {
        $firstActor = User::factory()->create(['member_id' => null]);
        $firstActor->grantPermission(Permission::ViewPmaRemittanceFilings);
        $firstActor->grantPermission(Permission::LinkCogsControlNumberRequests);

        $secondActor = User::factory()->create(['member_id' => null]);
        $secondActor->grantPermission(Permission::ViewPmaRemittanceFilings);
        $secondActor->grantPermission(Permission::LinkCogsControlNumberRequests);

        $filingOne = PmaRemittanceFiling::factory()->create([
            'report_reference' => 'PMA-REM-2026-06-ONE',
            'recorded_by_user_id' => $firstActor->id,
        ]);

        $filingTwo = PmaRemittanceFiling::factory()->create([
            'report_reference' => 'PMA-REM-2026-06-TWO',
            'recorded_by_user_id' => $firstActor->id,
        ]);

        $originalTime = CarbonImmutable::parse('2026-07-05 09:00:00', 'UTC');
        CarbonImmutable::setTestNow($originalTime);

        try {
            $this->actingAs($firstActor)
                ->post("/staff/pma/remittance-filings/{$filingOne->id}/cogs-requests", [
                    'request_reference' => 'COGS-REQ-2026-07-100',
                    'relationship_evidence_source' => 'PMA National acknowledgment email dated July 5, 2026',
                    'relationship_evidence_basis' => 'Matched PMA email acknowledgment dated July 5, 2026.',
                    'external_custody_reference' => 'Secretariat Binder 2026-07 Tab 1',
                    'relationship_confirmed' => true,
                    'idempotency_key' => 'cogs-idem-100',
                ])
                ->assertRedirect("/staff/pma/remittance-filings/{$filingOne->id}");
        } finally {
            CarbonImmutable::setTestNow();
        }

        $link = CogsControlNumberRequestLink::query()->with('request')->firstOrFail();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-07-05 11:30:00', 'UTC'));

        try {
            $this->actingAs($secondActor)
                ->post("/staff/pma/remittance-filings/{$filingOne->id}/cogs-requests", [
                    'request_reference' => 'COGS-REQ-2026-07-100',
                    'relationship_evidence_source' => 'PMA National acknowledgment email dated July 5, 2026',
                    'relationship_evidence_basis' => 'Matched PMA email acknowledgment dated July 5, 2026.',
                    'external_custody_reference' => 'Secretariat Binder 2026-07 Tab 1',
                    'relationship_confirmed' => true,
                    'idempotency_key' => 'cogs-idem-100',
                ])
                ->assertRedirect("/staff/pma/remittance-filings/{$filingOne->id}")
                ->assertSessionHasNoErrors();

            $this->actingAs($secondActor)
                ->post("/staff/pma/remittance-filings/{$filingOne->id}/cogs-requests", [
                    'request_reference' => 'COGS-REQ-2026-07-100',
                    'relationship_evidence_source' => 'PMA National acknowledgment email dated July 5, 2026',
                    'relationship_evidence_basis' => 'Matched PMA email acknowledgment dated July 5, 2026.',
                    'external_custody_reference' => null,
                    'relationship_confirmed' => true,
                    'idempotency_key' => 'cogs-idem-101',
                ])
                ->assertRedirect("/staff/pma/remittance-filings/{$filingOne->id}")
                ->assertSessionHasNoErrors();
        } finally {
            CarbonImmutable::setTestNow();
        }

        $this->assertSame(1, CogsControlNumberRequest::query()->count());
        $this->assertSame(1, CogsControlNumberRequestLink::query()->count());
        $freshLink = $link->fresh();
        $this->assertSame($firstActor->id, $freshLink->linked_by_user_id);
        $this->assertSame($originalTime->toIso8601String(), $freshLink->linked_at->utc()->toIso8601String());

        $this->actingAs($secondActor)
            ->postJson("/staff/pma/remittance-filings/{$filingOne->id}/cogs-requests", [
                'request_reference' => 'COGS-REQ-2026-07-999',
                'relationship_evidence_source' => 'Secretariat logbook #99',
                'relationship_evidence_basis' => 'Different request sharing the prior idempotency key.',
                'relationship_confirmed' => true,
                'idempotency_key' => 'cogs-idem-100',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('idempotency_key');

        $this->actingAs($secondActor)
            ->postJson("/staff/pma/remittance-filings/{$filingOne->id}/cogs-requests", [
                'request_reference' => '  cogs-req-2026-07-100  ',
                'relationship_evidence_source' => 'Other Binder Source',
                'relationship_evidence_basis' => 'Conflicting evidence basis should never overwrite the established link.',
                'external_custody_reference' => null,
                'relationship_confirmed' => true,
                'idempotency_key' => 'cogs-idem-102',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('request_reference');

        $this->actingAs($secondActor)
            ->postJson("/staff/pma/remittance-filings/{$filingTwo->id}/cogs-requests", [
                'request_reference' => 'COGS-REQ-2026-07-100',
                'relationship_evidence_source' => 'PMA National acknowledgment email dated July 5, 2026',
                'relationship_evidence_basis' => 'Reusing the same idempotency key on another filing must be rejected.',
                'external_custody_reference' => 'Secretariat Binder 2026-07 Tab 1',
                'relationship_confirmed' => true,
                'idempotency_key' => 'cogs-idem-100',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('idempotency_key');

        $this->assertSame(1, CogsControlNumberRequest::query()->count());
        $this->assertSame(1, CogsControlNumberRequestLink::query()->count());
        $freshLink = $link->fresh(['request']);
        $this->assertSame($filingOne->id, $freshLink->pma_remittance_filing_id);
        $this->assertSame('Matched PMA email acknowledgment dated July 5, 2026.', $freshLink->relationship_evidence_basis);
        $this->assertSame('Secretariat Binder 2026-07 Tab 1', $freshLink->request->external_custody_reference);
        $this->assertSame($firstActor->id, $freshLink->linked_by_user_id);
    }

    public function test_simulated_database_failure_is_atomic_reports_sanitized_exception_and_leaves_zero_requests_links_or_leaked_logs(): void
    {
        $actor = User::factory()->create(['member_id' => null]);
        $actor->grantPermission(Permission::LinkCogsControlNumberRequests);

        $filing = PmaRemittanceFiling::factory()->create([
            'report_reference' => 'PMA-REM-2026-FAIL',
            'recorded_by_user_id' => $actor->id,
        ]);

        $loggedMessages = [];
        Log::listen(static function (MessageLogged $event) use (&$loggedMessages): void {
            $loggedMessages[] = $event->message.' '.json_encode($event->context);
        });

        CogsControlNumberRequestLink::creating(static function (CogsControlNumberRequestLink $link): never {
            throw new RuntimeException(sprintf(
                'SQLSTATE[XX000]: Insert failed for values (%s, %s, %s)',
                (string) $link->cogs_control_number_request_id,
                $link->relationship_evidence_source,
                $link->relationship_evidence_basis,
            ));
        });

        try {
            $response = $this->actingAs($actor)
                ->post("/staff/pma/remittance-filings/{$filing->id}/cogs-requests", [
                    'request_reference' => 'COGS-REQ-2026-FAIL-1',
                    'relationship_evidence_source' => 'Secretariat COGS binder confidential tab 99',
                    'relationship_evidence_basis' => 'Confirmed via Secretariat COGS tracking binder sentinel 771.',
                    'external_custody_reference' => 'Vault Shelf 88 Sensitive Ref',
                    'relationship_confirmed' => true,
                ]);

            $response->assertStatus(500);
            $this->assertInstanceOf(CogsControlNumberRequestLinkPersistenceException::class, $response->exception);
            $this->assertNull($response->exception?->getPrevious());
        } finally {
            CogsControlNumberRequestLink::flushEventListeners();
        }

        $combinedLogs = implode("\n", $loggedMessages);
        $this->assertStringNotContainsString('COGS-REQ-2026-FAIL-1', $combinedLogs);
        $this->assertStringNotContainsString('Secretariat COGS binder confidential tab 99', $combinedLogs);
        $this->assertStringNotContainsString('sentinel 771', $combinedLogs);
        $this->assertStringNotContainsString('Vault Shelf 88 Sensitive Ref', $combinedLogs);

        $this->assertSame(0, CogsControlNumberRequest::query()->count());
        $this->assertSame(0, CogsControlNumberRequestLink::query()->count());
        $this->assertSame('PMA-REM-2026-FAIL', $filing->fresh()->report_reference);
    }

    public function test_conflict_recovery_database_failure_reports_sanitized_exception_without_leaking_evidence(): void
    {
        $actor = User::factory()->create(['member_id' => null]);
        $actor->grantPermission(Permission::LinkCogsControlNumberRequests);

        $filing = PmaRemittanceFiling::factory()->create([
            'report_reference' => 'PMA-REM-2026-RECOVER-FAIL',
            'recorded_by_user_id' => $actor->id,
        ]);

        CogsControlNumberRequest::factory()->create([
            'request_reference' => 'COGS-REQ-2026-RECOVER-SENSITIVE',
            'request_reference_normalized' => 'cogs-req-2026-recover-sensitive',
            'external_custody_reference' => 'Vault Recover Custody Sentinel 554',
            'created_by_user_id' => $actor->id,
        ]);

        $loggedMessages = [];
        Log::listen(static function (MessageLogged $event) use (&$loggedMessages): void {
            $loggedMessages[] = $event->message.' '.json_encode($event->context);
        });

        $inRecovery = false;

        CogsControlNumberRequestLink::creating(static function () use (&$inRecovery): never {
            $inRecovery = true;

            throw new UniqueConstraintViolationException(
                'pgsql',
                'insert into cogs_control_number_request_links (COGS-REQ-2026-RECOVER-SENSITIVE)',
                [],
                new RuntimeException('SQLSTATE[23505] duplicate key COGS-REQ-2026-RECOVER-SENSITIVE'),
            );
        });

        CogsControlNumberRequest::retrieved(static function () use (&$inRecovery): void {
            if ($inRecovery) {
                throw new RuntimeException('SQLSTATE[08006]: Connection dropped for Vault Recover Custody Sentinel 554');
            }
        });

        try {
            $response = $this->actingAs($actor)
                ->post("/staff/pma/remittance-filings/{$filing->id}/cogs-requests", [
                    'request_reference' => 'COGS-REQ-2026-RECOVER-SENSITIVE',
                    'relationship_evidence_source' => 'Confidential Recovery Source 554',
                    'relationship_evidence_basis' => 'Confirmed via confidential recovery sentinel 554.',
                    'external_custody_reference' => null,
                    'relationship_confirmed' => true,
                ]);

            $response->assertStatus(500);
            $this->assertInstanceOf(CogsControlNumberRequestLinkPersistenceException::class, $response->exception);
            $this->assertNull($response->exception?->getPrevious());
        } finally {
            CogsControlNumberRequestLink::flushEventListeners();
            CogsControlNumberRequest::flushEventListeners();
        }

        $combinedLogs = implode("\n", $loggedMessages);
        $this->assertStringNotContainsString('COGS-REQ-2026-RECOVER-SENSITIVE', $combinedLogs);
        $this->assertStringNotContainsString('Vault Recover Custody Sentinel 554', $combinedLogs);
        $this->assertStringNotContainsString('Confidential Recovery Source 554', $combinedLogs);
        $this->assertStringNotContainsString('sentinel 554', $combinedLogs);
        $this->assertSame(0, CogsControlNumberRequestLink::query()->count());
    }

    public function test_placeholder_request_identities_are_rejected_and_opaque_custody_references_preserve_significant_case_across_filings(): void
    {
        $actor = User::factory()->create(['member_id' => null]);
        $actor->grantPermission(Permission::ViewPmaRemittanceFilings);
        $actor->grantPermission(Permission::LinkCogsControlNumberRequests);

        $filingOne = PmaRemittanceFiling::factory()->create([
            'report_reference' => 'PMA-REM-2026-08-001',
            'recorded_by_user_id' => $actor->id,
        ]);
        $filingTwo = PmaRemittanceFiling::factory()->create([
            'report_reference' => 'PMA-REM-2026-08-002',
            'recorded_by_user_id' => $actor->id,
        ]);

        foreach (['unknown', 'TBD', 'N/A', 'na', 'none', 'pending', 'placeholder', 'unassigned', '---'] as $placeholderRef) {
            $this->actingAs($actor)
                ->postJson("/staff/pma/remittance-filings/{$filingOne->id}/cogs-requests", [
                    'request_reference' => $placeholderRef,
                    'relationship_evidence_source' => 'PMA COGS Sheet FY 2026-2027',
                    'relationship_evidence_basis' => 'Secretariat logbook entry 14 confirms this request belongs to the filing.',
                    'external_custody_reference' => null,
                    'relationship_confirmed' => true,
                ])
                ->assertStatus(422)
                ->assertJsonValidationErrors('request_reference');
        }

        $this->assertSame(0, CogsControlNumberRequest::query()->count());
        $this->assertSame(0, CogsControlNumberRequestLink::query()->count());

        $this->actingAs($actor)
            ->post("/staff/pma/remittance-filings/{$filingOne->id}/cogs-requests", [
                'request_reference' => 'COGS-REQ-2026-08-CASE',
                'relationship_evidence_source' => 'PMA COGS Sheet FY 2026-2027 Tab 2',
                'relationship_evidence_basis' => 'Rows 1-10 reference filing PMA-REM-2026-08-001.',
                'external_custody_reference' => 'https://external.invalid/secretariat/sheet/AbC',
                'relationship_confirmed' => true,
                'idempotency_key' => 'case-replay-key-01',
            ])
            ->assertRedirect("/staff/pma/remittance-filings/{$filingOne->id}")
            ->assertSessionHasNoErrors();

        $this->actingAs($actor)
            ->post("/staff/pma/remittance-filings/{$filingOne->id}/cogs-requests", [
                'request_reference' => 'COGS-REQ-2026-08-CASE',
                'relationship_evidence_source' => 'PMA COGS Sheet FY 2026-2027 Tab 2',
                'relationship_evidence_basis' => 'Rows 1-10 reference filing PMA-REM-2026-08-001.',
                'external_custody_reference' => 'HTTPS://EXTERNAL.INVALID/secretariat/sheet/AbC',
                'relationship_confirmed' => true,
                'idempotency_key' => 'case-replay-key-01',
            ])
            ->assertRedirect("/staff/pma/remittance-filings/{$filingOne->id}")
            ->assertSessionHasNoErrors();

        $this->assertSame(1, CogsControlNumberRequestLink::query()->count());

        $this->actingAs($actor)
            ->postJson("/staff/pma/remittance-filings/{$filingTwo->id}/cogs-requests", [
                'request_reference' => 'COGS-REQ-2026-08-CASE',
                'relationship_evidence_source' => 'PMA COGS Sheet FY 2026-2027 Tab 2',
                'relationship_evidence_basis' => 'Rows 11-20 reference filing PMA-REM-2026-08-002.',
                'external_custody_reference' => 'https://external.invalid/secretariat/sheet/abc',
                'relationship_confirmed' => true,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('external_custody_reference');

        $this->assertSame(1, CogsControlNumberRequest::query()->count());
        $this->assertSame(1, CogsControlNumberRequestLink::query()->count());

        $this->actingAs($actor)
            ->post("/staff/pma/remittance-filings/{$filingTwo->id}/cogs-requests", [
                'request_reference' => 'COGS-REQ-2026-08-CASE',
                'relationship_evidence_source' => 'PMA COGS Sheet FY 2026-2027 Tab 2',
                'relationship_evidence_basis' => 'Rows 11-20 reference filing PMA-REM-2026-08-002.',
                'external_custody_reference' => null,
                'relationship_confirmed' => true,
            ])
            ->assertRedirect("/staff/pma/remittance-filings/{$filingTwo->id}")
            ->assertSessionHasNoErrors();

        $this->assertSame(1, CogsControlNumberRequest::query()->count());
        $this->assertSame(2, CogsControlNumberRequestLink::query()->count());
        $this->assertSame(
            'https://external.invalid/secretariat/sheet/AbC',
            CogsControlNumberRequest::query()->sole()->external_custody_reference,
        );

        $this->actingAs($actor)
            ->post("/staff/pma/remittance-filings/{$filingOne->id}/cogs-requests", [
                'request_reference' => 'COGS-REQ-2026-08-OPAQUE',
                'relationship_evidence_source' => 'Secretariat Drive Register #12',
                'relationship_evidence_basis' => 'Drive document token recorded for August batch 1.',
                'external_custody_reference' => 'DriveFile:AbC123',
                'relationship_confirmed' => true,
            ])
            ->assertRedirect("/staff/pma/remittance-filings/{$filingOne->id}")
            ->assertSessionHasNoErrors();

        $this->actingAs($actor)
            ->postJson("/staff/pma/remittance-filings/{$filingTwo->id}/cogs-requests", [
                'request_reference' => 'COGS-REQ-2026-08-OPAQUE',
                'relationship_evidence_source' => 'Secretariat Drive Register #13',
                'relationship_evidence_basis' => 'Drive document token recorded for August batch 2.',
                'external_custody_reference' => 'DriveFile:abc123',
                'relationship_confirmed' => true,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('external_custody_reference');

        $this->assertSame(2, CogsControlNumberRequest::query()->count());
        $this->assertSame(3, CogsControlNumberRequestLink::query()->count());
    }
}
