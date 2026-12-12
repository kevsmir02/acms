<?php

namespace Tests\Feature;

use App\Enums\CogsCertificateDispositionReasonCategory;
use App\Enums\CogsCertificateDispositionType;
use App\Enums\CogsSpecimenMode;
use App\Models\CogsCertificate;
use App\Models\CogsCertificateDisposition;
use App\Models\FiscalYear;
use App\Models\Member;
use App\Models\PrcLicenceVerification;
use App\Models\ReturnedControlNumber;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

class CogsCertificateDispositionSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_enforces_certificate_lineage_versioning_and_blocked_control_reuse_constraints(): void
    {
        $actor = User::factory()->create();
        $member = Member::factory()->create();
        $fiscalYear = FiscalYear::factory()->create([
            'label' => 'FY 2025-2026',
            'starts_on' => '2025-06-01',
            'ends_on' => '2026-05-31',
        ]);
        $prcVerification = PrcLicenceVerification::factory()->create([
            'member_id' => $member->id,
            'verified_by_user_id' => $actor->id,
        ]);

        $controlOne = ReturnedControlNumber::factory()->create([
            'control_number_literal' => 'PMA-CN-2026-P7-001',
            'control_number_normalized' => 'PMA-CN-2026-P7-001',
            'member_id' => $member->id,
            'fiscal_year_id' => $fiscalYear->id,
            'encoded_by_user_id' => $actor->id,
        ]);
        $controlTwo = ReturnedControlNumber::factory()->create([
            'control_number_literal' => 'PMA-CN-2026-P7-002',
            'control_number_normalized' => 'PMA-CN-2026-P7-002',
            'member_id' => $member->id,
            'fiscal_year_id' => $fiscalYear->id,
            'encoded_by_user_id' => $actor->id,
        ]);
        $controlThree = ReturnedControlNumber::factory()->create([
            'control_number_literal' => 'PMA-CN-2026-P7-003',
            'control_number_normalized' => 'PMA-CN-2026-P7-003',
            'member_id' => $member->id,
            'fiscal_year_id' => $fiscalYear->id,
            'encoded_by_user_id' => $actor->id,
        ]);

        $original = $this->createCertificateRow($actor, $member, $fiscalYear, $controlOne, $prcVerification, [
            'version_number' => 1,
            'replaces_certificate_id' => null,
            'lineage_root_certificate_id' => null,
        ]);

        $this->assertSame(1, $original->version_number);
        $this->assertNull($original->replaces_certificate_id);
        $this->assertNull($original->lineage_root_certificate_id);

        $this->assertConstraintViolation(
            fn () => $this->createCertificateRow($actor, $member, $fiscalYear, $controlTwo, $prcVerification, [
                'version_number' => 1,
                'replaces_certificate_id' => null,
                'lineage_root_certificate_id' => null,
            ]),
            'Expected QueryException for duplicate version_number 1 on same member and fiscal year.',
        );

        $this->assertConstraintViolation(
            fn () => $this->createCertificateRow($actor, $member, $fiscalYear, $controlTwo, $prcVerification, [
                'version_number' => 2,
                'replaces_certificate_id' => null,
                'lineage_root_certificate_id' => null,
            ]),
            'Expected QueryException when version_number > 1 omits lineage links.',
        );

        $this->assertConstraintViolation(
            fn () => $this->createCertificateRow($actor, $member, $fiscalYear, $controlOne, $prcVerification, [
                'version_number' => 2,
                'replaces_certificate_id' => $original->id,
                'lineage_root_certificate_id' => $original->id,
            ]),
            'Expected QueryException when replacement reuses original returned control number.',
        );

        $replacement = $this->createCertificateRow($actor, $member, $fiscalYear, $controlTwo, $prcVerification, [
            'version_number' => 2,
            'replaces_certificate_id' => $original->id,
            'lineage_root_certificate_id' => $original->id,
        ]);

        $this->assertSame(2, $replacement->version_number);
        $this->assertSame($original->id, $replacement->replaces_certificate_id);
        $this->assertSame($original->id, $replacement->lineage_root_certificate_id);

        $this->assertConstraintViolation(
            fn () => $this->createCertificateRow($actor, $member, $fiscalYear, $controlThree, $prcVerification, [
                'version_number' => 3,
                'replaces_certificate_id' => $original->id,
                'lineage_root_certificate_id' => $original->id,
            ]),
            'Expected QueryException for branching replacement pointing to already replaced certificate.',
        );
    }

    public function test_enforces_disposition_constraints_and_strict_immutability(): void
    {
        $actor = User::factory()->create();
        $member = Member::factory()->create();
        $fiscalYear = FiscalYear::factory()->create([
            'label' => 'FY 2025-2026',
            'starts_on' => '2025-06-01',
            'ends_on' => '2026-05-31',
        ]);
        $prcVerification = PrcLicenceVerification::factory()->create([
            'member_id' => $member->id,
            'verified_by_user_id' => $actor->id,
        ]);

        $controlOne = ReturnedControlNumber::factory()->create([
            'control_number_literal' => 'PMA-CN-2026-P7-101',
            'control_number_normalized' => 'PMA-CN-2026-P7-101',
            'member_id' => $member->id,
            'fiscal_year_id' => $fiscalYear->id,
            'encoded_by_user_id' => $actor->id,
        ]);
        $controlTwo = ReturnedControlNumber::factory()->create([
            'control_number_literal' => 'PMA-CN-2026-P7-102',
            'control_number_normalized' => 'PMA-CN-2026-P7-102',
            'member_id' => $member->id,
            'fiscal_year_id' => $fiscalYear->id,
            'encoded_by_user_id' => $actor->id,
        ]);

        $original = $this->createCertificateRow($actor, $member, $fiscalYear, $controlOne, $prcVerification);
        $replacement = $this->createCertificateRow($actor, $member, $fiscalYear, $controlTwo, $prcVerification, [
            'version_number' => 2,
            'replaces_certificate_id' => $original->id,
            'lineage_root_certificate_id' => $original->id,
        ]);

        $this->assertConstraintViolation(
            fn () => CogsCertificateDisposition::query()->create([
                'cogs_certificate_id' => $original->id,
                'disposition_type' => CogsCertificateDispositionType::Replaced,
                'replacement_certificate_id' => null,
                'reason_category' => CogsCertificateDispositionReasonCategory::TypoOrMemberDetail,
                'disposition_reason' => 'Corrected spelling typo.',
                'authority_reference' => 'SYN-AUTH-01',
                'evidence_summary' => 'Verified spelling fix.',
                'recorded_by_user_id' => $actor->id,
                'recorded_at' => CarbonImmutable::now('UTC'),
                'original_artifact_sha256' => $original->artifact_sha256,
                'request_fingerprint' => str_repeat('1', 64),
            ]),
            'Expected QueryException when replaced disposition omits replacement_certificate_id.',
        );

        $this->assertConstraintViolation(
            fn () => CogsCertificateDisposition::query()->create([
                'cogs_certificate_id' => $original->id,
                'disposition_type' => CogsCertificateDispositionType::Withdrawn,
                'replacement_certificate_id' => $replacement->id,
                'reason_category' => CogsCertificateDispositionReasonCategory::ErroneousIssuance,
                'disposition_reason' => 'Withdrawn due to error.',
                'authority_reference' => 'SYN-AUTH-02',
                'evidence_summary' => 'Issuer memo.',
                'recorded_by_user_id' => $actor->id,
                'recorded_at' => CarbonImmutable::now('UTC'),
                'original_artifact_sha256' => $original->artifact_sha256,
                'request_fingerprint' => str_repeat('2', 64),
            ]),
            'Expected QueryException when withdrawn disposition sets replacement_certificate_id.',
        );

        $this->assertConstraintViolation(
            fn () => CogsCertificateDisposition::query()->create([
                'cogs_certificate_id' => $original->id,
                'disposition_type' => CogsCertificateDispositionType::Replaced,
                'replacement_certificate_id' => $replacement->id,
                'reason_category' => CogsCertificateDispositionReasonCategory::TypoOrMemberDetail,
                'disposition_reason' => 'Corrected spelling typo.',
                'authority_reference' => '   ',
                'evidence_summary' => 'Verified spelling fix.',
                'recorded_by_user_id' => $actor->id,
                'recorded_at' => CarbonImmutable::now('UTC'),
                'original_artifact_sha256' => $original->artifact_sha256,
                'request_fingerprint' => str_repeat('3', 64),
            ]),
            'Expected QueryException when authority_reference is blank.',
        );

        $disposition = CogsCertificateDisposition::query()->create([
            'cogs_certificate_id' => $original->id,
            'disposition_type' => CogsCertificateDispositionType::Replaced,
            'replacement_certificate_id' => $replacement->id,
            'reason_category' => CogsCertificateDispositionReasonCategory::TypoOrMemberDetail,
            'disposition_reason' => 'Corrected synthetic typo in rendered member surname.',
            'authority_reference' => 'SYN-CORR-AUTH-2026-01',
            'evidence_summary' => 'Canonical member profile spelling verified before reissue.',
            'recorded_by_user_id' => $actor->id,
            'recorded_at' => CarbonImmutable::now('UTC'),
            'original_artifact_sha256' => $original->artifact_sha256,
            'request_fingerprint' => str_repeat('4', 64),
        ]);

        $this->assertConstraintViolation(
            fn () => CogsCertificateDisposition::query()->create([
                'cogs_certificate_id' => $original->id,
                'disposition_type' => CogsCertificateDispositionType::Withdrawn,
                'replacement_certificate_id' => null,
                'reason_category' => CogsCertificateDispositionReasonCategory::ErroneousIssuance,
                'disposition_reason' => 'Duplicate disposition attempt.',
                'authority_reference' => 'SYN-AUTH-DUP',
                'evidence_summary' => 'Should fail unique cogs_certificate_id.',
                'recorded_by_user_id' => $actor->id,
                'recorded_at' => CarbonImmutable::now('UTC'),
                'original_artifact_sha256' => $original->artifact_sha256,
                'request_fingerprint' => str_repeat('5', 64),
            ]),
            'Expected QueryException for second disposition on the same certificate.',
        );

        try {
            $disposition->update(['disposition_reason' => 'Tampered reason']);
            $this->fail('Expected LogicException when updating CogsCertificateDisposition.');
        } catch (LogicException) {
            $this->assertTrue(true);
        }

        try {
            $disposition->delete();
            $this->fail('Expected LogicException when deleting CogsCertificateDisposition.');
        } catch (LogicException) {
            $this->assertTrue(true);
        }
    }

    private function assertConstraintViolation(callable $callback, string $failureMessage): void
    {
        try {
            DB::transaction(static function () use ($callback): void {
                $callback();
            });
            $this->fail($failureMessage);
        } catch (QueryException) {
            $this->assertTrue(true);
        }
    }

    private function createCertificateRow(
        User $actor,
        Member $member,
        FiscalYear $fiscalYear,
        ReturnedControlNumber $control,
        PrcLicenceVerification $prcVerification,
        array $overrides = [],
    ): CogsCertificate {
        $now = CarbonImmutable::now('UTC');

        return CogsCertificate::query()->create(array_merge([
            'member_id' => $member->id,
            'fiscal_year_id' => $fiscalYear->id,
            'returned_control_number_id' => $control->id,
            'control_number_literal' => $control->control_number_literal,
            'control_number_normalized' => $control->control_number_normalized,
            'prc_licence_verification_id' => $prcVerification->id,
            'specimen_mode' => CogsSpecimenMode::SyntheticSpecimen,
            'control_encoded_at' => $control->encoded_at,
            'certificate_date' => '2026-07-20',
            'expires_on' => '2026-05-31',
            'issued_at' => $now,
            'issued_by_user_id' => $actor->id,
            'artifact_disk' => 'cogs_certificates',
            'artifact_storage_key' => 'committed/'.$control->control_number_normalized.'-'.uniqid('', true).'.pdf',
            'artifact_filename' => 'acms-cogs-'.$control->control_number_normalized.'.pdf',
            'artifact_mime_type' => 'application/pdf',
            'artifact_size_bytes' => 512,
            'artifact_sha256' => hash('sha256', $control->control_number_normalized),
            'artifact_verified_at' => $now,
            'rendered_inputs_snapshot' => ['member_id' => $member->id],
            'eligibility_basis_snapshot' => ['overall_status' => 'cleared'],
            'request_fingerprint' => hash('sha256', 'fp-'.$control->control_number_normalized.'-'.uniqid('', true)),
        ], $overrides));
    }
}
