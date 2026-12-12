<?php

namespace Tests\Feature;

use App\Actions\Certificates\IssueCogsCertificate;
use App\Actions\Certificates\RecordPrcLicenceVerification;
use App\Actions\Certificates\ReleaseCogsCertificate;
use App\Enums\CogsCertificateDispositionReasonCategory;
use App\Enums\CogsCertificateDispositionType;
use App\Enums\MemberStanding;
use App\Enums\ObligationKind;
use App\Enums\ObligationStatus;
use App\Enums\PaymentSubmissionStatus;
use App\Enums\Permission;
use App\Enums\PmaReturnedControlLinkageMode;
use App\Enums\PrcLicenceVerificationStatus;
use App\Enums\ReturnedControlStagingStatus;
use App\Models\CogsCertificate;
use App\Models\CogsCertificateDisposition;
use App\Models\CogsCertificateRelease;
use App\Models\ConfirmedPayment;
use App\Models\FeeSchedule;
use App\Models\FiscalYear;
use App\Models\Member;
use App\Models\Obligation;
use App\Models\PaymentAllocation;
use App\Models\PaymentReviewAttempt;
use App\Models\PaymentSubmission;
use App\Models\PaymentSubmissionObligation;
use App\Models\PmaRemittanceFiling;
use App\Models\ReturnedControlNumber;
use App\Models\User;
use App\Support\Certificates\CogsCertificateArtifactStorage;
use App\Support\Certificates\CogsCertificateStorageException;
use App\Support\Certificates\StoredCogsCertificateArtifact;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CogsCertificateCorrectionAndWithdrawalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('cogs_certificates');
    }

    public function test_synthetic_typo_correction_links_replacement_blocks_reuse_and_backdating_preserves_original_hash_and_keeps_redelivery_distinct(): void
    {
        [$authority, $member, $memberAccount, $fiscalYear, $filing] = $this->seedEligibleMember('Marco', 'Dizon', 'Reyez');

        $controlOne = $this->createStagedControl(
            $authority,
            $member,
            $fiscalYear,
            $filing,
            'PMA-CN-2026-P7-001',
            CarbonImmutable::parse('2026-07-10 02:00:00', 'UTC'),
        );

        $issuedOne = app(IssueCogsCertificate::class)->execute(
            actor: $authority,
            returnedControl: $controlOne,
            authorizeRelease: true,
            releaseReason: 'Initial synthetic release prior to typo discovery.',
            releaseAuthorityReference: 'SYN-REL-INIT-01',
        )->certificate;

        $issuedOne = $issuedOne->fresh();
        $originalSha256 = $issuedOne->artifact_sha256;
        $originalStorageKey = $issuedOne->artifact_storage_key;
        $originalRenderedSnapshot = $issuedOne->rendered_inputs_snapshot;
        $originalEligibilitySnapshot = $issuedOne->eligibility_basis_snapshot;

        $firstStaffDownload = $this->actingAs($authority)
            ->get(route('cogs-certificates.download', ['certificate' => $issuedOne->id]));
        $firstStaffDownload->assertOk();
        $v1BytesBeforeEdit = $firstStaffDownload->streamedContent();
        $this->assertSame($originalSha256, hash('sha256', $v1BytesBeforeEdit));
        $this->assertStringContainsString('Marco Dizon Reyez', $v1BytesBeforeEdit);

        $member->update(['last_name' => 'Reyes']);

        $redeliveredV1 = $this->actingAs($authority)
            ->get(route('cogs-certificates.download', ['certificate' => $issuedOne->id]));
        $redeliveredV1->assertOk();
        $redeliveredBytes = $redeliveredV1->streamedContent();
        $this->assertSame($originalSha256, hash('sha256', $redeliveredBytes));
        $this->assertSame($v1BytesBeforeEdit, $redeliveredBytes);
        $this->assertStringContainsString('Marco Dizon Reyez', $redeliveredBytes);
        $this->assertStringNotContainsString('Marco Dizon Reyes', $redeliveredBytes);

        $this->actingAs($authority)
            ->post(route('staff.cogs.certificates.replace', ['certificate' => $issuedOne->id]), [
                'returned_control_number_id' => $controlOne->id,
                'reason_category' => CogsCertificateDispositionReasonCategory::TypoOrMemberDetail->value,
                'disposition_reason' => 'Attempting to reuse original control number for typo correction.',
                'authority_reference' => 'SYN-CORR-REUSE-01',
                'evidence_summary' => 'Canonical member surname corrected from Reyez to Reyes.',
            ])
            ->assertSessionHasErrors('returned_control_number_id');

        $this->assertSame(1, CogsCertificate::query()->count());
        $this->assertSame(0, CogsCertificateDisposition::query()->count());

        $controlTwo = $this->createStagedControl(
            $authority,
            $member,
            $fiscalYear,
            $filing,
            'PMA-CN-2026-P7-002',
            CarbonImmutable::parse('2026-07-15 02:00:00', 'UTC'),
        );

        $this->actingAs($authority)
            ->post(route('staff.cogs.certificates.replace', ['certificate' => $issuedOne->id]), [
                'returned_control_number_id' => $controlTwo->id,
                'reason_category' => CogsCertificateDispositionReasonCategory::TypoOrMemberDetail->value,
                'disposition_reason' => 'Attempting to backdate replacement to original encoding date.',
                'authority_reference' => 'SYN-CORR-BACKDATE-01',
                'evidence_summary' => 'Canonical member surname corrected from Reyez to Reyes.',
                'certificate_date' => '2026-07-10',
            ])
            ->assertSessionHasErrors('certificate_date');

        $this->assertSame(1, CogsCertificate::query()->count());
        $this->assertSame(0, CogsCertificateDisposition::query()->count());

        $this->actingAs($authority)
            ->post(route('staff.cogs.certificates.replace', ['certificate' => $issuedOne->id]), [
                'returned_control_number_id' => $controlTwo->id,
                'reason_category' => CogsCertificateDispositionReasonCategory::TypoOrMemberDetail->value,
                'disposition_reason' => '',
                'authority_reference' => '',
                'evidence_summary' => '',
            ])
            ->assertSessionHasErrors(['disposition_reason', 'authority_reference', 'evidence_summary']);

        $this->assertSame(1, CogsCertificate::query()->count());
        $this->assertSame(0, CogsCertificateDisposition::query()->count());

        $replaceResponse = $this->actingAs($authority)
            ->post(route('staff.cogs.certificates.replace', ['certificate' => $issuedOne->id]), [
                'returned_control_number_id' => $controlTwo->id,
                'reason_category' => CogsCertificateDispositionReasonCategory::TypoOrMemberDetail->value,
                'disposition_reason' => 'Corrected synthetic surname typo from Reyez to Reyes on preserved COGS.',
                'authority_reference' => 'SYN-CORR-AUTH-2026-01',
                'evidence_summary' => 'Canonical Member profile surname verified and corrected before replacement reissue.',
                'authorize_release' => false,
                'idempotency_key' => 'p7-typo-replace-key-1',
            ]);

        $this->assertSame(2, CogsCertificate::query()->count());
        $this->assertSame(1, CogsCertificateDisposition::query()->count());

        $replacement = CogsCertificate::query()
            ->where('version_number', 2)
            ->firstOrFail();

        $replaceResponse->assertRedirect(route('staff.cogs.certificates.show', ['certificate' => $replacement->id]));

        $this->assertSame($issuedOne->id, $replacement->replaces_certificate_id);
        $this->assertSame($issuedOne->id, $replacement->lineage_root_certificate_id);
        $this->assertSame('PMA-CN-2026-P7-002', $replacement->control_number_literal);
        $this->assertSame('2026-07-15', $replacement->certificate_date->toDateString());
        $this->assertFalse($replacement->isReleased());
        $this->assertNotSame($originalSha256, $replacement->artifact_sha256);

        $freshOriginal = CogsCertificate::query()->findOrFail($issuedOne->id);
        $this->assertSame($originalSha256, $freshOriginal->artifact_sha256);
        $this->assertSame($originalStorageKey, $freshOriginal->artifact_storage_key);
        $this->assertSame($originalRenderedSnapshot, $freshOriginal->rendered_inputs_snapshot);
        $this->assertSame($originalEligibilitySnapshot, $freshOriginal->eligibility_basis_snapshot);

        $disposition = CogsCertificateDisposition::query()->firstOrFail();
        $this->assertSame($issuedOne->id, $disposition->cogs_certificate_id);
        $this->assertSame(CogsCertificateDispositionType::Replaced, $disposition->disposition_type);
        $this->assertSame($replacement->id, $disposition->replacement_certificate_id);
        $this->assertSame($originalSha256, $disposition->original_artifact_sha256);
        $this->assertSame('SYN-CORR-AUTH-2026-01', $disposition->authority_reference);
        $this->assertSame($authority->id, $disposition->recorded_by_user_id);

        $staffV1AfterReplace = $this->actingAs($authority)
            ->get(route('cogs-certificates.download', ['certificate' => $issuedOne->id]));
        $staffV1AfterReplace->assertOk();
        $this->assertSame($originalSha256, hash('sha256', $staffV1AfterReplace->streamedContent()));

        $staffV2Download = $this->actingAs($authority)
            ->get(route('cogs-certificates.download', ['certificate' => $replacement->id]));
        $staffV2Download->assertOk();
        $v2Bytes = $staffV2Download->streamedContent();
        $this->assertSame($replacement->artifact_sha256, hash('sha256', $v2Bytes));
        $this->assertStringContainsString('Marco Dizon Reyes', $v2Bytes);
        $this->assertStringContainsString('PMA-CN-2026-P7-002', $v2Bytes);
        $this->assertStringContainsString('SYNTHETIC SPECIMEN', $v2Bytes);
        $this->assertStringContainsString('Replacement Version v2', $v2Bytes);

        $this->actingAs($memberAccount)
            ->get(route('cogs-certificates.download', ['certificate' => $issuedOne->id]))
            ->assertForbidden();

        $this->actingAs($memberAccount)
            ->get(route('cogs-certificates.download', ['certificate' => $replacement->id]))
            ->assertForbidden();

        $this->actingAs($memberAccount)
            ->get(route('member.cogs-status.show', ['fiscal_year' => $fiscalYear->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('member/cogs-status')
                ->where('evaluation.certificateAvailability.isReleased', false)
                ->where('evaluation.certificateAvailability.downloadUrl', null)
                ->where('evaluation.certificateAvailability.versionNumber', 2));

        app(ReleaseCogsCertificate::class)->execute(
            actor: $authority,
            certificate: $replacement,
            releaseReason: 'Verified corrected replacement v2 for Member Portal release.',
            releaseAuthorityReference: 'SYN-REL-V2-01',
        );

        $this->actingAs($memberAccount)
            ->get(route('cogs-certificates.download', ['certificate' => $issuedOne->id]))
            ->assertForbidden();

        $memberV2Download = $this->actingAs($memberAccount)
            ->get(route('cogs-certificates.download', ['certificate' => $replacement->id]));
        $memberV2Download->assertOk();
        $this->assertSame($replacement->artifact_sha256, hash('sha256', $memberV2Download->streamedContent()));

        $this->actingAs($memberAccount)
            ->get(route('member.cogs-status.show', ['fiscal_year' => $fiscalYear->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('member/cogs-status')
                ->where('evaluation.certificateAvailability.isReleased', true)
                ->where('evaluation.certificateAvailability.controlNumberLiteral', 'PMA-CN-2026-P7-002')
                ->where('evaluation.certificateAvailability.versionNumber', 2));

        $this->actingAs($authority)
            ->get(route('staff.cogs.certificates.show', ['certificate' => $issuedOne->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('staff/cogs/certificates/show')
                ->where('certificate.versionNumber', 1)
                ->where('certificate.lifecycleStatus', 'replaced')
                ->where('certificate.disposition.authorityReference', 'SYN-CORR-AUTH-2026-01')
                ->where('certificate.disposition.replacementCertificateId', (string) $replacement->id)
                ->has('certificate.lineageHistory', 2)
                ->where('certificate.lineageHistory.0.id', (string) $issuedOne->id)
                ->where('certificate.lineageHistory.0.artifactSha256', $originalSha256)
                ->where('certificate.lineageHistory.1.id', (string) $replacement->id));

        $this->actingAs($authority)
            ->post(route('staff.cogs.certificates.replace', ['certificate' => $issuedOne->id]), [
                'returned_control_number_id' => $controlTwo->id,
                'reason_category' => CogsCertificateDispositionReasonCategory::TypoOrMemberDetail->value,
                'disposition_reason' => 'Corrected synthetic surname typo from Reyez to Reyes on preserved COGS.',
                'authority_reference' => 'SYN-CORR-AUTH-2026-01',
                'evidence_summary' => 'Canonical Member profile surname verified and corrected before replacement reissue.',
                'authorize_release' => false,
                'idempotency_key' => 'p7-typo-replace-key-1',
            ])
            ->assertRedirect(route('staff.cogs.certificates.show', ['certificate' => $replacement->id]));

        $this->assertSame(2, CogsCertificate::query()->count());
        $this->assertSame(1, CogsCertificateDisposition::query()->count());

        $controlThree = $this->createStagedControl(
            $authority,
            $member,
            $fiscalYear,
            $filing,
            'PMA-CN-2026-P7-003',
            CarbonImmutable::parse('2026-07-16 02:00:00', 'UTC'),
        );

        $this->actingAs($authority)
            ->post(route('staff.cogs.certificates.replace', ['certificate' => $issuedOne->id]), [
                'returned_control_number_id' => $controlThree->id,
                'reason_category' => CogsCertificateDispositionReasonCategory::TypoOrMemberDetail->value,
                'disposition_reason' => 'Second replacement attempt on already superseded v1.',
                'authority_reference' => 'SYN-CORR-DUP-02',
                'evidence_summary' => 'Should be rejected.',
            ])
            ->assertSessionHasErrors('disposition_reason');

        $this->actingAs($authority)
            ->post(route('staff.cogs.certificates.withdraw', ['certificate' => $issuedOne->id]), [
                'reason_category' => CogsCertificateDispositionReasonCategory::ErroneousIssuance->value,
                'disposition_reason' => 'Withdraw already superseded v1.',
                'authority_reference' => 'SYN-WD-DUP-02',
                'evidence_summary' => 'Should be rejected.',
            ])
            ->assertSessionHasErrors('disposition_reason');

        $this->artisan('acms:cogs-reconcile-artifacts', ['--min-age-minutes' => 0])
            ->assertSuccessful();

        $this->assertTrue(Storage::disk('cogs_certificates')->exists($issuedOne->artifact_storage_key));
        $this->assertTrue(Storage::disk('cogs_certificates')->exists($replacement->artifact_storage_key));
    }

    public function test_replacement_reuses_p4_eligibility_and_private_storage_failure_protections_with_zero_partial_state(): void
    {
        [$authority, $member, , $fiscalYear, $filing] = $this->seedEligibleMember('Marco', 'Dizon', 'Reyez');

        $controlOne = $this->createStagedControl(
            $authority,
            $member,
            $fiscalYear,
            $filing,
            'PMA-CN-2026-P7-201',
            CarbonImmutable::parse('2026-07-10 02:00:00', 'UTC'),
        );

        $issuedOne = app(IssueCogsCertificate::class)->execute(
            actor: $authority,
            returnedControl: $controlOne,
        )->certificate;

        $controlTwo = $this->createStagedControl(
            $authority,
            $member,
            $fiscalYear,
            $filing,
            'PMA-CN-2026-P7-202',
            CarbonImmutable::parse('2026-07-12 02:00:00', 'UTC'),
        );

        $this->app->instance(CogsCertificateArtifactStorage::class, new class extends CogsCertificateArtifactStorage
        {
            public function stagePdf(string $pdfBytes, string $filename): StoredCogsCertificateArtifact
            {
                throw new CogsCertificateStorageException('Simulated private storage outage on replacement.');
            }
        });

        $this->actingAs($authority)
            ->post(route('staff.cogs.certificates.replace', ['certificate' => $issuedOne->id]), [
                'returned_control_number_id' => $controlTwo->id,
                'reason_category' => CogsCertificateDispositionReasonCategory::TypoOrMemberDetail->value,
                'disposition_reason' => 'Replacement while private storage fails.',
                'authority_reference' => 'SYN-CORR-STOR-01',
                'evidence_summary' => 'Should fail cleanly without touching original.',
            ])
            ->assertSessionHasErrors('returned_control_number_id');

        $this->assertSame(1, CogsCertificate::query()->count());
        $this->assertSame(0, CogsCertificateDisposition::query()->count());
        $this->assertSame([$issuedOne->artifact_storage_key], Storage::disk('cogs_certificates')->allFiles());

        $this->app->instance(CogsCertificateArtifactStorage::class, new CogsCertificateArtifactStorage);

        $verifier = User::factory()->create();
        $verifier->grantPermission(Permission::VerifyPrcLicenceEvidence);

        app(RecordPrcLicenceVerification::class)->execute(
            actor: $verifier,
            member: $member,
            status: PrcLicenceVerificationStatus::Rejected,
            verifiedExpiryDate: null,
            verifiedPrcNumber: $member->prc_number,
            evidenceSource: 'PRC LERIS Online Verification',
            externalEvidenceReference: 'LERIS-REJ-P7-01',
            verificationNotes: 'Simulated PRC rejection before replacement.',
        );

        $this->actingAs($authority)
            ->post(route('staff.cogs.certificates.replace', ['certificate' => $issuedOne->id]), [
                'returned_control_number_id' => $controlTwo->id,
                'reason_category' => CogsCertificateDispositionReasonCategory::TypoOrMemberDetail->value,
                'disposition_reason' => 'Replacement attempted while PRC verification is rejected.',
                'authority_reference' => 'SYN-CORR-PRC-01',
                'evidence_summary' => 'Should be blocked by P4 eligibility check.',
            ])
            ->assertSessionHasErrors('returned_control_number_id');

        $this->assertSame(1, CogsCertificate::query()->count());
        $this->assertSame(0, CogsCertificateDisposition::query()->count());
        $this->assertSame([$issuedOne->artifact_storage_key], Storage::disk('cogs_certificates')->allFiles());
    }

    public function test_evidenced_withdrawal_preserves_original_artifact_and_blocks_member_access_release_and_reissue(): void
    {
        [$authority, $member, $memberAccount, $fiscalYear, $filing] = $this->seedEligibleMember('Elena', 'Cruz', 'Santos');

        $controlOne = $this->createStagedControl(
            $authority,
            $member,
            $fiscalYear,
            $filing,
            'PMA-CN-2026-P7-301',
            CarbonImmutable::parse('2026-07-10 02:00:00', 'UTC'),
        );

        $issuedOne = app(IssueCogsCertificate::class)->execute(
            actor: $authority,
            returnedControl: $controlOne,
            authorizeRelease: true,
            releaseReason: 'Released before withdrawal test.',
            releaseAuthorityReference: 'SYN-REL-WD-01',
        )->certificate;

        $originalSha256 = $issuedOne->artifact_sha256;

        $this->actingAs($memberAccount)
            ->get(route('cogs-certificates.download', ['certificate' => $issuedOne->id]))
            ->assertOk();

        $this->actingAs($authority)
            ->post(route('staff.cogs.certificates.withdraw', ['certificate' => $issuedOne->id]), [
                'reason_category' => CogsCertificateDispositionReasonCategory::ErroneousIssuance->value,
                'disposition_reason' => '',
                'authority_reference' => '',
                'evidence_summary' => '',
            ])
            ->assertSessionHasErrors(['disposition_reason', 'authority_reference', 'evidence_summary']);

        $this->assertSame(0, CogsCertificateDisposition::query()->count());

        $this->actingAs($authority)
            ->post(route('staff.cogs.certificates.withdraw', ['certificate' => $issuedOne->id]), [
                'reason_category' => CogsCertificateDispositionReasonCategory::ControlNumberRecalled->value,
                'disposition_reason' => 'PMA National recalled control number prior to official delivery.',
                'authority_reference' => 'SYN-WD-AUTH-2026-01',
                'evidence_summary' => 'PMA secretariat recall notice verified by issuing authority.',
                'idempotency_key' => 'p7-withdraw-key-1',
            ])
            ->assertRedirect(route('staff.cogs.certificates.show', ['certificate' => $issuedOne->id]));

        $this->assertSame(1, CogsCertificate::query()->count());
        $this->assertSame(1, CogsCertificateRelease::query()->count());
        $this->assertSame(1, CogsCertificateDisposition::query()->count());

        $disposition = CogsCertificateDisposition::query()->firstOrFail();
        $this->assertSame(CogsCertificateDispositionType::Withdrawn, $disposition->disposition_type);
        $this->assertNull($disposition->replacement_certificate_id);
        $this->assertSame($originalSha256, $disposition->original_artifact_sha256);
        $this->assertSame('SYN-WD-AUTH-2026-01', $disposition->authority_reference);

        $this->assertTrue(Storage::disk('cogs_certificates')->exists($issuedOne->artifact_storage_key));
        $staffArchivalDownload = $this->actingAs($authority)
            ->get(route('cogs-certificates.download', ['certificate' => $issuedOne->id]));
        $staffArchivalDownload->assertOk();
        $this->assertSame($originalSha256, hash('sha256', $staffArchivalDownload->streamedContent()));

        $this->actingAs($memberAccount)
            ->get(route('cogs-certificates.download', ['certificate' => $issuedOne->id]))
            ->assertForbidden();

        $this->actingAs($memberAccount)
            ->get(route('member.cogs-status.show', ['fiscal_year' => $fiscalYear->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('member/cogs-status')
                ->where('evaluation.certificateAvailability.isReleased', false)
                ->where('evaluation.certificateAvailability.downloadUrl', null)
                ->where('evaluation.certificateAvailability.statusLabel', 'Withdrawn — unavailable for download'));

        $this->actingAs($authority)
            ->post(route('staff.cogs.certificates.withdraw', ['certificate' => $issuedOne->id]), [
                'reason_category' => CogsCertificateDispositionReasonCategory::ControlNumberRecalled->value,
                'disposition_reason' => 'PMA National recalled control number prior to official delivery.',
                'authority_reference' => 'SYN-WD-AUTH-2026-01',
                'evidence_summary' => 'PMA secretariat recall notice verified by issuing authority.',
                'idempotency_key' => 'p7-withdraw-key-1',
            ])
            ->assertRedirect(route('staff.cogs.certificates.show', ['certificate' => $issuedOne->id]));

        $this->assertSame(1, CogsCertificateDisposition::query()->count());

        $controlTwo = $this->createStagedControl(
            $authority,
            $member,
            $fiscalYear,
            $filing,
            'PMA-CN-2026-P7-302',
            CarbonImmutable::parse('2026-07-12 02:00:00', 'UTC'),
        );

        $this->actingAs($authority)
            ->post(route('staff.cogs.certificates.replace', ['certificate' => $issuedOne->id]), [
                'returned_control_number_id' => $controlTwo->id,
                'reason_category' => CogsCertificateDispositionReasonCategory::TypoOrMemberDetail->value,
                'disposition_reason' => 'Attempt to replace already withdrawn certificate.',
                'authority_reference' => 'SYN-CORR-AFTER-WD',
                'evidence_summary' => 'Should be rejected.',
            ])
            ->assertSessionHasErrors('disposition_reason');

        $this->actingAs($authority)
            ->post(route('staff.cogs.certificates.store'), [
                'returned_control_number_id' => $controlTwo->id,
            ])
            ->assertSessionHasErrors('returned_control_number_id');

        $this->artisan('acms:cogs-reconcile-artifacts', ['--min-age-minutes' => 0])
            ->assertSuccessful();

        $this->assertTrue(Storage::disk('cogs_certificates')->exists($issuedOne->artifact_storage_key));
    }

    public function test_unreleased_superseded_or_withdrawn_certificate_cannot_be_released(): void
    {
        [$authority, $member, , $fiscalYear, $filing] = $this->seedEligibleMember('Elena', 'Cruz', 'Santos');

        $controlOne = $this->createStagedControl(
            $authority,
            $member,
            $fiscalYear,
            $filing,
            'PMA-CN-2026-P7-401',
            CarbonImmutable::parse('2026-07-10 02:00:00', 'UTC'),
        );

        $unreleasedCert = app(IssueCogsCertificate::class)->execute(
            actor: $authority,
            returnedControl: $controlOne,
            authorizeRelease: false,
        )->certificate;

        $this->actingAs($authority)
            ->post(route('staff.cogs.certificates.withdraw', ['certificate' => $unreleasedCert->id]), [
                'reason_category' => CogsCertificateDispositionReasonCategory::ErroneousIssuance->value,
                'disposition_reason' => 'Withdrawn prior to release.',
                'authority_reference' => 'SYN-WD-UNREL-01',
                'evidence_summary' => 'Issuer memo withdrawing unreleased draft.',
            ])
            ->assertRedirect(route('staff.cogs.certificates.show', ['certificate' => $unreleasedCert->id]));

        $this->actingAs($authority)
            ->post(route('staff.cogs.certificates.release', ['certificate' => $unreleasedCert->id]), [
                'release_reason' => 'Attempting to release a withdrawn certificate.',
            ])
            ->assertSessionHasErrors('release_reason');

        $this->assertSame(0, CogsCertificateRelease::query()->count());
    }

    public function test_refuses_replacement_and_withdrawal_without_explicit_permission_leaving_zero_side_effects(): void
    {
        [$authority, $member, $memberAccount, $fiscalYear, $filing] = $this->seedEligibleMember('Marco', 'Dizon', 'Reyez');

        $controlOne = $this->createStagedControl(
            $authority,
            $member,
            $fiscalYear,
            $filing,
            'PMA-CN-2026-P7-501',
            CarbonImmutable::parse('2026-07-10 02:00:00', 'UTC'),
        );
        $controlTwo = $this->createStagedControl(
            $authority,
            $member,
            $fiscalYear,
            $filing,
            'PMA-CN-2026-P7-502',
            CarbonImmutable::parse('2026-07-12 02:00:00', 'UTC'),
        );

        $issuedOne = app(IssueCogsCertificate::class)->execute(
            actor: $authority,
            returnedControl: $controlOne,
        )->certificate;

        $issuerOnly = User::factory()->create();
        $issuerOnly->grantPermission(Permission::ViewCogsCertificates);
        $issuerOnly->grantPermission(Permission::IssueCogsCertificates);

        $releaserOnly = User::factory()->create();
        $releaserOnly->grantPermission(Permission::ViewCogsCertificates);
        $releaserOnly->grantPermission(Permission::ReleaseCogsCertificates);

        $dispositionOnly = User::factory()->create();
        $dispositionOnly->grantPermission(Permission::ViewCogsCertificates);
        $dispositionOnly->grantPermission(Permission::RecordCogsCertificateDispositions);

        $dispositionAndIssueNoRelease = User::factory()->create();
        $dispositionAndIssueNoRelease->grantPermission(Permission::ViewCogsCertificates);
        $dispositionAndIssueNoRelease->grantPermission(Permission::IssueCogsCertificates);
        $dispositionAndIssueNoRelease->grantPermission(Permission::RecordCogsCertificateDispositions);

        $replacePayload = [
            'returned_control_number_id' => $controlTwo->id,
            'reason_category' => CogsCertificateDispositionReasonCategory::TypoOrMemberDetail->value,
            'disposition_reason' => 'Unauthorized replacement attempt.',
            'authority_reference' => 'SYN-UNAUTH-01',
            'evidence_summary' => 'Should be refused with 403.',
        ];

        $withdrawPayload = [
            'reason_category' => CogsCertificateDispositionReasonCategory::ErroneousIssuance->value,
            'disposition_reason' => 'Unauthorized withdrawal attempt.',
            'authority_reference' => 'SYN-UNAUTH-02',
            'evidence_summary' => 'Should be refused with 403.',
        ];

        foreach ([$memberAccount, $issuerOnly, $releaserOnly, $dispositionOnly] as $deniedActor) {
            $this->actingAs($deniedActor)
                ->post(route('staff.cogs.certificates.replace', ['certificate' => $issuedOne->id]), $replacePayload)
                ->assertForbidden();
        }

        $this->actingAs($dispositionAndIssueNoRelease)
            ->post(route('staff.cogs.certificates.replace', ['certificate' => $issuedOne->id]), [
                ...$replacePayload,
                'authorize_release' => true,
                'release_reason' => 'Unauthorized concurrent release attempt.',
            ])
            ->assertForbidden();

        foreach ([$memberAccount, $issuerOnly, $releaserOnly] as $deniedActor) {
            $this->actingAs($deniedActor)
                ->post(route('staff.cogs.certificates.withdraw', ['certificate' => $issuedOne->id]), $withdrawPayload)
                ->assertForbidden();
        }

        $this->assertSame(1, CogsCertificate::query()->count());
        $this->assertSame(0, CogsCertificateDisposition::query()->count());
        $this->assertSame(0, CogsCertificateRelease::query()->count());
        $this->assertSame([$issuedOne->artifact_storage_key], Storage::disk('cogs_certificates')->allFiles());
    }

    private function seedEligibleMember(string $firstName, string $middleName, string $lastName): array
    {
        $authority = User::factory()->create();
        $authority->grantPermission(Permission::ViewCogsCertificates);
        $authority->grantPermission(Permission::IssueCogsCertificates);
        $authority->grantPermission(Permission::ReleaseCogsCertificates);
        $authority->grantPermission(Permission::RecordCogsCertificateDispositions);
        $authority->grantPermission(Permission::VerifyPrcLicenceEvidence);
        $authority->grantPermission(Permission::ViewCogsEligibility);
        $authority->grantPermission(Permission::ViewReturnedControlNumbers);

        $member = Member::factory()->create([
            'first_name' => $firstName,
            'middle_name' => $middleName,
            'last_name' => $lastName,
            'standing' => MemberStanding::Active,
        ]);
        $memberAccount = User::factory()->create([
            'member_id' => $member->id,
        ]);

        $fiscalYear = FiscalYear::factory()->create([
            'label' => 'FY 2025-2026',
            'starts_on' => '2025-06-01',
            'ends_on' => '2026-05-31',
        ]);
        $schedule = FeeSchedule::factory()->create([
            'fiscal_year_id' => $fiscalYear->id,
            'membership_classification_id' => $member->membership_classification_id,
            'nominal_total' => '2900.00',
        ]);

        $obligation = Obligation::query()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fiscalYear->id,
            'fee_schedule_id' => $schedule->id,
            'assigned_by_user_id' => $authority->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'status' => ObligationStatus::Active,
            'assigned_at' => CarbonImmutable::now('UTC'),
            'assigned_date_unknown' => false,
        ]);

        $submission = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $authority->id,
            'submitted_amount' => '2900.00',
            'status' => PaymentSubmissionStatus::Confirmed,
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $submission->id,
            'obligation_id' => $obligation->id,
        ]);
        $attempt = PaymentReviewAttempt::factory()->approved()->create([
            'payment_submission_id' => $submission->id,
            'submitted_by_user_id' => $authority->id,
            'decided_by_user_id' => $authority->id,
            'submitted_amount' => '2900.00',
        ]);
        $confirmed = ConfirmedPayment::factory()->create([
            'payment_submission_id' => $submission->id,
            'payment_review_attempt_id' => $attempt->id,
            'member_id' => $member->id,
            'confirmed_amount' => '2900.00',
            'approved_by_user_id' => $authority->id,
        ]);
        PaymentAllocation::factory()->create([
            'confirmed_payment_id' => $confirmed->id,
            'obligation_id' => $obligation->id,
            'allocated_amount' => '2900.00',
        ]);

        app(RecordPrcLicenceVerification::class)->execute(
            actor: $authority,
            member: $member,
            status: PrcLicenceVerificationStatus::Verified,
            verifiedExpiryDate: '2029-12-31',
            verifiedPrcNumber: $member->prc_number,
            evidenceSource: 'PRC LERIS Online Verification',
            externalEvidenceReference: 'LERIS-SYN-P7-'.$member->id,
        );

        $filing = PmaRemittanceFiling::factory()->create([
            'recorded_by_user_id' => $authority->id,
        ]);

        return [$authority, $member, $memberAccount, $fiscalYear, $filing];
    }

    private function createStagedControl(
        User $actor,
        Member $member,
        FiscalYear $fiscalYear,
        PmaRemittanceFiling $filing,
        string $controlNumber,
        CarbonImmutable $encodedAt,
    ): ReturnedControlNumber {
        return ReturnedControlNumber::factory()->create([
            'control_number_literal' => $controlNumber,
            'control_number_normalized' => $controlNumber,
            'member_id' => $member->id,
            'fiscal_year_id' => $fiscalYear->id,
            'remittance_linkage_mode' => PmaReturnedControlLinkageMode::EvidencedRemittance,
            'pma_remittance_filing_id' => $filing->id,
            'staging_status' => ReturnedControlStagingStatus::StagedForReview,
            'hold_reasons' => [],
            'encoded_by_user_id' => $actor->id,
            'encoded_at' => $encodedAt,
        ]);
    }
}
