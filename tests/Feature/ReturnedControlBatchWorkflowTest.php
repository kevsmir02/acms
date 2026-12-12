<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\PmaNoRemittanceReason;
use App\Enums\PmaReturnedControlLinkageMode;
use App\Enums\ReturnedControlBatchRowConflictReason;
use App\Enums\ReturnedControlBatchRowEligibility;
use App\Models\CogsCertificate;
use App\Models\CogsCertificateRelease;
use App\Models\CogsControlNumberRequest;
use App\Models\CogsControlNumberRequestLink;
use App\Models\FiscalYear;
use App\Models\Member;
use App\Models\PmaRemittanceFiling;
use App\Models\PrcLicenceVerification;
use App\Models\ReturnedControlBatch;
use App\Models\ReturnedControlBatchRow;
use App\Models\ReturnedControlNumber;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ReturnedControlBatchWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_stages_and_inspects_synthetic_multi_tab_json_batch_without_mutating_effective_controls_or_certificates(): void
    {
        $actor = $this->createControlRecorder();

        $fy2024 = FiscalYear::factory()->create([
            'label' => 'FY 2024-2025',
            'starts_on' => '2024-06-01',
            'ends_on' => '2025-05-31',
        ]);
        $fy2025 = FiscalYear::factory()->create([
            'label' => 'FY 2025-2026',
            'starts_on' => '2025-06-01',
            'ends_on' => '2026-05-31',
        ]);

        $elena = Member::factory()->create([
            'first_name' => 'Elena',
            'middle_name' => 'Cruz',
            'last_name' => 'Santos',
            'pma_number' => 'PMA-SYN-1001',
            'membership_classification' => 'Life Member',
        ]);
        $marco = Member::factory()->create([
            'first_name' => 'Marco',
            'middle_name' => 'Dizon',
            'last_name' => 'Reyes',
            'pma_number' => 'PMA-SYN-1002',
        ]);
        $sameNameA = Member::factory()->create([
            'first_name' => 'Rafael',
            'middle_name' => 'Alvarez',
            'last_name' => 'Torres',
            'pma_number' => 'PMA-SYN-2001',
        ]);
        $sameNameB = Member::factory()->create([
            'first_name' => 'Rafael',
            'middle_name' => 'Bautista',
            'last_name' => 'Torres',
            'pma_number' => 'PMA-SYN-2002',
        ]);

        $filingOne = PmaRemittanceFiling::factory()->create([
            'report_reference' => 'PMA-REM-2026-01',
            'remittance_date' => '2026-07-10',
            'filing_date' => '2026-07-14',
            'recorded_by_user_id' => $actor->id,
        ]);
        $filingTwo = PmaRemittanceFiling::factory()->create([
            'report_reference' => 'PMA-REM-2026-02',
            'remittance_date' => '2026-07-11',
            'filing_date' => '2026-07-14',
            'recorded_by_user_id' => $actor->id,
        ]);
        $filingUnlinked = PmaRemittanceFiling::factory()->create([
            'report_reference' => 'PMA-REM-2026-03',
            'recorded_by_user_id' => $actor->id,
        ]);

        $multiRequest = CogsControlNumberRequest::factory()->create([
            'request_reference' => 'COGS-REQ-2026-MULTI',
            'request_reference_normalized' => 'cogs-req-2026-multi',
            'created_by_user_id' => $actor->id,
        ]);
        $linkOne = CogsControlNumberRequestLink::factory()->create([
            'pma_remittance_filing_id' => $filingOne->id,
            'cogs_control_number_request_id' => $multiRequest->id,
            'linked_by_user_id' => $actor->id,
        ]);
        $linkTwo = CogsControlNumberRequestLink::factory()->create([
            'pma_remittance_filing_id' => $filingTwo->id,
            'cogs_control_number_request_id' => $multiRequest->id,
            'linked_by_user_id' => $actor->id,
        ]);

        $existingReturnedControl = ReturnedControlNumber::factory()->create([
            'control_number_literal' => 'PMA-CN-EXISTING-001',
            'control_number_normalized' => 'pma-cn-existing-001',
            'member_id' => $elena->id,
            'fiscal_year_id' => $fy2025->id,
            'pma_remittance_filing_id' => $filingOne->id,
            'cogs_control_number_request_id' => $multiRequest->id,
            'cogs_control_number_request_link_id' => $linkOne->id,
            'encoded_by_user_id' => $actor->id,
        ]);

        $certControl = ReturnedControlNumber::factory()->create([
            'control_number_literal' => 'PMA-CN-ISSUED-CERT-01',
            'control_number_normalized' => 'pma-cn-issued-cert-01',
            'member_id' => $marco->id,
            'fiscal_year_id' => $fy2025->id,
            'pma_remittance_filing_id' => $filingOne->id,
            'cogs_control_number_request_id' => $multiRequest->id,
            'cogs_control_number_request_link_id' => $linkOne->id,
            'encoded_by_user_id' => $actor->id,
        ]);
        $prcVerification = PrcLicenceVerification::factory()->create([
            'member_id' => $marco->id,
            'verified_by_user_id' => $actor->id,
        ]);
        $existingCertificate = CogsCertificate::factory()->create([
            'member_id' => $marco->id,
            'fiscal_year_id' => $fy2025->id,
            'returned_control_number_id' => $certControl->id,
            'control_number_literal' => 'PMA-CN-ISSUED-CERT-01',
            'control_number_normalized' => 'pma-cn-issued-cert-01',
            'prc_licence_verification_id' => $prcVerification->id,
            'issued_by_user_id' => $actor->id,
        ]);

        $exportPayload = [
            'schema_version' => 'pma_returned_controls_export_v1',
            'export_label' => 'Synthetic Multi-Tab PMA Return Export Q3',
            'tabs' => [
                [
                    'tab_name' => 'FY 2025-2026 Returns',
                    'rows' => [
                        [
                            'row_number' => 2,
                            'row_kind' => 'control_return',
                            'control_number' => 'PMA-CN-READY-001',
                            'reported_member_name' => 'Marco Dizon Reyes',
                            'reported_pma_number' => 'PMA-SYN-1002',
                            'fiscal_period' => 'FY 2025-2026',
                            'external_return_date' => '2026-07-14',
                            'external_issuance_date' => '2026-07-15',
                            'remittance_linkage_mode' => 'evidenced_remittance',
                            'filing_references' => ['PMA-REM-2026-01'],
                            'request_references' => ['COGS-REQ-2026-MULTI'],
                        ],
                        [
                            'row_number' => 3,
                            'row_kind' => 'control_return',
                            'control_number' => 'PMA-CN-MULTI-002',
                            'reported_member_name' => 'Marco Dizon Reyes',
                            'reported_pma_number' => 'PMA-SYN-1002',
                            'fiscal_period' => 'FY 2025-2026',
                            'external_return_date' => '2026-07-14',
                            'remittance_linkage_mode' => 'evidenced_remittance',
                            'filing_references' => ['PMA-REM-2026-01', 'PMA-REM-2026-02'],
                            'request_references' => ['COGS-REQ-2026-MULTI'],
                        ],
                        [
                            'row_number' => 4,
                            'row_kind' => 'control_return',
                            'control_number' => 'PMA-CN-EXEMPT-003',
                            'reported_member_name' => 'Elena Cruz Santos',
                            'reported_pma_number' => 'PMA-SYN-1001',
                            'fiscal_period' => 'FY 2025-2026',
                            'external_return_date' => '2026-07-14',
                            'remittance_linkage_mode' => 'evidenced_no_remittance',
                            'no_remittance_reason' => PmaNoRemittanceReason::ExemptMembershipClassification->value,
                            'no_remittance_evidence_source' => 'ACMS Secretariat Life Member Roster #2026',
                            'no_remittance_evidence_basis' => 'Member is an approved Life Member exempt from PMA annual dues remittance.',
                            'no_remittance_confirmed' => true,
                        ],
                        [
                            'row_number' => 5,
                            'row_kind' => 'control_return',
                            'control_number' => 'PMA-CN-MISSING-DATE-004',
                            'reported_member_name' => 'Marco Dizon Reyes',
                            'reported_pma_number' => 'PMA-SYN-1002',
                            'fiscal_period' => 'FY 2025-2026',
                            'external_return_date' => null,
                            'remittance_linkage_mode' => 'evidenced_remittance',
                            'filing_references' => ['PMA-REM-2026-01'],
                        ],
                        [
                            'row_number' => 6,
                            'row_kind' => 'control_return',
                            'control_number' => 'PMA-CN-MISSING-FY-005',
                            'reported_member_name' => 'Marco Dizon Reyes',
                            'reported_pma_number' => 'PMA-SYN-1002',
                            'fiscal_period' => null,
                            'external_return_date' => '2026-07-14',
                            'remittance_linkage_mode' => 'evidenced_remittance',
                            'filing_references' => ['PMA-REM-2026-01'],
                        ],
                        [
                            'row_number' => 7,
                            'row_kind' => 'control_return',
                            'control_number' => 'PMA-CN-NO-REQ-006',
                            'reported_member_name' => 'Marco Dizon Reyes',
                            'reported_pma_number' => 'PMA-SYN-1002',
                            'fiscal_period' => 'FY 2025-2026',
                            'external_return_date' => '2026-07-14',
                            'remittance_linkage_mode' => 'unlinked_pending_evidence',
                        ],
                    ],
                ],
                [
                    'tab_name' => 'FY 2024-2025 Returns',
                    'rows' => [
                        [
                            'row_number' => 2,
                            'row_kind' => 'control_return',
                            'control_number' => 'PMA-CN-FY24-007',
                            'reported_member_name' => 'Marco Dizon Reyes',
                            'reported_pma_number' => 'PMA-SYN-1002',
                            'fiscal_period' => 'FY 2024-2025',
                            'external_return_date' => '2025-07-18',
                            'remittance_linkage_mode' => 'evidenced_remittance',
                            'filing_references' => ['PMA-REM-2026-01'],
                        ],
                        [
                            'row_number' => 3,
                            'row_kind' => 'control_return',
                            'control_number' => 'PMA-CN-DUP-IN-BATCH',
                            'reported_member_name' => 'Marco Dizon Reyes',
                            'reported_pma_number' => 'PMA-SYN-1002',
                            'fiscal_period' => 'FY 2024-2025',
                            'external_return_date' => '2025-07-18',
                            'remittance_linkage_mode' => 'evidenced_remittance',
                            'filing_references' => ['PMA-REM-2026-01'],
                        ],
                        [
                            'row_number' => 4,
                            'row_kind' => 'control_return',
                            'control_number' => 'PMA-CN-EXISTING-001',
                            'reported_member_name' => 'Marco Dizon Reyes',
                            'reported_pma_number' => 'PMA-SYN-1002',
                            'fiscal_period' => 'FY 2024-2025',
                            'external_return_date' => '2025-07-18',
                            'remittance_linkage_mode' => 'evidenced_remittance',
                            'filing_references' => ['PMA-REM-2026-01'],
                        ],
                        [
                            'row_number' => 5,
                            'row_kind' => 'control_return',
                            'control_number' => 'PMA-CN-ISSUED-CERT-01',
                            'reported_member_name' => 'Marco Dizon Reyes',
                            'reported_pma_number' => 'PMA-SYN-1002',
                            'fiscal_period' => 'FY 2025-2026',
                            'external_return_date' => '2026-07-14',
                            'remittance_linkage_mode' => 'evidenced_remittance',
                            'filing_references' => ['PMA-REM-2026-01'],
                        ],
                        [
                            'row_number' => 6,
                            'row_kind' => 'control_return',
                            'control_number' => 'PMA-CN-CMP-01 / PMA-CN-CMP-02',
                            'reported_member_name' => 'Marco Dizon Reyes',
                            'reported_pma_number' => 'PMA-SYN-1002',
                            'fiscal_period' => 'FY 2025-2026',
                            'external_return_date' => '2026-07-14',
                            'remittance_linkage_mode' => 'evidenced_remittance',
                            'filing_references' => ['PMA-REM-2026-01'],
                        ],
                    ],
                ],
                [
                    'tab_name' => 'Exceptions & Mixed',
                    'rows' => [
                        [
                            'row_number' => 2,
                            'row_kind' => 'control_return',
                            'control_number' => 'PMA-CN-DUP-IN-BATCH',
                            'reported_member_name' => 'Elena Cruz Santos',
                            'reported_pma_number' => 'PMA-SYN-1001',
                            'fiscal_period' => 'FY 2025-2026',
                            'external_return_date' => '2026-07-15',
                            'remittance_linkage_mode' => 'evidenced_remittance',
                            'filing_references' => ['PMA-REM-2026-01'],
                        ],
                        [
                            'row_number' => 3,
                            'row_kind' => 'control_return',
                            'control_number' => 'PMA-CN-SAMENAME-008',
                            'reported_member_name' => 'Rafael Torres',
                            'reported_pma_number' => null,
                            'fiscal_period' => 'FY 2025-2026',
                            'external_return_date' => '2026-07-15',
                            'remittance_linkage_mode' => 'evidenced_remittance',
                            'filing_references' => ['PMA-REM-2026-01'],
                        ],
                        [
                            'row_number' => 4,
                            'row_kind' => 'control_return',
                            'control_number' => 'PMA-CN-MISMATCH-009',
                            'reported_member_name' => 'Elena Cruz Santos',
                            'reported_pma_number' => 'PMA-SYN-1002',
                            'fiscal_period' => 'FY 2025-2026',
                            'external_return_date' => '2026-07-15',
                            'remittance_linkage_mode' => 'evidenced_remittance',
                            'filing_references' => ['PMA-REM-2026-01'],
                        ],
                        [
                            'row_number' => 5,
                            'row_kind' => 'control_return',
                            'control_number' => 'PMA-CN-NAMEONLY-010',
                            'reported_member_name' => 'Marco Dizon Reyes',
                            'reported_pma_number' => null,
                            'fiscal_period' => 'FY 2025-2026',
                            'external_return_date' => '2026-07-15',
                            'remittance_linkage_mode' => 'evidenced_remittance',
                            'filing_references' => ['PMA-REM-2026-01'],
                        ],
                        [
                            'row_number' => 6,
                            'row_kind' => 'control_return',
                            'control_number' => 'PMA-CN-MULTI-UNCONFIRMED-011',
                            'reported_member_name' => 'Marco Dizon Reyes',
                            'reported_pma_number' => 'PMA-SYN-1002',
                            'fiscal_period' => 'FY 2025-2026',
                            'external_return_date' => '2026-07-15',
                            'remittance_linkage_mode' => 'evidenced_remittance',
                            'filing_references' => ['PMA-REM-2026-01', 'PMA-REM-2026-03'],
                        ],
                        [
                            'row_number' => 7,
                            'row_kind' => 'summary',
                            'control_number' => null,
                            'notes' => 'Worksheet subtotal footer row',
                        ],
                        [
                            'row_number' => 8,
                            'row_kind' => 'control_return',
                            'control_number' => 'TBD',
                            'reported_member_name' => 'Marco Dizon Reyes',
                            'reported_pma_number' => 'PMA-SYN-1002',
                            'fiscal_period' => 'FY 2025-2026',
                            'external_return_date' => '2026-07-15',
                        ],
                    ],
                ],
            ],
        ];

        $initialReturnedControlCount = ReturnedControlNumber::query()->count();
        $initialCertificateCount = CogsCertificate::query()->count();
        $initialReleaseCount = CogsCertificateRelease::query()->count();
        $initialFilingCount = PmaRemittanceFiling::query()->count();
        $initialRequestCount = CogsControlNumberRequest::query()->count();

        $response = $this->actingAs($actor)->post('/staff/pma/returned-control-batches', [
            'batch_label' => 'Synthetic Q3 Multi-Tab Return Batch',
            'return_source' => 'PMA National Returned Controls Workbook Export #Q3',
            'return_source_reference' => 'Synthetic multi-tab local JSON export',
            'source_format' => 'json',
            'export_payload' => json_encode($exportPayload, JSON_THROW_ON_ERROR),
            'idempotency_key' => 'p5-batch-idem-001',
        ]);

        $batch = ReturnedControlBatch::query()->firstOrFail();
        $response->assertRedirect("/staff/pma/returned-control-batches/{$batch->id}");

        $this->assertSame(3, $batch->tab_count);
        $this->assertSame(18, $batch->total_row_count);
        $this->assertSame(4, $batch->ready_for_review_count);
        $this->assertSame(12, $batch->held_count);
        $this->assertSame(2, $batch->unsupported_count);
        $this->assertSame(2, $batch->multi_report_row_count);
        $this->assertSame(4, $batch->repeated_control_row_count);

        $this->assertSame($initialReturnedControlCount, ReturnedControlNumber::query()->count());
        $this->assertSame($initialCertificateCount, CogsCertificate::query()->count());
        $this->assertSame($initialReleaseCount, CogsCertificateRelease::query()->count());
        $this->assertSame($initialFilingCount, PmaRemittanceFiling::query()->count());
        $this->assertSame($initialRequestCount, CogsControlNumberRequest::query()->count());

        $rowsByCoord = ReturnedControlBatchRow::query()
            ->where('batch_id', $batch->id)
            ->get()
            ->keyBy(static fn (ReturnedControlBatchRow $row): string => $row->source_tab.':'.$row->source_row_number);

        $readySingle = $rowsByCoord->get('FY 2025-2026 Returns:2');
        $this->assertNotNull($readySingle);
        $this->assertSame(ReturnedControlBatchRowEligibility::ReadyForReview, $readySingle->review_eligibility);
        $this->assertSame($marco->id, $readySingle->member_id);
        $this->assertSame($fy2025->id, $readySingle->fiscal_year_id);
        $this->assertSame([$filingOne->id], $readySingle->matched_filing_ids);
        $this->assertSame([$multiRequest->id], $readySingle->matched_request_ids);
        $this->assertSame([$linkOne->id], $readySingle->matched_request_link_ids);
        $this->assertFalse($readySingle->is_multi_report_reference);

        $readyMulti = $rowsByCoord->get('FY 2025-2026 Returns:3');
        $this->assertNotNull($readyMulti);
        $this->assertSame(ReturnedControlBatchRowEligibility::ReadyForReview, $readyMulti->review_eligibility);
        $this->assertTrue($readyMulti->is_multi_report_reference);
        $this->assertSame([$filingOne->id, $filingTwo->id], $readyMulti->matched_filing_ids);
        $this->assertSame([$multiRequest->id], $readyMulti->matched_request_ids);
        $this->assertSame([$linkOne->id, $linkTwo->id], $readyMulti->matched_request_link_ids);

        $readyExempt = $rowsByCoord->get('FY 2025-2026 Returns:4');
        $this->assertNotNull($readyExempt);
        $this->assertSame(ReturnedControlBatchRowEligibility::ReadyForReview, $readyExempt->review_eligibility);
        $this->assertSame(PmaReturnedControlLinkageMode::EvidencedNoRemittance, $readyExempt->remittance_linkage_mode);
        $this->assertSame($elena->id, $readyExempt->member_id);
        $this->assertTrue((bool) ($readyExempt->match_evidence['operational_exemption_observed'] ?? false));

        $missingDate = $rowsByCoord->get('FY 2025-2026 Returns:5');
        $this->assertNotNull($missingDate);
        $this->assertSame(ReturnedControlBatchRowEligibility::Held, $missingDate->review_eligibility);
        $this->assertNull($missingDate->external_return_date);
        $this->assertTrue($missingDate->external_return_date_unknown);
        $this->assertContains(ReturnedControlBatchRowConflictReason::MissingReturnDate->value, $missingDate->conflict_reasons);

        $missingFy = $rowsByCoord->get('FY 2025-2026 Returns:6');
        $this->assertNotNull($missingFy);
        $this->assertSame(ReturnedControlBatchRowEligibility::Held, $missingFy->review_eligibility);
        $this->assertNull($missingFy->fiscal_year_id);
        $this->assertContains(ReturnedControlBatchRowConflictReason::MissingFiscalPeriod->value, $missingFy->conflict_reasons);

        $noReq = $rowsByCoord->get('FY 2025-2026 Returns:7');
        $this->assertNotNull($noReq);
        $this->assertSame(ReturnedControlBatchRowEligibility::Held, $noReq->review_eligibility);
        $this->assertSame([], $noReq->matched_filing_ids);
        $this->assertSame([], $noReq->matched_request_ids);
        $this->assertContains(ReturnedControlBatchRowConflictReason::PendingRemittanceEvidence->value, $noReq->conflict_reasons);

        $fy24Ready = $rowsByCoord->get('FY 2024-2025 Returns:2');
        $this->assertNotNull($fy24Ready);
        $this->assertSame(ReturnedControlBatchRowEligibility::ReadyForReview, $fy24Ready->review_eligibility);
        $this->assertSame($fy2024->id, $fy24Ready->fiscal_year_id);

        $dupOne = $rowsByCoord->get('FY 2024-2025 Returns:3');
        $dupTwo = $rowsByCoord->get('Exceptions & Mixed:2');
        $this->assertNotNull($dupOne);
        $this->assertNotNull($dupTwo);
        $this->assertSame(ReturnedControlBatchRowEligibility::Held, $dupOne->review_eligibility);
        $this->assertSame(ReturnedControlBatchRowEligibility::Held, $dupTwo->review_eligibility);
        $this->assertContains(ReturnedControlBatchRowConflictReason::RepeatedControlNumberWithinBatch->value, $dupOne->conflict_reasons);
        $this->assertContains(ReturnedControlBatchRowConflictReason::RepeatedControlNumberWithinBatch->value, $dupTwo->conflict_reasons);
        $this->assertNotEmpty($dupOne->match_evidence['batch_duplicate_row_refs'] ?? []);
        $this->assertNotEmpty($dupTwo->match_evidence['batch_duplicate_row_refs'] ?? []);

        $existingDup = $rowsByCoord->get('FY 2024-2025 Returns:4');
        $this->assertNotNull($existingDup);
        $this->assertContains(ReturnedControlBatchRowConflictReason::RepeatedControlNumberAcrossMembers->value, $existingDup->conflict_reasons);
        $this->assertSame([$existingReturnedControl->id], $existingDup->match_evidence['conflicting_returned_control_ids'] ?? []);

        $issuedCertDup = $rowsByCoord->get('FY 2024-2025 Returns:5');
        $this->assertNotNull($issuedCertDup);
        $this->assertContains(ReturnedControlBatchRowConflictReason::RepeatedControlNumberIssuedCertificate->value, $issuedCertDup->conflict_reasons);
        $this->assertSame([$existingCertificate->id], $issuedCertDup->match_evidence['conflicting_cogs_certificate_ids'] ?? []);

        $compoundRow = $rowsByCoord->get('FY 2024-2025 Returns:6');
        $this->assertNotNull($compoundRow);
        $this->assertTrue($compoundRow->is_compound_reference);
        $this->assertContains(ReturnedControlBatchRowConflictReason::CompoundControlReference->value, $compoundRow->conflict_reasons);
        $this->assertSame(['pma-cn-cmp-01', 'pma-cn-cmp-02'], $compoundRow->match_evidence['detected_compound_tokens'] ?? []);

        $sameNameRow = $rowsByCoord->get('Exceptions & Mixed:3');
        $this->assertNotNull($sameNameRow);
        $this->assertNull($sameNameRow->member_id);
        $this->assertContains(ReturnedControlBatchRowConflictReason::AmbiguousSameNameMember->value, $sameNameRow->conflict_reasons);
        $this->assertEqualsCanonicalizing([$sameNameA->id, $sameNameB->id], $sameNameRow->match_evidence['candidate_member_ids'] ?? []);

        $mismatchRow = $rowsByCoord->get('Exceptions & Mixed:4');
        $this->assertNotNull($mismatchRow);
        $this->assertNull($mismatchRow->member_id);
        $this->assertContains(ReturnedControlBatchRowConflictReason::MemberIdentifierMismatch->value, $mismatchRow->conflict_reasons);

        $nameOnlyRow = $rowsByCoord->get('Exceptions & Mixed:5');
        $this->assertNotNull($nameOnlyRow);
        $this->assertNull($nameOnlyRow->member_id);
        $this->assertContains(ReturnedControlBatchRowConflictReason::UnconfirmedMemberMatch->value, $nameOnlyRow->conflict_reasons);

        $unconfirmedMulti = $rowsByCoord->get('Exceptions & Mixed:6');
        $this->assertNotNull($unconfirmedMulti);
        $this->assertTrue($unconfirmedMulti->is_multi_report_reference);
        $this->assertContains(ReturnedControlBatchRowConflictReason::UnconfirmedMultiReportLinkage->value, $unconfirmedMulti->conflict_reasons);

        $summaryRow = $rowsByCoord->get('Exceptions & Mixed:7');
        $this->assertNotNull($summaryRow);
        $this->assertSame(ReturnedControlBatchRowEligibility::Unsupported, $summaryRow->review_eligibility);
        $this->assertNull($summaryRow->member_id);
        $this->assertContains(ReturnedControlBatchRowConflictReason::UnsupportedRowShape->value, $summaryRow->conflict_reasons);

        $placeholderRow = $rowsByCoord->get('Exceptions & Mixed:8');
        $this->assertNotNull($placeholderRow);
        $this->assertSame(ReturnedControlBatchRowEligibility::Unsupported, $placeholderRow->review_eligibility);
        $this->assertContains(ReturnedControlBatchRowConflictReason::MissingOrInvalidControlNumber->value, $placeholderRow->conflict_reasons);

        $this->actingAs($actor)
            ->get("/staff/pma/returned-control-batches/{$batch->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('staff/pma/returned-control-batches/show')
                ->where('batch.id', (string) $batch->id)
                ->where('batch.totalRowCount', 18)
                ->where('batch.readyForReviewCount', 4)
                ->where('batch.heldCount', 12)
                ->where('batch.unsupportedCount', 2)
                ->has('batch.tabSummaries', 3)
                ->has('batch.periodSummaries', 3)
                ->has('rows', 18)
            );

        $this->actingAs($actor)
            ->get("/staff/pma/returned-control-batches/{$batch->id}?review_eligibility=unsupported")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('staff/pma/returned-control-batches/show')
                ->has('rows', 2)
            );

        $this->actingAs($actor)
            ->get("/staff/pma/returned-control-batches/{$batch->id}?fiscal_year_id=missing")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('staff/pma/returned-control-batches/show')
                ->has('rows', 2)
            );
    }

    public function test_stages_multi_tab_csv_file_export_and_replays_idempotently_while_rejecting_key_collision(): void
    {
        $actor = $this->createControlRecorder();

        FiscalYear::factory()->create([
            'label' => 'FY 2025-2026',
            'starts_on' => '2025-06-01',
            'ends_on' => '2026-05-31',
        ]);
        Member::factory()->create([
            'first_name' => 'Marco',
            'middle_name' => 'Dizon',
            'last_name' => 'Reyes',
            'pma_number' => 'PMA-SYN-1002',
        ]);
        $filingOne = PmaRemittanceFiling::factory()->create([
            'report_reference' => 'PMA-REM-CSV-01',
            'recorded_by_user_id' => $actor->id,
        ]);
        $filingTwo = PmaRemittanceFiling::factory()->create([
            'report_reference' => 'PMA-REM-CSV-02',
            'recorded_by_user_id' => $actor->id,
        ]);
        $cogsRequest = CogsControlNumberRequest::factory()->create([
            'request_reference' => 'COGS-REQ-CSV-01',
            'request_reference_normalized' => 'cogs-req-csv-01',
            'created_by_user_id' => $actor->id,
        ]);
        CogsControlNumberRequestLink::factory()->create([
            'pma_remittance_filing_id' => $filingOne->id,
            'cogs_control_number_request_id' => $cogsRequest->id,
            'linked_by_user_id' => $actor->id,
        ]);
        CogsControlNumberRequestLink::factory()->create([
            'pma_remittance_filing_id' => $filingTwo->id,
            'cogs_control_number_request_id' => $cogsRequest->id,
            'linked_by_user_id' => $actor->id,
        ]);

        $csv = implode("\n", [
            'source_tab,source_row_number,row_kind,control_number,reported_member_name,reported_pma_number,fiscal_period,external_return_date,remittance_linkage_mode,filing_references,request_references',
            'FY 2025-2026 Returns,2,control_return,PMA-CSV-001,Marco Dizon Reyes,PMA-SYN-1002,FY 2025-2026,2026-07-14,evidenced_remittance,"PMA-REM-CSV-01;PMA-REM-CSV-02",COGS-REQ-CSV-01',
            'Undated Tab,2,control_return,PMA-CSV-002,Marco Dizon Reyes,PMA-SYN-1002,FY 2025-2026,,evidenced_remittance,PMA-REM-CSV-01,COGS-REQ-CSV-01',
            'Undated Tab,3,note,,Totals row,,,,,,',
        ]);

        $fileOne = UploadedFile::fake()->createWithContent('synthetic-returns.csv', $csv);

        $firstResponse = $this->actingAs($actor)->post('/staff/pma/returned-control-batches', [
            'batch_label' => 'Synthetic CSV Export Batch',
            'return_source' => 'PMA National CSV Export Bundle #1',
            'source_format' => 'csv',
            'export_file' => $fileOne,
            'idempotency_key' => 'p5-csv-replay-key',
        ]);

        $batch = ReturnedControlBatch::query()->firstOrFail();
        $firstResponse->assertRedirect("/staff/pma/returned-control-batches/{$batch->id}");
        $this->assertSame(3, $batch->total_row_count);
        $this->assertSame(1, $batch->ready_for_review_count);
        $this->assertSame(1, $batch->held_count);
        $this->assertSame(1, $batch->unsupported_count);
        $this->assertSame(1, $batch->multi_report_row_count);

        $fileReplay = UploadedFile::fake()->createWithContent('synthetic-returns.csv', $csv);
        $replayResponse = $this->actingAs($actor)->post('/staff/pma/returned-control-batches', [
            'batch_label' => 'Synthetic CSV Export Batch',
            'return_source' => 'PMA National CSV Export Bundle #1',
            'source_format' => 'csv',
            'export_file' => $fileReplay,
            'idempotency_key' => 'p5-csv-replay-key',
        ]);

        $replayResponse->assertRedirect("/staff/pma/returned-control-batches/{$batch->id}");
        $replayResponse->assertSessionHas('status', 'Matching returned control batch was already staged (idempotent replay; existing staged rows preserved).');
        $this->assertSame(1, ReturnedControlBatch::query()->count());
        $this->assertSame(3, ReturnedControlBatchRow::query()->count());

        $fileReplayNoKey = UploadedFile::fake()->createWithContent('synthetic-returns.csv', $csv);
        $replayNoKeyResponse = $this->actingAs($actor)->post('/staff/pma/returned-control-batches', [
            'batch_label' => 'Synthetic CSV Export Batch',
            'return_source' => 'PMA National CSV Export Bundle #1',
            'source_format' => 'csv',
            'export_file' => $fileReplayNoKey,
        ]);

        $replayNoKeyResponse->assertRedirect("/staff/pma/returned-control-batches/{$batch->id}");
        $this->assertSame(1, ReturnedControlBatch::query()->count());
        $this->assertSame(3, ReturnedControlBatchRow::query()->count());

        $differentCsv = str_replace('PMA-CSV-001', 'PMA-CSV-999', $csv);
        $fileConflict = UploadedFile::fake()->createWithContent('synthetic-returns.csv', $differentCsv);

        $this->actingAs($actor)
            ->post('/staff/pma/returned-control-batches', [
                'batch_label' => 'Synthetic CSV Export Batch',
                'return_source' => 'PMA National CSV Export Bundle #1',
                'source_format' => 'csv',
                'export_file' => $fileConflict,
                'idempotency_key' => 'p5-csv-replay-key',
            ])
            ->assertSessionHasErrors('idempotency_key');

        $this->assertSame(1, ReturnedControlBatch::query()->count());
        $this->assertSame(3, ReturnedControlBatchRow::query()->count());
        $this->assertSame(0, ReturnedControlNumber::query()->count());
        $this->assertSame(0, CogsCertificate::query()->count());
    }

    public function test_safely_rejects_malformed_empty_oversized_and_invalid_batches_with_zero_database_writes(): void
    {
        $actor = $this->createControlRecorder();

        $this->actingAs($actor)
            ->post('/staff/pma/returned-control-batches', [
                'batch_label' => 'Broken JSON Batch',
                'return_source' => 'PMA National Export Batch #Bad1',
                'source_format' => 'json',
                'export_payload' => '{not valid json',
            ])
            ->assertSessionHasErrors('export_payload');

        $this->actingAs($actor)
            ->post('/staff/pma/returned-control-batches', [
                'batch_label' => 'Wrong Schema Batch',
                'return_source' => 'PMA National Export Batch #Bad2',
                'source_format' => 'json',
                'export_payload' => json_encode([
                    'schema_version' => 'unknown_v99',
                    'tabs' => [['tab_name' => 'Tab 1', 'rows' => [['control_number' => 'X-1']]]],
                ], JSON_THROW_ON_ERROR),
            ])
            ->assertSessionHasErrors('export_payload');

        $this->actingAs($actor)
            ->post('/staff/pma/returned-control-batches', [
                'batch_label' => 'Duplicate Coord Batch',
                'return_source' => 'PMA National Export Batch #Bad3',
                'source_format' => 'json',
                'export_payload' => json_encode([
                    'schema_version' => 'pma_returned_controls_export_v1',
                    'tabs' => [[
                        'tab_name' => 'Tab 1',
                        'rows' => [
                            ['row_number' => 2, 'control_number' => 'PMA-CN-1'],
                            ['row_number' => 2, 'control_number' => 'PMA-CN-2'],
                        ],
                    ]],
                ], JSON_THROW_ON_ERROR),
            ])
            ->assertSessionHasErrors('export_payload');

        $this->actingAs($actor)
            ->post('/staff/pma/returned-control-batches', [
                'batch_label' => 'Missing Header CSV Batch',
                'return_source' => 'PMA National Export Batch #Bad4',
                'source_format' => 'csv',
                'export_payload' => "wrong_col_a,wrong_col_b\nfoo,bar",
            ])
            ->assertSessionHasErrors('export_payload');

        $this->actingAs($actor)
            ->post('/staff/pma/returned-control-batches', [
                'batch_label' => 'Placeholder Source Batch',
                'return_source' => 'TBD',
                'source_format' => 'json',
                'export_payload' => json_encode([
                    'schema_version' => 'pma_returned_controls_export_v1',
                    'tabs' => [['tab_name' => 'Tab 1', 'rows' => [['row_number' => 2, 'control_number' => 'PMA-CN-1']]]],
                ], JSON_THROW_ON_ERROR),
            ])
            ->assertSessionHasErrors('return_source');

        config()->set('acms.returned_control_batches.max_size_bytes', 64);

        $this->actingAs($actor)
            ->post('/staff/pma/returned-control-batches', [
                'batch_label' => 'Oversized Batch',
                'return_source' => 'PMA National Export Batch #Oversized',
                'source_format' => 'json',
                'export_payload' => json_encode([
                    'schema_version' => 'pma_returned_controls_export_v1',
                    'tabs' => [['tab_name' => 'Tab 1', 'rows' => [['row_number' => 2, 'control_number' => 'PMA-CN-1']]]],
                ], JSON_THROW_ON_ERROR),
            ])
            ->assertSessionHasErrors('export_payload');

        $this->assertSame(0, ReturnedControlBatch::query()->count());
        $this->assertSame(0, ReturnedControlBatchRow::query()->count());
        $this->assertSame(0, ReturnedControlNumber::query()->count());
        $this->assertSame(0, CogsCertificate::query()->count());
    }

    private function createControlRecorder(): User
    {
        $user = User::factory()->create(['member_id' => null]);
        $user->grantPermission(Permission::ViewReturnedControlNumbers);
        $user->grantPermission(Permission::RecordReturnedControlNumbers);

        return $user;
    }
}
