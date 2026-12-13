<?php

namespace Tests\Feature;

use App\Enums\AccountAssistedVerificationMethod;
use App\Enums\AccountChannelFailureReason;
use App\Enums\AccountVerificationPurpose;
use App\Enums\CogsCertificateDispositionReasonCategory;
use App\Enums\CogsCertificateReleaseStatus;
use App\Enums\CogsEligibilityCheckCode;
use App\Enums\CogsEligibilityOverallStatus;
use App\Enums\ElectionCertificationHoldType;
use App\Enums\ElectionVoterContactChannelStatus;
use App\Enums\ElectionVoterRollAdmissionBasis;
use App\Enums\ElectionVoterRollEntryStatus;
use App\Enums\LegacyDiscrepancyClassification;
use App\Enums\LegacyDiscrepancyDispositionStatus;
use App\Enums\LegacyMediaDisposition;
use App\Enums\MemberIdentityClassification;
use App\Enums\MemberIdentityDecisionOutcome;
use App\Enums\MemberStanding;
use App\Enums\MigrationRehearsalMode;
use App\Enums\MigrationRehearsalStatus;
use App\Enums\MigrationReverseTransferStatus;
use App\Enums\ObligationKind;
use App\Enums\PaidAllocationCorrectionDisposition;
use App\Enums\PaidAllocationCorrectionScope;
use App\Enums\Permission;
use App\Enums\PmaFilingEvidenceMode;
use App\Enums\PmaFilingKind;
use App\Enums\PmaNoRemittanceReason;
use App\Enums\PmaReturnedControlLinkageMode;
use App\Enums\PrcLicenceVerificationStatus;
use App\Models\CertifiedElectionResult;
use App\Models\CogsCertificate;
use App\Models\CogsControlNumberRequestLink;
use App\Models\ConfirmedPayment;
use App\Models\Election;
use App\Models\ElectionBallot;
use App\Models\ElectionCandidate;
use App\Models\ElectionCertificationHold;
use App\Models\ElectionPosition;
use App\Models\ElectionVoterParticipation;
use App\Models\ElectionVoterRollEntry;
use App\Models\ElectionVoterRollVersion;
use App\Models\FiscalYear;
use App\Models\HistoricalCogsRecord;
use App\Models\LegacyElectionArchive;
use App\Models\LegacyIdentityCandidate;
use App\Models\LegacyImportBatch;
use App\Models\LegacyMediaArtifact;
use App\Models\LegacyReconciliationDiscrepancy;
use App\Models\Member;
use App\Models\MemberIdentityDecision;
use App\Models\MigrationRehearsalRun;
use App\Models\Obligation;
use App\Models\PaymentSubmission;
use App\Models\PmaRemittanceFiling;
use App\Models\PmaRemittanceFilingCoverage;
use App\Models\ReturnedControlBatch;
use App\Models\ReturnedControlNumber;
use App\Models\User;
use App\Queries\Certificates\EvaluateCogsEligibility;
use App\Support\SyntheticFixtures\SyntheticFixtureSeeder;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CompletionIntegratedWorkflowAcceptanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_converted_member_end_to_end_lifecycle_across_conversion_verified_access_recovered_proof_arrears_exact_settlement_filed_evidence_and_released_cogs(): void
    {
        Mail::fake();
        Storage::fake('legacy_media');
        Storage::fake('historical_cogs_artifacts');
        Storage::fake('legacy_election_archives');
        Storage::fake('cogs_certificates');
        Storage::fake('pma_remittance_filings');
        Storage::fake('payment_proofs');

        $this->travelTo(CarbonImmutable::parse('2026-07-10 10:00:00', 'Asia/Manila')->utc());

        $this->artisan('acms:seed-synthetic-fixtures')->assertSuccessful();

        $cleanExit = Artisan::call('acms:rehearse-migration', [
            '--mode' => MigrationRehearsalMode::Clean->value,
            '--synthetic' => true,
            '--operator' => SyntheticFixtureSeeder::STAFF_RECONCILIATION_REVIEWER_EMAIL,
            '--election-custodian' => SyntheticFixtureSeeder::STAFF_ELECTION_ARCHIVE_CUSTODIAN_EMAIL,
            '--authorization-ref' => 'SYN-V1-E2E-CLEAN-01',
        ]);
        $this->assertSame(0, $cleanExit, Artisan::output());

        $cleanRun = MigrationRehearsalRun::query()->latest('id')->firstOrFail();
        $this->assertSame(MigrationRehearsalStatus::Completed, $cleanRun->status);
        $this->assertSame(0, $cleanRun->manifest_unaccounted_count);
        $this->assertFalse($cleanRun->live_cutover_authorized);
        $this->assertSame(MigrationReverseTransferStatus::HeldPendingReleaseAuthority, $cleanRun->reverse_transfer_status);

        $membersBeforeReplay = Member::query()->where('legacy_source_dataset', 'synthetic-legacy-rehearsal-v1')->count();
        $obligationsBeforeReplay = Obligation::query()->where('legacy_source_dataset', 'synthetic-legacy-rehearsal-v1')->count();
        $paymentsBeforeReplay = ConfirmedPayment::query()->where('legacy_source_dataset', 'synthetic-legacy-rehearsal-v1')->count();

        $replayExit = Artisan::call('acms:rehearse-migration', [
            '--mode' => MigrationRehearsalMode::UnchangedReplay->value,
            '--synthetic' => true,
            '--operator' => SyntheticFixtureSeeder::STAFF_RECONCILIATION_REVIEWER_EMAIL,
            '--election-custodian' => SyntheticFixtureSeeder::STAFF_ELECTION_ARCHIVE_CUSTODIAN_EMAIL,
            '--authorization-ref' => 'SYN-V1-E2E-REPLAY-01',
        ]);
        $this->assertSame(0, $replayExit, Artisan::output());

        $this->assertSame($membersBeforeReplay, Member::query()->where('legacy_source_dataset', 'synthetic-legacy-rehearsal-v1')->count());
        $this->assertSame($obligationsBeforeReplay, Obligation::query()->where('legacy_source_dataset', 'synthetic-legacy-rehearsal-v1')->count());
        $this->assertSame($paymentsBeforeReplay, ConfirmedPayment::query()->where('legacy_source_dataset', 'synthetic-legacy-rehearsal-v1')->count());

        $alpha = Member::query()
            ->where('legacy_source_dataset', 'synthetic-legacy-rehearsal-v1')
            ->where('legacy_source_collection', 'users')
            ->where('legacy_source_record_ref', '101')
            ->firstOrFail();

        $accountsHelper = User::query()->where('email', SyntheticFixtureSeeder::STAFF_ACCOUNTS_HELPER_EMAIL)->firstOrFail();
        $reconciler = User::query()->where('email', SyntheticFixtureSeeder::STAFF_RECONCILIATION_REVIEWER_EMAIL)->firstOrFail();
        $rosterOnlyStaff = User::query()->where('email', SyntheticFixtureSeeder::STAFF_OPERATOR_EMAIL)->firstOrFail();
        $paymentVerifier = User::query()->where('email', SyntheticFixtureSeeder::STAFF_PAYMENT_VERIFIER_EMAIL)->firstOrFail();
        $reportsStaff = User::query()->where('email', SyntheticFixtureSeeder::STAFF_FINANCE_REPORTS_EMAIL)->firstOrFail();
        $pmaFiler = User::query()->where('email', SyntheticFixtureSeeder::STAFF_PMA_FILING_RECORDER_EMAIL)->firstOrFail();
        $controlsStaff = User::query()->where('email', SyntheticFixtureSeeder::STAFF_PMA_RETURNED_CONTROLS_EMAIL)->firstOrFail();
        $prcVerifier = User::query()->where('email', SyntheticFixtureSeeder::STAFF_COGS_PRC_VERIFIER_EMAIL)->firstOrFail();
        $cogsAuthority = User::query()->where('email', SyntheticFixtureSeeder::STAFF_COGS_AUTHORITY_EMAIL)->firstOrFail();
        $secondMemberAccount = User::query()->where('email', SyntheticFixtureSeeder::SECOND_MEMBER_EMAIL)->firstOrFail();

        $assistedResponse = $this->actingAs($accountsHelper)
            ->post("/staff/members/{$alpha->id}/assisted-account-access", [
                'purpose' => AccountVerificationPurpose::AccountActivation->value,
                'confirmed_member_id' => $alpha->id,
                'target_email' => 'alpha.converted@synthetic.acms.test',
                'channel_failure_reason' => AccountChannelFailureReason::MissingEmail->value,
                'verification_method' => AccountAssistedVerificationMethod::InPersonIdAndRosterMatch->value,
                'evidence_reference' => 'SYN-V1-ASSIST-ALPHA-01',
                'evidence_verified_at' => '2026-07-10 09:00:00',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        Mail::assertNothingSent();
        Mail::assertNothingQueued();

        $handoff = $assistedResponse->getSession()->get('assisted_account_access_handoff');
        $this->assertIsArray($handoff);
        $this->assertNotEmpty($handoff['handoffUrl']);
        $activationToken = basename((string) parse_url((string) $handoff['handoffUrl'], PHP_URL_PATH));

        $this->post('/logout');

        $this->get("/activate-account/{$activationToken}")
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('auth/activate-account')
                ->where('tokenValid', true));

        $this->post('/activate-account', [
            'token' => $activationToken,
            'password' => 'ConvertedAlpha!2026',
            'password_confirmation' => 'ConvertedAlpha!2026',
        ])
            ->assertRedirect('/profile')
            ->assertSessionHasNoErrors();

        $this->post('/logout');

        $this->post('/activate-account', [
            'token' => $activationToken,
            'password' => 'ReplayAttempt!2026',
            'password_confirmation' => 'ReplayAttempt!2026',
        ])->assertSessionHasErrors('token');

        $alphaAccount = User::query()->where('email', 'alpha.converted@synthetic.acms.test')->firstOrFail();
        $this->assertSame($alpha->id, $alphaAccount->member_id);
        $this->assertTrue($alphaAccount->isActivated());

        $this->actingAs($alphaAccount)
            ->get('/profile')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('member/profile')
                ->where('member.pmaNumber', 'SYN-PMA-0101')
                ->where('member.prcNumber', 'SYN-PRC-0101'));

        $recoveredProof = LegacyMediaArtifact::query()
            ->where('manifest_entry_key', 'proof-5001-receipt-v1')
            ->firstOrFail();
        $this->assertSame(LegacyMediaDisposition::Recovered, $recoveredProof->disposition);
        $this->assertSame($alpha->id, $recoveredProof->owner_member_id);

        $streamResponse = $this->actingAs($reconciler)
            ->get("/legacy-media/{$recoveredProof->id}")
            ->assertOk();
        $streamedBytes = $streamResponse->streamedContent();
        $this->assertSame($recoveredProof->actual_sha256, hash('sha256', $streamedBytes));

        $wrongOwnerArtifact = LegacyMediaArtifact::query()
            ->where('manifest_entry_key', 'proof-5001-wrong-owner')
            ->firstOrFail();
        $absentArtifact = LegacyMediaArtifact::query()
            ->where('manifest_entry_key', 'proof-5003-absent-original')
            ->firstOrFail();

        $this->actingAs($rosterOnlyStaff)->get("/legacy-media/{$recoveredProof->id}")->assertForbidden();
        $this->actingAs($secondMemberAccount)->get("/legacy-media/{$recoveredProof->id}")->assertForbidden();
        $this->actingAs($rosterOnlyStaff)->get("/legacy-media/{$wrongOwnerArtifact->id}")->assertForbidden();
        $this->actingAs($reconciler)->get("/legacy-media/{$absentArtifact->id}")->assertForbidden();

        $batch = LegacyImportBatch::query()
            ->where('dataset_id', 'synthetic-legacy-rehearsal-v1')
            ->latest('id')
            ->firstOrFail();

        $alphaDiscrepancies = LegacyReconciliationDiscrepancy::query()
            ->where('batch_id', $batch->id)
            ->whereIn('legacy_source_record_ref', ['101', '5001', '5002'])
            ->where('disposition_status', LegacyDiscrepancyDispositionStatus::Open->value)
            ->get();

        foreach ($alphaDiscrepancies as $discrepancy) {
            $this->actingAs($reconciler)
                ->post("/staff/migration/reconciliation/{$batch->id}/discrepancies/{$discrepancy->id}/dispositions", [
                    'classification' => LegacyDiscrepancyClassification::SourceGap->value,
                    'disposition_status' => LegacyDiscrepancyDispositionStatus::AcceptedSourceGap->value,
                    'rationale' => 'Synthetic V1 Q25 acceptance of historical source gap.',
                    'external_authority_reference' => 'SYN-V1-Q25-01',
                ])
                ->assertRedirect()
                ->assertSessionHasNoErrors();
        }

        $fy2025 = FiscalYear::query()->where('starts_on', '2025-06-01')->firstOrFail();

        $this->actingAs($prcVerifier)
            ->post("/staff/cogs/members/{$alpha->id}/prc-verifications", [
                'verification_status' => PrcLicenceVerificationStatus::Verified->value,
                'verified_expiry_date' => '2028-12-31',
                'verified_prc_number' => $alpha->prc_number,
                'evidence_source' => 'PRC Online Verification Registry',
                'external_evidence_reference' => 'SYN-V1-PRC-01',
                'fiscal_year_id' => $fy2025->id,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $convertedArrears = Obligation::query()
            ->where('member_id', $alpha->id)
            ->where('legacy_source_collection', 'user_payments')
            ->where('legacy_source_record_ref', '5002')
            ->firstOrFail();
        $this->assertSame('2200.00', $convertedArrears->amount_owed->toDecimalString());

        $this->actingAs($alphaAccount)
            ->get('/obligations')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('member/obligations')
                ->where('summary.totalUnpaidAmount', '2200.00'));

        $this->actingAs($alphaAccount)
            ->get("/cogs-status?fiscal_year={$fy2025->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('member/cogs-status')
                ->where('evaluation.overallStatus', CogsEligibilityOverallStatus::NotEligible->value)
                ->where('historicalVisibilityHoldNotice', fn (mixed $notice): bool => is_string($notice) && str_contains($notice, 'GATE-06')));

        $this->actingAs($alphaAccount)
            ->post('/obligations/submissions', [
                'obligation_ids' => [$convertedArrears->id],
                'submitted_amount' => '1200.00',
                'transfer_date' => '2026-07-08',
                'proof_file' => UploadedFile::fake()->createWithContent(
                    'alpha-short-transfer-1.pdf',
                    "%PDF-1.4\n%v1-short-transfer-1200\n%%EOF\n",
                ),
            ])
            ->assertRedirect('/obligations')
            ->assertSessionHasNoErrors();

        $transferOne = PaymentSubmission::query()
            ->with('currentAttempt')
            ->where('member_id', $alpha->id)
            ->latest('id')
            ->firstOrFail();

        $this->actingAs($paymentVerifier)
            ->post("/staff/finance/verifications/{$transferOne->id}/confirm", [
                'payment_review_attempt_id' => $transferOne->currentAttempt?->id,
                'allocations' => [
                    [
                        'obligation_id' => $convertedArrears->id,
                        'allocated_amount' => '2200.00',
                    ],
                ],
            ])
            ->assertSessionHasErrors();

        $this->assertSame(0, ConfirmedPayment::query()->where('payment_submission_id', $transferOne->id)->count());

        $this->actingAs($alphaAccount)
            ->post('/obligations/submissions', [
                'obligation_ids' => [$convertedArrears->id],
                'submitted_amount' => '1000.00',
                'transfer_date' => '2026-07-09',
                'proof_file' => UploadedFile::fake()->createWithContent(
                    'alpha-companion-transfer-2.pdf',
                    "%PDF-1.4\n%v1-companion-transfer-1000\n%%EOF\n",
                ),
            ])
            ->assertRedirect('/obligations')
            ->assertSessionHasNoErrors();

        $transferTwo = PaymentSubmission::query()
            ->with('currentAttempt')
            ->where('member_id', $alpha->id)
            ->where('id', '!=', $transferOne->id)
            ->latest('id')
            ->firstOrFail();

        $this->actingAs($paymentVerifier)
            ->post("/staff/finance/verifications/{$transferOne->id}/confirm", [
                'payment_review_attempt_id' => $transferOne->currentAttempt?->id,
                'additional_transfers' => [
                    [
                        'payment_submission_id' => $transferTwo->id,
                        'payment_review_attempt_id' => $transferTwo->currentAttempt?->id,
                    ],
                ],
                'allocations' => [
                    [
                        'obligation_id' => $convertedArrears->id,
                        'allocated_amount' => '2200.00',
                    ],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $confirmedArrearsPayment = ConfirmedPayment::query()
            ->where('payment_submission_id', $transferOne->id)
            ->firstOrFail();
        $this->assertSame('2200.00', $confirmedArrearsPayment->confirmed_amount->toDecimalString());

        $reyes = Member::query()->where('pma_number', 'PMA-SYN-1002')->firstOrFail();
        $excessObligation = Obligation::factory()->create([
            'member_id' => $reyes->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy2025->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'assigned_at' => CarbonImmutable::parse('2026-07-05 09:00:00', 'Asia/Manila')->utc(),
        ]);

        $this->actingAs($secondMemberAccount)
            ->post('/obligations/submissions', [
                'obligation_ids' => [$excessObligation->id],
                'submitted_amount' => '3000.00',
                'transfer_date' => '2026-07-09',
                'proof_file' => UploadedFile::fake()->createWithContent(
                    'reyes-excess-3000.pdf',
                    "%PDF-1.4\n%v1-excess-3000\n%%EOF\n",
                ),
            ])
            ->assertRedirect('/obligations')
            ->assertSessionHasNoErrors();

        $excessSubmission = PaymentSubmission::query()
            ->with('currentAttempt')
            ->where('member_id', $reyes->id)
            ->latest('id')
            ->firstOrFail();

        $this->actingAs($paymentVerifier)
            ->post("/staff/finance/verifications/{$excessSubmission->id}/confirm", [
                'payment_review_attempt_id' => $excessSubmission->currentAttempt?->id,
                'allocations' => [
                    [
                        'obligation_id' => $excessObligation->id,
                        'allocated_amount' => '2900.00',
                    ],
                ],
            ])
            ->assertSessionHasErrors();

        $this->assertSame(0, ConfirmedPayment::query()->where('payment_submission_id', $excessSubmission->id)->count());

        $this->actingAs($reportsStaff)
            ->get('/staff/finance/reports/verified-collections?month=2026-07')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/finance/reports/verified-collections')
                ->where('summary.confirmedAmountTotal', '2200.00'));

        $this->actingAs($reportsStaff)
            ->get('/staff/finance/reports/recorded-activity?month=2026-07')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/finance/reports/recorded-activity')
                ->where('summary.isRecognizedCollections', false)
                ->where('summary.recordedAttemptAmountTotal', '5200.00')
                ->where('reconciliation.hasUndatedRecords', true));

        $this->actingAs($reportsStaff)
            ->get('/staff/finance/reports/outstanding?month=2026-07')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/finance/reports/outstanding')
                ->where('summary.totalUnsettledAmountTotal', '2900.00'));

        $this->actingAs($pmaFiler)
            ->post('/staff/pma/remittance-filings', [
                'filing_kind' => PmaFilingKind::Original->value,
                'evidence_mode' => PmaFilingEvidenceMode::PrivateArtifact->value,
                'report_reference' => 'PMA-REM-V1-2026-001',
                'remittance_date' => '2026-07-10',
                'remittance_date_unknown' => false,
                'filing_date' => '2026-07-10',
                'filing_date_unknown' => false,
                'artifact_file' => UploadedFile::fake()->createWithContent(
                    'v1-filed-remittance.pdf',
                    "%PDF-1.4\n%v1-filed-remittance-proof\n%%EOF\n",
                ),
                'provenance_notes' => 'Synthetic filed PMA remittance report for V1 integrated proof.',
                'idempotency_key' => 'v1-filing-001',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $filing = PmaRemittanceFiling::query()
            ->where('report_reference', 'PMA-REM-V1-2026-001')
            ->firstOrFail();

        $convertedFy2025Obligation = Obligation::query()
            ->where('member_id', $alpha->id)
            ->where('legacy_source_collection', 'user_payments')
            ->where('legacy_source_record_ref', '5001')
            ->firstOrFail();
        $convertedFy2025Payment = ConfirmedPayment::query()
            ->where('member_id', $alpha->id)
            ->where('legacy_source_collection', 'user_payments')
            ->where('legacy_source_record_ref', '5001')
            ->firstOrFail();

        $this->actingAs($pmaFiler)
            ->post("/staff/pma/remittance-filings/{$filing->id}/coverages", [
                'obligation_id' => $convertedFy2025Obligation->id,
                'confirmed_payment_id' => $convertedFy2025Payment->id,
                'reported_line_reference' => 'LINE-01',
                'reported_remittance_amount' => '1500.00',
                'coverage_notes' => 'Initial PMA dues remittance line for converted member.',
                'idempotency_key' => 'v1-cov-001',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $initialCoverage = PmaRemittanceFilingCoverage::query()
            ->where('pma_remittance_filing_id', $filing->id)
            ->firstOrFail();

        $this->actingAs($pmaFiler)
            ->post('/staff/pma/remittance-filings', [
                'filing_kind' => PmaFilingKind::ExternalAdjustment->value,
                'amends_filing_id' => $filing->id,
                'adjustment_reason' => 'External PMA supplemental remittance line adjustment.',
                'adjustment_authority_reference' => 'SYN-PMA-ADJ-V1-01',
                'evidence_mode' => PmaFilingEvidenceMode::ExternalReference->value,
                'report_reference' => 'PMA-REM-V1-2026-001-ADJ',
                'remittance_date' => '2026-07-10',
                'remittance_date_unknown' => false,
                'filing_date' => '2026-07-10',
                'filing_date_unknown' => false,
                'external_custody_location' => 'PMA National Remittance Binder #2026-07',
                'external_evidence_reference' => 'SYN-PMA-EXT-ADJ-01',
                'external_reference_attribution' => 'ACMS PMA Liaison Office',
                'idempotency_key' => 'v1-filing-adj-001',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $adjustmentFiling = PmaRemittanceFiling::query()
            ->where('report_reference', 'PMA-REM-V1-2026-001-ADJ')
            ->firstOrFail();

        $this->actingAs($pmaFiler)
            ->post("/staff/pma/remittance-filings/{$filing->id}/coverages", [
                'obligation_id' => $convertedArrears->id,
                'confirmed_payment_id' => $confirmedArrearsPayment->id,
                'reported_line_reference' => 'LINE-02',
                'reported_remittance_amount' => '1500.00',
                'coverage_notes' => 'Settled prior arrears remittance line for converted member.',
                'idempotency_key' => 'v1-cov-002',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($pmaFiler)
            ->post("/staff/pma/remittance-filings/{$adjustmentFiling->id}/coverages", [
                'obligation_id' => $convertedFy2025Obligation->id,
                'confirmed_payment_id' => $convertedFy2025Payment->id,
                'adjusts_coverage_id' => $initialCoverage->id,
                'reported_line_reference' => 'ADJ-LINE-01',
                'reported_remittance_amount' => '1500.00',
                'coverage_notes' => 'Separately attributable external adjustment referencing initial coverage line.',
                'idempotency_key' => 'v1-cov-adj-001',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($pmaFiler)
            ->post("/staff/pma/remittance-filings/{$filing->id}/cogs-requests", [
                'request_reference' => 'COGS-REQ-V1-2026-01',
                'external_custody_reference' => 'PMA COGS Portal Ref #V1-01',
                'relationship_evidence_source' => 'PMA Liaison Filing Cover Letter',
                'relationship_evidence_basis' => 'COGS request submitted together with PMA-REM-V1-2026-001.',
                'relationship_confirmed' => true,
                'idempotency_key' => 'v1-req-link-001',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $requestLink = CogsControlNumberRequestLink::query()
            ->where('pma_remittance_filing_id', $filing->id)
            ->firstOrFail();

        $this->actingAs($controlsStaff)
            ->post('/staff/pma/returned-controls', [
                'control_number_literal' => 'PMA-COGS-V1-2026-0001',
                'return_source' => 'PMA National COGS Transmittal V1',
                'return_source_reference' => 'SYN-PMA-RET-V1-01',
                'member_id' => $alpha->id,
                'fiscal_year_id' => $fy2025->id,
                'external_return_date' => '2026-07-10',
                'external_return_date_unknown' => false,
                'external_issuance_date' => '2026-07-10',
                'external_issuance_date_unknown' => false,
                'remittance_linkage_mode' => PmaReturnedControlLinkageMode::EvidencedRemittance->value,
                'pma_remittance_filing_id' => $filing->id,
                'cogs_control_number_request_id' => $requestLink->cogs_control_number_request_id,
                'cogs_control_number_request_link_id' => $requestLink->id,
                'no_remittance_confirmed' => false,
                'idempotency_key' => 'v1-ret-ctrl-001',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $controlV1 = ReturnedControlNumber::query()
            ->where('control_number_literal', 'PMA-COGS-V1-2026-0001')
            ->firstOrFail();

        $this->actingAs($alphaAccount)
            ->get("/cogs-status?fiscal_year={$fy2025->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('member/cogs-status')
                ->where('evaluation.overallStatus', CogsEligibilityOverallStatus::ClearedForEligibility->value));

        $this->actingAs($cogsAuthority)
            ->post('/staff/cogs/certificates', [
                'returned_control_number_id' => $controlV1->id,
                'certificate_date' => '2026-07-10',
                'authorize_release' => false,
                'idempotency_key' => 'v1-issue-cert-001',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $certV1 = CogsCertificate::query()
            ->with('release')
            ->where('member_id', $alpha->id)
            ->where('control_number_literal', 'PMA-COGS-V1-2026-0001')
            ->firstOrFail();
        $this->assertNull($certV1->release);

        $this->actingAs($alphaAccount)
            ->get("/cogs-certificates/{$certV1->id}/download")
            ->assertForbidden();

        $this->actingAs($cogsAuthority)
            ->post("/staff/cogs/certificates/{$certV1->id}/release", [
                'release_reason' => 'Verified eligible member explicit COGS release.',
                'release_authority_reference' => 'SYN-V1-REL-001',
                'idempotency_key' => 'v1-release-cert-001',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $certV1->refresh()->load('release');
        $this->assertSame(CogsCertificateReleaseStatus::Released, $certV1->release?->release_status);

        $v1Download = $this->actingAs($alphaAccount)
            ->get("/cogs-certificates/{$certV1->id}/download")
            ->assertOk();
        $v1Bytes = $v1Download->streamedContent();
        $this->assertSame($certV1->artifact_sha256, hash('sha256', $v1Bytes));

        $this->actingAs($controlsStaff)
            ->post('/staff/pma/returned-controls', [
                'control_number_literal' => 'PMA-COGS-V1-2026-0002',
                'return_source' => 'PMA National COGS Replacement Transmittal V1',
                'return_source_reference' => 'SYN-PMA-RET-V1-02',
                'member_id' => $alpha->id,
                'fiscal_year_id' => $fy2025->id,
                'external_return_date' => '2026-07-10',
                'external_return_date_unknown' => false,
                'external_issuance_date' => '2026-07-10',
                'external_issuance_date_unknown' => false,
                'remittance_linkage_mode' => PmaReturnedControlLinkageMode::EvidencedRemittance->value,
                'pma_remittance_filing_id' => $filing->id,
                'cogs_control_number_request_id' => $requestLink->cogs_control_number_request_id,
                'cogs_control_number_request_link_id' => $requestLink->id,
                'no_remittance_confirmed' => false,
                'idempotency_key' => 'v1-ret-ctrl-002',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $controlV2 = ReturnedControlNumber::query()
            ->where('control_number_literal', 'PMA-COGS-V1-2026-0002')
            ->firstOrFail();

        $this->actingAs($cogsAuthority)
            ->post("/staff/cogs/certificates/{$certV1->id}/replace", [
                'returned_control_number_id' => $controlV2->id,
                'reason_category' => CogsCertificateDispositionReasonCategory::ControlAssignmentCorrection->value,
                'disposition_reason' => 'PMA issued corrected control number for converted member.',
                'authority_reference' => 'SYN-V1-REPL-001',
                'evidence_summary' => 'Verified replacement control transmittal SYN-PMA-RET-V1-02.',
                'certificate_date' => '2026-07-10',
                'authorize_release' => true,
                'release_reason' => 'Release corrected COGS replacement to member.',
                'release_authority_reference' => 'SYN-V1-REL-002',
                'idempotency_key' => 'v1-replace-cert-001',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $certV2 = CogsCertificate::query()
            ->where('member_id', $alpha->id)
            ->where('control_number_literal', 'PMA-COGS-V1-2026-0002')
            ->firstOrFail();

        $this->assertSame($v1Bytes, Storage::disk($certV1->artifact_disk)->get($certV1->artifact_storage_key));
        $this->actingAs($alphaAccount)->get("/cogs-certificates/{$certV1->id}/download")->assertForbidden();
        $v2Bytes = $this->actingAs($alphaAccount)->get("/cogs-certificates/{$certV2->id}/download")->assertOk()->streamedContent();
        $this->assertSame($certV2->artifact_sha256, hash('sha256', $v2Bytes));

        $historicalOriginal = HistoricalCogsRecord::query()
            ->where('legacy_source_record_ref', 'hist-cogs-1001')
            ->firstOrFail();

        $this->actingAs($cogsAuthority)
            ->get("/historical-cogs/{$historicalOriginal->id}/download")
            ->assertOk();
        $this->actingAs($alphaAccount)
            ->get("/historical-cogs/{$historicalOriginal->id}/download")
            ->assertForbidden();
    }

    public function test_separate_elections_lifecycle_and_restricted_historical_election_archive_custody(): void
    {
        Storage::fake('legacy_media');
        Storage::fake('historical_cogs_artifacts');
        Storage::fake('legacy_election_archives');

        $this->travelTo(CarbonImmutable::parse('2026-08-01 08:00:00', 'Asia/Manila')->utc());

        $this->artisan('acms:seed-synthetic-fixtures')->assertSuccessful();

        $rehearsalExit = Artisan::call('acms:rehearse-migration', [
            '--mode' => MigrationRehearsalMode::Clean->value,
            '--synthetic' => true,
            '--operator' => SyntheticFixtureSeeder::STAFF_RECONCILIATION_REVIEWER_EMAIL,
            '--election-custodian' => SyntheticFixtureSeeder::STAFF_ELECTION_ARCHIVE_CUSTODIAN_EMAIL,
            '--authorization-ref' => 'SYN-V1-ELEC-01',
        ]);
        $this->assertSame(0, $rehearsalExit, Artisan::output());

        $electionOperator = User::query()->where('email', SyntheticFixtureSeeder::STAFF_ELECTION_OPERATOR_EMAIL)->firstOrFail();
        $rollOfficer = User::query()->where('email', SyntheticFixtureSeeder::STAFF_ELECTION_ROLL_OFFICER_EMAIL)->firstOrFail();
        $participationOfficer = User::query()->where('email', SyntheticFixtureSeeder::STAFF_ELECTION_PARTICIPATION_OFFICER_EMAIL)->firstOrFail();
        $countsOfficer = User::query()->where('email', SyntheticFixtureSeeder::STAFF_ELECTION_COUNTS_OFFICER_EMAIL)->firstOrFail();
        $interimCountsOfficer = User::query()->where('email', SyntheticFixtureSeeder::STAFF_ELECTION_INTERIM_COUNTS_OFFICER_EMAIL)->firstOrFail();
        $certifier = User::query()->where('email', SyntheticFixtureSeeder::STAFF_ELECTION_CERTIFIER_EMAIL)->firstOrFail();
        $archiveCustodian = User::query()->where('email', SyntheticFixtureSeeder::STAFF_ELECTION_ARCHIVE_CUSTODIAN_EMAIL)->firstOrFail();

        $santosAccount = User::query()->where('email', SyntheticFixtureSeeder::PRIMARY_MEMBER_EMAIL)->firstOrFail();
        $reyesAccount = User::query()->where('email', SyntheticFixtureSeeder::SECOND_MEMBER_EMAIL)->firstOrFail();
        $santos = $santosAccount->member;
        $reyes = $reyesAccount->member;
        $this->assertInstanceOf(Member::class, $santos);
        $this->assertInstanceOf(Member::class, $reyes);

        $alpha = Member::query()
            ->where('legacy_source_dataset', 'synthetic-legacy-rehearsal-v1')
            ->where('legacy_source_collection', 'users')
            ->where('legacy_source_record_ref', '101')
            ->firstOrFail();
        $alphaAccount = User::factory()->create([
            'email' => 'alpha.voter@synthetic.acms.test',
            'member_id' => $alpha->id,
        ]);

        $this->actingAs($electionOperator)
            ->post('/staff/elections', [
                'election_code' => 'ACMS-V1-BOD-2026',
                'title' => 'Synthetic V1 Board of Directors Election',
                'scope_label' => 'Annual General Assembly',
                'authority_source' => 'Local COMELEC Synthetic Resolution',
                'authority_reference' => 'SYN-COMELEC-2026-V1',
                'voting_opens_at' => '2026-08-01T09:00',
                'voting_closes_at' => '2026-08-01T17:00',
                'setup_notes' => 'Synthetic V1 integrated rehearsal election.',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $election = Election::query()->where('election_code', 'ACMS-V1-BOD-2026')->firstOrFail();

        $this->actingAs($electionOperator)
            ->post("/staff/elections/{$election->id}/positions", [
                'title' => 'Board of Directors',
                'seat_count' => 15,
                'sort_order' => 1,
                'authority_reference' => 'SYN-COMELEC-POS-01',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $position = ElectionPosition::query()->where('election_id', $election->id)->firstOrFail();

        for ($i = 1; $i <= 16; $i++) {
            $this->actingAs($electionOperator)
                ->post("/staff/elections/{$election->id}/candidates", [
                    'election_position_id' => $position->id,
                    'display_name' => sprintf('Synthetic Candidate %02d', $i),
                    'candidate_code' => sprintf('SYN-V1-C%02d', $i),
                    'sort_order' => $i,
                    'approval_source' => 'Local COMELEC Approved Slate',
                    'approval_reference' => sprintf('SYN-SLATE-V1-%02d', $i),
                ])
                ->assertRedirect()
                ->assertSessionHasNoErrors();
        }

        $candidateIds = ElectionCandidate::query()
            ->where('election_id', $election->id)
            ->orderBy('sort_order')
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();
        $this->assertCount(16, $candidateIds);

        $this->actingAs($electionOperator)
            ->post("/staff/elections/{$election->id}/prepare")
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($rollOfficer)
            ->post("/staff/elections/{$election->id}/voter-roll/versions", [
                'list_source' => 'SYN-ROLL-SRC-V1',
                'authority_reference' => 'SYN-COMELEC-ROLL-V1',
                'change_summary' => 'Initial draft voter roll for V1 election.',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $rollV1 = ElectionVoterRollVersion::query()
            ->where('election_id', $election->id)
            ->where('version_number', 1)
            ->firstOrFail();

        $deceasedMember = Member::factory()->deceased()->create(['first_name' => 'Deceased', 'last_name' => 'Voter']);

        $this->actingAs($rollOfficer)
            ->post("/staff/elections/{$election->id}/voter-roll/versions/{$rollV1->id}/entries", [
                'entry_status' => ElectionVoterRollEntryStatus::Admitted->value,
                'admission_basis' => ElectionVoterRollAdmissionBasis::ApprovedRollList->value,
                'member_id' => $deceasedMember->id,
                'source_reference' => 'SYN-ROLL-SRC-V1',
                'authority_reference' => 'SYN-COMELEC-ROLL-V1',
                'contact_channel_status' => ElectionVoterContactChannelStatus::MemberVerified->value,
            ])
            ->assertSessionHasErrors('member_id');

        foreach ([$alpha, $santos, $reyes] as $voterMember) {
            $this->actingAs($rollOfficer)
                ->post("/staff/elections/{$election->id}/voter-roll/versions/{$rollV1->id}/entries", [
                    'entry_status' => ElectionVoterRollEntryStatus::Admitted->value,
                    'admission_basis' => ElectionVoterRollAdmissionBasis::ApprovedRollList->value,
                    'member_id' => $voterMember->id,
                    'source_reference' => 'SYN-ROLL-SRC-V1',
                    'authority_reference' => 'SYN-COMELEC-ROLL-V1',
                    'contact_channel_status' => ElectionVoterContactChannelStatus::MemberVerified->value,
                ])
                ->assertRedirect()
                ->assertSessionHasNoErrors();
        }

        $this->actingAs($rollOfficer)
            ->post("/staff/elections/{$election->id}/voter-roll/versions/{$rollV1->id}/entries", [
                'entry_status' => ElectionVoterRollEntryStatus::HeldUnresolved->value,
                'admission_basis' => ElectionVoterRollAdmissionBasis::DisputedEligibility->value,
                'unresolved_identity_label' => 'Unresolved Legacy Voter Hold',
                'source_reference' => 'SYN-ROLL-SRC-V1',
                'authority_reference' => 'SYN-COMELEC-ROLL-V1',
                'change_reason' => 'Held pending identity resolution; no voting access granted.',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($rollOfficer)
            ->post("/staff/elections/{$election->id}/voter-roll/versions/{$rollV1->id}/freeze", [
                'freeze_authority_reference' => 'SYN-COMELEC-FREEZE-V1',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($rollOfficer)
            ->post("/staff/elections/{$election->id}/voter-roll/versions", [
                'list_source' => 'SYN-ROLL-SRC-V2',
                'authority_reference' => 'SYN-COMELEC-ROLL-V2',
                'change_summary' => 'Superseding roll removing one voter before voting opens.',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $rollV2 = ElectionVoterRollVersion::query()
            ->where('election_id', $election->id)
            ->where('version_number', 2)
            ->firstOrFail();

        $reyesEntryV2 = ElectionVoterRollEntry::query()
            ->where('election_voter_roll_version_id', $rollV2->id)
            ->where('member_id', $reyes->id)
            ->firstOrFail();

        $this->actingAs($rollOfficer)
            ->post("/staff/elections/{$election->id}/voter-roll/versions/{$rollV2->id}/entries/{$reyesEntryV2->id}/remove", [
                'change_reason' => 'Removed by COMELEC supplemental roll directive.',
                'authority_reference' => 'SYN-COMELEC-REM-V2',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($rollOfficer)
            ->post("/staff/elections/{$election->id}/voter-roll/versions/{$rollV2->id}/freeze", [
                'freeze_authority_reference' => 'SYN-COMELEC-FREEZE-V2',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->travelTo(CarbonImmutable::parse('2026-08-01 10:00:00', 'Asia/Manila')->utc());

        $this->actingAs($alphaAccount)
            ->post("/elections/{$election->id}/ballot/confirm", [
                'candidate_ids' => array_slice($candidateIds, 0, 15),
                'idempotency_key' => 'v1-gate01-disabled-check',
            ])
            ->assertForbidden();

        config()->set('acms.elections.synthetic_ballot_rehearsal_enabled', true);
        $election->forceFill(['is_synthetic_rehearsal' => true])->save();

        $this->actingAs($reyesAccount)
            ->post("/elections/{$election->id}/ballot/confirm", [
                'candidate_ids' => array_slice($candidateIds, 0, 15),
                'idempotency_key' => 'v1-reyes-removed-001',
            ])
            ->assertForbidden();

        $this->actingAs($alphaAccount)
            ->post("/elections/{$election->id}/ballot/confirm", [
                'candidate_ids' => $candidateIds,
                'idempotency_key' => 'v1-alpha-overvote-16',
            ])
            ->assertSessionHasErrors('candidate_ids');

        $this->assertSame(0, ElectionBallot::query()->where('election_id', $election->id)->count());

        $this->actingAs($alphaAccount)
            ->post("/elections/{$election->id}/ballot/confirm", [
                'candidate_ids' => array_slice($candidateIds, 0, 15),
                'idempotency_key' => 'v1-alpha-ballot-001',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($alphaAccount)
            ->post("/elections/{$election->id}/ballot/confirm", [
                'candidate_ids' => array_slice($candidateIds, 0, 15),
                'idempotency_key' => 'v1-alpha-ballot-001',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($alphaAccount)
            ->post("/elections/{$election->id}/ballot/confirm", [
                'candidate_ids' => array_slice($candidateIds, 0, 15),
                'idempotency_key' => 'v1-alpha-ballot-second-key',
            ])
            ->assertSessionHasErrors('ballot');

        $this->actingAs($santosAccount)
            ->post("/elections/{$election->id}/ballot/confirm", [
                'candidate_ids' => array_slice($candidateIds, 0, 15),
                'idempotency_key' => 'v1-santos-ballot-001',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(2, ElectionVoterParticipation::query()->where('election_id', $election->id)->count());
        $this->assertSame(2, ElectionBallot::query()->where('election_id', $election->id)->count());

        $this->actingAs($participationOfficer)
            ->get("/staff/elections/{$election->id}/participation")
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/elections/participation')
                ->where('summary.admittedDenominatorCount', 2)
                ->where('summary.confirmedParticipationsCount', 2)
                ->missing('positions'));

        $this->actingAs($countsOfficer)
            ->get("/staff/elections/{$election->id}/counts")
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/elections/counts')
                ->where('disclosure.countsSuppressed', true)
                ->where('tally', null));

        $this->actingAs($countsOfficer)
            ->get("/staff/elections/{$election->id}/counts/filing")
            ->assertForbidden();

        $this->actingAs($interimCountsOfficer)
            ->get("/staff/elections/{$election->id}/counts")
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/elections/counts')
                ->where('disclosure.countsSuppressed', true)
                ->where('tally', null));

        $election->forceFill([
            'interim_counts_authorized' => true,
            'interim_counts_authority_reference' => 'SYN-COMELEC-INTERIM-V1',
        ])->save();

        $this->actingAs($interimCountsOfficer)
            ->get("/staff/elections/{$election->id}/counts")
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/elections/counts')
                ->where('disclosure.isInterim', true)
                ->where('tally.acceptedBallotsCount', 2)
                ->missing('participants'));

        $this->travelTo(CarbonImmutable::parse('2026-08-01 18:00:00', 'Asia/Manila')->utc());

        $this->actingAs($countsOfficer)
            ->get("/staff/elections/{$election->id}/counts")
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/elections/counts')
                ->where('disclosure.isInterim', false)
                ->where('tally.acceptedBallotsCount', 2));

        $this->actingAs($certifier)
            ->post("/staff/elections/{$election->id}/certification/holds", [
                'hold_type' => ElectionCertificationHoldType::RecountPending->value,
                'title' => 'Synthetic recount verification hold',
                'summary' => 'Synthetic recount verification hold before certification.',
                'authority_reference' => 'SYN-COMELEC-HOLD-01',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $hold = ElectionCertificationHold::query()->where('election_id', $election->id)->firstOrFail();

        $this->actingAs($certifier)
            ->post("/staff/elections/{$election->id}/certification", [
                'authority_reference' => 'SYN-COMELEC-CERT-BLOCKED',
                'idempotency_key' => 'v1-cert-blocked-001',
            ])
            ->assertSessionHasErrors();

        $this->actingAs($certifier)
            ->post("/staff/elections/{$election->id}/certification/holds/{$hold->id}/resolve", [
                'adjudication_authority_reference' => 'SYN-COMELEC-HOLD-RES-01',
                'adjudication_disposition' => 'Verification confirmed aggregate counts match preserved ballots.',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($certifier)
            ->post("/staff/elections/{$election->id}/certification", [
                'authority_reference' => 'SYN-COMELEC-CERT-V1',
                'certification_notes' => 'Official synthetic certification v1.',
                'idempotency_key' => 'v1-cert-v1',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $certifiedV1 = CertifiedElectionResult::query()
            ->where('election_id', $election->id)
            ->where('version_number', 1)
            ->firstOrFail();

        $this->actingAs($certifier)
            ->get("/staff/elections/{$election->id}/certification/{$certifiedV1->id}/handoff")
            ->assertOk();

        $this->actingAs($certifier)
            ->post("/staff/elections/{$election->id}/certification/{$certifiedV1->id}/supersede", [
                'supersession_reason' => 'Recorded supplemental clerical certification note.',
                'supersession_authority_reference' => 'SYN-COMELEC-SUPERSEDE-V2',
                'authority_reference' => 'SYN-COMELEC-CERT-V2',
                'idempotency_key' => 'v1-cert-v2',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(2, CertifiedElectionResult::query()->where('election_id', $election->id)->count());

        $this->actingAs($archiveCustodian)
            ->get('/staff/elections/archives')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/elections/archives/index')
                ->where('summary.totalArchives', 3));

        $archive = LegacyElectionArchive::query()->orderBy('id')->firstOrFail();

        $this->actingAs($archiveCustodian)
            ->get("/staff/elections/archives/{$archive->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/elections/archives/show')
                ->where('ballotVaultSummary.custodyScope', 'restricted_ballot_vault')
                ->where('ballotVaultSummary.namedVoterRedacted', true)
                ->where('ballotVaultSummary.broadNamedBallotAccessEnabled', false));

        $this->actingAs($archiveCustodian)
            ->get("/staff/elections/archives/{$archive->id}/custody-dossier")
            ->assertOk();

        $this->assertSame(1, Election::query()->count());
        $this->assertSame(2, CertifiedElectionResult::query()->count());
    }

    public function test_integration_mutations_across_m4_standing_m5_identity_f3_correction_and_h5_media_reevaluate_p3_p4_p6_and_preserve_issued_bytes(): void
    {
        Mail::fake();
        Storage::fake('legacy_media');
        Storage::fake('historical_cogs_artifacts');
        Storage::fake('legacy_election_archives');
        Storage::fake('cogs_certificates');
        Storage::fake('pma_remittance_filings');
        Storage::fake('payment_proofs');

        $this->travelTo(CarbonImmutable::parse('2026-07-15 10:00:00', 'Asia/Manila')->utc());

        $this->artisan('acms:seed-synthetic-fixtures')->assertSuccessful();

        $rehearsalExit = Artisan::call('acms:rehearse-migration', [
            '--mode' => MigrationRehearsalMode::Clean->value,
            '--synthetic' => true,
            '--operator' => SyntheticFixtureSeeder::STAFF_RECONCILIATION_REVIEWER_EMAIL,
            '--election-custodian' => SyntheticFixtureSeeder::STAFF_ELECTION_ARCHIVE_CUSTODIAN_EMAIL,
            '--authorization-ref' => 'SYN-V1-MUT-01',
        ]);
        $this->assertSame(0, $rehearsalExit, Artisan::output());

        $alpha = Member::query()
            ->where('legacy_source_dataset', 'synthetic-legacy-rehearsal-v1')
            ->where('legacy_source_collection', 'users')
            ->where('legacy_source_record_ref', '101')
            ->firstOrFail();

        $fy2025 = FiscalYear::query()->where('starts_on', '2025-06-01')->firstOrFail();
        $reconciler = User::query()->where('email', SyntheticFixtureSeeder::STAFF_RECONCILIATION_REVIEWER_EMAIL)->firstOrFail();
        $prcVerifier = User::query()->where('email', SyntheticFixtureSeeder::STAFF_COGS_PRC_VERIFIER_EMAIL)->firstOrFail();
        $cogsAuthority = User::query()->where('email', SyntheticFixtureSeeder::STAFF_COGS_AUTHORITY_EMAIL)->firstOrFail();
        $batchIssuer = User::query()->where('email', SyntheticFixtureSeeder::STAFF_COGS_BATCH_ISSUER_EMAIL)->firstOrFail();
        $controlsStaff = User::query()->where('email', SyntheticFixtureSeeder::STAFF_PMA_RETURNED_CONTROLS_EMAIL)->firstOrFail();
        $membersAdmin = User::query()->where('email', SyntheticFixtureSeeder::STAFF_MEMBERS_EMAIL)->firstOrFail();
        $onBehalfStaff = User::query()->where('email', SyntheticFixtureSeeder::STAFF_PAYMENT_SUBMITTER_EMAIL)->firstOrFail();
        $paymentVerifier = User::query()->where('email', SyntheticFixtureSeeder::STAFF_PAYMENT_VERIFIER_EMAIL)->firstOrFail();
        $financeCorrector = User::query()->where('email', SyntheticFixtureSeeder::STAFF_FINANCE_CORRECTIONS_EMAIL)->firstOrFail();
        $accountsHelper = User::query()->where('email', SyntheticFixtureSeeder::STAFF_ACCOUNTS_HELPER_EMAIL)->firstOrFail();
        $rollOfficer = User::query()->where('email', SyntheticFixtureSeeder::STAFF_ELECTION_ROLL_OFFICER_EMAIL)->firstOrFail();

        $batch = LegacyImportBatch::query()
            ->where('dataset_id', 'synthetic-legacy-rehearsal-v1')
            ->latest('id')
            ->firstOrFail();

        $alphaDiscrepancies = LegacyReconciliationDiscrepancy::query()
            ->where('batch_id', $batch->id)
            ->whereIn('legacy_source_record_ref', ['101', '5001', '5002'])
            ->where('disposition_status', LegacyDiscrepancyDispositionStatus::Open->value)
            ->get();

        foreach ($alphaDiscrepancies as $discrepancy) {
            $this->actingAs($reconciler)
                ->post("/staff/migration/reconciliation/{$batch->id}/discrepancies/{$discrepancy->id}/dispositions", [
                    'classification' => LegacyDiscrepancyClassification::SourceGap->value,
                    'disposition_status' => LegacyDiscrepancyDispositionStatus::AcceptedSourceGap->value,
                    'rationale' => 'Synthetic V1 Q25 acceptance for mutation check.',
                    'external_authority_reference' => 'SYN-V1-MUT-Q25',
                ])
                ->assertRedirect()
                ->assertSessionHasNoErrors();
        }

        $convertedArrears = Obligation::query()
            ->where('member_id', $alpha->id)
            ->where('legacy_source_collection', 'user_payments')
            ->where('legacy_source_record_ref', '5002')
            ->firstOrFail();

        $this->actingAs($onBehalfStaff)
            ->post("/staff/finance/members/{$alpha->id}/payment-submissions", [
                'obligation_ids' => [$convertedArrears->id],
                'submitted_amount' => '2200.00',
                'transfer_date' => '2026-07-10',
                'proof_file' => UploadedFile::fake()->createWithContent(
                    'mut-alpha-arrears.pdf',
                    "%PDF-1.4\n%v1-mut-arrears\n%%EOF\n",
                ),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $arrearsSub = PaymentSubmission::query()->with('currentAttempt')->where('member_id', $alpha->id)->latest('id')->firstOrFail();

        $this->actingAs($paymentVerifier)
            ->post("/staff/finance/verifications/{$arrearsSub->id}/confirm", [
                'payment_review_attempt_id' => $arrearsSub->currentAttempt?->id,
                'allocations' => [
                    [
                        'obligation_id' => $convertedArrears->id,
                        'allocated_amount' => '2200.00',
                    ],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($prcVerifier)
            ->post("/staff/cogs/members/{$alpha->id}/prc-verifications", [
                'verification_status' => PrcLicenceVerificationStatus::Verified->value,
                'verified_expiry_date' => '2028-12-31',
                'verified_prc_number' => $alpha->prc_number,
                'evidence_source' => 'PRC Online Verification Registry',
                'external_evidence_reference' => 'SYN-V1-MUT-PRC-01',
                'fiscal_year_id' => $fy2025->id,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $evaluator = app(EvaluateCogsEligibility::class);
        $this->assertSame(
            CogsEligibilityOverallStatus::ClearedForEligibility,
            $evaluator->evaluate($alpha, $fy2025)->overallStatus,
        );

        $this->actingAs($controlsStaff)
            ->post('/staff/pma/returned-controls', [
                'control_number_literal' => 'PMA-V1-MUT-BASE-001',
                'return_source' => 'Synthetic PMA Return Batch',
                'return_source_reference' => 'SYN-V1-MUT-CTRL-01',
                'member_id' => $alpha->id,
                'fiscal_year_id' => $fy2025->id,
                'external_return_date' => '2026-07-12',
                'external_return_date_unknown' => false,
                'external_issuance_date' => '2026-07-12',
                'external_issuance_date_unknown' => false,
                'remittance_linkage_mode' => PmaReturnedControlLinkageMode::EvidencedNoRemittance->value,
                'no_remittance_reason' => PmaNoRemittanceReason::ExemptMembershipClassification->value,
                'no_remittance_evidence_source' => 'Synthetic V1 Evidence',
                'no_remittance_evidence_basis' => 'Baseline issuance before cross-workstream mutations.',
                'no_remittance_confirmed' => true,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $baseControl = ReturnedControlNumber::query()
            ->where('control_number_literal', 'PMA-V1-MUT-BASE-001')
            ->firstOrFail();

        $this->actingAs($cogsAuthority)
            ->post('/staff/cogs/certificates', [
                'returned_control_number_id' => $baseControl->id,
                'certificate_date' => '2026-07-15',
                'authorize_release' => true,
                'release_reason' => 'Initial baseline COGS issuance.',
                'release_authority_reference' => 'SYN-V1-MUT-REL-01',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $issuedCert = CogsCertificate::query()->where('member_id', $alpha->id)->firstOrFail();
        $preservedBytes = Storage::disk($issuedCert->artifact_disk)->get($issuedCert->artifact_storage_key);
        $this->assertNotNull($preservedBytes);
        $this->assertSame($issuedCert->artifact_sha256, hash('sha256', $preservedBytes));

        $reyes = Member::query()->where('pma_number', 'PMA-SYN-1002')->firstOrFail();
        $fy2025Dues = Obligation::factory()->create([
            'member_id' => $reyes->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy2025->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'assigned_at' => CarbonImmutable::parse('2026-07-02 09:00:00', 'Asia/Manila')->utc(),
        ]);
        $secondTargetObligation = Obligation::factory()->historicalBalance()->create([
            'member_id' => $reyes->id,
            'covered_period_label' => 'FY 2023-2024',
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'assigned_at' => CarbonImmutable::parse('2026-07-02 09:00:00', 'Asia/Manila')->utc(),
        ]);

        $this->actingAs($onBehalfStaff)
            ->post("/staff/finance/members/{$reyes->id}/payment-submissions", [
                'obligation_ids' => [$fy2025Dues->id],
                'submitted_amount' => '2900.00',
                'transfer_date' => '2026-07-03',
                'proof_file' => UploadedFile::fake()->createWithContent(
                    'reyes-f3-payment.pdf',
                    "%PDF-1.4\n%v1-reyes-f3\n%%EOF\n",
                ),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $reyesSub = PaymentSubmission::query()->with('currentAttempt')->where('member_id', $reyes->id)->latest('id')->firstOrFail();

        $this->actingAs($paymentVerifier)
            ->post("/staff/finance/verifications/{$reyesSub->id}/confirm", [
                'payment_review_attempt_id' => $reyesSub->currentAttempt?->id,
                'allocations' => [
                    [
                        'obligation_id' => $fy2025Dues->id,
                        'allocated_amount' => '2900.00',
                    ],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($prcVerifier)
            ->post("/staff/cogs/members/{$reyes->id}/prc-verifications", [
                'verification_status' => PrcLicenceVerificationStatus::Verified->value,
                'verified_expiry_date' => '2028-12-31',
                'verified_prc_number' => $reyes->prc_number,
                'evidence_source' => 'PRC Online Verification Registry',
                'external_evidence_reference' => 'SYN-V1-MUT-PRC-REYES',
                'fiscal_year_id' => $fy2025->id,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($financeCorrector)
            ->post("/staff/finance/verifications/{$reyesSub->id}/correct-allocation", [
                'source_obligation_id' => $fy2025Dues->id,
                'target_obligation_id' => $secondTargetObligation->id,
                'correction_disposition' => PaidAllocationCorrectionDisposition::ReallocateWrongYearObligation->value,
                'correction_scope' => PaidAllocationCorrectionScope::MemberAllocationError->value,
                'external_authority_reference' => 'SYN-V1-F3-CORR-01',
                'reason' => 'Reallocated confirmed payment from FY 2025-2026 to prior historical arrears.',
                'effective_date_local' => '2026-07-15',
                'expected_allocation_version' => 1,
                'idempotency_key' => 'v1-f3-corr-001',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $reyesEvalAfterF3 = $evaluator->evaluate($reyes, $fy2025);
        $this->assertSame(CogsEligibilityOverallStatus::NotEligible, $reyesEvalAfterF3->overallStatus);
        $this->assertSame(
            'unpaid_period_dues',
            $reyesEvalAfterF3->findingsByCode[CogsEligibilityCheckCode::PeriodDues->value]->reasonCode,
        );

        $disputedCandidate = LegacyIdentityCandidate::factory()->create([
            'legacy_source_dataset' => 'synthetic-legacy-rehearsal-v1',
            'legacy_source_collection' => 'users',
            'legacy_source_record_ref' => 'syn-v1-mut-m5',
            'first_name' => 'Sample',
            'middle_name' => 'A',
            'last_name' => 'Alpha',
            'pma_number' => 'SYN-PMA-M5-101',
            'prc_number' => 'SYN-PRC-M5-101',
            'recorded_classification' => 'Regular Member',
            'resolved_member_id' => null,
        ]);

        $this->actingAs($reconciler)
            ->post("/staff/migration/reconciliation/identities/{$disputedCandidate->id}/decisions", [
                'identity_classification' => MemberIdentityClassification::CompetingIdentifier->value,
                'decision_outcome' => MemberIdentityDecisionOutcome::AuthorizeNonconflictingMapping->value,
                'target_member_id' => $alpha->id,
                'corrected_prc_number' => '0099101',
                'rationale' => 'Authorized nonconflicting PRC correction mapping.',
                'evidence_reference' => 'SYN-V1-M5-MAP-01',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($reconciler)
            ->post("/staff/migration/reconciliation/identities/{$disputedCandidate->id}/decisions", [
                'identity_classification' => MemberIdentityClassification::CompetingIdentifier->value,
                'decision_outcome' => MemberIdentityDecisionOutcome::HoldExistingAccountMergeGate05->value,
                'rationale' => 'Dispute raised requiring second review and GATE-05 hold.',
                'evidence_reference' => 'SYN-V1-M5-HOLD-01',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($reconciler)
            ->post('/staff/migration/reconciliation/identities/merge-existing-accounts', [
                'primary_member_id' => $alpha->id,
                'secondary_member_id' => $reyes->id,
            ])
            ->assertForbidden();

        $mergeRequester = User::factory()->create(['email' => 'v1.merge.requester@synthetic.acms.test', 'member_id' => null]);
        $mergeRequester->grantPermission(Permission::RecordMigrationDispositions);
        $mergeRequester->grantPermission(Permission::ManageMembers);

        $this->actingAs($mergeRequester)
            ->post('/staff/migration/reconciliation/identities/merge-existing-accounts', [
                'primary_member_id' => $alpha->id,
                'secondary_member_id' => $reyes->id,
            ])
            ->assertSessionHasErrors('merge');

        $alphaEvalWhileDisputed = $evaluator->evaluate($alpha, $fy2025);
        $this->assertSame(CogsEligibilityOverallStatus::RequiresReview, $alphaEvalWhileDisputed->overallStatus);
        $this->assertSame(
            'disputed_member_identity',
            $alphaEvalWhileDisputed->findingsByCode[CogsEligibilityCheckCode::MemberStanding->value]->reasonCode,
        );

        $this->actingAs($controlsStaff)
            ->post('/staff/pma/returned-control-batches', [
                'batch_label' => 'SYN-V1-P6-BATCH-01',
                'return_source' => 'PMA National Synthetic Return Batch',
                'return_source_reference' => 'SYN-V1-P6-SRC-01',
                'source_format' => 'json',
                'export_payload' => json_encode([
                    'schema_version' => 'pma_returned_controls_export_v1',
                    'tabs' => [
                        [
                            'tab_name' => 'V1 Disputed Identity Check',
                            'rows' => [
                                [
                                    'row_number' => 2,
                                    'row_kind' => 'control_return',
                                    'control_number' => 'PMA-V1-P6-BLOCKED-001',
                                    'reported_member_name' => $alpha->fullName(),
                                    'reported_pma_number' => $alpha->pma_number,
                                    'fiscal_period' => $fy2025->label,
                                    'external_return_date' => '2026-07-15',
                                    'remittance_linkage_mode' => PmaReturnedControlLinkageMode::EvidencedNoRemittance->value,
                                    'no_remittance_reason' => PmaNoRemittanceReason::ExemptMembershipClassification->value,
                                    'no_remittance_evidence_source' => 'Synthetic V1 Batch Check',
                                    'no_remittance_evidence_basis' => 'Must be denied by P6 because M5 identity is disputed.',
                                    'no_remittance_confirmed' => true,
                                ],
                            ],
                        ],
                    ],
                ], JSON_THROW_ON_ERROR),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $p6Batch = ReturnedControlBatch::query()
            ->with('rows')
            ->where('batch_label', 'SYN-V1-P6-BATCH-01')
            ->firstOrFail();

        $p6RowId = $p6Batch->rows->firstOrFail()->id;

        $this->actingAs($batchIssuer)
            ->post("/staff/pma/returned-control-batches/{$p6Batch->id}/apply", [
                'selected_row_ids' => [$p6RowId],
                'idempotency_key' => 'v1-p6-disputed-apply-01',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(1, CogsCertificate::query()->where('member_id', $alpha->id)->count());

        $disputedCandidate->refresh();
        $pendingDecision = MemberIdentityDecision::query()->findOrFail($disputedCandidate->pending_review_decision_id);
        $secondReviewer = User::factory()->create(['email' => 'v1.m5.reviewer2@synthetic.acms.test', 'member_id' => null]);
        $secondReviewer->grantPermission(Permission::ViewMigrationReconciliation);
        $secondReviewer->grantPermission(Permission::RecordMigrationDispositions);

        $this->actingAs($secondReviewer)
            ->post("/staff/migration/reconciliation/identities/{$disputedCandidate->id}/decisions/{$pendingDecision->id}/review", [
                'review_outcome' => 'reject',
                'review_notes' => 'Reject competing merge dispute and keep approved nonconflicting PRC correction.',
                'review_authority_reference' => 'SYN-V1-M5-REV-01',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($mergeRequester)
            ->post("/staff/migration/reconciliation/identities/{$disputedCandidate->id}/apply")
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $alpha->refresh();
        $this->assertSame('0099101', $alpha->prc_number);

        $alphaEvalAfterPrcChange = $evaluator->evaluate($alpha, $fy2025);
        $this->assertSame(CogsEligibilityOverallStatus::RequiresReview, $alphaEvalAfterPrcChange->overallStatus);
        $this->assertSame(
            'prc_number_mismatch',
            $alphaEvalAfterPrcChange->findingsByCode[CogsEligibilityCheckCode::VerifiedPrcLicence->value]->reasonCode,
        );

        $this->actingAs($membersAdmin)
            ->patch("/staff/members/{$alpha->id}", [
                'first_name' => $alpha->first_name,
                'middle_name' => $alpha->middle_name,
                'last_name' => $alpha->last_name,
                'pma_number' => $alpha->pma_number,
                'prc_number' => $alpha->prc_number,
                'contact_email' => $alpha->contact_email,
                'phone' => $alpha->phone,
                'mailing_address' => $alpha->mailing_address,
                'birth_date' => $alpha->birth_date?->toDateString(),
                'field_of_practice' => $alpha->field_of_practice,
                'licence_expiry_date' => $alpha->licence_expiry_date?->toDateString(),
                'membership_classification_id' => $alpha->membership_classification_id,
                'designations' => $alpha->designations ?? [],
                'standing' => MemberStanding::Deceased->value,
                'external_approval_reference' => 'SYN-V1-M4-CLOSE-01',
                'change_reason' => 'Documented synthetic deceased closure.',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $alpha->refresh();
        $this->assertSame(MemberStanding::Deceased, $alpha->standing);

        $alphaEvalWhenDeceased = $evaluator->evaluate($alpha, $fy2025);
        $this->assertSame(CogsEligibilityOverallStatus::NotEligible, $alphaEvalWhenDeceased->overallStatus);
        $this->assertSame(
            'closed_deceased_standing',
            $alphaEvalWhenDeceased->findingsByCode[CogsEligibilityCheckCode::MemberStanding->value]->reasonCode,
        );

        $this->actingAs($accountsHelper)
            ->post("/staff/members/{$alpha->id}/assisted-account-access", [
                'purpose' => AccountVerificationPurpose::AccountActivation->value,
                'confirmed_member_id' => $alpha->id,
                'target_email' => 'alpha.closed@synthetic.acms.test',
                'channel_failure_reason' => AccountChannelFailureReason::MissingEmail->value,
                'verification_method' => AccountAssistedVerificationMethod::InPersonIdAndRosterMatch->value,
                'evidence_reference' => 'SYN-V1-ASSIST-CLOSED',
                'evidence_verified_at' => '2026-07-15 09:00:00',
            ])
            ->assertSessionHasErrors();

        $election = Election::factory()->create();
        $rollVersion = ElectionVoterRollVersion::factory()->create(['election_id' => $election->id]);

        $this->actingAs($rollOfficer)
            ->post("/staff/elections/{$election->id}/voter-roll/versions/{$rollVersion->id}/entries", [
                'entry_status' => ElectionVoterRollEntryStatus::Admitted->value,
                'admission_basis' => ElectionVoterRollAdmissionBasis::ApprovedRollList->value,
                'member_id' => $alpha->id,
                'source_reference' => 'SYN-V1-ROLL-CLOSED',
                'authority_reference' => 'SYN-V1-COMELEC-CLOSED',
                'contact_channel_status' => ElectionVoterContactChannelStatus::MemberVerified->value,
            ])
            ->assertSessionHasErrors('member_id');

        $this->assertSame($preservedBytes, Storage::disk($issuedCert->artifact_disk)->get($issuedCert->artifact_storage_key));

        $zeta = Member::query()
            ->where('legacy_source_dataset', 'synthetic-legacy-rehearsal-v1')
            ->where('legacy_source_collection', 'users')
            ->where('legacy_source_record_ref', '106')
            ->firstOrFail();

        $absentMedia = LegacyMediaArtifact::query()
            ->where('manifest_entry_key', 'proof-5003-absent-original')
            ->firstOrFail();
        $this->assertSame(LegacyMediaDisposition::AbsentOriginal, $absentMedia->disposition);

        $unrecoveredEval = $evaluator->evaluate($zeta, $fy2025);
        $this->assertNotSame(CogsEligibilityOverallStatus::ClearedForEligibility, $unrecoveredEval->overallStatus);
    }
}
