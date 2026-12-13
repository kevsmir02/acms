<?php

namespace Tests\Feature;

use App\Actions\Certificates\RecordPrcLicenceVerification;
use App\Enums\MemberStanding;
use App\Enums\ObligationKind;
use App\Enums\ObligationStatus;
use App\Enums\PaymentSubmissionStatus;
use App\Enums\Permission;
use App\Enums\PmaReturnedControlLinkageMode;
use App\Enums\PrcLicenceVerificationStatus;
use App\Enums\ReturnedControlStagingStatus;
use App\Models\CogsCertificate;
use App\Models\CogsCertificateRelease;
use App\Models\ConfirmedPayment;
use App\Models\FeeSchedule;
use App\Models\FiscalYear;
use App\Models\Member;
use App\Models\MembershipClassification;
use App\Models\Obligation;
use App\Models\PaymentAllocation;
use App\Models\PaymentReviewAttempt;
use App\Models\PaymentSubmission;
use App\Models\PaymentSubmissionObligation;
use App\Models\PmaRemittanceFiling;
use App\Models\PrcLicenceVerification;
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

class CogsCertificateIssuanceAndReleaseTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('cogs_certificates');
    }

    public function test_issuer_assigns_and_preserves_cogs_with_encoding_date_default_may_31_expiry_and_no_implicit_release(): void
    {
        [$issuer, $member, $memberUser, $fiscalYear, $returnedControl, $prcVerification] = $this->seedEligibleFixture(
            encodedAtUtc: CarbonImmutable::parse('2026-07-19 18:30:00', 'UTC'),
        );

        $response = $this->actingAs($issuer)->post(route('staff.cogs.certificates.store'), [
            'returned_control_number_id' => $returnedControl->id,
            'idempotency_key' => 'cogs-issue-key-001',
        ]);

        $certificate = CogsCertificate::query()->firstOrFail();

        $response->assertRedirect(route('staff.cogs.certificates.show', ['certificate' => $certificate->id]));

        $this->assertSame($member->id, $certificate->member_id);
        $this->assertSame($fiscalYear->id, $certificate->fiscal_year_id);
        $this->assertSame($returnedControl->id, $certificate->returned_control_number_id);
        $this->assertSame($returnedControl->control_number_literal, $certificate->control_number_literal);
        $this->assertSame($prcVerification->id, $certificate->prc_licence_verification_id);
        $this->assertSame('2026-07-20', $certificate->certificate_date->toDateString());
        $this->assertSame('2026-05-31', $certificate->expires_on->toDateString());
        $this->assertSame('2026-07-19T18:30:00+00:00', $certificate->control_encoded_at->utc()->toIso8601String());
        $this->assertNotSame(
            $certificate->control_encoded_at->toIso8601String(),
            $certificate->issued_at->toIso8601String(),
        );
        $this->assertSame(0, CogsCertificateRelease::query()->count());
        $this->assertFalse($certificate->isReleased());

        $this->assertTrue(Storage::disk('cogs_certificates')->exists($certificate->artifact_storage_key));
        $storedBytes = Storage::disk('cogs_certificates')->get($certificate->artifact_storage_key);
        $this->assertIsString($storedBytes);
        $this->assertTrue(str_starts_with($storedBytes, '%PDF-1.4'));
        $this->assertStringContainsString('SYNTHETIC SPECIMEN', $storedBytes);
        $this->assertSame($certificate->artifact_size_bytes, strlen($storedBytes));
        $this->assertSame($certificate->artifact_sha256, hash('sha256', $storedBytes));
        $this->assertSame('cleared', $certificate->eligibility_basis_snapshot['overall_status'] ?? null);
        $this->assertSame($member->fullName(), $certificate->rendered_inputs_snapshot['member_full_name'] ?? null);

        $this->actingAs($memberUser)
            ->get(route('cogs-certificates.download', ['certificate' => $certificate->id]))
            ->assertForbidden();

        $this->actingAs($memberUser)
            ->get(route('member.cogs-status.show', ['fiscal_year' => $fiscalYear->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('evaluation.certificateAvailability.isReleased', false)
                ->where('evaluation.certificateAvailability.downloadUrl', null)
                ->where('evaluation.certificateAvailability.statusLabel', 'Issued — awaiting release authorization')
            );

        $staffDownload = $this->actingAs($issuer)
            ->get(route('cogs-certificates.download', ['certificate' => $certificate->id]));
        $staffDownload->assertOk();
        $this->assertSame($storedBytes, $staffDownload->streamedContent());
    }

    public function test_dual_authorized_actor_can_issue_and_explicitly_release_in_same_interaction_with_distinct_evidence(): void
    {
        [$issuer, $member, $memberUser, $fiscalYear, $returnedControl, $prcVerification] = $this->seedEligibleFixture();
        $issuer->grantPermission(Permission::ReleaseCogsCertificates);

        $response = $this->actingAs($issuer)->post(route('staff.cogs.certificates.store'), [
            'returned_control_number_id' => $returnedControl->id,
            'authorize_release' => true,
            'release_reason' => 'Verified live eligibility and PRC licence; approved for immediate portal release.',
            'release_authority_reference' => 'SYN-ISSUER-AUTH-2026-01',
            'idempotency_key' => 'cogs-issue-release-same-001',
        ]);

        $certificate = CogsCertificate::query()->with('release')->firstOrFail();
        $response->assertRedirect(route('staff.cogs.certificates.show', ['certificate' => $certificate->id]));

        $release = $certificate->release;
        $this->assertNotNull($release);
        $this->assertTrue($certificate->isReleased());
        $this->assertTrue($release->released_with_issuance);
        $this->assertSame($issuer->id, $release->released_by_user_id);
        $this->assertSame('Verified live eligibility and PRC licence; approved for immediate portal release.', $release->release_reason);
        $this->assertSame('SYN-ISSUER-AUTH-2026-01', $release->release_authority_reference);
        $this->assertSame($prcVerification->id, $release->prc_licence_verification_id);

        $this->actingAs($memberUser)
            ->get(route('member.cogs-status.show', ['fiscal_year' => $fiscalYear->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('evaluation.certificateAvailability.isReleased', true)
                ->where(
                    'evaluation.certificateAvailability.downloadUrl',
                    route('cogs-certificates.download', ['certificate' => $certificate->id]),
                )
                ->where('evaluation.certificateAvailability.controlNumberLiteral', $certificate->control_number_literal)
                ->where('evaluation.certificateAvailability.expiresOn', '2026-05-31')
            );

        $memberDownload = $this->actingAs($memberUser)
            ->get(route('cogs-certificates.download', ['certificate' => $certificate->id]));
        $memberDownload->assertOk();
        $this->assertSame($certificate->artifact_sha256, hash('sha256', $memberDownload->streamedContent()));
    }

    public function test_issuer_without_release_permission_is_denied_when_attempting_same_interaction_or_separate_release(): void
    {
        [$issuer, $member, $memberUser, $fiscalYear, $returnedControl] = $this->seedEligibleFixture();

        $this->actingAs($issuer)
            ->post(route('staff.cogs.certificates.store'), [
                'returned_control_number_id' => $returnedControl->id,
                'authorize_release' => true,
                'release_reason' => 'Unauthorized attempt to self-release.',
                'idempotency_key' => 'cogs-unauthorized-self-release',
            ])
            ->assertForbidden();

        $this->assertSame(0, CogsCertificate::query()->count());
        $this->assertSame(0, CogsCertificateRelease::query()->count());
        $this->assertSame([], Storage::disk('cogs_certificates')->allFiles());

        $this->actingAs($issuer)
            ->post(route('staff.cogs.certificates.store'), [
                'returned_control_number_id' => $returnedControl->id,
                'idempotency_key' => 'cogs-issue-only-002',
            ])
            ->assertRedirect();

        $certificate = CogsCertificate::query()->firstOrFail();

        $this->actingAs($issuer)
            ->post(route('staff.cogs.certificates.release', ['certificate' => $certificate->id]), [
                'release_reason' => 'Unauthorized separate release attempt.',
                'idempotency_key' => 'cogs-unauth-release-002',
            ])
            ->assertForbidden();

        $this->assertSame(0, CogsCertificateRelease::query()->count());
        $this->assertFalse($certificate->fresh()->isReleased());
    }

    public function test_storage_failure_leaves_zero_database_records_and_zero_orphan_files(): void
    {
        [$issuer, , , , $returnedControl] = $this->seedEligibleFixture();

        $this->app->instance(CogsCertificateArtifactStorage::class, new class extends CogsCertificateArtifactStorage
        {
            public function stagePdf(string $pdfBytes, string $filename): StoredCogsCertificateArtifact
            {
                throw new CogsCertificateStorageException('Simulated private storage failure.');
            }
        });

        $response = $this->actingAs($issuer)
            ->from(route('staff.cogs.certificates.create'))
            ->post(route('staff.cogs.certificates.store'), [
                'returned_control_number_id' => $returnedControl->id,
                'idempotency_key' => 'cogs-storage-fail-001',
            ]);

        $response->assertRedirect(route('staff.cogs.certificates.create'));
        $response->assertSessionHasErrors('returned_control_number_id');
        $this->assertSame(0, CogsCertificate::query()->count());
        $this->assertSame(0, CogsCertificateRelease::query()->count());
        $this->assertSame([], Storage::disk('cogs_certificates')->allFiles());
    }

    public function test_stale_member_profile_edit_between_pdf_prep_and_commit_rolls_back_and_cleans_orphan_pdf(): void
    {
        [$issuer, $member, , , $returnedControl] = $this->seedEligibleFixture();

        $this->app->instance(CogsCertificateArtifactStorage::class, new class($member->id) extends CogsCertificateArtifactStorage
        {
            public function __construct(private readonly int $memberId) {}

            public function stagePdf(string $pdfBytes, string $filename): StoredCogsCertificateArtifact
            {
                $staged = parent::stagePdf($pdfBytes, $filename);

                Member::query()
                    ->whereKey($this->memberId)
                    ->update(['last_name' => 'EditedDuringPrep']);

                return $staged;
            }
        });

        $response = $this->actingAs($issuer)
            ->from(route('staff.cogs.certificates.create'))
            ->post(route('staff.cogs.certificates.store'), [
                'returned_control_number_id' => $returnedControl->id,
                'idempotency_key' => 'cogs-stale-profile-001',
            ]);

        $response->assertRedirect(route('staff.cogs.certificates.create'));
        $response->assertSessionHasErrors('returned_control_number_id');
        $this->assertSame(0, CogsCertificate::query()->count());
        $this->assertSame(0, CogsCertificateRelease::query()->count());
        $this->assertSame([], Storage::disk('cogs_certificates')->allFiles());
    }

    public function test_stale_prc_rejection_between_pdf_prep_and_commit_rolls_back_and_cleans_orphan_pdf(): void
    {
        [$issuer, $member, , , $returnedControl] = $this->seedEligibleFixture();

        $this->app->instance(CogsCertificateArtifactStorage::class, new class($issuer->id, $member->id) extends CogsCertificateArtifactStorage
        {
            public function __construct(
                private readonly int $actorId,
                private readonly int $memberId,
            ) {}

            public function stagePdf(string $pdfBytes, string $filename): StoredCogsCertificateArtifact
            {
                $staged = parent::stagePdf($pdfBytes, $filename);

                $actor = User::query()->findOrFail($this->actorId);
                $member = Member::query()->findOrFail($this->memberId);

                app(RecordPrcLicenceVerification::class)->execute(
                    actor: $actor,
                    member: $member,
                    status: PrcLicenceVerificationStatus::Rejected,
                    verifiedExpiryDate: null,
                    verifiedPrcNumber: $member->prc_number,
                    evidenceSource: 'PRC LERIS Recheck',
                    externalEvidenceReference: 'LERIS-REJECTED-MID-FLIGHT',
                );

                return $staged;
            }
        });

        $response = $this->actingAs($issuer)
            ->from(route('staff.cogs.certificates.create'))
            ->post(route('staff.cogs.certificates.store'), [
                'returned_control_number_id' => $returnedControl->id,
                'idempotency_key' => 'cogs-stale-prc-001',
            ]);

        $response->assertRedirect(route('staff.cogs.certificates.create'));
        $response->assertSessionHasErrors('returned_control_number_id');
        $this->assertSame(0, CogsCertificate::query()->count());
        $this->assertSame([], Storage::disk('cogs_certificates')->allFiles());
    }

    public function test_lost_response_idempotent_replay_returns_existing_issuance_and_byte_identical_pdf_without_reissuing(): void
    {
        [$issuer, , , , $returnedControl] = $this->seedEligibleFixture();

        $firstResponse = $this->actingAs($issuer)->post(route('staff.cogs.certificates.store'), [
            'returned_control_number_id' => $returnedControl->id,
            'idempotency_key' => 'cogs-replay-key-777',
        ]);

        $certificate = CogsCertificate::query()->firstOrFail();
        $firstResponse->assertRedirect(route('staff.cogs.certificates.show', ['certificate' => $certificate->id]));
        $originalSha = $certificate->artifact_sha256;
        $originalKey = $certificate->artifact_storage_key;

        $replayResponse = $this->actingAs($issuer)->post(route('staff.cogs.certificates.store'), [
            'returned_control_number_id' => $returnedControl->id,
            'idempotency_key' => 'cogs-replay-key-777',
        ]);

        $replayResponse->assertRedirect(route('staff.cogs.certificates.show', ['certificate' => $certificate->id]));
        $replayResponse->assertSessionHas('status');
        $this->assertSame(1, CogsCertificate::query()->count());
        $this->assertSame([$originalKey], Storage::disk('cogs_certificates')->allFiles());
        $this->assertSame($originalSha, CogsCertificate::query()->firstOrFail()->artifact_sha256);

        $issuer->grantPermission(Permission::ReleaseCogsCertificates);

        $this->actingAs($issuer)
            ->from(route('staff.cogs.certificates.create'))
            ->post(route('staff.cogs.certificates.store'), [
                'returned_control_number_id' => $returnedControl->id,
                'authorize_release' => true,
                'release_reason' => 'Different intent on same idempotency key.',
                'idempotency_key' => 'cogs-replay-key-777',
            ])
            ->assertRedirect(route('staff.cogs.certificates.create'))
            ->assertSessionHasErrors('idempotency_key');

        $this->assertSame(0, CogsCertificateRelease::query()->count());
    }

    public function test_separate_release_enforces_live_prc_preconditions_blocks_unauthorized_downloads_and_delivers_byte_identical_pdf_after_member_profile_edits(): void
    {
        [$issuer, $member, $memberUser, $fiscalYear, $returnedControl] = $this->seedEligibleFixture();

        $releaser = User::factory()->create(['email' => 'releaser.only@synthetic.acms.test']);
        $releaser->grantPermission(Permission::ViewCogsCertificates);
        $releaser->grantPermission(Permission::ReleaseCogsCertificates);

        $unauthorizedStaff = User::factory()->create(['email' => 'roster.only@synthetic.acms.test']);
        $unauthorizedStaff->grantPermission(Permission::BrowseRoster);
        $unauthorizedStaff->grantPermission(Permission::ViewCogsEligibility);

        $peerMember = Member::factory()->create(['first_name' => 'Peer', 'last_name' => 'Member']);
        $peerUser = User::factory()->forMember($peerMember)->create();
        $outsider = User::factory()->create();

        $this->actingAs($issuer)->post(route('staff.cogs.certificates.store'), [
            'returned_control_number_id' => $returnedControl->id,
            'idempotency_key' => 'cogs-separate-release-flow-01',
        ])->assertRedirect();

        $certificate = CogsCertificate::query()->firstOrFail();

        $this->actingAs($releaser)
            ->post(route('staff.cogs.certificates.store'), [
                'returned_control_number_id' => $returnedControl->id,
                'idempotency_key' => 'releaser-cannot-issue',
            ])
            ->assertForbidden();

        app(RecordPrcLicenceVerification::class)->execute(
            actor: $issuer,
            member: $member,
            status: PrcLicenceVerificationStatus::Verified,
            verifiedExpiryDate: '2020-01-01',
            verifiedPrcNumber: $member->prc_number,
            evidenceSource: 'PRC LERIS Update',
            externalEvidenceReference: 'LERIS-EXPIRED-AT-RELEASE',
        );

        $this->actingAs($releaser)
            ->from(route('staff.cogs.certificates.show', ['certificate' => $certificate->id]))
            ->post(route('staff.cogs.certificates.release', ['certificate' => $certificate->id]), [
                'release_reason' => 'Attempting release with expired PRC.',
                'idempotency_key' => 'cogs-release-denied-expired-prc',
            ])
            ->assertRedirect(route('staff.cogs.certificates.show', ['certificate' => $certificate->id]))
            ->assertSessionHasErrors('release_reason');

        $this->assertSame(0, CogsCertificateRelease::query()->count());

        $updatedPrc = app(RecordPrcLicenceVerification::class)->execute(
            actor: $issuer,
            member: $member,
            status: PrcLicenceVerificationStatus::Verified,
            verifiedExpiryDate: '2030-05-31',
            verifiedPrcNumber: $member->prc_number,
            evidenceSource: 'PRC LERIS Renewed',
            externalEvidenceReference: 'LERIS-RENEWED-FOR-RELEASE',
        )->verification;

        $this->actingAs($releaser)
            ->post(route('staff.cogs.certificates.release', ['certificate' => $certificate->id]), [
                'release_reason' => 'Verified renewed PRC licence before releasing preserved COGS.',
                'release_authority_reference' => 'SYN-REL-2026-09',
                'idempotency_key' => 'cogs-release-approved-01',
            ])
            ->assertRedirect(route('staff.cogs.certificates.show', ['certificate' => $certificate->id]));

        $release = CogsCertificateRelease::query()->firstOrFail();
        $this->assertFalse($release->released_with_issuance);
        $this->assertSame($releaser->id, $release->released_by_user_id);
        $this->assertSame($updatedPrc->id, $release->prc_licence_verification_id);

        $this->actingAs($peerUser)
            ->get(route('cogs-certificates.download', ['certificate' => $certificate->id]))
            ->assertForbidden();

        $this->actingAs($unauthorizedStaff)
            ->get(route('cogs-certificates.download', ['certificate' => $certificate->id]))
            ->assertForbidden();

        $this->actingAs($outsider)
            ->get(route('cogs-certificates.download', ['certificate' => $certificate->id]))
            ->assertForbidden();

        $initialDownload = $this->actingAs($memberUser)
            ->get(route('cogs-certificates.download', ['certificate' => $certificate->id]));
        $initialDownload->assertOk();
        $initialBytes = $initialDownload->streamedContent();
        $this->assertSame($certificate->artifact_sha256, hash('sha256', $initialBytes));
        $this->assertStringContainsString('Elena Cruz Santos', $initialBytes);

        $otherClassification = MembershipClassification::query()->create([
            'name' => 'Honorary Fellow Synthetic',
            'description' => 'Synthetic classification for post-issuance edit test.',
            'is_active' => true,
            'is_default' => false,
        ]);

        $member->update([
            'first_name' => 'ChangedName',
            'last_name' => 'AfterIssuance',
            'pma_number' => 'PMA-EDITED-9999',
            'prc_number' => '9999999',
            'membership_classification_id' => $otherClassification->id,
            'membership_classification' => $otherClassification->name,
        ]);

        $redeliveredMemberDownload = $this->actingAs($memberUser)
            ->get(route('cogs-certificates.download', ['certificate' => $certificate->id]));
        $redeliveredMemberDownload->assertOk();
        $redeliveredBytes = $redeliveredMemberDownload->streamedContent();

        $this->assertSame($initialBytes, $redeliveredBytes);
        $this->assertSame($certificate->artifact_sha256, hash('sha256', $redeliveredBytes));
        $this->assertStringContainsString('Elena Cruz Santos', $redeliveredBytes);
        $this->assertStringNotContainsString('ChangedName', $redeliveredBytes);
        $this->assertStringNotContainsString('PMA-EDITED-9999', $redeliveredBytes);

        $redeliveredStaffDownload = $this->actingAs($releaser)
            ->get(route('cogs-certificates.download', ['certificate' => $certificate->id]));
        $redeliveredStaffDownload->assertOk();
        $this->assertSame($initialBytes, $redeliveredStaffDownload->streamedContent());
    }

    public function test_held_returned_control_or_ineligible_member_cannot_be_issued(): void
    {
        [$issuer, $member, , $fiscalYear] = $this->seedEligibleFixture();

        $heldControl = ReturnedControlNumber::factory()->held()->create([
            'member_id' => $member->id,
            'fiscal_year_id' => $fiscalYear->id,
            'encoded_by_user_id' => $issuer->id,
        ]);

        $this->actingAs($issuer)
            ->from(route('staff.cogs.certificates.create'))
            ->post(route('staff.cogs.certificates.store'), [
                'returned_control_number_id' => $heldControl->id,
                'idempotency_key' => 'cogs-held-denied',
            ])
            ->assertRedirect(route('staff.cogs.certificates.create'))
            ->assertSessionHasErrors('returned_control_number_id');

        $this->assertSame(0, CogsCertificate::query()->count());
        $this->assertSame([], Storage::disk('cogs_certificates')->allFiles());
    }

    public function test_issuing_with_release_on_later_date_sets_release_date_local_to_actual_manila_release_date_not_encoding_date(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-07-25 10:30:00', 'Asia/Manila')->utc());

        try {
            [$issuer, , , , $returnedControl] = $this->seedEligibleFixture(
                encodedAtUtc: CarbonImmutable::parse('2026-07-19 18:30:00', 'UTC'),
            );
            $issuer->grantPermission(Permission::ReleaseCogsCertificates);

            $this->actingAs($issuer)
                ->post(route('staff.cogs.certificates.store'), [
                    'returned_control_number_id' => $returnedControl->id,
                    'authorize_release' => true,
                    'release_reason' => 'Released five days after control encoding.',
                    'release_authority_reference' => 'SYN-REL-LATER-DATE-01',
                    'idempotency_key' => 'cogs-issue-release-later-date-01',
                ])
                ->assertRedirect()
                ->assertSessionHasNoErrors();

            $certificate = CogsCertificate::query()->with('release')->firstOrFail();

            $this->assertSame('2026-07-20', $certificate->certificate_date->toDateString());
            $this->assertNotNull($certificate->release);
            $this->assertSame('2026-07-25', $certificate->release->release_date_local->toDateString());
        } finally {
            $this->travelBack();
        }
    }

    public function test_initial_issuance_rejects_backdated_certificate_date_earlier_than_control_encoding_date_with_zero_rows_and_pdfs(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-07-25 10:30:00', 'Asia/Manila')->utc());

        try {
            [$issuer, , , , $returnedControl] = $this->seedEligibleFixture(
                encodedAtUtc: CarbonImmutable::parse('2026-07-19 18:30:00', 'UTC'),
            );
            $issuer->grantPermission(Permission::ReleaseCogsCertificates);

            $this->actingAs($issuer)
                ->postJson(route('staff.cogs.certificates.store'), [
                    'returned_control_number_id' => $returnedControl->id,
                    'certificate_date' => '2026-07-19',
                    'authorize_release' => true,
                    'release_reason' => 'Attempted backdated initial issuance.',
                    'release_authority_reference' => 'SYN-BACKDATE-INITIAL-01',
                    'idempotency_key' => 'cogs-initial-backdate-blocked-01',
                ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('certificate_date');

            $this->assertSame(0, CogsCertificate::query()->count());
            $this->assertSame(0, CogsCertificateRelease::query()->count());
            $this->assertSame([], Storage::disk('cogs_certificates')->allFiles());
        } finally {
            $this->travelBack();
        }
    }

    public function test_download_endpoint_returns_403_for_unauthorized_actors_and_non_staff_members_on_nonexistent_ids_while_authorized_staff_receive_404(): void
    {
        [$issuer, , $memberUser] = $this->seedEligibleFixture();

        $unauthorizedStaff = User::factory()->create(['email' => 'unauth.cogs.dl@synthetic.acms.test']);
        $unauthorizedStaff->grantPermission(Permission::BrowseRoster);
        $unauthorizedStaff->grantPermission(Permission::ViewCogsEligibility);

        $outsider = User::factory()->create(['email' => 'outsider.cogs.dl@synthetic.acms.test']);

        $nonexistentUrl = route('cogs-certificates.download', ['certificate' => 999999]);

        foreach ([$unauthorizedStaff, $outsider, $memberUser] as $actor) {
            $this->actingAs($actor)->get($nonexistentUrl)->assertForbidden();
        }

        $this->actingAs($issuer)->get($nonexistentUrl)->assertNotFound();
    }

    /**
     * @return array{0: User, 1: Member, 2: User, 3: FiscalYear, 4: ReturnedControlNumber, 5: PrcLicenceVerification}
     */
    private function seedEligibleFixture(?CarbonImmutable $encodedAtUtc = null): array
    {
        $issuer = User::factory()->create(['email' => 'issuer.test@synthetic.acms.test']);
        $issuer->grantPermission(Permission::ViewCogsCertificates);
        $issuer->grantPermission(Permission::IssueCogsCertificates);
        $issuer->grantPermission(Permission::ViewCogsEligibility);
        $issuer->grantPermission(Permission::ViewReturnedControlNumbers);

        $fiscalYear = FiscalYear::factory()->create([
            'label' => 'FY 2025-2026',
            'starts_on' => '2025-06-01',
            'ends_on' => '2026-05-31',
        ]);

        $member = Member::factory()->create([
            'first_name' => 'Elena',
            'middle_name' => 'Cruz',
            'last_name' => 'Santos',
            'pma_number' => 'PMA-SYN-1001',
            'prc_number' => '0091001',
            'standing' => MemberStanding::Active,
            'licence_expiry_date' => '2028-04-12',
        ]);
        $memberUser = User::factory()->forMember($member)->create();

        $schedule = FeeSchedule::factory()->create([
            'fiscal_year_id' => $fiscalYear->id,
            'name' => 'Annual Dues FY 2025-2026',
            'nominal_total' => '2900.00',
        ]);

        $obligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fiscalYear->id,
            'fee_schedule_id' => $schedule->id,
            'assigned_by_user_id' => $issuer->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'status' => ObligationStatus::Active,
        ]);

        $submission = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $issuer->id,
            'submitted_amount' => '2900.00',
            'status' => PaymentSubmissionStatus::Confirmed,
        ]);

        PaymentSubmissionObligation::create([
            'payment_submission_id' => $submission->id,
            'obligation_id' => $obligation->id,
        ]);

        $attempt = PaymentReviewAttempt::factory()->approved()->create([
            'payment_submission_id' => $submission->id,
            'submitted_by_user_id' => $issuer->id,
            'decided_by_user_id' => $issuer->id,
            'submitted_amount' => '2900.00',
        ]);

        $confirmedPayment = ConfirmedPayment::factory()->create([
            'payment_submission_id' => $submission->id,
            'payment_review_attempt_id' => $attempt->id,
            'member_id' => $member->id,
            'confirmed_amount' => '2900.00',
            'approved_by_user_id' => $issuer->id,
        ]);

        PaymentAllocation::factory()->create([
            'confirmed_payment_id' => $confirmedPayment->id,
            'obligation_id' => $obligation->id,
            'allocated_amount' => '2900.00',
        ]);

        $prcVerification = app(RecordPrcLicenceVerification::class)->execute(
            actor: $issuer,
            member: $member,
            status: PrcLicenceVerificationStatus::Verified,
            verifiedExpiryDate: '2029-05-31',
            verifiedPrcNumber: '0091001',
            evidenceSource: 'PRC LERIS Online Verification',
            externalEvidenceReference: 'LERIS-SYN-P4-1001',
        )->verification;

        $filing = PmaRemittanceFiling::factory()->create([
            'recorded_by_user_id' => $issuer->id,
        ]);

        $returnedControl = ReturnedControlNumber::factory()->create([
            'control_number_literal' => 'PMA-CN-2026-1001',
            'control_number_normalized' => 'PMA-CN-2026-1001',
            'member_id' => $member->id,
            'fiscal_year_id' => $fiscalYear->id,
            'remittance_linkage_mode' => PmaReturnedControlLinkageMode::EvidencedRemittance,
            'pma_remittance_filing_id' => $filing->id,
            'staging_status' => ReturnedControlStagingStatus::StagedForReview,
            'hold_reasons' => [],
            'encoded_by_user_id' => $issuer->id,
            'encoded_at' => $encodedAtUtc ?? CarbonImmutable::now('UTC')->subMinutes(30),
        ]);

        return [$issuer, $member, $memberUser, $fiscalYear, $returnedControl, $prcVerification];
    }
}
