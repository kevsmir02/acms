<?php

namespace App\Http\Presenters;

use App\Models\Member;
use App\Models\MemberAdminEvent;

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
     *     isClosed: bool,
     *     closedAt: string|null,
     *     closedByEmail: string|null,
     *     closureReason: string|null,
     *     closureApprovalReference: string|null,
     * }
     */
    public static function staffDetail(Member $member): array
    {
        return [
            ...self::profile($member),
            'historicalClassification' => $member->historical_classification,
            'standing' => self::standing($member),
            'isClosed' => $member->standing->isClosed(),
            'closedAt' => $member->closed_at?->utc()->toIso8601String(),
            'closedByEmail' => $member->relationLoaded('closedBy') ? $member->closedBy?->email : null,
            'closureReason' => $member->closure_reason,
            'closureApprovalReference' => $member->closure_approval_reference,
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
     *     isClosed: bool,
     *     closedAt: string|null,
     *     closedByEmail: string|null,
     *     closureReason: string|null,
     *     closureApprovalReference: string|null,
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
     *     eventType: string,
     *     eventTypeLabel: string,
     *     occurredAt: string,
     *     actorEmail: string|null,
     *     changedFields: list<string>,
     *     priorValues: array<string, mixed>|null,
     *     newValues: array<string, mixed>|null,
     *     externalApprovalReference: string|null,
     *     changeReason: string|null,
     *     isProtectedChange: bool,
     * }
     */
    public static function adminEvent(MemberAdminEvent $event): array
    {
        return [
            'id' => (string) $event->id,
            'eventType' => $event->event_type->value,
            'eventTypeLabel' => $event->event_type->label(),
            'occurredAt' => $event->occurred_at->utc()->toIso8601String(),
            'actorEmail' => $event->relationLoaded('actor') ? $event->actor?->email : null,
            'changedFields' => $event->changed_fields,
            'priorValues' => $event->prior_values,
            'newValues' => $event->new_values,
            'externalApprovalReference' => $event->external_approval_reference,
            'changeReason' => $event->change_reason,
            'isProtectedChange' => $event->is_protected_change,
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
    /**
     * @return array<string, mixed>
     */
    public static function rosterRow(Member $member, bool $includeComparisonFields = false): array
    {
        $row = [
            'id' => (string) $member->id,
            'firstName' => $member->first_name,
            'middleName' => $member->middle_name,
            'lastName' => $member->last_name,
            'pmaNumber' => $member->pma_number,
            'membershipClassification' => $member->membershipClassificationLabel(),
            'standing' => self::standing($member),
            'designations' => self::designations($member),
        ];

        if ($includeComparisonFields) {
            $row['prcNumber'] = $member->prc_number;
            $row['contactEmail'] = $member->contact_email;
            $row['phone'] = $member->phone;
            $row['mailingAddress'] = $member->mailing_address;
            $row['birthDate'] = $member->birth_date?->toDateString();
            $row['fieldOfPractice'] = $member->field_of_practice;
            $row['licenceExpiryDate'] = $member->licence_expiry_date?->toDateString();
        }

        return $row;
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
