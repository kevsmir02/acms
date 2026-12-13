<?php

namespace Tests\Feature;

use App\Enums\HistoricalCogsEvidenceClassification;
use App\Enums\MemberStanding;
use App\Enums\Permission;
use App\Enums\PmaNoRemittanceReason;
use App\Enums\PmaReturnedControlLinkageMode;
use App\Enums\ReturnedControlStagingStatus;
use App\Models\CogsCertificate;
use App\Models\FiscalYear;
use App\Models\HistoricalCogsRecord;
use App\Models\Member;
use App\Models\MembershipClassification;
use App\Models\ReturnedControlNumber;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ParityCertificatesAndReturnedControlsTest extends TestCase
{
    use RefreshDatabase;

    public function test_matrix_46_authorized_staff_can_retire_erroneous_unissued_returned_control_without_blocking_corrected_reentry_and_cannot_retire_issued_control(): void
    {
        $classification = MembershipClassification::activeDefault();
        $member = Member::factory()->create([
            'membership_classification_id' => $classification->id,
            'membership_classification' => $classification->name,
            'pma_number' => 'PMA-CTRL-46',
            'standing' => MemberStanding::Active,
        ]);
        $fiscalYear = FiscalYear::query()->create([
            'label' => '2026-2027',
            'starts_on' => '2026-06-01',
            'ends_on' => '2027-05-31',
        ]);

        $staff = User::factory()->create(['member_id' => null, 'activated_at' => CarbonImmutable::now('UTC')]);
        $staff->grantPermission(Permission::ViewReturnedControlNumbers);
        $staff->grantPermission(Permission::RecordReturnedControlNumbers);

        $viewOnlyStaff = User::factory()->create(['member_id' => null, 'activated_at' => CarbonImmutable::now('UTC')]);
        $viewOnlyStaff->grantPermission(Permission::ViewReturnedControlNumbers);

        $unissuedControl = ReturnedControlNumber::query()->create([
            'control_number_literal' => 'PMA-2026-ERR-046',
            'control_number_normalized' => 'PMA-2026-ERR-046',
            'is_compound_reference' => false,
            'return_source' => 'PMA Regional Return Sheet',
            'return_source_reference' => 'RET-2026-046',
            'member_id' => $member->id,
            'fiscal_year_id' => $fiscalYear->id,
            'external_return_date' => '2026-07-10',
            'external_return_date_unknown' => false,
            'external_issuance_date' => '2026-07-08',
            'external_issuance_date_unknown' => false,
            'remittance_linkage_mode' => PmaReturnedControlLinkageMode::EvidencedNoRemittance,
            'no_remittance_reason' => PmaNoRemittanceReason::ExemptMembershipClassification,
            'no_remittance_evidence_source' => 'Registry verification',
            'no_remittance_evidence_basis' => 'Verified synthetic exemption',
            'no_remittance_confirmed' => true,
            'staging_status' => ReturnedControlStagingStatus::StagedForReview,
            'hold_reasons' => [],
            'match_diagnostics' => [],
            'encoded_by_user_id' => $staff->id,
            'encoded_at' => CarbonImmutable::now('UTC'),
            'submission_fingerprint' => hash('sha256', 'err-46-initial'),
        ]);

        $retireUrl = "/staff/pma/returned-controls/{$unissuedControl->id}/retire";

        $this->actingAs($viewOnlyStaff)
            ->post($retireUrl, ['retirement_reason' => 'Unauthorized attempt'])
            ->assertForbidden();

        $this->actingAs($staff)
            ->post($retireUrl, ['retirement_reason' => 'Typographical control number encoding error before issuance.'])
            ->assertRedirect(route('staff.pma.returned-controls.show', ['returnedControl' => $unissuedControl->id]))
            ->assertSessionHas('status');

        $unissuedControl->refresh();
        $this->assertSame('retired', $unissuedControl->staging_status->value);
        $this->assertNotNull($unissuedControl->retired_at);
        $this->assertSame($staff->id, $unissuedControl->retired_by_user_id);
        $this->assertSame('Typographical control number encoding error before issuance.', $unissuedControl->retirement_reason);

        $this->actingAs($staff)
            ->post(route('staff.pma.returned-controls.store'), [
                'control_number_literal' => 'PMA-2026-ERR-046',
                'return_source' => 'PMA Regional Return Sheet',
                'return_source_reference' => 'RET-2026-046-CORR',
                'member_id' => $member->id,
                'fiscal_year_id' => $fiscalYear->id,
                'external_return_date' => '2026-07-10',
                'external_return_date_unknown' => false,
                'external_issuance_date' => '2026-07-08',
                'external_issuance_date_unknown' => false,
                'remittance_linkage_mode' => PmaReturnedControlLinkageMode::EvidencedNoRemittance->value,
                'no_remittance_reason' => PmaNoRemittanceReason::ExemptMembershipClassification->value,
                'no_remittance_evidence_source' => 'Registry verification',
                'no_remittance_evidence_basis' => 'Corrected entry after retiring typographical error',
                'no_remittance_confirmed' => true,
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $corrected = ReturnedControlNumber::query()
            ->where('id', '!=', $unissuedControl->id)
            ->where('control_number_literal', 'PMA-2026-ERR-046')
            ->sole();
        $this->assertSame(ReturnedControlStagingStatus::StagedForReview, $corrected->staging_status);

        $issuedControl = ReturnedControlNumber::query()->create([
            'control_number_literal' => 'PMA-2026-ISSUED-046',
            'control_number_normalized' => 'PMA-2026-ISSUED-046',
            'is_compound_reference' => false,
            'return_source' => 'PMA Regional Return Sheet',
            'return_source_reference' => 'RET-2026-046-ISSUED',
            'member_id' => $member->id,
            'fiscal_year_id' => $fiscalYear->id,
            'external_return_date' => '2026-07-10',
            'external_return_date_unknown' => false,
            'external_issuance_date' => '2026-07-08',
            'external_issuance_date_unknown' => false,
            'remittance_linkage_mode' => PmaReturnedControlLinkageMode::EvidencedNoRemittance,
            'no_remittance_reason' => PmaNoRemittanceReason::ExemptMembershipClassification,
            'no_remittance_evidence_source' => 'Registry verification',
            'no_remittance_evidence_basis' => 'Issued control',
            'no_remittance_confirmed' => true,
            'staging_status' => ReturnedControlStagingStatus::StagedForReview,
            'hold_reasons' => [],
            'match_diagnostics' => [],
            'encoded_by_user_id' => $staff->id,
            'encoded_at' => CarbonImmutable::now('UTC'),
            'submission_fingerprint' => hash('sha256', 'issued-46'),
        ]);

        CogsCertificate::factory()->create([
            'member_id' => $member->id,
            'fiscal_year_id' => $fiscalYear->id,
            'returned_control_number_id' => $issuedControl->id,
            'control_number_literal' => $issuedControl->control_number_literal,
            'control_number_normalized' => $issuedControl->control_number_normalized,
            'issued_by_user_id' => $staff->id,
        ]);

        $this->actingAs($staff)
            ->post("/staff/pma/returned-controls/{$issuedControl->id}/retire", [
                'retirement_reason' => 'Should be blocked because certificate was already issued.',
            ])
            ->assertSessionHasErrors('returned_control');
    }

    public function test_matrix_51_member_historical_cogs_list_is_withheld_by_default_under_gate_06_and_discoverable_when_approved(): void
    {
        Storage::fake('historical_cogs_artifacts');

        $classification = MembershipClassification::activeDefault();
        $ownerMember = Member::factory()->create([
            'membership_classification_id' => $classification->id,
            'membership_classification' => $classification->name,
            'standing' => MemberStanding::Active,
        ]);
        $otherMember = Member::factory()->create([
            'membership_classification_id' => $classification->id,
            'membership_classification' => $classification->name,
            'standing' => MemberStanding::Active,
        ]);

        $ownerUser = User::factory()->create(['member_id' => $ownerMember->id, 'activated_at' => CarbonImmutable::now('UTC')]);

        $pdfBytes = "%PDF-1.4\n%Synthetic Historical COGS Original\n%%EOF\n";
        Storage::disk('historical_cogs_artifacts')->put('historical/owner-2024.pdf', $pdfBytes);
        Storage::disk('historical_cogs_artifacts')->put('historical/other-2024.pdf', $pdfBytes);

        $ownerOriginal = HistoricalCogsRecord::factory()->create([
            'member_id' => $ownerMember->id,
            'covered_period_label' => 'FY 2024-2025',
            'control_number_literal' => 'HIST-2024-OWNER-51',
            'control_number_normalized' => 'HIST-2024-OWNER-51',
            'evidence_classification' => HistoricalCogsEvidenceClassification::IssuedOriginal,
            'is_held' => false,
            'artifact_disk' => 'historical_cogs_artifacts',
            'artifact_storage_key' => 'historical/owner-2024.pdf',
            'artifact_sha256' => hash('sha256', $pdfBytes),
            'artifact_size_bytes' => strlen($pdfBytes),
            'artifact_mime_type' => 'application/pdf',
        ]);

        HistoricalCogsRecord::factory()->create([
            'member_id' => $ownerMember->id,
            'covered_period_label' => 'FY 2023-2024',
            'control_number_literal' => 'HIST-2023-META-51',
            'control_number_normalized' => 'HIST-2023-META-51',
            'evidence_classification' => HistoricalCogsEvidenceClassification::MissingDocument,
            'is_held' => false,
            'artifact_disk' => null,
            'artifact_storage_key' => null,
            'artifact_sha256' => null,
            'artifact_size_bytes' => null,
            'artifact_mime_type' => null,
            'artifact_original_filename' => null,
            'artifact_verified_at' => null,
        ]);

        HistoricalCogsRecord::factory()->create([
            'member_id' => $otherMember->id,
            'covered_period_label' => 'FY 2024-2025',
            'control_number_literal' => 'HIST-2024-OTHER-51',
            'control_number_normalized' => 'HIST-2024-OTHER-51',
            'evidence_classification' => HistoricalCogsEvidenceClassification::IssuedOriginal,
            'is_held' => false,
            'artifact_disk' => 'historical_cogs_artifacts',
            'artifact_storage_key' => 'historical/other-2024.pdf',
            'artifact_sha256' => hash('sha256', $pdfBytes),
            'artifact_size_bytes' => strlen($pdfBytes),
            'artifact_mime_type' => 'application/pdf',
        ]);

        $this->assertFalse((bool) config('acms.historical_cogs.member_portal_visibility_gate_06_approved'));

        $defaultProps = $this->actingAs($ownerUser)
            ->get(route('member.cogs-status.show'))
            ->assertOk()
            ->viewData('page')['props'];

        $this->assertSame([], $defaultProps['historicalCertificates'] ?? null);
        $this->assertNotNull($defaultProps['historicalVisibilityHoldNotice']);

        $this->actingAs($ownerUser)
            ->get(route('historical-cogs.download', ['historicalRecord' => $ownerOriginal->id]))
            ->assertForbidden();

        config()->set('acms.historical_cogs.member_portal_visibility_gate_06_approved', true);

        $approvedProps = $this->actingAs($ownerUser)
            ->get(route('member.cogs-status.show'))
            ->assertOk()
            ->viewData('page')['props'];

        $this->assertNull($approvedProps['historicalVisibilityHoldNotice']);
        $this->assertCount(1, $approvedProps['historicalCertificates'] ?? []);
        $this->assertSame((string) $ownerOriginal->id, $approvedProps['historicalCertificates'][0]['id']);
        $this->assertSame('HIST-2024-OWNER-51', $approvedProps['historicalCertificates'][0]['controlNumberLiteral']);
        $this->assertSame(
            route('historical-cogs.download', ['historicalRecord' => $ownerOriginal->id]),
            $approvedProps['historicalCertificates'][0]['downloadUrl'],
        );

        $this->actingAs($ownerUser)
            ->get($approvedProps['historicalCertificates'][0]['downloadUrl'])
            ->assertOk();
    }
}
