<?php

namespace App\Support\LegacyStaging;

use App\Contracts\LegacyStaging\LegacyScopeConverter;
use App\Enums\LegacyConversionScope;
use App\Enums\LegacyDiscrepancyClassification;
use App\Enums\LegacyDiscrepancyCode;
use App\Enums\LegacyDiscrepancyDispositionStatus;
use App\Enums\LegacySourceCollection;
use App\Enums\ObligationKind;
use App\Enums\ObligationStatus;
use App\Enums\SocietyDesignation;
use App\Models\BalanceDefinition;
use App\Models\FiscalYear;
use App\Models\LegacyConversionUnit;
use App\Models\LegacyDiscrepancyDisposition;
use App\Models\LegacyIdentityCandidate;
use App\Models\LegacyReconciliationDiscrepancy;
use App\Models\LegacyStagedRecord;
use App\Models\Member;
use App\Models\Obligation;

class LegacyObligationScopeConverter implements LegacyScopeConverter
{
    public const string MAPPING_VERSION_V1 = 'obligations-v1';

    public const string TARGET_TYPE = 'obligation';

    /** @var list<LegacyDiscrepancyCode> */
    private const array OBLIGATION_BLOCKING_CODES = [
        LegacyDiscrepancyCode::OrphanMemberReference,
        LegacyDiscrepancyCode::CrossDefinitionAnnualOverlap,
        LegacyDiscrepancyCode::RepeatedVerifiedBalancePair,
        LegacyDiscrepancyCode::NegativeOrZeroArchiveAmount,
        LegacyDiscrepancyCode::DeletedArchiveDefinitionWithAssignments,
        LegacyDiscrepancyCode::BalancePeriodBoundaryConflict,
        LegacyDiscrepancyCode::SentinelZeroDate,
    ];

    public function __construct(
        private readonly LegacyObligationRecordMapper $mapper,
    ) {}

    public function scope(): LegacyConversionScope
    {
        return LegacyConversionScope::Obligations;
    }

    public function defaultMappingVersion(): string
    {
        return self::MAPPING_VERSION_V1;
    }

    /** @return list<string> */
    public function supportedMappingVersions(): array
    {
        return [self::MAPPING_VERSION_V1];
    }

    /** @return list<LegacySourceCollection> */
    public function snapshotCollections(): array
    {
        return [
            LegacySourceCollection::Users,
            LegacySourceCollection::Payments,
            LegacySourceCollection::PaymentsArchive2024,
            LegacySourceCollection::UserPayments,
            LegacySourceCollection::UserPaymentsArchive2024,
            LegacySourceCollection::Balance,
            LegacySourceCollection::UserBalance,
        ];
    }

    /** @return list<LegacySourceCollection> */
    public function unitCollections(): array
    {
        return [
            LegacySourceCollection::UserPayments,
            LegacySourceCollection::UserPaymentsArchive2024,
            LegacySourceCollection::UserBalance,
        ];
    }

    public function preflightValidateUnit(
        LegacyStagedRecord $record,
        LegacyConversionRunContext $context,
    ): ?LegacyConversionUnitOutcome {
        $gateResult = $this->evaluateDiscrepancyAndMemberGate($record, $context);

        if ($gateResult['outcome'] !== null) {
            return $gateResult['outcome']->status->value === 'failed' ? $gateResult['outcome'] : null;
        }

        $parentRecord = $this->mapper->resolveParentRecord($record, $context);
        $parentInputHash = $parentRecord !== null ? $context->inputHashFor($parentRecord) : null;

        $priorOutcome = $this->evaluatePriorConversionAndDrift($record, $context, $parentInputHash);

        if ($priorOutcome !== null) {
            return $priorOutcome->status->value === 'failed' ? $priorOutcome : null;
        }

        $mappedResult = $this->mapper->map($record, $context, $gateResult['dispositionNotes']);

        if ($mappedResult['mapped'] === null) {
            return LegacyConversionUnitOutcome::failed(
                code: $mappedResult['errorCode'] ?? 'invalid_obligation_payload',
                reason: $mappedResult['errorReason'] ?? 'Unable to map staged obligation record.',
            );
        }

        return null;
    }

    public function convertUnit(
        LegacyStagedRecord $record,
        LegacyConversionRunContext $context,
    ): LegacyConversionUnitOutcome {
        $gateResult = $this->evaluateDiscrepancyAndMemberGate($record, $context);

        if ($gateResult['outcome'] !== null) {
            return $gateResult['outcome'];
        }

        $member = $gateResult['member'];

        if (! $member instanceof Member) {
            return LegacyConversionUnitOutcome::held(
                code: 'missing_converted_member',
                reason: sprintf(
                    'Record %s::%s held because its linked Member has not been converted.',
                    $record->legacy_source_collection->value,
                    $record->legacy_source_record_ref,
                ),
            );
        }

        $parentRecord = $this->mapper->resolveParentRecord($record, $context);
        $parentInputHash = $parentRecord !== null ? $context->inputHashFor($parentRecord) : null;

        $priorOutcome = $this->evaluatePriorConversionAndDrift($record, $context, $parentInputHash);

        if ($priorOutcome !== null) {
            return $priorOutcome;
        }

        $mappedResult = $this->mapper->map($record, $context, $gateResult['dispositionNotes']);

        if ($mappedResult['mapped'] === null) {
            return LegacyConversionUnitOutcome::failed(
                code: $mappedResult['errorCode'] ?? 'invalid_obligation_payload',
                reason: $mappedResult['errorReason'] ?? 'Unable to map staged obligation record.',
            );
        }

        $mapped = $mappedResult['mapped'];

        if ($mapped->hasSignedAmountException && ! $gateResult['hasApprovedSignedDisposition']) {
            return LegacyConversionUnitOutcome::held(
                code: 'unresolved_signed_exception',
                reason: sprintf(
                    'Record %s::%s contains a negative/signed monetary value and is held pending approved disposition.',
                    $record->legacy_source_collection->value,
                    $record->legacy_source_record_ref,
                ),
                mappingMetadata: [
                    'amount_owed' => $mapped->amountOwed->toDecimalString(),
                    'legacy_amount_paid' => $mapped->legacyAmountPaidRaw,
                    'settlement_created' => false,
                ],
            );
        }

        if (
            $mapped->hasZeroAmountException
            && ! $mapped->hasExplicitExemptionEvidence
            && ! $gateResult['hasApprovedSignedDisposition']
        ) {
            return LegacyConversionUnitOutcome::held(
                code: 'unresolved_zero_amount_exception',
                reason: sprintf(
                    'Record %s::%s has a zero obligation amount without an approved exemption basis or disposition.',
                    $record->legacy_source_collection->value,
                    $record->legacy_source_record_ref,
                ),
                mappingMetadata: [
                    'amount_owed' => $mapped->amountOwed->toDecimalString(),
                    'settlement_created' => false,
                ],
            );
        }

        $balanceDefinition = $this->resolveOrCreateBalanceDefinition(
            title: $mapped->balanceDefinitionTitle,
            description: $mapped->balanceDefinitionDescription,
            connectionName: $context->connectionName,
        );

        $fiscalYear = $this->resolveExistingFiscalYear($mapped->canonicalFiscalYearLabel, $context->connectionName);

        $member->loadMissing('classification:id,name');
        $memberSnapshot = [
            'membershipClassificationId' => (string) $member->membership_classification_id,
            'membershipClassificationName' => $member->membershipClassificationLabel(),
            'designations' => SocietyDesignation::canonicalize($member->designations ?? []),
            'standing' => $member->standing->value,
        ];

        $obligation = new Obligation([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::HistoricalBalance,
            'fiscal_year_id' => $fiscalYear?->id,
            'fee_schedule_id' => null,
            'balance_definition_id' => $balanceDefinition->id,
            'assigned_by_user_id' => null,
            'original_amount_owed' => $mapped->amountOwed,
            'original_component_breakdown' => $mapped->componentBreakdown,
            'original_exemption_basis' => $mapped->exemptionBasis,
            'original_schedule_snapshot' => null,
            'original_member_classification_snapshot' => $memberSnapshot,
            'amount_owed' => $mapped->amountOwed,
            'component_breakdown' => $mapped->componentBreakdown,
            'exemption_basis' => $mapped->exemptionBasis,
            'status' => ObligationStatus::Active,
            'voided_at' => null,
            'needs_review' => false,
            'review_flagged_at' => null,
            'review_flag_reason' => null,
            'assigned_at' => $mapped->assignedDateUnknown ? null : $mapped->assignedAt,
            'assigned_date_unknown' => $mapped->assignedDateUnknown,
            'covered_period_label' => $mapped->coveredPeriodLabel,
            'provenance_source' => $mapped->provenanceSource,
            'provenance_notes' => $mapped->provenanceNotes,
            'legacy_source_dataset' => $record->legacy_source_dataset,
            'legacy_source_collection' => $record->legacy_source_collection->value,
            'legacy_source_record_ref' => $record->legacy_source_record_ref,
        ]);
        $obligation->setConnection($context->connectionName);
        $obligation->save();

        return LegacyConversionUnitOutcome::converted(
            targetType: self::TARGET_TYPE,
            targetId: $obligation->id,
            mappingMetadata: [
                'mapping_version' => $context->mappingVersion,
                'member_id' => $member->id,
                'balance_definition_id' => $balanceDefinition->id,
                'fiscal_year_id' => $fiscalYear?->id,
                'amount_owed' => $mapped->amountOwed->toDecimalString(),
                'provenance_source' => $mapped->provenanceSource->value,
                'assigned_date_unknown' => $mapped->assignedDateUnknown,
                'is_bundled' => $mapped->isBundled,
                'parent_definition_collection' => $mapped->parentDefinitionCollection,
                'parent_definition_ref' => $mapped->parentDefinitionRef,
                'parent_input_payload_sha256' => $mapped->parentInputHash,
                'historical_repricing_applied' => false,
                'settlement_created' => false,
            ],
        );
    }

    public function verifyCommittedTargetExists(
        string $connectionName,
        string $datasetId,
        LegacySourceCollection $collection,
        string $recordRef,
        string $targetType,
        int $targetId,
    ): bool {
        if ($targetType !== self::TARGET_TYPE) {
            return false;
        }

        return Obligation::on($connectionName)
            ->whereKey($targetId)
            ->where('legacy_source_dataset', $datasetId)
            ->where('legacy_source_collection', $collection->value)
            ->where('legacy_source_record_ref', $recordRef)
            ->exists();
    }

    /**
     * @return array{
     *     outcome: LegacyConversionUnitOutcome|null,
     *     member: Member|null,
     *     hasApprovedSignedDisposition: bool,
     *     dispositionNotes: list<string>,
     * }
     */
    private function evaluateDiscrepancyAndMemberGate(
        LegacyStagedRecord $record,
        LegacyConversionRunContext $context,
    ): array {
        $parentRecord = $this->mapper->resolveParentRecord($record, $context);
        $discrepancies = $context->discrepanciesFor($record);

        if ($parentRecord instanceof LegacyStagedRecord) {
            $discrepancies = array_merge($discrepancies, $context->discrepanciesFor($parentRecord));
        }

        $explicitlyExcluded = ($record->raw_payload['explicitly_excluded'] ?? false) === true;
        $blockingCodes = [];
        $hasUnresolvedConversionDefect = false;
        $hasExternalAdjudication = false;
        $hasApprovedSignedDisposition = false;
        $dispositionNotes = [];

        foreach ($discrepancies as $discrepancy) {
            if ($discrepancy->disposition_status === LegacyDiscrepancyDispositionStatus::ExplicitlyExcluded) {
                $explicitlyExcluded = true;

                continue;
            }

            if (
                $discrepancy->classification === LegacyDiscrepancyClassification::ConversionDefect
                && $discrepancy->disposition_status !== LegacyDiscrepancyDispositionStatus::Resolved
            ) {
                $hasUnresolvedConversionDefect = true;
                $blockingCodes[] = $discrepancy->discrepancy_code->value;

                continue;
            }

            if ($discrepancy->disposition_status === LegacyDiscrepancyDispositionStatus::RequiresExternalAdjudication) {
                $hasExternalAdjudication = true;
                $blockingCodes[] = $discrepancy->discrepancy_code->value;

                continue;
            }

            $isSettledDisposition = in_array(
                $discrepancy->disposition_status,
                [
                    LegacyDiscrepancyDispositionStatus::AcceptedSourceGap,
                    LegacyDiscrepancyDispositionStatus::Resolved,
                ],
                true,
            ) && $discrepancy->classification !== LegacyDiscrepancyClassification::Unclassified;

            if ($isSettledDisposition) {
                if ($discrepancy->discrepancy_code === LegacyDiscrepancyCode::NegativeOrZeroArchiveAmount) {
                    $hasApprovedSignedDisposition = true;
                }

                $dispositionNotes[] = $this->formatDispositionNote($discrepancy, $context->connectionName);

                continue;
            }

            if (in_array($discrepancy->discrepancy_code, self::OBLIGATION_BLOCKING_CODES, true)) {
                $blockingCodes[] = $discrepancy->discrepancy_code->value;
            }
        }

        if ($explicitlyExcluded) {
            return [
                'outcome' => LegacyConversionUnitOutcome::excluded(
                    code: 'explicitly_excluded',
                    reason: sprintf(
                        'Record %s::%s explicitly excluded from operational obligation conversion by disposition.',
                        $record->legacy_source_collection->value,
                        $record->legacy_source_record_ref,
                    ),
                    mappingMetadata: [
                        'explicitly_excluded' => true,
                        'settlement_created' => false,
                    ],
                ),
                'member' => null,
                'hasApprovedSignedDisposition' => $hasApprovedSignedDisposition,
                'dispositionNotes' => [],
            ];
        }

        if ($blockingCodes !== []) {
            $uniqueCodes = array_values(array_unique($blockingCodes));
            sort($uniqueCodes);

            $holdCode = $this->resolveHoldCode(
                $uniqueCodes,
                $hasUnresolvedConversionDefect,
                $hasExternalAdjudication,
            );

            return [
                'outcome' => LegacyConversionUnitOutcome::held(
                    code: $holdCode,
                    reason: sprintf(
                        'Record %s::%s held pending reconciliation disposition (%s).',
                        $record->legacy_source_collection->value,
                        $record->legacy_source_record_ref,
                        implode(', ', $uniqueCodes),
                    ),
                    mappingMetadata: [
                        'blocking_discrepancy_codes' => $uniqueCodes,
                        'settlement_created' => false,
                    ],
                ),
                'member' => null,
                'hasApprovedSignedDisposition' => $hasApprovedSignedDisposition,
                'dispositionNotes' => [],
            ];
        }

        $userRef = $this->mapper->extractUserReference($record);

        if ($userRef === null) {
            return [
                'outcome' => LegacyConversionUnitOutcome::held(
                    code: 'orphan_member_reference',
                    reason: sprintf(
                        'Record %s::%s has no user_id reference and is held without creating an operational obligation.',
                        $record->legacy_source_collection->value,
                        $record->legacy_source_record_ref,
                    ),
                    mappingMetadata: ['settlement_created' => false],
                ),
                'member' => null,
                'hasApprovedSignedDisposition' => $hasApprovedSignedDisposition,
                'dispositionNotes' => [],
            ];
        }

        $member = $this->resolveOperationalMember($record->legacy_source_dataset, $userRef, $context);

        if (! $member instanceof Member) {
            $stagedUser = $context->findStagedRecord(LegacySourceCollection::Users, $userRef);
            $code = $stagedUser instanceof LegacyStagedRecord ? 'missing_converted_member' : 'orphan_member_reference';

            return [
                'outcome' => LegacyConversionUnitOutcome::held(
                    code: $code,
                    reason: sprintf(
                        'Record %s::%s references legacy user "%s" with no converted operational Member; held without creating an obligation.',
                        $record->legacy_source_collection->value,
                        $record->legacy_source_record_ref,
                        $userRef,
                    ),
                    mappingMetadata: [
                        'referenced_user_id' => $userRef,
                        'settlement_created' => false,
                    ],
                ),
                'member' => null,
                'hasApprovedSignedDisposition' => $hasApprovedSignedDisposition,
                'dispositionNotes' => [],
            ];
        }

        return [
            'outcome' => null,
            'member' => $member,
            'hasApprovedSignedDisposition' => $hasApprovedSignedDisposition,
            'dispositionNotes' => array_values(array_unique(array_filter($dispositionNotes))),
        ];
    }

    /**
     * @param  list<string>  $blockingCodes
     */
    private function resolveHoldCode(
        array $blockingCodes,
        bool $hasUnresolvedConversionDefect,
        bool $hasExternalAdjudication,
    ): string {
        if ($hasUnresolvedConversionDefect) {
            return 'open_conversion_defect';
        }

        if ($hasExternalAdjudication) {
            return 'requires_external_adjudication';
        }

        if (in_array(LegacyDiscrepancyCode::OrphanMemberReference->value, $blockingCodes, true)) {
            return 'orphan_member_reference';
        }

        if (
            in_array(LegacyDiscrepancyCode::CrossDefinitionAnnualOverlap->value, $blockingCodes, true)
            || in_array(LegacyDiscrepancyCode::RepeatedVerifiedBalancePair->value, $blockingCodes, true)
        ) {
            return 'unresolved_overlap';
        }

        if (in_array(LegacyDiscrepancyCode::NegativeOrZeroArchiveAmount->value, $blockingCodes, true)) {
            return 'unresolved_signed_exception';
        }

        if (in_array(LegacyDiscrepancyCode::DeletedArchiveDefinitionWithAssignments->value, $blockingCodes, true)) {
            return 'deleted_archive_definition';
        }

        if (in_array(LegacyDiscrepancyCode::BalancePeriodBoundaryConflict->value, $blockingCodes, true)) {
            return 'balance_period_boundary_conflict';
        }

        if (in_array(LegacyDiscrepancyCode::SentinelZeroDate->value, $blockingCodes, true)) {
            return 'sentinel_zero_date';
        }

        return 'open_discrepancy';
    }

    private function formatDispositionNote(
        LegacyReconciliationDiscrepancy $discrepancy,
        string $connectionName,
    ): string {
        $latest = LegacyDiscrepancyDisposition::on($connectionName)
            ->where('discrepancy_id', $discrepancy->id)
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->first();

        $parts = [
            sprintf('%s=%s', $discrepancy->discrepancy_code->value, $discrepancy->disposition_status->value),
        ];

        if ($latest !== null) {
            if (is_string($latest->external_authority_reference) && trim($latest->external_authority_reference) !== '') {
                $parts[] = 'ref: '.trim($latest->external_authority_reference);
            }

            if (trim($latest->rationale) !== '') {
                $parts[] = trim($latest->rationale);
            }
        }

        return implode(' ', $parts);
    }

    private function resolveOperationalMember(
        string $datasetId,
        string $userRef,
        LegacyConversionRunContext $context,
    ): ?Member {
        $member = Member::on($context->connectionName)
            ->where('legacy_source_dataset', $datasetId)
            ->where('legacy_source_collection', LegacySourceCollection::Users->value)
            ->where('legacy_source_record_ref', $userRef)
            ->first();

        if ($member instanceof Member) {
            return $member;
        }

        $candidate = $context->identityCandidatesByRecordKey[LegacySourceCollection::Users->value.'::'.$userRef] ?? null;

        if (
            $candidate instanceof LegacyIdentityCandidate
            && $candidate->resolved_member_id !== null
            && $candidate->pending_review_decision_id === null
        ) {
            return Member::on($context->connectionName)->find($candidate->resolved_member_id);
        }

        return null;
    }

    private function evaluatePriorConversionAndDrift(
        LegacyStagedRecord $record,
        LegacyConversionRunContext $context,
        ?string $parentInputHash,
    ): ?LegacyConversionUnitOutcome {
        $existingObligation = Obligation::on($context->connectionName)
            ->where('legacy_source_dataset', $record->legacy_source_dataset)
            ->where('legacy_source_collection', $record->legacy_source_collection->value)
            ->where('legacy_source_record_ref', $record->legacy_source_record_ref)
            ->first();

        $priorUnit = $context->latestCommittedUnitFor($record);
        $currentInputHash = $context->inputHashFor($record);

        if ($priorUnit instanceof LegacyConversionUnit) {
            if ($priorUnit->input_payload_sha256 !== $currentInputHash) {
                return LegacyConversionUnitOutcome::failed(
                    code: 'input_changed_after_conversion',
                    reason: sprintf(
                        'Staged input for %s::%s changed since previous conversion run #%d; fresh reconciliation is required instead of overwriting committed Obligation #%s.',
                        $record->legacy_source_collection->value,
                        $record->legacy_source_record_ref,
                        $priorUnit->conversion_run_id,
                        (string) ($priorUnit->converted_target_id ?? 'unknown'),
                    ),
                    mappingMetadata: [
                        'previous_conversion_run_id' => $priorUnit->conversion_run_id,
                        'previous_input_payload_sha256' => $priorUnit->input_payload_sha256,
                        'current_input_payload_sha256' => $currentInputHash,
                    ],
                );
            }

            $priorParentHash = is_string($priorUnit->mapping_metadata['parent_input_payload_sha256'] ?? null)
                ? $priorUnit->mapping_metadata['parent_input_payload_sha256']
                : null;

            if ($priorParentHash !== null && $parentInputHash !== $priorParentHash) {
                return LegacyConversionUnitOutcome::failed(
                    code: 'input_changed_after_conversion',
                    reason: sprintf(
                        'Parent legacy definition for %s::%s changed since previous conversion run #%d; fresh reconciliation is required instead of overwriting committed Obligation #%s.',
                        $record->legacy_source_collection->value,
                        $record->legacy_source_record_ref,
                        $priorUnit->conversion_run_id,
                        (string) ($priorUnit->converted_target_id ?? 'unknown'),
                    ),
                    mappingMetadata: [
                        'previous_conversion_run_id' => $priorUnit->conversion_run_id,
                        'previous_parent_input_payload_sha256' => $priorParentHash,
                        'current_parent_input_payload_sha256' => $parentInputHash,
                    ],
                );
            }

            if ($priorUnit->mapping_version !== $context->mappingVersion) {
                return LegacyConversionUnitOutcome::failed(
                    code: 'mapping_version_drift',
                    reason: sprintf(
                        'Mapping version "%s" differs from previously committed version "%s" for %s::%s.',
                        $context->mappingVersion,
                        $priorUnit->mapping_version,
                        $record->legacy_source_collection->value,
                        $record->legacy_source_record_ref,
                    ),
                );
            }

            if (! $existingObligation instanceof Obligation || $existingObligation->id !== $priorUnit->converted_target_id) {
                return LegacyConversionUnitOutcome::failed(
                    code: 'converted_target_drift',
                    reason: sprintf(
                        'Previously converted Obligation #%s for %s::%s is missing or mismatched.',
                        (string) ($priorUnit->converted_target_id ?? 'unknown'),
                        $record->legacy_source_collection->value,
                        $record->legacy_source_record_ref,
                    ),
                );
            }

            return LegacyConversionUnitOutcome::reused(
                targetType: self::TARGET_TYPE,
                targetId: $existingObligation->id,
                mappingMetadata: [
                    'mapping_version' => $context->mappingVersion,
                    'reused_from_conversion_run_id' => $priorUnit->conversion_run_id,
                    'parent_input_payload_sha256' => $parentInputHash,
                    'historical_repricing_applied' => false,
                    'settlement_created' => false,
                ],
            );
        }

        if ($existingObligation instanceof Obligation) {
            return LegacyConversionUnitOutcome::reused(
                targetType: self::TARGET_TYPE,
                targetId: $existingObligation->id,
                mappingMetadata: [
                    'mapping_version' => $context->mappingVersion,
                    'reused_existing_provenance_obligation' => true,
                    'parent_input_payload_sha256' => $parentInputHash,
                    'historical_repricing_applied' => false,
                    'settlement_created' => false,
                ],
            );
        }

        return null;
    }

    private function resolveOrCreateBalanceDefinition(
        string $title,
        ?string $description,
        string $connectionName,
    ): BalanceDefinition {
        $existing = BalanceDefinition::findByCanonicalTitle($title, $connectionName);

        if ($existing instanceof BalanceDefinition) {
            return $existing;
        }

        $definition = new BalanceDefinition([
            'title' => $title,
            'description' => $description,
            'is_active' => true,
            'deactivated_at' => null,
        ]);
        $definition->setConnection($connectionName);
        $definition->save();

        return $definition;
    }

    private function resolveExistingFiscalYear(
        ?string $canonicalFiscalYearLabel,
        string $connectionName,
    ): ?FiscalYear {
        if ($canonicalFiscalYearLabel === null) {
            return null;
        }

        if (preg_match('/^(\d{4})-(\d{4})$/', $canonicalFiscalYearLabel, $matches) !== 1) {
            return null;
        }

        $startsOn = $matches[1].'-06-01';
        $endsOn = $matches[2].'-05-31';

        return FiscalYear::on($connectionName)
            ->where('starts_on', $startsOn)
            ->where('ends_on', $endsOn)
            ->first();
    }
}
