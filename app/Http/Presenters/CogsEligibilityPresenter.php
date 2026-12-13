<?php

namespace App\Http\Presenters;

use App\Enums\CogsCertificateDispositionType;
use App\Enums\CogsEligibilityOverallStatus;
use App\Models\CogsCertificate;
use App\Models\CogsCertificateDisposition;
use App\Models\CogsCertificateRelease;
use App\Models\FiscalYear;
use App\Models\PrcLicenceVerification;
use App\Support\Certificates\CogsEligibilityEvaluation;
use App\Support\Certificates\CogsEligibilityFinding;
use App\Support\Finance\ManilaReportMonth;

class CogsEligibilityPresenter
{
    public const string GATE_03_NOTICE = 'GATE-03 authority limit: Acceptable PRC evidence, authorized verifiers, and exceptional clearance waivers remain governed by the issuing authority. Clearing eligibility or recording synthetic verification evidence does not issue or release a certificate.';

    /**
     * @return array{
     *     id: string,
     *     label: string,
     *     startsOn: string,
     *     endsOn: string,
     * }
     */
    public static function fiscalYearOption(FiscalYear $fiscalYear): array
    {
        return [
            'id' => (string) $fiscalYear->id,
            'label' => $fiscalYear->label,
            'startsOn' => $fiscalYear->starts_on->toDateString(),
            'endsOn' => $fiscalYear->ends_on->toDateString(),
        ];
    }

    /**
     * @return array{
     *     member: array{
     *         id: string,
     *         fullName: string,
     *         pmaNumber: string|null,
     *         prcNumber: string|null,
     *         standing: string,
     *         standingLabel: string,
     *         membershipClassification: string,
     *     },
     *     overallStatus: string,
     *     overallStatusLabel: string,
     *     isEligible: bool,
     *     findings: list<array{
     *         code: string,
     *         label: string,
     *         state: string,
     *         stateLabel: string,
     *         reasonCode: string,
     *     }>,
     * }
     */
    public static function staffSummaryRow(CogsEligibilityEvaluation $evaluation): array
    {
        return [
            'member' => [
                'id' => (string) $evaluation->member->id,
                'fullName' => $evaluation->member->fullName(),
                'pmaNumber' => $evaluation->member->pma_number,
                'prcNumber' => $evaluation->member->prc_number,
                'standing' => $evaluation->member->standing->value,
                'standingLabel' => $evaluation->member->standing->label(),
                'membershipClassification' => $evaluation->member->membershipClassificationLabel(),
            ],
            'overallStatus' => $evaluation->overallStatus->value,
            'overallStatusLabel' => $evaluation->overallStatus->staffLabel(),
            'isEligible' => $evaluation->isEligible(),
            'findings' => array_map(
                static fn (CogsEligibilityFinding $finding): array => [
                    'code' => $finding->code->value,
                    'label' => $finding->code->label(),
                    'state' => $finding->state->value,
                    'stateLabel' => $finding->state->label(),
                    'reasonCode' => $finding->reasonCode,
                ],
                $evaluation->orderedFindings(),
            ),
        ];
    }

    /**
     * @return array{
     *     member: array{
     *         id: string,
     *         fullName: string,
     *         pmaNumber: string|null,
     *         prcNumber: string|null,
     *         standing: string,
     *         standingLabel: string,
     *         membershipClassification: string,
     *         designations: list<string>,
     *         profileLicenceExpiryDate: string|null,
     *     },
     *     fiscalYear: array{
     *         id: string,
     *         label: string,
     *         startsOn: string,
     *         endsOn: string,
     *     },
     *     evaluatedAtUtc: string,
     *     evaluatedAtManila: string,
     *     evaluationDateManila: string,
     *     overallStatus: string,
     *     overallStatusLabel: string,
     *     isEligible: bool,
     *     hasReviewFindings: bool,
     *     hasUnsatisfiedFindings: bool,
     *     findings: list<array{
     *         code: string,
     *         label: string,
     *         state: string,
     *         stateLabel: string,
     *         reasonCode: string,
     *         summary: string,
     *         attribution: list<array{
     *             recordType: string,
     *             recordId: string|null,
     *             label: string,
     *             detail: string,
     *             recordedByEmail: string|null,
     *             recordedAt: string|null,
     *         }>,
     *     }>,
     *     latestPrcVerification: array{
     *         id: string,
     *         verificationStatus: string,
     *         verificationStatusLabel: string,
     *         verifiedPrcNumber: string|null,
     *         verifiedExpiryDate: string|null,
     *         evidenceSource: string,
     *         externalEvidenceReference: string,
     *         verificationNotes: string|null,
     *         verifiedByEmail: string|null,
     *         verifiedAtUtc: string,
     *         verifiedAtManila: string,
     *     }|null,
     *     prcVerificationHistory: list<array{
     *         id: string,
     *         verificationStatus: string,
     *         verificationStatusLabel: string,
     *         verifiedPrcNumber: string|null,
     *         verifiedExpiryDate: string|null,
     *         evidenceSource: string,
     *         externalEvidenceReference: string,
     *         verificationNotes: string|null,
     *         verifiedByEmail: string|null,
     *         verifiedAtUtc: string,
     *         verifiedAtManila: string,
     *     }>,
     *     authorityLimitsNotice: string,
     * }
     */
    public static function staffEvaluation(CogsEligibilityEvaluation $evaluation): array
    {
        $rawDesignations = $evaluation->member->designations;
        $designations = [];

        foreach ($rawDesignations as $value) {
            if (is_string($value) && $value !== '') {
                $designations[] = $value;
            }
        }

        $prcVerificationHistory = [];

        foreach ($evaluation->prcVerificationHistory as $record) {
            $prcVerificationHistory[] = self::prcVerificationRow($record);
        }

        return [
            'member' => [
                'id' => (string) $evaluation->member->id,
                'fullName' => $evaluation->member->fullName(),
                'pmaNumber' => $evaluation->member->pma_number,
                'prcNumber' => $evaluation->member->prc_number,
                'standing' => $evaluation->member->standing->value,
                'standingLabel' => $evaluation->member->standing->label(),
                'membershipClassification' => $evaluation->member->membershipClassificationLabel(),
                'designations' => $designations,
                'profileLicenceExpiryDate' => $evaluation->member->licence_expiry_date?->toDateString(),
            ],
            'fiscalYear' => self::fiscalYearOption($evaluation->fiscalYear),
            'evaluatedAtUtc' => $evaluation->evaluatedAtUtc->toIso8601String(),
            'evaluatedAtManila' => ManilaReportMonth::formatManilaTimestamp($evaluation->evaluatedAtUtc) ?? '',
            'evaluationDateManila' => $evaluation->evaluationDateManila,
            'overallStatus' => $evaluation->overallStatus->value,
            'overallStatusLabel' => $evaluation->overallStatus->staffLabel(),
            'isEligible' => $evaluation->isEligible(),
            'hasReviewFindings' => $evaluation->hasReviewFindings(),
            'hasUnsatisfiedFindings' => $evaluation->hasUnsatisfiedFindings(),
            'findings' => array_map(
                static fn (CogsEligibilityFinding $finding): array => [
                    'code' => $finding->code->value,
                    'label' => $finding->code->label(),
                    'state' => $finding->state->value,
                    'stateLabel' => $finding->state->label(),
                    'reasonCode' => $finding->reasonCode,
                    'summary' => $finding->staffSummary,
                    'attribution' => $finding->attribution,
                ],
                $evaluation->orderedFindings(),
            ),
            'latestPrcVerification' => $evaluation->latestPrcVerification !== null
                ? self::prcVerificationRow($evaluation->latestPrcVerification)
                : null,
            'prcVerificationHistory' => $prcVerificationHistory,
            'authorityLimitsNotice' => self::GATE_03_NOTICE,
        ];
    }

    /**
     * @return array{
     *     fiscalYear: array{
     *         id: string,
     *         label: string,
     *         startsOn: string,
     *         endsOn: string,
     *     },
     *     evaluatedAtManila: string,
     *     evaluationDateManila: string,
     *     overallStatus: string,
     *     overallStatusLabel: string,
     *     overallSummary: string,
     *     certificateAvailability: array{
     *         isReleased: bool,
     *         downloadUrl: string|null,
     *         statusLabel: string,
     *         message: string,
     *         controlNumberLiteral: string|null,
     *         certificateDate: string|null,
     *         expiresOn: string|null,
     *         releasedAtManila: string|null,
     *         isSyntheticSpecimen: bool,
     *         versionNumber: int|null,
     *         isReplacementVersion: bool,
     *         isWithdrawn: bool,
     *         supersededVisibilityNotice: string|null,
     *     },
     *     requirements: list<array{
     *         code: string,
     *         label: string,
     *         state: string,
     *         stateLabel: string,
     *         summary: string,
     *         nextStep: string|null,
     *         actionRoute: string|null,
     *     }>,
     * }
     */
    public static function memberEvaluation(
        CogsEligibilityEvaluation $evaluation,
        ?CogsCertificate $certificate = null,
    ): array {
        $overallSummary = match ($evaluation->overallStatus) {
            CogsEligibilityOverallStatus::ClearedForEligibility => sprintf(
                'All COGS eligibility requirements for %s are currently satisfied. Certificate issuance, control-number assignment, and release authorization are completed separately by ACMS staff.',
                $evaluation->fiscalYear->label,
            ),
            CogsEligibilityOverallStatus::RequiresReview => sprintf(
                'Your COGS eligibility for %s has items pending staff review. Review the details below to see what is in progress.',
                $evaluation->fiscalYear->label,
            ),
            CogsEligibilityOverallStatus::NotEligible => sprintf(
                'One or more COGS requirements for %s must be resolved before your certificate can be cleared for issuance.',
                $evaluation->fiscalYear->label,
            ),
        };

        $release = $certificate?->release;
        $disposition = $certificate?->disposition;
        $isWithdrawn = $disposition instanceof CogsCertificateDisposition
            && $disposition->disposition_type === CogsCertificateDispositionType::Withdrawn;
        $isSuperseded = $disposition instanceof CogsCertificateDisposition
            && $disposition->disposition_type === CogsCertificateDispositionType::Replaced;
        $isReleased = $certificate instanceof CogsCertificate
            && $release instanceof CogsCertificateRelease
            && ! $isWithdrawn
            && ! $isSuperseded;
        $isReplacementVersion = $certificate instanceof CogsCertificate && $certificate->version_number > 1;
        $supersededVisibilityNotice = $isReplacementVersion
            ? 'Prior superseded certificate versions are preserved in authorized ACMS custody; Member Portal visibility of superseded records remains held pending GATE-06 policy sign-off.'
            : null;

        if ($isWithdrawn) {
            $certificateAvailability = [
                'isReleased' => false,
                'downloadUrl' => null,
                'statusLabel' => 'Withdrawn — unavailable for download',
                'message' => 'The previously issued Certificate of Good Standing for this fiscal period has been withdrawn by ACMS issuing authority. Member visibility and re-issuance rules remain held pending GATE-03 / GATE-06 policy sign-off. Please contact ACMS Secretariat for assistance.',
                'controlNumberLiteral' => null,
                'certificateDate' => null,
                'expiresOn' => null,
                'releasedAtManila' => null,
                'isSyntheticSpecimen' => true,
                'versionNumber' => $certificate->version_number,
                'isReplacementVersion' => $isReplacementVersion,
                'isWithdrawn' => true,
                'supersededVisibilityNotice' => 'Withdrawn certificate artifacts remain preserved in authorized ACMS custody (no automatic deletion); Member Portal access remains held pending GATE-03 / GATE-06.',
            ];
        } elseif ($isReleased) {
            $certificateAvailability = [
                'isReleased' => true,
                'downloadUrl' => route('cogs-certificates.download', ['certificate' => $certificate->id]),
                'statusLabel' => 'Released and available for download',
                'message' => $isReplacementVersion
                    ? sprintf(
                        'Your corrected replacement Certificate of Good Standing (Version v%d synthetic specimen pending ART-03 / GATE-03 approval) has been issued and explicitly released by ACMS staff.',
                        $certificate->version_number,
                    )
                    : 'Your preserved Certificate of Good Standing (synthetic specimen pending ART-03 / GATE-03 approval) has been issued and explicitly released by ACMS staff.',
                'controlNumberLiteral' => $certificate->control_number_literal,
                'certificateDate' => $certificate->certificate_date->toDateString(),
                'expiresOn' => $certificate->expires_on->toDateString(),
                'releasedAtManila' => ManilaReportMonth::formatManilaTimestamp($release->released_at),
                'isSyntheticSpecimen' => true,
                'versionNumber' => $certificate->version_number,
                'isReplacementVersion' => $isReplacementVersion,
                'isWithdrawn' => false,
                'supersededVisibilityNotice' => $supersededVisibilityNotice,
            ];
        } elseif ($certificate instanceof CogsCertificate && ! $isSuperseded) {
            $certificateAvailability = [
                'isReleased' => false,
                'downloadUrl' => null,
                'statusLabel' => 'Issued — awaiting release authorization',
                'message' => $isReplacementVersion
                    ? sprintf(
                        'A corrected replacement Certificate of Good Standing (Version v%d) has been prepared and preserved, and is awaiting explicit release authorization by ACMS staff before download becomes available.',
                        $certificate->version_number,
                    )
                    : 'Your Certificate of Good Standing has been prepared and preserved, and is awaiting explicit release authorization by ACMS staff before download becomes available.',
                'controlNumberLiteral' => null,
                'certificateDate' => null,
                'expiresOn' => $certificate->expires_on->toDateString(),
                'releasedAtManila' => null,
                'isSyntheticSpecimen' => true,
                'versionNumber' => $certificate->version_number,
                'isReplacementVersion' => $isReplacementVersion,
                'isWithdrawn' => false,
                'supersededVisibilityNotice' => $supersededVisibilityNotice,
            ];
        } else {
            $certificateAvailability = [
                'isReleased' => false,
                'downloadUrl' => null,
                'statusLabel' => 'Not yet issued or released',
                'message' => 'Certificates are made available for download only after eligibility clearance, PMA control-number assignment, verified PDF preservation, and explicit release authorization by ACMS staff.',
                'controlNumberLiteral' => null,
                'certificateDate' => null,
                'expiresOn' => null,
                'releasedAtManila' => null,
                'isSyntheticSpecimen' => false,
                'versionNumber' => null,
                'isReplacementVersion' => false,
                'isWithdrawn' => false,
                'supersededVisibilityNotice' => null,
            ];
        }

        return [
            'fiscalYear' => self::fiscalYearOption($evaluation->fiscalYear),
            'evaluatedAtManila' => ManilaReportMonth::formatManilaTimestamp($evaluation->evaluatedAtUtc) ?? '',
            'evaluationDateManila' => $evaluation->evaluationDateManila,
            'overallStatus' => $evaluation->overallStatus->value,
            'overallStatusLabel' => $evaluation->overallStatus->memberLabel(),
            'overallSummary' => $overallSummary,
            'certificateAvailability' => $certificateAvailability,
            'requirements' => array_map(
                static fn (CogsEligibilityFinding $finding): array => [
                    'code' => $finding->code->value,
                    'label' => $finding->code->label(),
                    'state' => $finding->state->value,
                    'stateLabel' => $finding->state->label(),
                    'summary' => $finding->memberSummary,
                    'nextStep' => $finding->memberNextStep,
                    'actionRoute' => $finding->memberActionRoute,
                ],
                $evaluation->orderedFindings(),
            ),
        ];
    }

    /**
     * @return array{
     *     id: string,
     *     verificationStatus: string,
     *     verificationStatusLabel: string,
     *     verifiedPrcNumber: string|null,
     *     verifiedExpiryDate: string|null,
     *     evidenceSource: string,
     *     externalEvidenceReference: string,
     *     verificationNotes: string|null,
     *     verifiedByEmail: string|null,
     *     verifiedAtUtc: string,
     *     verifiedAtManila: string,
     * }
     */
    private static function prcVerificationRow(PrcLicenceVerification $record): array
    {
        return [
            'id' => (string) $record->id,
            'verificationStatus' => $record->verification_status->value,
            'verificationStatusLabel' => $record->verification_status->label(),
            'verifiedPrcNumber' => $record->verified_prc_number,
            'verifiedExpiryDate' => $record->verified_expiry_date?->toDateString(),
            'evidenceSource' => $record->evidence_source,
            'externalEvidenceReference' => $record->external_evidence_reference,
            'verificationNotes' => $record->verification_notes,
            'verifiedByEmail' => $record->verifiedBy?->email,
            'verifiedAtUtc' => $record->verified_at->utc()->toIso8601String(),
            'verifiedAtManila' => ManilaReportMonth::formatManilaTimestamp($record->verified_at) ?? '',
        ];
    }
}
