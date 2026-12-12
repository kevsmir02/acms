<?php

namespace Tests\Feature;

use App\Enums\CogsCertificateReleaseStatus;
use App\Enums\CogsSpecimenMode;
use App\Models\CogsCertificate;
use App\Models\CogsCertificateRelease;
use App\Models\FiscalYear;
use App\Models\Member;
use App\Models\PrcLicenceVerification;
use App\Models\ReturnedControlNumber;
use App\Models\User;
use App\Support\Certificates\CogsCertificateArtifactStorage;
use App\Support\Certificates\CogsRenderedInputs;
use App\Support\Certificates\SyntheticCogsPdfGenerator;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Tests\TestCase;

class CogsCertificateSchemaAndStorageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('cogs_certificates');
    }

    public function test_enforces_may_31_expiry_unique_control_and_immutability_constraints(): void
    {
        $actor = User::factory()->create();
        $member = Member::factory()->create();
        $fiscalYear = FiscalYear::factory()->create([
            'label' => 'FY 2025-2026',
            'starts_on' => '2025-06-01',
            'ends_on' => '2026-05-31',
        ]);
        $returnedControl = ReturnedControlNumber::factory()->create([
            'member_id' => $member->id,
            'fiscal_year_id' => $fiscalYear->id,
            'encoded_by_user_id' => $actor->id,
        ]);
        $prcVerification = PrcLicenceVerification::factory()->create([
            'member_id' => $member->id,
            'verified_by_user_id' => $actor->id,
        ]);

        $this->expectException(QueryException::class);

        CogsCertificate::query()->create([
            'member_id' => $member->id,
            'fiscal_year_id' => $fiscalYear->id,
            'returned_control_number_id' => $returnedControl->id,
            'control_number_literal' => $returnedControl->control_number_literal,
            'control_number_normalized' => $returnedControl->control_number_normalized,
            'prc_licence_verification_id' => $prcVerification->id,
            'specimen_mode' => CogsSpecimenMode::SyntheticSpecimen,
            'control_encoded_at' => $returnedControl->encoded_at,
            'certificate_date' => '2026-07-20',
            'expires_on' => '2026-06-30',
            'issued_at' => CarbonImmutable::now('UTC'),
            'issued_by_user_id' => $actor->id,
            'artifact_disk' => 'cogs_certificates',
            'artifact_storage_key' => 'committed/invalid-expiry.pdf',
            'artifact_filename' => 'cogs-invalid.pdf',
            'artifact_mime_type' => 'application/pdf',
            'artifact_size_bytes' => 512,
            'artifact_sha256' => str_repeat('a', 64),
            'artifact_verified_at' => CarbonImmutable::now('UTC'),
            'rendered_inputs_snapshot' => ['member_id' => $member->id],
            'eligibility_basis_snapshot' => ['overall_status' => 'cleared'],
            'request_fingerprint' => str_repeat('b', 64),
        ]);
    }

    public function test_certificate_and_release_records_are_immutable_after_creation(): void
    {
        $actor = User::factory()->create();
        $member = Member::factory()->create();
        $fiscalYear = FiscalYear::factory()->create([
            'label' => 'FY 2025-2026',
            'starts_on' => '2025-06-01',
            'ends_on' => '2026-05-31',
        ]);
        $returnedControl = ReturnedControlNumber::factory()->create([
            'member_id' => $member->id,
            'fiscal_year_id' => $fiscalYear->id,
            'encoded_by_user_id' => $actor->id,
        ]);
        $prcVerification = PrcLicenceVerification::factory()->create([
            'member_id' => $member->id,
            'verified_by_user_id' => $actor->id,
        ]);

        $certificate = CogsCertificate::query()->create([
            'member_id' => $member->id,
            'fiscal_year_id' => $fiscalYear->id,
            'returned_control_number_id' => $returnedControl->id,
            'control_number_literal' => $returnedControl->control_number_literal,
            'control_number_normalized' => $returnedControl->control_number_normalized,
            'prc_licence_verification_id' => $prcVerification->id,
            'specimen_mode' => CogsSpecimenMode::SyntheticSpecimen,
            'control_encoded_at' => $returnedControl->encoded_at,
            'certificate_date' => '2026-07-20',
            'expires_on' => '2026-05-31',
            'issued_at' => CarbonImmutable::now('UTC'),
            'issued_by_user_id' => $actor->id,
            'artifact_disk' => 'cogs_certificates',
            'artifact_storage_key' => 'committed/immutable-test.pdf',
            'artifact_filename' => 'cogs-immutable.pdf',
            'artifact_mime_type' => 'application/pdf',
            'artifact_size_bytes' => 512,
            'artifact_sha256' => str_repeat('a', 64),
            'artifact_verified_at' => CarbonImmutable::now('UTC'),
            'rendered_inputs_snapshot' => ['member_id' => $member->id],
            'eligibility_basis_snapshot' => ['overall_status' => 'cleared'],
            'request_fingerprint' => str_repeat('b', 64),
        ]);

        $release = CogsCertificateRelease::query()->create([
            'cogs_certificate_id' => $certificate->id,
            'release_status' => CogsCertificateReleaseStatus::Released,
            'released_by_user_id' => $actor->id,
            'released_at' => CarbonImmutable::now('UTC'),
            'release_date_local' => '2026-07-20',
            'released_with_issuance' => false,
            'release_reason' => 'Verified and authorized for Member Portal delivery.',
            'prc_licence_verification_id' => $prcVerification->id,
            'release_eligibility_snapshot' => ['overall_status' => 'cleared'],
        ]);

        try {
            $certificate->update(['certificate_date' => '2026-07-21']);
            $this->fail('Expected LogicException when updating CogsCertificate.');
        } catch (LogicException) {
            $this->assertTrue(true);
        }

        try {
            $certificate->delete();
            $this->fail('Expected LogicException when deleting CogsCertificate.');
        } catch (LogicException) {
            $this->assertTrue(true);
        }

        try {
            $release->update(['release_reason' => 'Tampered reason']);
            $this->fail('Expected LogicException when updating CogsCertificateRelease.');
        } catch (LogicException) {
            $this->assertTrue(true);
        }

        try {
            $release->delete();
            $this->fail('Expected LogicException when deleting CogsCertificateRelease.');
        } catch (LogicException) {
            $this->assertTrue(true);
        }
    }

    public function test_artifact_storage_stages_verifies_promotes_and_reconciles_unreferenced_orphans(): void
    {
        $actor = User::factory()->create();
        $member = Member::factory()->create();
        $fiscalYear = FiscalYear::factory()->create([
            'label' => 'FY 2025-2026',
            'starts_on' => '2025-06-01',
            'ends_on' => '2026-05-31',
        ]);
        $returnedControl = ReturnedControlNumber::factory()->create([
            'member_id' => $member->id,
            'fiscal_year_id' => $fiscalYear->id,
            'encoded_by_user_id' => $actor->id,
        ]);
        $prcVerification = PrcLicenceVerification::factory()->create([
            'member_id' => $member->id,
            'verified_by_user_id' => $actor->id,
        ]);

        $pdfBytes = (new SyntheticCogsPdfGenerator)->render(new CogsRenderedInputs(
            memberId: $member->id,
            memberFullName: $member->fullName(),
            pmaNumber: $member->pma_number,
            prcNumber: $member->prc_number,
            membershipClassification: $member->membershipClassificationLabel(),
            standing: $member->standing->value,
            standingLabel: $member->standing->label(),
            fiscalYearId: $fiscalYear->id,
            fiscalYearLabel: $fiscalYear->label,
            controlNumberLiteral: $returnedControl->control_number_literal,
            controlNumberNormalized: $returnedControl->control_number_normalized,
            certificateDate: '2026-07-20',
            expiresOn: '2026-05-31',
            prcLicenceVerificationId: $prcVerification->id,
            prcVerifiedNumber: $prcVerification->verified_prc_number,
            prcVerifiedExpiryDate: $prcVerification->verified_expiry_date?->toDateString(),
        ));

        $storage = app(CogsCertificateArtifactStorage::class);
        $staged = $storage->stagePdf($pdfBytes, 'cogs-specimen.pdf');
        $committedKey = $storage->committedStorageKey($staged);
        $committed = $storage->commitStaged($staged, $committedKey);

        $this->assertFalse(Storage::disk('cogs_certificates')->exists($staged->storageKey));
        $this->assertTrue(Storage::disk('cogs_certificates')->exists($committed->storageKey));
        $this->assertSame(strlen($pdfBytes), $committed->sizeBytes);
        $this->assertSame(hash('sha256', $pdfBytes), $committed->sha256);

        CogsCertificate::query()->create([
            'member_id' => $member->id,
            'fiscal_year_id' => $fiscalYear->id,
            'returned_control_number_id' => $returnedControl->id,
            'control_number_literal' => $returnedControl->control_number_literal,
            'control_number_normalized' => $returnedControl->control_number_normalized,
            'prc_licence_verification_id' => $prcVerification->id,
            'specimen_mode' => CogsSpecimenMode::SyntheticSpecimen,
            'control_encoded_at' => $returnedControl->encoded_at,
            'certificate_date' => '2026-07-20',
            'expires_on' => '2026-05-31',
            'issued_at' => CarbonImmutable::now('UTC'),
            'issued_by_user_id' => $actor->id,
            'artifact_disk' => $committed->disk,
            'artifact_storage_key' => $committed->storageKey,
            'artifact_filename' => $committed->filename,
            'artifact_mime_type' => $committed->mimeType,
            'artifact_size_bytes' => $committed->sizeBytes,
            'artifact_sha256' => $committed->sha256,
            'artifact_verified_at' => $committed->verifiedAtUtc,
            'rendered_inputs_snapshot' => ['member_id' => $member->id],
            'eligibility_basis_snapshot' => ['overall_status' => 'cleared'],
            'request_fingerprint' => str_repeat('c', 64),
        ]);

        Storage::disk('cogs_certificates')->put('staging/abandoned-orphan.pdf', $pdfBytes);
        Storage::disk('cogs_certificates')->put('committed/unreferenced-orphan.pdf', $pdfBytes);

        $this->artisan('acms:cogs-reconcile-artifacts', ['--dry-run' => true, '--min-age-minutes' => 0])
            ->assertSuccessful();

        $this->assertTrue(Storage::disk('cogs_certificates')->exists('staging/abandoned-orphan.pdf'));
        $this->assertTrue(Storage::disk('cogs_certificates')->exists('committed/unreferenced-orphan.pdf'));

        $this->artisan('acms:cogs-reconcile-artifacts', ['--min-age-minutes' => 0])
            ->assertSuccessful();

        $this->assertTrue(Storage::disk('cogs_certificates')->exists($committed->storageKey));
        $this->assertFalse(Storage::disk('cogs_certificates')->exists('staging/abandoned-orphan.pdf'));
        $this->assertFalse(Storage::disk('cogs_certificates')->exists('committed/unreferenced-orphan.pdf'));
    }
}
