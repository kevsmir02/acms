<?php

namespace App\Http\Presenters;

use App\Enums\CogsCertificateDispositionType;
use App\Models\CogsCertificate;
use App\Models\CogsCertificateDisposition;
use App\Models\CogsCertificateRelease;
use App\Models\ReturnedControlNumber;
use App\Support\Certificates\CogsEligibilityEvaluation;
use App\Support\Finance\ManilaReportMonth;
use Illuminate\Database\Eloquent\Collection;

class CogsCertificatePresenter
{
    public const string SYNTHETIC_SPECIMEN_NOTICE = 'ART-03 / GATE-03 / GATE-06 authority limit: Issued COGS PDFs are preserved synthetic specimens only. Official certificate wording, signatories, live replacement or withdrawal policy, control-number reuse rules (ART-02), and member visibility or retention of superseded and withdrawn records remain held pending authority sign-off. Issuance never implies Member Portal release without explicit release authorization.';

    public const string DISPOSITION_HOLD_NOTICE = 'GATE-03 / GATE-06 hold: Evidenced replacement and withdrawal dispositions here demonstrate preserved history on synthetic specimens only. Original certificate records, SHA-256 hashes, and private PDFs are never overwritten or deleted. Control-number reuse and backdating remain blocked, and live replacement, withdrawal, retention, and superseded Member Portal visibility rules remain held pending authority approval.';

    /**
     * @return array<string, mixed>
     */
    public static function summaryRow(CogsCertificate $certificate): array
    {
        $release = $certificate->release;
        $isReleased = $release instanceof CogsCertificateRelease;
        $disposition = $certificate->disposition;
        $lifecycleStatus = self::lifecycleStatus($disposition);
        $lifecycleStatusLabel = self::lifecycleStatusLabel($disposition);

        return [
            'id' => (string) $certificate->id,
            'versionNumber' => $certificate->version_number,
            'replacesCertificateId' => $certificate->replaces_certificate_id !== null
                ? (string) $certificate->replaces_certificate_id
                : null,
            'replacesControlNumberLiteral' => $certificate->replacesCertificate?->control_number_literal,
            'lifecycleStatus' => $lifecycleStatus,
            'lifecycleStatusLabel' => $lifecycleStatusLabel,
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
     * @param  Collection<int, CogsCertificate>|null  $lineageVersions
     * @return array<string, mixed>
     */
    public static function detail(
        CogsCertificate $certificate,
        bool $canViewReturnedControls,
        bool $canViewCogsEligibility,
        bool $canBrowseRoster,
        ?Collection $lineageVersions = null,
    ): array {
        $release = $certificate->release;
        $isReleased = $release instanceof CogsCertificateRelease;
        $disposition = $certificate->disposition;
        $lifecycleStatus = self::lifecycleStatus($disposition);
        $lifecycleStatusLabel = self::lifecycleStatusLabel($disposition);
        $versions = $lineageVersions ?? $certificate->lineageVersions();

        return [
            'id' => (string) $certificate->id,
            'versionNumber' => $certificate->version_number,
            'lineageRootCertificateId' => (string) $certificate->lineageRootId(),
            'replacesCertificateId' => $certificate->replaces_certificate_id !== null
                ? (string) $certificate->replaces_certificate_id
                : null,
            'replacesControlNumberLiteral' => $certificate->replacesCertificate?->control_number_literal,
            'replacesCertificateUrl' => $certificate->replaces_certificate_id !== null
                ? route('staff.cogs.certificates.show', ['certificate' => $certificate->replaces_certificate_id])
                : null,
            'lifecycleStatus' => $lifecycleStatus,
            'lifecycleStatusLabel' => $lifecycleStatusLabel,
            'isCurrentActive' => $disposition === null,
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
            'disposition' => $disposition instanceof CogsCertificateDisposition ? [
                'id' => (string) $disposition->id,
                'dispositionType' => $disposition->disposition_type->value,
                'dispositionTypeLabel' => $disposition->disposition_type->label(),
                'reasonCategory' => $disposition->reason_category->value,
                'reasonCategoryLabel' => $disposition->reason_category->label(),
                'dispositionReason' => $disposition->disposition_reason,
                'authorityReference' => $disposition->authority_reference,
                'evidenceSummary' => $disposition->evidence_summary,
                'recordedByEmail' => $disposition->recordedBy?->email,
                'recordedAtUtc' => $disposition->recorded_at->utc()->toIso8601String(),
                'recordedAtManila' => ManilaReportMonth::formatManilaTimestamp($disposition->recorded_at) ?? '',
                'originalArtifactSha256' => $disposition->original_artifact_sha256,
                'replacementCertificateId' => $disposition->replacement_certificate_id !== null
                    ? (string) $disposition->replacement_certificate_id
                    : null,
                'replacementControlNumberLiteral' => $disposition->replacementCertificate?->control_number_literal,
                'replacementVersionNumber' => $disposition->replacementCertificate?->version_number,
                'replacementCertificateUrl' => $disposition->replacement_certificate_id !== null
                    ? route('staff.cogs.certificates.show', ['certificate' => $disposition->replacement_certificate_id])
                    : null,
            ] : null,
            'lineageHistory' => $versions
                ->map(static function (CogsCertificate $version) use ($certificate): array {
                    $versionDisposition = $version->disposition;
                    $versionRelease = $version->release;

                    return [
                        'id' => (string) $version->id,
                        'isViewedRecord' => $version->id === $certificate->id,
                        'versionNumber' => $version->version_number,
                        'controlNumberLiteral' => $version->control_number_literal,
                        'renderedMemberFullName' => (string) ($version->rendered_inputs_snapshot['member_full_name'] ?? ''),
                        'certificateDate' => $version->certificate_date->toDateString(),
                        'issuedAtUtc' => $version->issued_at->utc()->toIso8601String(),
                        'issuedAtManila' => ManilaReportMonth::formatManilaTimestamp($version->issued_at) ?? '',
                        'issuedByEmail' => $version->issuedBy?->email,
                        'artifactSha256' => $version->artifact_sha256,
                        'isReleased' => $versionRelease instanceof CogsCertificateRelease,
                        'releaseStatusLabel' => $versionRelease instanceof CogsCertificateRelease
                            ? 'Released'
                            : 'Awaiting release',
                        'lifecycleStatus' => self::lifecycleStatus($versionDisposition),
                        'lifecycleStatusLabel' => self::lifecycleStatusLabel($versionDisposition),
                        'dispositionAuthorityReference' => $versionDisposition?->authority_reference,
                        'dispositionReasonCategoryLabel' => $versionDisposition?->reason_category->label(),
                        'detailUrl' => route('staff.cogs.certificates.show', ['certificate' => $version->id]),
                        'downloadUrl' => route('cogs-certificates.download', ['certificate' => $version->id]),
                    ];
                })
                ->values()
                ->all(),
        ];
    }

    private static function lifecycleStatus(?CogsCertificateDisposition $disposition): string
    {
        if (! $disposition instanceof CogsCertificateDisposition) {
            return 'current';
        }

        return match ($disposition->disposition_type) {
            CogsCertificateDispositionType::Replaced => 'replaced',
            CogsCertificateDispositionType::Withdrawn => 'withdrawn',
        };
    }

    private static function lifecycleStatusLabel(?CogsCertificateDisposition $disposition): string
    {
        if (! $disposition instanceof CogsCertificateDisposition) {
            return 'Current active version';
        }

        return $disposition->disposition_type->label();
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
