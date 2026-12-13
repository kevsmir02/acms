<?php

namespace App\Support\LegacyStaging;

use App\Enums\MemberStanding;

final readonly class MappedLegacyMember
{
    /**
     * @param  list<string>  $designations
     */
    public function __construct(
        public string $firstName,
        public ?string $middleName,
        public string $lastName,
        public ?string $pmaNumber,
        public ?string $prcNumber,
        public ?string $contactEmail,
        public ?string $phone,
        public ?string $mailingAddress,
        public ?string $birthDate,
        public ?string $fieldOfPractice,
        public ?string $licenceExpiryDate,
        public string $baseClassificationName,
        public string $historicalClassification,
        public array $designations,
        public MemberStanding $standing,
        public ?string $parentCategoryRef,
        public ?string $parentCategoryDescription = null,
        public ?string $parentCategoryCreatedAt = null,
        public ?string $parentCategoryUpdatedAt = null,
        public ?bool $parentCategoryIsActive = null,
    ) {}
}
