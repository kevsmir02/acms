<?php

namespace App\Http\Presenters;

use App\Models\CogsCertificate;
use App\Models\CogsCertificateRelease;
use App\Models\ReturnedControlNumber;
use App\Support\Certificates\CogsEligibilityEvaluation;
use App\Support\Finance\ManilaReportMonth;

class CogsCertificatePresenter
{
    public const string SYNTHETIC_SPECIMEN_NOTICE = 'ART-03 / GATE-03 authority limit: Issued COGS PDFs are preserved synthetic specimens only. Official certificate wording, signatories, and live issuing authority remain pending approval. Issuance never implies Member Portal release without explicit release authorization.';

    /**
     * @return array{
     *     id: string,
     *     controlNumberLiteral: string,
     *     member: array{id: string, fullName: string, pmaNumber: string|null, prcNumber: string|null},
     *     fiscalYear: array{id: string, label: string},
     *     specimenMode: string,
     *     specimenModeLabel: string,
     *     certificateDate: string,
     *     expiresOn: string,
     *     issuedAtUtc: string,
     *     issuedAtManila: string,
     *     issuedByEmail: string|null,
     *     isReleased: bool,
     *     releaseStatusLabel: string,
     *     releasedAtUtc: string|null,
     *     releasedAtManila: string|null,
     *     releasedByEmail: string|null,
     *     releasedWithIssuance: bool,
     *     detailUrl: string,
     *     downloadUrl: string,
     * }
     */
    public static function summaryRow(CogsCertificate $certificate): array
    {
        $release = $certificate->release;
        $isReleased = $release instanceof CogsCertificateRelease;

        return [
            'id' => (string) $certificate->id,
            'controlNumberLiteral' => $certificate->control_number_literal,
            'member' => [
                'id' => (string) $certificate->member_id,
                'fullName' => $certificate->member !== null
                    ? $certificate->member->fullName()
                    : (string) ($certificate->rendered_inputs_snapshot['member_full_name'] ?? 'Unknown Member'),
                'pmaNumber' => $certificate->member?->pma_number,
                'prcNumber' => $certificate->member?->prc_number,
            ],
            'fiscalYear' => [
                'id' => (string) $certificate->fiscal_year_id,
                'label' => $certificate->fiscalYear !== null
                    ? $certificate->fiscalYear->label
                    : (string) ($certificate->rendered_inputs_snapshot['fiscal_year_label'] ?? ''),
            ],
            'specimenMode' => $certificate->specimen_mode->value,
            'specimenModeLabel' => $certificate->specimen_mode->label(),
            'certificateDate' => $certificate->certificate_date->toDateString(),
            'expiresOn' => $certificate->expires_on->toDateString(),
            'issuedAtUtc' => $certificate->issued_at->utc()->toIso8601String(),
            'issuedAtManila' => ManilaReportMonth::formatManilaTimestamp($certificate->issued_at) ?? '',
            'issuedByEmail' => $certificate->issuedBy?->email,
            'isReleased' => $isReleased,
            'releaseStatusLabel' => $isReleased ? 'Released' : 'Awaiting release authorization',
            'releasedAtUtc' => $release?->released_at->utc()->toIso8601String(),
            'releasedAtManila' => $release !== null
                ? ManilaReportMonth::formatManilaTimestamp($release->released_at)
                : null,
            'releasedByEmail' => $release?->releasedBy?->email,
            'releasedWithIssuance' => $isReleased && $release->released_with_issuance,
            'detailUrl' => route('staff.cogs.certificates.show', ['certificate' => $certificate->id]),
            'downloadUrl' => route('cogs-certificates.download', ['certificate' => $certificate->id]),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function detail(
        CogsCertificate $certificate,
        bool $canViewReturnedControls,
        bool $canViewCogsEligibility,
        bool $canBrowseRoster,
    ): array {
        $release = $certificate->release;
        $isReleased = $release instanceof CogsCertificateRelease;

        return [
            'id' => (string) $certificate->id,
            'controlNumberLiteral' => $certificate->control_number_literal,
            'controlNumberNormalized' => $certificate->control_number_normalized,
            'returnedControlNumberId' => (string) $certificate->returned_control_number_id,
            'returnedControlUrl' => $canViewReturnedControls
                ? route('staff.pma.returned-controls.show', ['returnedControl' => $certificate->returned_control_number_id])
                : null,
            'member' => [
                'id' => (string) $certificate->member_id,
                'fullName' => $certificate->member !== null
                    ? $certificate->member->fullName()
                    : (string) ($certificate->rendered_inputs_snapshot['member_full_name'] ?? 'Unknown Member'),
                'pmaNumber' => $certificate->member?->pma_number,
                'prcNumber' => $certificate->member?->prc_number,
                'standing' => $certificate->member?->standing->value,
                'standingLabel' => $certificate->member?->standing->label(),
                'membershipClassification' => $certificate->member?->membershipClassificationLabel(),
                'rosterUrl' => $canBrowseRoster
                    ? route('staff.members.show', ['member' => $certificate->member_id])
                    : null,
                'eligibilityUrl' => $canViewCogsEligibility
                    ? route('staff.cogs.eligibility.show', [
                        'member' => $certificate->member_id,
                        'fiscal_year' => $certificate->fiscal_year_id,
                    ])
                    : null,
            ],
            'fiscalYear' => [
                'id' => (string) $certificate->fiscal_year_id,
                'label' => $certificate->fiscalYear !== null
                    ? $certificate->fiscalYear->label
                    : (string) ($certificate->rendered_inputs_snapshot['fiscal_year_label'] ?? ''),
                'startsOn' => $certificate->fiscalYear?->starts_on->toDateString(),
                'endsOn' => $certificate->fiscalYear?->ends_on->toDateString(),
            ],
            'specimenMode' => $certificate->specimen_mode->value,
            'specimenModeLabel' => $certificate->specimen_mode->label(),
            'controlEncodedAtUtc' => $certificate->control_encoded_at->utc()->toIso8601String(),
            'controlEncodedAtManila' => ManilaReportMonth::formatManilaTimestamp($certificate->control_encoded_at) ?? '',
            'certificateDate' => $certificate->certificate_date->toDateString(),
            'expiresOn' => $certificate->expires_on->toDateString(),
            'issuedAtUtc' => $certificate->issued_at->utc()->toIso8601String(),
            'issuedAtManila' => ManilaReportMonth::formatManilaTimestamp($certificate->issued_at) ?? '',
            'issuedByEmail' => $certificate->issuedBy?->email,
            'artifact' => [
                'filename' => $certificate->artifact_filename,
                'mimeType' => $certificate->artifact_mime_type,
                'sizeBytes' => $certificate->artifact_size_bytes,
                'sha256' => $certificate->artifact_sha256,
                'verifiedAtUtc' => $certificate->artifact_verified_at->utc()->toIso8601String(),
                'verifiedAtManila' => ManilaReportMonth::formatManilaTimestamp($certificate->artifact_verified_at) ?? '',
                'downloadUrl' => route('cogs-certificates.download', ['certificate' => $certificate->id]),
            ],
            'renderedInputsSnapshot' => $certificate->rendered_inputs_snapshot,
            'eligibilityBasisSnapshot' => $certificate->eligibility_basis_snapshot,
            'isReleased' => $isReleased,
            'releaseStatusLabel' => $isReleased ? 'Released' : 'Awaiting release authorization',
            'release' => $isReleased ? [
                'id' => (string) $release->id,
                'releaseStatus' => $release->release_status->value,
                'releaseStatusLabel' => $release->release_status->label(),
                'releasedAtUtc' => $release->released_at->utc()->toIso8601String(),
                'releasedAtManila' => ManilaReportMonth::formatManilaTimestamp($release->released_at) ?? '',
                'releaseDateLocal' => $release->release_date_local->toDateString(),
                'releasedWithIssuance' => $release->released_with_issuance,
                'releasedByEmail' => $release->releasedBy?->email,
                'releaseReason' => $release->release_reason,
                'releaseAuthorityReference' => $release->release_authority_reference,
                'prcLicenceVerificationId' => (string) $release->prc_licence_verification_id,
            ] : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function assignableControlOption(
        ReturnedControlNumber $control,
        ?CogsEligibilityEvaluation $evaluation,
    ): array {
        $member = $control->member;
        $fiscalYear = $control->fiscalYear;

        return [
            'id' => (string) $control->id,
            'controlNumberLiteral' => $control->control_number_literal,
            'memberId' => $member !== null ? (string) $member->id : null,
            'memberFullName' => $member?->fullName() ?? 'Unknown Member',
            'memberPmaNumber' => $member?->pma_number,
            'memberPrcNumber' => $member?->prc_number,
            'memberClassification' => $member?->membershipClassificationLabel() ?? 'Unknown',
            'fiscalYearId' => $fiscalYear !== null ? (string) $fiscalYear->id : null,
            'fiscalYearLabel' => $fiscalYear !== null ? $fiscalYear->label : 'Unknown Fiscal Year',
            'expiresOn' => $fiscalYear !== null ? $fiscalYear->ends_on->toDateString() : '',
            'encodedAtUtc' => $control->encoded_at->utc()->toIso8601String(),
            'encodedAtManila' => ManilaReportMonth::formatManilaTimestamp($control->encoded_at) ?? '',
            'defaultCertificateDate' => $control->encoded_at->setTimezone(ManilaReportMonth::TIMEZONE)->toDateString(),
            'isEligible' => $evaluation?->isEligible() ?? false,
            'overallStatus' => $evaluation?->overallStatus->value ?? 'not_eligible',
            'overallStatusLabel' => $evaluation?->overallStatus->staffLabel() ?? 'Not eligible',
            'blockingSummaries' => $evaluation !== null
                ? array_values(array_map(
                    static fn ($finding): string => sprintf('%s: %s', $finding->code->label(), $finding->staffSummary),
                    array_filter(
                        $evaluation->orderedFindings(),
                        static fn ($finding): bool => $finding->state->value !== 'satisfied',
                    ),
                ))
                : [],
        ];
    }
}
