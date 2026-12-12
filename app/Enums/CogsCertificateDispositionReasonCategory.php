<?php

namespace App\Enums;

enum CogsCertificateDispositionReasonCategory: string
{
    case TypoOrMemberDetail = 'typo_or_member_detail';
    case ControlAssignmentCorrection = 'control_assignment_correction';
    case CertificateDateCorrection = 'certificate_date_correction';
    case OtherAuthorizedCorrection = 'other_authorized_correction';
    case ErroneousIssuance = 'erroneous_issuance';
    case EligibilityDisputed = 'eligibility_disputed';
    case ControlNumberRecalled = 'control_number_recalled';
    case OtherAuthorizedWithdrawal = 'other_authorized_withdrawal';

    public function label(): string
    {
        return match ($this) {
            self::TypoOrMemberDetail => 'Typo or member detail correction',
            self::ControlAssignmentCorrection => 'Control-number assignment correction',
            self::CertificateDateCorrection => 'Certificate date correction',
            self::OtherAuthorizedCorrection => 'Other authorized correction',
            self::ErroneousIssuance => 'Erroneous issuance',
            self::EligibilityDisputed => 'Eligibility disputed or revoked',
            self::ControlNumberRecalled => 'Control number recalled by PMA',
            self::OtherAuthorizedWithdrawal => 'Other authorized withdrawal',
        };
    }

    public function dispositionType(): CogsCertificateDispositionType
    {
        return match ($this) {
            self::TypoOrMemberDetail,
            self::ControlAssignmentCorrection,
            self::CertificateDateCorrection,
            self::OtherAuthorizedCorrection => CogsCertificateDispositionType::Replaced,
            self::ErroneousIssuance,
            self::EligibilityDisputed,
            self::ControlNumberRecalled,
            self::OtherAuthorizedWithdrawal => CogsCertificateDispositionType::Withdrawn,
        };
    }

    /** @return list<self> */
    public static function forType(CogsCertificateDispositionType $type): array
    {
        return array_values(array_filter(
            self::cases(),
            static fn (self $category): bool => $category->dispositionType() === $type,
        ));
    }

    /** @return list<string> */
    public static function valuesForType(CogsCertificateDispositionType $type): array
    {
        return array_map(
            static fn (self $category): string => $category->value,
            self::forType($type),
        );
    }

    /** @return list<array{value: string, label: string}> */
    public static function optionsForType(CogsCertificateDispositionType $type): array
    {
        return array_map(
            static fn (self $category): array => [
                'value' => $category->value,
                'label' => $category->label(),
            ],
            self::forType($type),
        );
    }
}
