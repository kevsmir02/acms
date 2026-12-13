<?php

namespace App\Support\Certificates;

use App\Models\FiscalYear;
use App\Models\Member;
use App\Models\PrcLicenceVerification;
use App\Models\ReturnedControlNumber;

final readonly class CogsRenderedInputs
{
    public const string SYNTHETIC_SPECIMEN_BANNER = 'SYNTHETIC SPECIMEN — NOT FOR OFFICIAL ISSUE (ART-03 / GATE-03)';

    public function __construct(
        public int $memberId,
        public string $memberFullName,
        public ?string $pmaNumber,
        public ?string $prcNumber,
        public string $membershipClassification,
        public string $standing,
        public string $standingLabel,
        public int $fiscalYearId,
        public string $fiscalYearLabel,
        public string $controlNumberLiteral,
        public string $controlNumberNormalized,
        public string $certificateDate,
        public string $expiresOn,
        public int $prcLicenceVerificationId,
        public ?string $prcVerifiedNumber,
        public ?string $prcVerifiedExpiryDate,
        public string $specimenBanner = self::SYNTHETIC_SPECIMEN_BANNER,
        public int $versionNumber = 1,
        public ?int $replacesCertificateId = null,
        public ?string $replacesControlNumberLiteral = null,
    ) {}

    public static function fromRecords(
        Member $member,
        FiscalYear $fiscalYear,
        ReturnedControlNumber $returnedControl,
        PrcLicenceVerification $prcVerification,
        string $certificateDate,
        int $versionNumber = 1,
        ?int $replacesCertificateId = null,
        ?string $replacesControlNumberLiteral = null,
    ): self {
        return new self(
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
            certificateDate: $certificateDate,
            expiresOn: $fiscalYear->ends_on->toDateString(),
            prcLicenceVerificationId: $prcVerification->id,
            prcVerifiedNumber: $prcVerification->verified_prc_number,
            prcVerifiedExpiryDate: $prcVerification->verified_expiry_date?->toDateString(),
            versionNumber: $versionNumber,
            replacesCertificateId: $replacesCertificateId,
            replacesControlNumberLiteral: $replacesControlNumberLiteral,
        );
    }

    /** @return array<string, int|string|null> */
    public function toSnapshotArray(): array
    {
        $snapshot = [
            'member_id' => $this->memberId,
            'member_full_name' => $this->memberFullName,
            'pma_number' => $this->pmaNumber,
            'prc_number' => $this->prcNumber,
            'membership_classification' => $this->membershipClassification,
            'standing' => $this->standing,
            'standing_label' => $this->standingLabel,
            'fiscal_year_id' => $this->fiscalYearId,
            'fiscal_year_label' => $this->fiscalYearLabel,
            'control_number_literal' => $this->controlNumberLiteral,
            'control_number_normalized' => $this->controlNumberNormalized,
            'certificate_date' => $this->certificateDate,
            'expires_on' => $this->expiresOn,
            'prc_licence_verification_id' => $this->prcLicenceVerificationId,
            'prc_verified_number' => $this->prcVerifiedNumber,
            'prc_verified_expiry_date' => $this->prcVerifiedExpiryDate,
            'specimen_banner' => $this->specimenBanner,
        ];

        if ($this->versionNumber > 1 || $this->replacesCertificateId !== null) {
            $snapshot['version_number'] = $this->versionNumber;
            $snapshot['replaces_certificate_id'] = $this->replacesCertificateId;
            $snapshot['replaces_control_number_literal'] = $this->replacesControlNumberLiteral;
        }

        return $snapshot;
    }

    public function digest(): string
    {
        return hash('sha256', json_encode($this->toSnapshotArray(), JSON_THROW_ON_ERROR));
    }
}
