<?php

namespace App\Support\LegacyStaging;

use App\Contracts\LegacyStaging\LegacyScopeConverter;
use App\Enums\LegacyConversionScope;
use App\Enums\LegacyDiscrepancyClassification;
use App\Enums\LegacyDiscrepancyDispositionStatus;
use App\Enums\LegacySourceCollection;
use App\Enums\MemberIdentityResolutionStatus;
use App\Models\LegacyConversionUnit;
use App\Models\LegacyIdentityCandidate;
use App\Models\LegacyStagedRecord;
use App\Models\Member;
use App\Models\MembershipClassification;

class LegacyMemberScopeConverter implements LegacyScopeConverter
{
    public const string MAPPING_VERSION_V1 = 'members-v1';

    public const string TARGET_TYPE = 'member';

    public function __construct(
        private readonly LegacyMemberRecordMapper $mapper,
    ) {}

    public function scope(): LegacyConversionScope
    {
        return LegacyConversionScope::Members;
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
            LegacySourceCollection::MemberCategory,
            LegacySourceCollection::Users,
        ];
    }

    /** @return list<LegacySourceCollection> */
    public function unitCollections(): array
    {
        return [
            LegacySourceCollection::Users,
        ];
    }

    public function preflightValidateUnit(
        LegacyStagedRecord $record,
        LegacyConversionRunContext $context,
    ): ?LegacyConversionUnitOutcome {
        $gateOutcome = $this->evaluateDiscrepancyAndIdentityGate($record, $context);

        if ($gateOutcome !== null) {
            return $gateOutcome->status->value === 'failed' ? $gateOutcome : null;
        }

        $priorCheck = $this->evaluatePriorConversionAndDrift($record, $context);

        if ($priorCheck['outcome'] !== null) {
            return $priorCheck['outcome']->status->value === 'failed' ? $priorCheck['outcome'] : null;
        }

        $mappedResult = $this->mapper->map($record, $context);

        if (($mappedResult['holdReason'] ?? null) !== null) {
            return null;
        }

        if ($mappedResult['mapped'] === null) {
            return LegacyConversionUnitOutcome::failed(
                code: $mappedResult['errorCode'] ?? 'invalid_member_payload',
                reason: $mappedResult['errorReason'] ?? 'Unable to map staged user record.',
            );
        }

        $mapped = $mappedResult['mapped'];

        $withinBatchCollision = $this->detectWithinBatchIdentifierCollision($record, $mapped, $context);

        if ($withinBatchCollision !== null) {
            return $withinBatchCollision;
        }

        $operationalCollision = $this->detectOperationalIdentifierCollision($record, $mapped, $context->connectionName);

        if ($operationalCollision !== null) {
            return $operationalCollision;
        }

        return null;
    }

    public function convertUnit(
        LegacyStagedRecord $record,
        LegacyConversionRunContext $context,
    ): LegacyConversionUnitOutcome {
        $gateOutcome = $this->evaluateDiscrepancyAndIdentityGate($record, $context);

        if ($gateOutcome !== null) {
            return $gateOutcome;
        }

        $priorCheck = $this->evaluatePriorConversionAndDrift($record, $context);

        if ($priorCheck['outcome'] !== null) {
            return $priorCheck['outcome'];
        }

        $mappedResult = $this->mapper->map($record, $context);

        if (($mappedResult['holdReason'] ?? null) !== null) {
            return LegacyConversionUnitOutcome::held(
                code: $mappedResult['holdCode'] ?? 'administrative_legacy_account',
                reason: (string) $mappedResult['holdReason'],
            );
        }

        if ($mappedResult['mapped'] === null) {
            return LegacyConversionUnitOutcome::failed(
                code: $mappedResult['errorCode'] ?? 'invalid_member_payload',
                reason: $mappedResult['errorReason'] ?? 'Unable to map staged user record.',
            );
        }

        $mapped = $mappedResult['mapped'];

        $withinBatchCollision = $this->detectWithinBatchIdentifierCollision($record, $mapped, $context);

        if ($withinBatchCollision !== null) {
            return $withinBatchCollision;
        }

        $operationalCollision = $this->detectOperationalIdentifierCollision($record, $mapped, $context->connectionName);

        if ($operationalCollision !== null) {
            return $operationalCollision;
        }

        $classification = $this->resolveOrCreateClassification($mapped, $record->legacy_source_dataset, $context->connectionName);

        $member = new Member([
            'first_name' => $mapped->firstName,
            'middle_name' => $mapped->middleName,
            'last_name' => $mapped->lastName,
            'pma_number' => $mapped->pmaNumber,
            'prc_number' => $mapped->prcNumber,
            'contact_email' => $mapped->contactEmail,
            'phone' => $mapped->phone,
            'mailing_address' => $mapped->mailingAddress,
            'birth_date' => $mapped->birthDate,
            'field_of_practice' => $mapped->fieldOfPractice,
            'licence_expiry_date' => $mapped->licenceExpiryDate,
            'membership_classification_id' => $classification->id,
            'membership_classification' => $classification->name,
            'historical_classification' => $mapped->historicalClassification,
            'designations' => $mapped->designations,
            'standing' => $mapped->standing,
            'legacy_source_dataset' => $record->legacy_source_dataset,
            'legacy_source_collection' => $record->legacy_source_collection->value,
            'legacy_source_record_ref' => $record->legacy_source_record_ref,
        ]);
        $member->setConnection($context->connectionName);
        $member->save();

        return LegacyConversionUnitOutcome::converted(
            targetType: self::TARGET_TYPE,
            targetId: $member->id,
            mappingMetadata: [
                'mapping_version' => $context->mappingVersion,
                'membership_classification_id' => $classification->id,
                'membership_classification' => $classification->name,
                'historical_classification' => $mapped->historicalClassification,
                'designations' => $mapped->designations,
                'standing' => $mapped->standing->value,
                'parent_category_ref' => $mapped->parentCategoryRef,
                'credentials_imported' => false,
                'contact_verification_inferred' => false,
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

        return Member::on($connectionName)
            ->whereKey($targetId)
            ->where('legacy_source_dataset', $datasetId)
            ->where('legacy_source_collection', $collection->value)
            ->where('legacy_source_record_ref', $recordRef)
            ->exists();
    }

    private function evaluateDiscrepancyAndIdentityGate(
        LegacyStagedRecord $record,
        LegacyConversionRunContext $context,
    ): ?LegacyConversionUnitOutcome {
        $discrepancies = $context->discrepanciesFor($record);
        $openDiscrepancyCodes = [];
        $explicitlyExcluded = ($record->raw_payload['explicitly_excluded'] ?? false) === true;

        foreach ($discrepancies as $discrepancy) {
            if ($discrepancy->disposition_status === LegacyDiscrepancyDispositionStatus::ExplicitlyExcluded) {
                $explicitlyExcluded = true;

                continue;
            }

            $isUnresolvedDefect = $discrepancy->classification === LegacyDiscrepancyClassification::ConversionDefect
                && $discrepancy->disposition_status !== LegacyDiscrepancyDispositionStatus::Resolved;

            $isUnsettledStatus = in_array(
                $discrepancy->disposition_status,
                [
                    LegacyDiscrepancyDispositionStatus::Open,
                    LegacyDiscrepancyDispositionStatus::RequiresExternalAdjudication,
                ],
                true,
            );

            $isUnclassified = $discrepancy->classification === LegacyDiscrepancyClassification::Unclassified;

            if ($isUnresolvedDefect || $isUnsettledStatus || $isUnclassified) {
                $openDiscrepancyCodes[] = $discrepancy->discrepancy_code->value;
            }
        }

        if ($openDiscrepancyCodes !== []) {
            $openDiscrepancyCodes = array_values(array_unique($openDiscrepancyCodes));
            sort($openDiscrepancyCodes);

            $candidate = $context->identityCandidateFor($record);
            $code = ($candidate instanceof LegacyIdentityCandidate && $candidate->resolved_member_id === null)
                ? 'unresolved_identity_candidate'
                : 'open_discrepancy';

            return LegacyConversionUnitOutcome::held(
                code: $code,
                reason: sprintf(
                    'Users record "%s" held pending discrepancy disposition (%s).',
                    $record->legacy_source_record_ref,
                    implode(', ', $openDiscrepancyCodes),
                ),
                mappingMetadata: [
                    'open_discrepancy_codes' => $openDiscrepancyCodes,
                    'has_unresolved_identity_candidate' => $candidate instanceof LegacyIdentityCandidate && $candidate->resolved_member_id === null,
                    'credentials_imported' => false,
                    'contact_verification_inferred' => false,
                ],
            );
        }

        if ($explicitlyExcluded) {
            return LegacyConversionUnitOutcome::excluded(
                code: 'explicitly_excluded',
                reason: sprintf(
                    'Users record "%s" explicitly excluded from operational Member conversion by disposition.',
                    $record->legacy_source_record_ref,
                ),
                mappingMetadata: [
                    'explicitly_excluded' => true,
                    'credentials_imported' => false,
                    'contact_verification_inferred' => false,
                ],
            );
        }

        $candidate = $context->identityCandidateFor($record);

        if ($candidate instanceof LegacyIdentityCandidate) {
            if ($candidate->pending_review_decision_id !== null || $candidate->resolution_status === MemberIdentityResolutionStatus::PendingDecisionReview) {
                return LegacyConversionUnitOutcome::held(
                    code: 'pending_identity_decision_review',
                    reason: sprintf(
                        'Users record "%s" held because a changed identity decision is awaiting independent review.',
                        $record->legacy_source_record_ref,
                    ),
                    mappingMetadata: [
                        'identity_candidate_id' => $candidate->id,
                        'pending_review_decision_id' => $candidate->pending_review_decision_id,
                        'credentials_imported' => false,
                        'contact_verification_inferred' => false,
                    ],
                );
            }

            if ($candidate->resolution_status === MemberIdentityResolutionStatus::MergeHeldGate05) {
                return LegacyConversionUnitOutcome::held(
                    code: 'existing_account_merge_held_gate_05',
                    reason: sprintf(
                        'Users record "%s" held pending GATE-05 authority for existing-account merge governance.',
                        $record->legacy_source_record_ref,
                    ),
                    mappingMetadata: [
                        'identity_candidate_id' => $candidate->id,
                        'credentials_imported' => false,
                        'contact_verification_inferred' => false,
                    ],
                );
            }

            if ($candidate->resolution_status === MemberIdentityResolutionStatus::ConfirmedPlaceholder) {
                return LegacyConversionUnitOutcome::held(
                    code: 'confirmed_placeholder_identity',
                    reason: sprintf(
                        'Users record "%s" confirmed as a placeholder identity and held without operational mapping.',
                        $record->legacy_source_record_ref,
                    ),
                    mappingMetadata: [
                        'identity_candidate_id' => $candidate->id,
                        'credentials_imported' => false,
                        'contact_verification_inferred' => false,
                    ],
                );
            }

            if ($candidate->resolved_member_id === null) {
                return LegacyConversionUnitOutcome::held(
                    code: 'unresolved_identity_candidate',
                    reason: sprintf(
                        'Users record "%s" held because its LegacyIdentityCandidate has no authorized resolved_member_id.',
                        $record->legacy_source_record_ref,
                    ),
                    mappingMetadata: [
                        'identity_candidate_id' => $candidate->id,
                        'credentials_imported' => false,
                        'contact_verification_inferred' => false,
                    ],
                );
            }

            $resolvedMember = Member::on($context->connectionName)->find($candidate->resolved_member_id);

            if (! $resolvedMember instanceof Member) {
                return LegacyConversionUnitOutcome::failed(
                    code: 'missing_resolved_identity_member',
                    reason: sprintf(
                        'Users record "%s" identity candidate references missing Member #%d.',
                        $record->legacy_source_record_ref,
                        $candidate->resolved_member_id,
                    ),
                );
            }

            $matchesThisProvenance = $resolvedMember->legacy_source_dataset === $record->legacy_source_dataset
                && $resolvedMember->legacy_source_collection === $record->legacy_source_collection->value
                && $resolvedMember->legacy_source_record_ref === $record->legacy_source_record_ref;

            if (! $matchesThisProvenance) {
                return LegacyConversionUnitOutcome::held(
                    code: 'identity_resolved_to_existing_member',
                    reason: sprintf(
                        'Users record "%s" was resolved to existing Member #%d with separate provenance; preserved without overwriting member history.',
                        $record->legacy_source_record_ref,
                        $resolvedMember->id,
                    ),
                    mappingMetadata: [
                        'resolved_member_id' => $resolvedMember->id,
                        'credentials_imported' => false,
                        'contact_verification_inferred' => false,
                    ],
                );
            }
        }

        return null;
    }

    /**
     * @return array{outcome: LegacyConversionUnitOutcome|null}
     */
    private function evaluatePriorConversionAndDrift(
        LegacyStagedRecord $record,
        LegacyConversionRunContext $context,
    ): array {
        $existingMember = Member::on($context->connectionName)
            ->where('legacy_source_dataset', $record->legacy_source_dataset)
            ->where('legacy_source_collection', $record->legacy_source_collection->value)
            ->where('legacy_source_record_ref', $record->legacy_source_record_ref)
            ->first();

        $priorUnit = $context->latestCommittedUnitFor($record);
        $currentInputHash = $context->inputHashFor($record);

        if ($priorUnit instanceof LegacyConversionUnit) {
            if ($priorUnit->input_payload_sha256 !== $currentInputHash) {
                return [
                    'outcome' => LegacyConversionUnitOutcome::failed(
                        code: 'input_changed_after_conversion',
                        reason: sprintf(
                            'Staged input for users record "%s" changed since previous conversion run #%d; fresh reconciliation is required instead of overwriting committed Member #%s.',
                            $record->legacy_source_record_ref,
                            $priorUnit->conversion_run_id,
                            (string) ($priorUnit->converted_target_id ?? 'unknown'),
                        ),
                        mappingMetadata: [
                            'previous_conversion_run_id' => $priorUnit->conversion_run_id,
                            'previous_input_payload_sha256' => $priorUnit->input_payload_sha256,
                            'current_input_payload_sha256' => $currentInputHash,
                        ],
                    ),
                ];
            }

            if ($priorUnit->mapping_version !== $context->mappingVersion) {
                return [
                    'outcome' => LegacyConversionUnitOutcome::failed(
                        code: 'mapping_version_drift',
                        reason: sprintf(
                            'Mapping version "%s" differs from previously committed version "%s" for users record "%s".',
                            $context->mappingVersion,
                            $priorUnit->mapping_version,
                            $record->legacy_source_record_ref,
                        ),
                    ),
                ];
            }

            if (! $existingMember instanceof Member || $existingMember->id !== $priorUnit->converted_target_id) {
                return [
                    'outcome' => LegacyConversionUnitOutcome::failed(
                        code: 'converted_target_drift',
                        reason: sprintf(
                            'Previously converted Member #%s for users record "%s" is missing or mismatched.',
                            (string) ($priorUnit->converted_target_id ?? 'unknown'),
                            $record->legacy_source_record_ref,
                        ),
                    ),
                ];
            }

            return [
                'outcome' => LegacyConversionUnitOutcome::reused(
                    targetType: self::TARGET_TYPE,
                    targetId: $existingMember->id,
                    mappingMetadata: [
                        'mapping_version' => $context->mappingVersion,
                        'reused_from_conversion_run_id' => $priorUnit->conversion_run_id,
                        'credentials_imported' => false,
                        'contact_verification_inferred' => false,
                    ],
                ),
            ];
        }

        if ($existingMember instanceof Member) {
            return [
                'outcome' => LegacyConversionUnitOutcome::reused(
                    targetType: self::TARGET_TYPE,
                    targetId: $existingMember->id,
                    mappingMetadata: [
                        'mapping_version' => $context->mappingVersion,
                        'reused_existing_provenance_member' => true,
                        'credentials_imported' => false,
                        'contact_verification_inferred' => false,
                    ],
                ),
            ];
        }

        return ['outcome' => null];
    }

    private function detectWithinBatchIdentifierCollision(
        LegacyStagedRecord $currentRecord,
        MappedLegacyMember $mapped,
        LegacyConversionRunContext $context,
    ): ?LegacyConversionUnitOutcome {
        $currentPma = $mapped->pmaNumber !== null ? mb_strtolower(trim($mapped->pmaNumber)) : null;
        $currentPrc = $mapped->prcNumber !== null ? mb_strtolower(trim($mapped->prcNumber)) : null;

        if ($currentPma === null && $currentPrc === null) {
            return null;
        }

        foreach ($context->unitRecords as $peer) {
            if ($peer->id === $currentRecord->id) {
                continue;
            }

            $peerGate = $this->evaluateDiscrepancyAndIdentityGate($peer, $context);

            if ($peerGate !== null) {
                continue;
            }

            $peerPayload = LegacyPayloadSanitizer::stripCredentials($peer->raw_payload);
            $peerPma = is_string($peerPayload['pma_number'] ?? null) && trim($peerPayload['pma_number']) !== ''
                ? mb_strtolower(trim($peerPayload['pma_number']))
                : null;
            $peerPrc = is_string($peerPayload['prc_number'] ?? null) && trim($peerPayload['prc_number']) !== ''
                ? mb_strtolower(trim($peerPayload['prc_number']))
                : null;

            if ($currentPma !== null && $peerPma !== null && $currentPma === $peerPma) {
                return LegacyConversionUnitOutcome::failed(
                    code: 'placeholder_collision',
                    reason: sprintf(
                        'Users record "%s" collides on PMA number with approved staged users record "%s".',
                        $currentRecord->legacy_source_record_ref,
                        $peer->legacy_source_record_ref,
                    ),
                );
            }

            if ($currentPrc !== null && $peerPrc !== null && $currentPrc === $peerPrc) {
                return LegacyConversionUnitOutcome::failed(
                    code: 'placeholder_collision',
                    reason: sprintf(
                        'Users record "%s" collides on PRC number with approved staged users record "%s".',
                        $currentRecord->legacy_source_record_ref,
                        $peer->legacy_source_record_ref,
                    ),
                );
            }
        }

        return null;
    }

    private function detectOperationalIdentifierCollision(
        LegacyStagedRecord $record,
        MappedLegacyMember $mapped,
        string $connectionName,
    ): ?LegacyConversionUnitOutcome {
        if ($mapped->pmaNumber !== null) {
            $collidingPmaMember = Member::on($connectionName)
                ->whereRaw('LOWER(BTRIM(pma_number)) = LOWER(BTRIM(?))', [$mapped->pmaNumber])
                ->where(static function ($query) use ($record): void {
                    $query
                        ->whereNull('legacy_source_dataset')
                        ->orWhere('legacy_source_dataset', '!=', $record->legacy_source_dataset)
                        ->orWhere('legacy_source_collection', '!=', $record->legacy_source_collection->value)
                        ->orWhere('legacy_source_record_ref', '!=', $record->legacy_source_record_ref);
                })
                ->first();

            if ($collidingPmaMember instanceof Member) {
                return LegacyConversionUnitOutcome::failed(
                    code: 'placeholder_collision',
                    reason: sprintf(
                        'Users record "%s" PMA number collides with existing operational Member #%d.',
                        $record->legacy_source_record_ref,
                        $collidingPmaMember->id,
                    ),
                    mappingMetadata: [
                        'colliding_member_id' => $collidingPmaMember->id,
                        'collision_field' => 'pma_number',
                    ],
                );
            }
        }

        if ($mapped->prcNumber !== null) {
            $collidingPrcMember = Member::on($connectionName)
                ->whereRaw('LOWER(BTRIM(prc_number)) = LOWER(BTRIM(?))', [$mapped->prcNumber])
                ->where(static function ($query) use ($record): void {
                    $query
                        ->whereNull('legacy_source_dataset')
                        ->orWhere('legacy_source_dataset', '!=', $record->legacy_source_dataset)
                        ->orWhere('legacy_source_collection', '!=', $record->legacy_source_collection->value)
                        ->orWhere('legacy_source_record_ref', '!=', $record->legacy_source_record_ref);
                })
                ->first();

            if ($collidingPrcMember instanceof Member) {
                return LegacyConversionUnitOutcome::failed(
                    code: 'placeholder_collision',
                    reason: sprintf(
                        'Users record "%s" PRC number collides with existing operational Member #%d.',
                        $record->legacy_source_record_ref,
                        $collidingPrcMember->id,
                    ),
                    mappingMetadata: [
                        'colliding_member_id' => $collidingPrcMember->id,
                        'collision_field' => 'prc_number',
                    ],
                );
            }
        }

        return null;
    }

    private function resolveOrCreateClassification(
        MappedLegacyMember $mapped,
        string $legacySourceDataset,
        string $connectionName,
    ): MembershipClassification {
        $existing = MembershipClassification::findByCanonicalName($mapped->baseClassificationName, $connectionName);

        if ($existing instanceof MembershipClassification) {
            if (
                $existing->legacy_source_dataset === null
                && $mapped->parentCategoryRef !== null
                && ! MembershipClassification::on($connectionName)
                    ->where('legacy_source_dataset', $legacySourceDataset)
                    ->where('legacy_source_collection', LegacySourceCollection::MemberCategory->value)
                    ->where('legacy_source_record_ref', $mapped->parentCategoryRef)
                    ->exists()
            ) {
                $existing->setConnection($connectionName);
                $existing->forceFill([
                    'legacy_source_dataset' => $legacySourceDataset,
                    'legacy_source_collection' => LegacySourceCollection::MemberCategory->value,
                    'legacy_source_record_ref' => $mapped->parentCategoryRef,
                    'legacy_source_created_at' => $mapped->parentCategoryCreatedAt,
                    'legacy_source_updated_at' => $mapped->parentCategoryUpdatedAt,
                ])->save();
            }

            return $existing;
        }

        $hasProvenance = $mapped->parentCategoryRef !== null
            && ! MembershipClassification::on($connectionName)
                ->where('legacy_source_dataset', $legacySourceDataset)
                ->where('legacy_source_collection', LegacySourceCollection::MemberCategory->value)
                ->where('legacy_source_record_ref', $mapped->parentCategoryRef)
                ->exists();

        $classification = new MembershipClassification([
            'name' => $mapped->baseClassificationName,
            'description' => $mapped->parentCategoryDescription ?? 'Converted from approved legacy membership classification catalog.',
            'is_active' => $mapped->parentCategoryIsActive ?? true,
            'is_default' => false,
            'legacy_source_dataset' => $hasProvenance ? $legacySourceDataset : null,
            'legacy_source_collection' => $hasProvenance ? LegacySourceCollection::MemberCategory->value : null,
            'legacy_source_record_ref' => $hasProvenance ? $mapped->parentCategoryRef : null,
            'legacy_source_created_at' => $hasProvenance ? $mapped->parentCategoryCreatedAt : null,
            'legacy_source_updated_at' => $hasProvenance ? $mapped->parentCategoryUpdatedAt : null,
        ]);
        $classification->setConnection($connectionName);
        $classification->save();

        return $classification;
    }
}
