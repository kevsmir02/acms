<?php

namespace App\Http\Presenters;

use App\Models\Member;

class MemberPresenter
{
    /**
     * @return array{
     *     id: string,
     *     firstName: string,
     *     middleName: string|null,
     *     lastName: string,
     *     fullName: string,
     *     pmaNumber: string|null,
     *     prcNumber: string|null,
     *     contactEmail: string|null,
     *     phone: string|null,
     *     mailingAddress: string|null,
     *     birthDate: string|null,
     *     fieldOfPractice: string|null,
     *     licenceExpiryDate: string|null,
     *     membershipClassification: string,
     *     designations: list<string>,
     * }
     */
    public static function profile(Member $member): array
    {
        return [
            'id' => (string) $member->id,
            'firstName' => $member->first_name,
            'middleName' => $member->middle_name,
            'lastName' => $member->last_name,
            'fullName' => $member->fullName(),
            'pmaNumber' => $member->pma_number,
            'prcNumber' => $member->prc_number,
            'contactEmail' => $member->contact_email,
            'phone' => $member->phone,
            'mailingAddress' => $member->mailing_address,
            'birthDate' => $member->birth_date?->format('Y-m-d'),
            'fieldOfPractice' => $member->field_of_practice,
            'licenceExpiryDate' => $member->licence_expiry_date?->format('Y-m-d'),
            'membershipClassification' => $member->membershipClassificationLabel(),
            'designations' => self::designations($member),
        ];
    }

    /**
     * @return array{
     *     id: string,
     *     firstName: string,
     *     middleName: string|null,
     *     lastName: string,
     *     fullName: string,
     *     pmaNumber: string|null,
     *     prcNumber: string|null,
     *     contactEmail: string|null,
     *     phone: string|null,
     *     mailingAddress: string|null,
     *     birthDate: string|null,
     *     fieldOfPractice: string|null,
     *     licenceExpiryDate: string|null,
     *     membershipClassification: string,
     *     historicalClassification: string|null,
     *     designations: list<string>,
     *     standing: string,
     * }
     */
    public static function staffDetail(Member $member): array
    {
        return [
            ...self::profile($member),
            'historicalClassification' => $member->historical_classification,
            'standing' => self::standing($member),
        ];
    }

    /**
     * @return array{
     *     id: string,
     *     firstName: string,
     *     middleName: string|null,
     *     lastName: string,
     *     fullName: string,
     *     pmaNumber: string|null,
     *     prcNumber: string|null,
     *     contactEmail: string|null,
     *     phone: string|null,
     *     mailingAddress: string|null,
     *     birthDate: string|null,
     *     fieldOfPractice: string|null,
     *     licenceExpiryDate: string|null,
     *     membershipClassificationId: string,
     *     membershipClassification: string,
     *     historicalClassification: string|null,
     *     designations: list<string>,
     *     standing: string,
     * }
     */
    public static function staffEdit(Member $member): array
    {
        return [
            ...self::staffDetail($member),
            'membershipClassificationId' => (string) $member->membership_classification_id,
        ];
    }

    /**
     * @return array{
     *     id: string,
     *     firstName: string,
     *     middleName: string|null,
     *     lastName: string,
     *     pmaNumber: string|null,
     *     membershipClassification: string,
     *     standing: string,
     *     designations: list<string>,
     * }
     */
    public static function rosterRow(Member $member): array
    {
        return [
            'id' => (string) $member->id,
            'firstName' => $member->first_name,
            'middleName' => $member->middle_name,
            'lastName' => $member->last_name,
            'pmaNumber' => $member->pma_number,
            'membershipClassification' => $member->membershipClassificationLabel(),
            'standing' => self::standing($member),
            'designations' => self::designations($member),
        ];
    }

    /**
     * @return list<string>
     */
    private static function designations(Member $member): array
    {
        return array_values(array_filter(
            $member->designations ?? [],
            static fn (mixed $item): bool => is_string($item),
        ));
    }

    private static function standing(Member $member): string
    {
        return $member->standing->value;
    }
}
