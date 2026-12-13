<?php

namespace App\Support\LegacyStaging;

use App\Enums\LegacySourceCollection;
use App\Enums\MemberStanding;
use App\Enums\SocietyDesignation;
use App\Models\LegacyStagedRecord;
use Carbon\CarbonImmutable;

class LegacyMemberRecordMapper
{
    private const string SENTINEL_ZERO_DATE_PATTERN = '/^0000-00-00(?:[ T]00:00:00(?:\.\d+)?)?$/';

    /** @var list<string> */
    private const array PLACEHOLDER_TOKENS = [
        'n/a',
        'na',
        'none',
        'null',
        'nil',
        'tbd',
        'pending',
        'unknown',
        'placeholder',
        'dummy',
        'temp',
        'test',
        'test user',
        'sample placeholder',
        'xxx',
        'xxxx',
        'xxxxx',
    ];

    /** @var list<string> */
    private const array PLACEHOLDER_EMAIL_LOCAL_PARTS = [
        'n/a',
        'na',
        'none',
        'null',
        'tbd',
        'unknown',
        'placeholder',
        'dummy',
        'noreply',
        'no-reply',
        'test',
    ];

    /**
     * @return array{mapped: MappedLegacyMember|null, holdCode?: string|null, holdReason?: string|null, errorCode: string|null, errorReason: string|null}
     */
    public function map(LegacyStagedRecord $record, LegacyConversionRunContext $context): array
    {
        $payload = LegacyPayloadSanitizer::stripCredentials($record->raw_payload);
        $recordRef = $record->legacy_source_record_ref;

        $levelAccess = $this->extractNonEmptyString($payload, ['level_access']);

        if ($levelAccess !== null && in_array(strtolower($levelAccess), ['admin', 'administrator', 'staff'], true)) {
            return [
                'mapped' => null,
                'holdCode' => 'administrative_legacy_account',
                'holdReason' => sprintf(
                    'Users record "%s" carries legacy administrative level_access "%s" and is held separate from society Member records under ADR 0003.',
                    $recordRef,
                    $levelAccess,
                ),
                'errorCode' => null,
                'errorReason' => null,
            ];
        }

        $categoryRef = $this->extractReferenceString($payload['member_category_id'] ?? null);
        $parentCategoryRecord = null;

        if ($categoryRef !== null) {
            $parentCategoryRecord = $context->findStagedRecord(LegacySourceCollection::MemberCategory, $categoryRef);

            if (! $parentCategoryRecord instanceof LegacyStagedRecord) {
                return [
                    'mapped' => null,
                    'errorCode' => 'missing_parent_category',
                    'errorReason' => sprintf(
                        'Users record "%s" references missing parent member_category "%s".',
                        $recordRef,
                        $categoryRef,
                    ),
                ];
            }
        }

        $firstName = $this->extractNonEmptyString($payload, ['first_name']);
        $middleName = $this->extractNonEmptyString($payload, ['middle_name']);
        $lastName = $this->extractNonEmptyString($payload, ['last_name']);

        if ($firstName === null || $lastName === null) {
            return [
                'mapped' => null,
                'errorCode' => 'invalid_member_payload',
                'errorReason' => sprintf('Users record "%s" is missing required first_name or last_name.', $recordRef),
            ];
        }

        if ($this->isPlaceholderToken($firstName) || $this->isPlaceholderToken($lastName)) {
            return [
                'mapped' => null,
                'errorCode' => 'placeholder_collision',
                'errorReason' => sprintf('Users record "%s" contains a placeholder name token.', $recordRef),
            ];
        }

        $pmaNumber = $this->extractNonEmptyString($payload, ['pma_number']);
        $prcNumber = $this->extractNonEmptyString($payload, ['prc_number']);

        if ($pmaNumber !== null && $this->isPlaceholderIdentifier($pmaNumber)) {
            return [
                'mapped' => null,
                'errorCode' => 'placeholder_collision',
                'errorReason' => sprintf('Users record "%s" contains a placeholder PMA number "%s".', $recordRef, $pmaNumber),
            ];
        }

        if ($prcNumber !== null && $this->isPlaceholderIdentifier($prcNumber)) {
            return [
                'mapped' => null,
                'errorCode' => 'placeholder_collision',
                'errorReason' => sprintf('Users record "%s" contains a placeholder PRC number "%s".', $recordRef, $prcNumber),
            ];
        }

        $contactEmail = $this->extractNonEmptyString($payload, ['contact_email', 'email']);

        if ($contactEmail !== null && $this->isPlaceholderEmail($contactEmail)) {
            return [
                'mapped' => null,
                'errorCode' => 'placeholder_collision',
                'errorReason' => sprintf('Users record "%s" contains a placeholder contact email.', $recordRef),
            ];
        }

        $parentCategoryLabel = $parentCategoryRecord !== null
            ? $this->extractNonEmptyString($parentCategoryRecord->raw_payload, ['name', 'category_name', 'title'])
            : null;
        $userCategoryLabel = $this->extractNonEmptyString($payload, ['category_name', 'recorded_classification']);
        $rawHistoricalLabel = $userCategoryLabel ?? $parentCategoryLabel;

        if ($rawHistoricalLabel === null) {
            return [
                'mapped' => null,
                'errorCode' => 'missing_parent_category',
                'errorReason' => sprintf('Users record "%s" has no resolvable legacy membership classification.', $recordRef),
            ];
        }

        [$baseClassificationName, $extractedDesignations] = $this->parseHistoricalClassification($rawHistoricalLabel);
        $explicitDesignations = is_array($payload['designations'] ?? null) ? $payload['designations'] : [];
        $designations = SocietyDesignation::canonicalize(array_merge($extractedDesignations, $explicitDesignations));

        $standingResult = $this->parseStanding($payload, $record->recorded_status, $recordRef);

        if ($standingResult['standing'] === null) {
            return [
                'mapped' => null,
                'errorCode' => 'invalid_member_standing',
                'errorReason' => $standingResult['errorReason'],
            ];
        }

        $birthDateResult = $this->parseDateField($payload, ['birth_date', 'date_of_birth', 'birthday'], $recordRef, 'birth_date');

        if ($birthDateResult['errorReason'] !== null) {
            return [
                'mapped' => null,
                'errorCode' => 'invalid_member_date',
                'errorReason' => $birthDateResult['errorReason'],
            ];
        }

        $licenceExpiryResult = $this->parseDateField($payload, ['licence_expiry_date', 'license_expiry_date', 'prc_expiry_date', 'expiration_date'], $recordRef, 'licence_expiry_date');

        if ($licenceExpiryResult['errorReason'] !== null) {
            return [
                'mapped' => null,
                'errorCode' => 'invalid_member_date',
                'errorReason' => $licenceExpiryResult['errorReason'],
            ];
        }

        $parentCategoryPayload = $parentCategoryRecord !== null
            ? LegacyPayloadSanitizer::stripCredentials($parentCategoryRecord->raw_payload)
            : [];

        $parentCategoryDescription = $this->extractNonEmptyString($parentCategoryPayload, ['description']);
        $parentCategoryCreatedAt = $this->extractNonEmptyString($parentCategoryPayload, ['created_at']);
        $parentCategoryUpdatedAt = $this->extractNonEmptyString($parentCategoryPayload, ['updated_at']);
        $rawCategoryIsActive = $parentCategoryPayload['is_active'] ?? null;
        $parentCategoryIsActive = match (true) {
            is_bool($rawCategoryIsActive) => $rawCategoryIsActive,
            is_int($rawCategoryIsActive) => $rawCategoryIsActive === 1,
            is_string($rawCategoryIsActive) && in_array(trim($rawCategoryIsActive), ['0', '1'], true) => trim($rawCategoryIsActive) === '1',
            default => null,
        };

        return [
            'mapped' => new MappedLegacyMember(
                firstName: $firstName,
                middleName: $middleName,
                lastName: $lastName,
                pmaNumber: $pmaNumber,
                prcNumber: $prcNumber,
                contactEmail: $contactEmail,
                phone: $this->extractNonEmptyString($payload, ['phone', 'contact_number', 'contact_num', 'mobile']),
                mailingAddress: $this->extractNonEmptyString($payload, ['mailing_address', 'address']),
                birthDate: $birthDateResult['date'],
                fieldOfPractice: $this->extractNonEmptyString($payload, ['field_of_practice', 'specialty']),
                licenceExpiryDate: $licenceExpiryResult['date'],
                baseClassificationName: $baseClassificationName,
                historicalClassification: $rawHistoricalLabel,
                designations: $designations,
                standing: $standingResult['standing'],
                parentCategoryRef: $categoryRef,
                parentCategoryDescription: $parentCategoryDescription,
                parentCategoryCreatedAt: $parentCategoryCreatedAt,
                parentCategoryUpdatedAt: $parentCategoryUpdatedAt,
                parentCategoryIsActive: $parentCategoryIsActive,
            ),
            'errorCode' => null,
            'errorReason' => null,
        ];
    }

    /**
     * @return array{0: string, 1: list<string>}
     */
    private function parseHistoricalClassification(string $rawLabel): array
    {
        $trimmed = trim($rawLabel);
        $detectedDesignations = [];
        $working = $trimmed;

        $designationPatterns = [
            SocietyDesignation::PastPresident->value => '/(?:\s*[-–—\/|,]\s*|\s*\(\s*)past\s+president(?:\s*\))?/i',
            SocietyDesignation::Officer->value => '/(?:\s*[-–—\/|,]\s*|\s*\(\s*)officer(?:\s*\))?/i',
        ];

        foreach ($designationPatterns as $canonicalDesignation => $pattern) {
            if (preg_match($pattern, $working) === 1) {
                $detectedDesignations[] = $canonicalDesignation;
                $working = (string) preg_replace($pattern, '', $working);
            }
        }

        $base = trim((string) preg_replace('/\s{2,}/', ' ', $working), " \t\n\r\0\x0B-/|,()");

        if ($base === '') {
            $base = $trimmed;
        }

        return [$base, SocietyDesignation::canonicalize($detectedDesignations)];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{standing: MemberStanding|null, errorReason: string|null}
     */
    private function parseStanding(array $payload, ?string $recordedStatus, string $recordRef): array
    {
        $rawStanding = $this->extractNonEmptyString($payload, ['standing', 'status']) ?? $recordedStatus;

        if ($rawStanding === null || trim($rawStanding) === '') {
            $levelAccess = $this->extractNonEmptyString($payload, ['level_access']);

            if ($levelAccess !== null && strtolower($levelAccess) === 'user') {
                return ['standing' => MemberStanding::Active, 'errorReason' => null];
            }

            return [
                'standing' => null,
                'errorReason' => sprintf('Users record "%s" is missing an explicit membership standing/status.', $recordRef),
            ];
        }

        return match (strtolower(trim($rawStanding))) {
            'active' => ['standing' => MemberStanding::Active, 'errorReason' => null],
            'inactive' => ['standing' => MemberStanding::Inactive, 'errorReason' => null],
            'resigned' => ['standing' => MemberStanding::Resigned, 'errorReason' => null],
            default => [
                'standing' => null,
                'errorReason' => sprintf('Users record "%s" has unsupported standing/status "%s".', $recordRef, $rawStanding),
            ],
        };
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  list<string>  $keys
     * @return array{date: string|null, errorReason: string|null}
     */
    private function parseDateField(array $payload, array $keys, string $recordRef, string $fieldLabel): array
    {
        $raw = $this->extractNonEmptyString($payload, $keys);

        if ($raw === null) {
            return ['date' => null, 'errorReason' => null];
        }

        if (preg_match(self::SENTINEL_ZERO_DATE_PATTERN, $raw) === 1) {
            return ['date' => null, 'errorReason' => null];
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) === 1) {
            $parsed = CarbonImmutable::createFromFormat('!Y-m-d', $raw, 'UTC');

            if ($parsed instanceof CarbonImmutable && $parsed->format('Y-m-d') === $raw) {
                return ['date' => $raw, 'errorReason' => null];
            }
        }

        return [
            'date' => null,
            'errorReason' => sprintf('Users record "%s" has invalid %s value "%s".', $recordRef, $fieldLabel, $raw),
        ];
    }

    private function isPlaceholderToken(string $value): bool
    {
        $normalized = strtolower(trim((string) preg_replace('/\s+/', ' ', $value)));

        if ($normalized === '') {
            return true;
        }

        if (in_array($normalized, self::PLACEHOLDER_TOKENS, true)) {
            return true;
        }

        return preg_match('/^(?:0+|[-_.*?#]+)$/', $normalized) === 1;
    }

    private function isPlaceholderIdentifier(string $value): bool
    {
        if ($this->isPlaceholderToken($value)) {
            return true;
        }

        $compact = strtolower(str_replace([' ', '-', '_', '.'], '', $value));

        return preg_match('/^0+$/', $compact) === 1
            || in_array($compact, ['na', 'none', 'tbd', 'unknown', 'placeholder', 'dummy', 'pending'], true);
    }

    private function isPlaceholderEmail(string $email): bool
    {
        if ($this->isPlaceholderToken($email)) {
            return true;
        }

        $normalized = strtolower(trim($email));

        if (! str_contains($normalized, '@')) {
            return true;
        }

        [$localPart] = explode('@', $normalized, 2);

        return in_array($localPart, self::PLACEHOLDER_EMAIL_LOCAL_PARTS, true);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  list<string>  $keys
     */
    private function extractNonEmptyString(array $payload, array $keys): ?string
    {
        foreach ($keys as $key) {
            $value = $payload[$key] ?? null;

            if (is_string($value)) {
                $trimmed = trim($value);

                if ($trimmed !== '') {
                    return $trimmed;
                }
            }
        }

        return null;
    }

    private function extractReferenceString(mixed $value): ?string
    {
        if (is_int($value)) {
            return (string) $value;
        }

        if (is_string($value) && trim($value) !== '') {
            return trim($value);
        }

        return null;
    }
}
