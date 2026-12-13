<?php

namespace App\Support\LegacyStaging;

use App\Enums\FeeScheduleComponentType;
use App\Enums\LegacySourceCollection;
use App\Enums\ObligationProvenanceSource;
use App\Models\LegacyStagedRecord;
use App\Support\Finance\ManilaReportMonth;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Throwable;

class LegacyObligationRecordMapper
{
    private const string SENTINEL_ZERO_DATE_PATTERN = '/^0000-00-00(?:[ T]00:00:00(?:\.\d+)?)?$/';

    private const array EXEMPT_STATUSES = [
        'EXEMPT',
        'EXEMPTED',
        'WAIVED',
    ];

    public function __construct(
        private readonly LegacyChronologyInspector $chronologyInspector,
    ) {}

    public function resolveParentRecord(
        LegacyStagedRecord $record,
        LegacyConversionRunContext $context,
    ): ?LegacyStagedRecord {
        $payload = LegacyPayloadSanitizer::stripCredentials($record->raw_payload);
        $collection = $record->legacy_source_collection;

        if ($collection === LegacySourceCollection::UserPayments) {
            $paymentId = $this->extractReferenceString($payload['payment_id'] ?? null);

            return $paymentId !== null ? $context->findStagedRecord(LegacySourceCollection::Payments, $paymentId) : null;
        }

        if ($collection === LegacySourceCollection::UserPaymentsArchive2024) {
            $paymentId = $this->extractReferenceString($payload['payment_id'] ?? null);

            return $paymentId !== null ? $context->findStagedRecord(LegacySourceCollection::PaymentsArchive2024, $paymentId) : null;
        }

        if ($collection === LegacySourceCollection::UserBalance) {
            $balanceId = $this->extractReferenceString($payload['balance_id'] ?? null);

            return $balanceId !== null ? $context->findStagedRecord(LegacySourceCollection::Balance, $balanceId) : null;
        }

        return null;
    }

    public function extractUserReference(LegacyStagedRecord $record): ?string
    {
        $payload = LegacyPayloadSanitizer::stripCredentials($record->raw_payload);

        return $this->extractReferenceString($payload['user_id'] ?? null);
    }

    /**
     * @param  list<string>  $dispositionNotes
     * @return array{mapped: MappedLegacyObligation|null, errorCode: string|null, errorReason: string|null}
     */
    public function map(
        LegacyStagedRecord $record,
        LegacyConversionRunContext $context,
        array $dispositionNotes = [],
    ): array {
        $payload = LegacyPayloadSanitizer::stripCredentials($record->raw_payload);
        $parentRecord = $this->resolveParentRecord($record, $context);
        $parentPayload = $parentRecord !== null
            ? LegacyPayloadSanitizer::stripCredentials($parentRecord->raw_payload)
            : [];

        $amountResult = $this->resolveAmountOwed($record, $payload, $parentRecord, $parentPayload);

        if ($amountResult['amount'] === null) {
            return [
                'mapped' => null,
                'errorCode' => $amountResult['errorCode'],
                'errorReason' => $amountResult['errorReason'],
            ];
        }

        $amountOwed = $amountResult['amount'];
        $legacyAmountPaid = $this->extractOptionalMoney($payload, ['amount_paid']);
        $legacyAmountPaidRaw = $legacyAmountPaid?->toDecimalString();

        $hasSignedAmountException = $amountOwed->isNegative()
            || ($legacyAmountPaid !== null && $legacyAmountPaid->isNegative())
            || ($record->recorded_amount !== null && $record->recorded_amount->isNegative())
            || ($parentRecord?->recorded_amount !== null && $parentRecord->recorded_amount->isNegative());

        $hasZeroAmountException = $amountOwed->isZero();

        $exemptionResult = $this->resolveExemptionBasis($record, $payload, $parentPayload, $amountOwed, $dispositionNotes);
        $exemptionBasis = $exemptionResult['basis'];
        $hasExplicitExemptionEvidence = $exemptionResult['hasExplicitEvidence'];

        $isBundled = $this->isBundled($record, $payload, $parentPayload);
        $componentBreakdown = $this->resolveComponentBreakdown($record, $parentPayload, $amountOwed, $isBundled);

        $provenanceSource = $this->resolveProvenanceSource($record->legacy_source_collection, $payload);

        $assignmentResult = $this->resolveAssignmentTimestamp($payload);

        if ($assignmentResult['errorReason'] !== null) {
            return [
                'mapped' => null,
                'errorCode' => 'invalid_assignment_timestamp',
                'errorReason' => $assignmentResult['errorReason'],
            ];
        }

        $canonicalFiscalYearLabel = $this->resolveCanonicalFiscalYearLabel($payload, $parentPayload);
        $coveredPeriodLabel = $this->resolveCoveredPeriodLabel(
            $payload,
            $parentPayload,
            $canonicalFiscalYearLabel,
            $provenanceSource,
        );

        $balanceDefinitionTitle = $this->resolveBalanceDefinitionTitle(
            $record,
            $payload,
            $parentRecord,
            $parentPayload,
            $provenanceSource,
        );
        $balanceDefinitionDescription = $this->resolveBalanceDefinitionDescription($parentRecord, $provenanceSource);

        $provenanceNotes = $this->buildProvenanceNotes(
            $record,
            $parentRecord,
            $isBundled,
            $legacyAmountPaid,
            $dispositionNotes,
        );

        $parentInputHash = $parentRecord !== null ? $context->inputHashFor($parentRecord) : null;

        return [
            'mapped' => new MappedLegacyObligation(
                balanceDefinitionTitle: $balanceDefinitionTitle,
                balanceDefinitionDescription: $balanceDefinitionDescription,
                amountOwed: $amountOwed,
                componentBreakdown: $componentBreakdown,
                exemptionBasis: $exemptionBasis,
                canonicalFiscalYearLabel: $canonicalFiscalYearLabel,
                coveredPeriodLabel: $coveredPeriodLabel,
                provenanceSource: $provenanceSource,
                provenanceNotes: $provenanceNotes,
                assignedAt: $assignmentResult['assignedAt'],
                assignedDateUnknown: $assignmentResult['assignedDateUnknown'],
                parentDefinitionCollection: $parentRecord?->legacy_source_collection->value,
                parentDefinitionRef: $parentRecord?->legacy_source_record_ref,
                parentInputHash: $parentInputHash,
                isBundled: $isBundled,
                hasSignedAmountException: $hasSignedAmountException,
                hasZeroAmountException: $hasZeroAmountException,
                hasExplicitExemptionEvidence: $hasExplicitExemptionEvidence,
                legacyAmountPaidRaw: $legacyAmountPaidRaw,
            ),
            'errorCode' => null,
            'errorReason' => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $parentPayload
     * @return array{amount: Money|null, errorCode: string|null, errorReason: string|null}
     */
    private function resolveAmountOwed(
        LegacyStagedRecord $record,
        array $payload,
        ?LegacyStagedRecord $parentRecord,
        array $parentPayload,
    ): array {
        $collection = $record->legacy_source_collection;
        $candidates = $collection->isUserPaymentCollection()
            ? [
                $payload['amount_due'] ?? null,
                $parentPayload['amount'] ?? null,
                $parentRecord?->recorded_amount,
                $payload['amount'] ?? null,
            ]
            : [
                $payload['amount_to_pay'] ?? null,
                $payload['amount'] ?? null,
                $record->recorded_amount,
                $parentPayload['amount'] ?? null,
                $parentRecord?->recorded_amount,
            ];

        foreach ($candidates as $candidate) {
            if ($candidate === null || (is_string($candidate) && trim($candidate) === '')) {
                continue;
            }

            if (is_float($candidate)) {
                return [
                    'amount' => null,
                    'errorCode' => 'invalid_monetary_amount',
                    'errorReason' => sprintf(
                        'Record %s::%s encodes monetary amount as float instead of exact decimal string.',
                        $collection->value,
                        $record->legacy_source_record_ref,
                    ),
                ];
            }

            $money = Money::tryFromInput($candidate);

            if ($money === null) {
                return [
                    'amount' => null,
                    'errorCode' => 'invalid_monetary_amount',
                    'errorReason' => sprintf(
                        'Record %s::%s contains an unparseable exact monetary amount.',
                        $collection->value,
                        $record->legacy_source_record_ref,
                    ),
                ];
            }

            return [
                'amount' => $money,
                'errorCode' => null,
                'errorReason' => null,
            ];
        }

        return [
            'amount' => null,
            'errorCode' => 'missing_obligation_amount',
            'errorReason' => sprintf(
                'Record %s::%s has no authoritative amount_due or balance amount.',
                $collection->value,
                $record->legacy_source_record_ref,
            ),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $parentPayload
     * @param  list<string>  $dispositionNotes
     * @return array{basis: array{ruleLabel: string|null, notes: string|null, exemptComponents: list<string>}|null, hasExplicitEvidence: bool}
     */
    private function resolveExemptionBasis(
        LegacyStagedRecord $record,
        array $payload,
        array $parentPayload,
        Money $amountOwed,
        array $dispositionNotes,
    ): array {
        $isExemptFlag = ($payload['is_exempt'] ?? false) === true || ($parentPayload['is_exempt'] ?? false) === true;
        $status = $record->recorded_status !== null ? strtoupper(trim($record->recorded_status)) : '';
        $isExemptStatus = in_array($status, self::EXEMPT_STATUSES, true);

        $rawBasis = is_array($payload['exemption_basis'] ?? null)
            ? $payload['exemption_basis']
            : (is_array($parentPayload['exemption_basis'] ?? null) ? $parentPayload['exemption_basis'] : null);

        $ruleLabel = $this->extractNonEmptyString($payload, ['exemption_rule_label', 'exemption_rule'])
            ?? ($rawBasis !== null ? $this->extractNonEmptyString($rawBasis, ['ruleLabel', 'rule_label']) : null)
            ?? $this->extractNonEmptyString($parentPayload, ['exemption_rule_label', 'exemption_rule']);

        $notes = $this->extractNonEmptyString($payload, ['exemption_notes', 'exemption_reason'])
            ?? ($rawBasis !== null ? $this->extractNonEmptyString($rawBasis, ['notes', 'reason']) : null)
            ?? $this->extractNonEmptyString($parentPayload, ['exemption_notes', 'exemption_reason']);

        $rawExemptComponents = $payload['exempt_components']
            ?? ($rawBasis['exemptComponents'] ?? $rawBasis['exempt_components'] ?? null)
            ?? ($parentPayload['exempt_components'] ?? null);

        $exemptComponents = [];

        if (is_array($rawExemptComponents)) {
            foreach ($rawExemptComponents as $component) {
                if (! is_string($component)) {
                    continue;
                }

                $mappedType = $this->normalizeComponentType($component);

                if ($mappedType !== null) {
                    $exemptComponents[] = $mappedType->value;
                }
            }

            $exemptComponents = array_values(array_unique($exemptComponents));
        }

        $hasExplicitEvidence = $isExemptFlag
            || $isExemptStatus
            || $ruleLabel !== null
            || $notes !== null
            || $exemptComponents !== [];

        if (! $hasExplicitEvidence) {
            if ($amountOwed->isZero() && $dispositionNotes !== []) {
                return [
                    'basis' => [
                        'ruleLabel' => 'Approved Legacy Zero Exemption',
                        'notes' => mb_substr(implode(' | ', $dispositionNotes), 0, 500),
                        'exemptComponents' => [],
                    ],
                    'hasExplicitEvidence' => false,
                ];
            }

            return [
                'basis' => null,
                'hasExplicitEvidence' => false,
            ];
        }

        $combinedNotes = $notes;

        if ($dispositionNotes !== []) {
            $dispositionSummary = implode(' | ', $dispositionNotes);
            $combinedNotes = $combinedNotes !== null
                ? $combinedNotes.' | '.$dispositionSummary
                : $dispositionSummary;
        }

        return [
            'basis' => [
                'ruleLabel' => $ruleLabel ?? 'Approved Legacy Exemption',
                'notes' => $combinedNotes !== null ? mb_substr($combinedNotes, 0, 500) : null,
                'exemptComponents' => $exemptComponents,
            ],
            'hasExplicitEvidence' => true,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $parentPayload
     */
    private function isBundled(
        LegacyStagedRecord $record,
        array $payload,
        array $parentPayload,
    ): bool {
        if ($record->legacy_source_collection === LegacySourceCollection::UserBalance) {
            return true;
        }

        if (($payload['is_bundled'] ?? null) === true || ($parentPayload['is_bundled'] ?? null) === true) {
            return true;
        }

        $components = $parentPayload['components'] ?? null;

        if (! is_array($components) || $components === []) {
            return true;
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $parentPayload
     * @return list<array{componentType: string, label: string, amount: string, isExempt: bool, sortOrder: int}>|null
     */
    private function resolveComponentBreakdown(
        LegacyStagedRecord $record,
        array $parentPayload,
        Money $amountOwed,
        bool $isBundled,
    ): ?array {
        if ($isBundled || $record->legacy_source_collection === LegacySourceCollection::UserBalance || ! $amountOwed->isPositive()) {
            return null;
        }

        $rawComponents = $parentPayload['components'] ?? null;

        if (! is_array($rawComponents) || $rawComponents === []) {
            return null;
        }

        $breakdown = [];
        $componentAmounts = [];
        $sortOrder = 0;

        foreach ($rawComponents as $component) {
            if (! is_array($component)) {
                return null;
            }

            $rawType = is_string($component['type'] ?? null) ? $component['type'] : '';
            $componentType = $this->normalizeComponentType($rawType) ?? FeeScheduleComponentType::AdditionalFee;
            $rawAmount = $component['amount'] ?? null;

            if (is_float($rawAmount)) {
                return null;
            }

            $money = Money::tryFromInput($rawAmount);

            if ($money === null || $money->isNegative()) {
                return null;
            }

            $label = $this->extractNonEmptyString($component, ['label', 'name']) ?? $componentType->defaultLabel();
            $isExempt = ($component['is_exempt'] ?? false) === true || $money->isZero();

            $breakdown[] = [
                'componentType' => $componentType->value,
                'label' => $label,
                'amount' => $money->toDecimalString(),
                'isExempt' => $isExempt,
                'sortOrder' => $sortOrder,
            ];
            $componentAmounts[] = $money;
            $sortOrder++;
        }

        if (! Money::sum($componentAmounts)->equals($amountOwed)) {
            return null;
        }

        return $breakdown;
    }

    private function normalizeComponentType(string $rawType): ?FeeScheduleComponentType
    {
        return match (strtolower(trim($rawType))) {
            'pma_dues', 'pma' => FeeScheduleComponentType::PmaDues,
            'acms_dues', 'acms' => FeeScheduleComponentType::AcmsDues,
            'mutual_aid', 'mutual_aid_dues' => FeeScheduleComponentType::MutualAidDues,
            'additional_fee', 'additional' => FeeScheduleComponentType::AdditionalFee,
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function resolveProvenanceSource(
        LegacySourceCollection $collection,
        array $payload,
    ): ObligationProvenanceSource {
        if ($collection === LegacySourceCollection::UserPayments) {
            return ObligationProvenanceSource::LegacyCurrent;
        }

        if ($collection === LegacySourceCollection::UserPaymentsArchive2024) {
            return ObligationProvenanceSource::LegacyArchive;
        }

        $explicit = $this->extractNonEmptyString($payload, ['provenance_source']);

        if ($explicit !== null) {
            $parsed = ObligationProvenanceSource::tryFrom($explicit);

            if ($parsed instanceof ObligationProvenanceSource) {
                return $parsed;
            }
        }

        return ObligationProvenanceSource::PaperRecord;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{assignedAt: CarbonImmutable|null, assignedDateUnknown: bool, errorReason: string|null}
     */
    private function resolveAssignmentTimestamp(array $payload): array
    {
        $markedUnknown = ($payload['assigned_date_unknown'] ?? false) === true
            || ($payload['assignment_date_unknown'] ?? false) === true;

        $rawValue = $this->extractNonEmptyString($payload, ['assigned_at', 'assessed_at', 'assigned_date']);

        if ($markedUnknown || $rawValue === null) {
            return [
                'assignedAt' => null,
                'assignedDateUnknown' => true,
                'errorReason' => null,
            ];
        }

        if (preg_match(self::SENTINEL_ZERO_DATE_PATTERN, $rawValue) === 1) {
            return [
                'assignedAt' => null,
                'assignedDateUnknown' => true,
                'errorReason' => null,
            ];
        }

        $parsed = $this->parseTimestampToUtc($rawValue);

        if ($parsed === null) {
            return [
                'assignedAt' => null,
                'assignedDateUnknown' => true,
                'errorReason' => sprintf('Invalid assignment timestamp "%s".', $rawValue),
            ];
        }

        return [
            'assignedAt' => $parsed,
            'assignedDateUnknown' => false,
            'errorReason' => null,
        ];
    }

    private function parseTimestampToUtc(string $rawValue): ?CarbonImmutable
    {
        $trimmed = trim($rawValue);

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed) === 1) {
            try {
                return CarbonImmutable::createFromFormat('!Y-m-d', $trimmed, ManilaReportMonth::TIMEZONE)
                    ?->utc();
            } catch (Throwable) {
                return null;
            }
        }

        $hasExplicitTimezone = preg_match('/(?:Z|[+-]\d{2}:?\d{2})$/i', $trimmed) === 1;

        try {
            $parsed = $hasExplicitTimezone
                ? CarbonImmutable::parse($trimmed)
                : CarbonImmutable::parse($trimmed, ManilaReportMonth::TIMEZONE);

            return $parsed->utc();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $parentPayload
     */
    private function resolveCanonicalFiscalYearLabel(array $payload, array $parentPayload): ?string
    {
        $fromRowPeriod = $this->extractFiscalYearFromBoundaries($payload);

        if ($fromRowPeriod !== null) {
            return $fromRowPeriod;
        }

        $fromRowFields = $this->chronologyInspector->extractCanonicalFiscalYearLabel($payload);

        if ($fromRowFields !== null) {
            return $fromRowFields;
        }

        $fromParentPeriod = $this->extractFiscalYearFromBoundaries($parentPayload);

        if ($fromParentPeriod !== null) {
            return $fromParentPeriod;
        }

        return $this->chronologyInspector->extractCanonicalFiscalYearLabel($parentPayload);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function extractFiscalYearFromBoundaries(array $payload): ?string
    {
        $periodStart = $this->extractNonEmptyString($payload, ['period_start']);
        $periodEnd = $this->extractNonEmptyString($payload, ['period_end']);

        if ($periodStart === null || $periodEnd === null) {
            return null;
        }

        if (
            preg_match('/^(\d{4})-06-01$/', $periodStart, $startMatches) !== 1
            || preg_match('/^(\d{4})-05-31$/', $periodEnd, $endMatches) !== 1
        ) {
            return null;
        }

        $startYear = (int) $startMatches[1];
        $endYear = (int) $endMatches[1];

        if ($endYear !== ($startYear + 1)) {
            return null;
        }

        return sprintf('%04d-%04d', $startYear, $endYear);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $parentPayload
     */
    private function resolveCoveredPeriodLabel(
        array $payload,
        array $parentPayload,
        ?string $canonicalFiscalYearLabel,
        ObligationProvenanceSource $provenanceSource,
    ): string {
        $ownCovered = $this->extractNonEmptyString($payload, ['covered_period', 'covered_period_label']);

        if ($ownCovered !== null) {
            return mb_substr($ownCovered, 0, 128);
        }

        $periodStart = $this->extractNonEmptyString($payload, ['period_start']);
        $periodEnd = $this->extractNonEmptyString($payload, ['period_end']);

        if (
            $periodStart !== null
            && $periodEnd !== null
            && preg_match(self::SENTINEL_ZERO_DATE_PATTERN, $periodStart) !== 1
            && preg_match(self::SENTINEL_ZERO_DATE_PATTERN, $periodEnd) !== 1
        ) {
            return mb_substr($periodStart.'..'.$periodEnd, 0, 128);
        }

        if ($canonicalFiscalYearLabel !== null) {
            return 'FY '.$canonicalFiscalYearLabel;
        }

        $parentCovered = $this->extractNonEmptyString($parentPayload, ['covered_period', 'covered_period_label']);

        if ($parentCovered !== null) {
            return mb_substr($parentCovered, 0, 128);
        }

        return sprintf('Unspecified Period (%s)', $provenanceSource->label());
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $parentPayload
     */
    private function resolveBalanceDefinitionTitle(
        LegacyStagedRecord $record,
        array $payload,
        ?LegacyStagedRecord $parentRecord,
        array $parentPayload,
        ObligationProvenanceSource $provenanceSource,
    ): string {
        $title = $this->extractNonEmptyString($parentPayload, ['title', 'label', 'name'])
            ?? $this->extractNonEmptyString($payload, ['title', 'label', 'name']);

        if ($title !== null) {
            return mb_substr($title, 0, 128);
        }

        if ($parentRecord !== null) {
            return mb_substr(
                sprintf(
                    'Legacy %s Definition #%s',
                    $provenanceSource->label(),
                    $parentRecord->legacy_source_record_ref,
                ),
                0,
                128,
            );
        }

        return mb_substr(
            sprintf(
                'Legacy %s Obligation (%s)',
                $provenanceSource->label(),
                $record->legacy_source_collection->value,
            ),
            0,
            128,
        );
    }

    private function resolveBalanceDefinitionDescription(
        ?LegacyStagedRecord $parentRecord,
        ObligationProvenanceSource $provenanceSource,
    ): string {
        if ($parentRecord !== null) {
            return sprintf(
                'Converted from legacy %s definition #%s (%s).',
                $parentRecord->legacy_source_collection->value,
                $parentRecord->legacy_source_record_ref,
                $provenanceSource->label(),
            );
        }

        return sprintf('Converted from legacy %s obligation records.', $provenanceSource->label());
    }

    /**
     * @param  list<string>  $dispositionNotes
     */
    private function buildProvenanceNotes(
        LegacyStagedRecord $record,
        ?LegacyStagedRecord $parentRecord,
        bool $isBundled,
        ?Money $legacyAmountPaid,
        array $dispositionNotes,
    ): string {
        $parts = [
            sprintf(
                'Converted from %s #%s (dataset %s)',
                $record->legacy_source_collection->value,
                $record->legacy_source_record_ref,
                $record->legacy_source_dataset,
            ),
        ];

        if ($parentRecord !== null) {
            $parts[] = sprintf(
                'Definition: %s #%s',
                $parentRecord->legacy_source_collection->value,
                $parentRecord->legacy_source_record_ref,
            );
        }

        if ($isBundled) {
            $parts[] = 'Bundled historical total preserved verbatim without fabricated component splits';
        }

        if ($legacyAmountPaid !== null) {
            $parts[] = sprintf(
                'Legacy amount_paid=%s recorded on source row (establishes no settlement)',
                $legacyAmountPaid->toDecimalString(),
            );
        }

        if ($dispositionNotes !== []) {
            $parts[] = 'Approved disposition: '.implode('; ', $dispositionNotes);
        }

        return mb_substr(implode('. ', $parts).'.', 0, 1000);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  list<string>  $keys
     */
    private function extractOptionalMoney(array $payload, array $keys): ?Money
    {
        foreach ($keys as $key) {
            $value = $payload[$key] ?? null;

            if ($value === null || is_float($value) || (is_string($value) && trim($value) === '')) {
                continue;
            }

            $parsed = Money::tryFromInput($value);

            if ($parsed !== null) {
                return $parsed;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  list<string>  $keys
     */
    private function extractNonEmptyString(array $payload, array $keys): ?string
    {
        foreach ($keys as $key) {
            $value = $payload[$key] ?? null;

            if (is_string($value) && trim($value) !== '') {
                return trim($value);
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
