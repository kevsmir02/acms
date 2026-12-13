<?php

namespace App\Http\Presenters;

use App\Enums\MemberIdentityClassification;
use App\Enums\MemberIdentityDecisionOutcome;
use App\Enums\MemberIdentityResolutionStatus;
use App\Models\LegacyIdentityCandidate;
use App\Models\Member;
use App\Models\MemberIdentityDecision;
use App\Support\LegacyStaging\MemberIdentityConflictClassifier;
use Illuminate\Support\Collection;

class MemberIdentityResolutionPresenter
{
    /**
     * @param  Collection<int, LegacyIdentityCandidate>  $candidates
     * @param  list<string>  $datasetOptions
     * @param  array{search: string, classification: string, status: string, dataset: string}  $filters
     * @param  array<string, int>  $summaryCounts
     * @return array<string, mixed>
     */
    public static function indexPage(
        Collection $candidates,
        MemberIdentityConflictClassifier $classifier,
        array $summaryCounts,
        array $datasetOptions,
        array $filters,
        bool $canRecordDecisions,
        bool $canApplyMappings,
        bool $canBrowseRoster,
    ): array {
        $rows = $candidates
            ->map(static function (LegacyIdentityCandidate $candidate) use ($classifier): array {
                $assessment = $classifier->assessCandidate($candidate);

                return [
                    'id' => (string) $candidate->id,
                    'fullName' => $candidate->fullName(),
                    'firstName' => $candidate->first_name,
                    'middleName' => $candidate->middle_name,
                    'lastName' => $candidate->last_name,
                    'pmaNumber' => $candidate->pma_number,
                    'prcNumber' => $candidate->prc_number,
                    'recordedClassification' => $candidate->recorded_classification,
                    'dataset' => $candidate->legacy_source_dataset,
                    'collection' => $candidate->legacy_source_collection,
                    'recordRef' => $candidate->legacy_source_record_ref,
                    'identityClassification' => $candidate->identity_classification->value,
                    'identityClassificationLabel' => $candidate->identity_classification->label(),
                    'resolutionStatus' => $candidate->resolution_status->value,
                    'resolutionStatusLabel' => $candidate->resolution_status->label(),
                    'resolvedMemberId' => $candidate->resolved_member_id !== null ? (string) $candidate->resolved_member_id : null,
                    'resolvedMemberName' => $candidate->resolvedMember?->fullName(),
                    'hasPendingReview' => $candidate->pending_review_decision_id !== null,
                    'activeDecision' => $candidate->activeDecision !== null
                        ? self::decisionSummary($candidate->activeDecision)
                        : null,
                    'pendingReviewDecision' => $candidate->pendingReviewDecision !== null
                        ? self::decisionSummary($candidate->pendingReviewDecision)
                        : null,
                    'assessment' => [
                        'suggestedClassification' => $assessment['suggestedClassification']->value,
                        'suggestedClassificationLabel' => $assessment['suggestedClassification']->label(),
                        'signals' => $assessment['signals'],
                        'isPlaceholder' => $assessment['isPlaceholder'],
                        'hasDualRoleReference' => $assessment['hasDualRoleReference'],
                        'mergeBlockedByGate05' => $assessment['mergeBlockedByGate05'],
                        'gate05Reason' => $assessment['gate05Reason'],
                        'collidingMembersCount' => count($assessment['collidingMembers']),
                        'collidingCandidatesCount' => count($assessment['collidingCandidates']),
                        'linkedDiscrepanciesCount' => count($assessment['linkedDiscrepancies']),
                    ],
                ];
            })
            ->values()
            ->all();

        return [
            'candidates' => $rows,
            'summary' => $summaryCounts,
            'dualRoleAccounts' => $classifier->inspectDualRoleAccounts(),
            'operationalCompetingIdentifiers' => $classifier->inspectOperationalCompetingIdentifiers(),
            'filters' => $filters,
            'filterOptions' => [
                'classifications' => array_map(
                    static fn (MemberIdentityClassification $item): array => [
                        'value' => $item->value,
                        'label' => $item->label(),
                    ],
                    MemberIdentityClassification::cases(),
                ),
                'statuses' => array_map(
                    static fn (MemberIdentityResolutionStatus $item): array => [
                        'value' => $item->value,
                        'label' => $item->label(),
                    ],
                    MemberIdentityResolutionStatus::cases(),
                ),
                'datasets' => $datasetOptions,
            ],
            'gate05Notice' => [
                'code' => 'GATE-05',
                'title' => 'Existing-Account Merges Held Until GATE-05',
                'description' => 'Operational merges between existing Member records and Sign-in account consolidations remain unavailable until GATE-05 authority is established. Reconcilers may classify placeholders, confirm single-person dual roles, keep separate identities, or authorize nonconflicting mappings.',
            ],
            'canRecordDecisions' => $canRecordDecisions,
            'canApplyMappings' => $canApplyMappings,
            'canBrowseRoster' => $canBrowseRoster,
        ];
    }

    /**
     * @param  Collection<int, Member>  $selectableMembers
     * @return array<string, mixed>
     */
    public static function detailPage(
        LegacyIdentityCandidate $candidate,
        MemberIdentityConflictClassifier $classifier,
        Collection $selectableMembers,
        int $currentUserId,
        bool $canRecordDecisions,
        bool $canReviewChangedDecisions,
        bool $canApplyMappings,
        bool $canBrowseRoster,
    ): array {
        $assessment = $classifier->assessCandidate($candidate);
        $activeDecision = $candidate->activeDecision;
        $pendingReviewDecision = $candidate->pendingReviewDecision;

        $canReviewPendingNow = $canReviewChangedDecisions
            && $pendingReviewDecision instanceof MemberIdentityDecision
            && $pendingReviewDecision->actor_user_id !== $currentUserId;

        $canApplyApprovedMappingNow = $canApplyMappings
            && $pendingReviewDecision === null
            && $activeDecision instanceof MemberIdentityDecision
            && $activeDecision->decision_outcome === MemberIdentityDecisionOutcome::AuthorizeNonconflictingMapping
            && $activeDecision->applied_at === null;

        return [
            'candidate' => [
                'id' => (string) $candidate->id,
                'fullName' => $candidate->fullName(),
                'firstName' => $candidate->first_name,
                'middleName' => $candidate->middle_name,
                'lastName' => $candidate->last_name,
                'pmaNumber' => $candidate->pma_number,
                'prcNumber' => $candidate->prc_number,
                'recordedClassification' => $candidate->recorded_classification,
                'dataset' => $candidate->legacy_source_dataset,
                'collection' => $candidate->legacy_source_collection,
                'recordRef' => $candidate->legacy_source_record_ref,
                'identityClassification' => $candidate->identity_classification->value,
                'identityClassificationLabel' => $candidate->identity_classification->label(),
                'resolutionStatus' => $candidate->resolution_status->value,
                'resolutionStatusLabel' => $candidate->resolution_status->label(),
                'resolvedMember' => $candidate->resolvedMember === null ? null : [
                    'id' => (string) $candidate->resolvedMember->id,
                    'fullName' => $candidate->resolvedMember->fullName(),
                    'pmaNumber' => $candidate->resolvedMember->pma_number,
                    'prcNumber' => $candidate->resolvedMember->prc_number,
                    'standing' => $candidate->resolvedMember->standing->value,
                ],
                'hasActiveDecision' => $activeDecision !== null,
                'hasPendingReview' => $pendingReviewDecision !== null,
            ],
            'assessment' => [
                'suggestedClassification' => $assessment['suggestedClassification']->value,
                'suggestedClassificationLabel' => $assessment['suggestedClassification']->label(),
                'signals' => $assessment['signals'],
                'isPlaceholder' => $assessment['isPlaceholder'],
                'hasDualRoleReference' => $assessment['hasDualRoleReference'],
                'mergeBlockedByGate05' => $assessment['mergeBlockedByGate05'],
                'gate05Reason' => $assessment['gate05Reason'],
                'collidingMembers' => $assessment['collidingMembers'],
                'collidingCandidates' => $assessment['collidingCandidates'],
                'linkedDiscrepancies' => $assessment['linkedDiscrepancies'],
                'sameProvenanceMember' => $assessment['sameProvenanceMember'],
            ],
            'activeDecision' => $activeDecision !== null ? self::decisionRow($activeDecision) : null,
            'pendingReviewDecision' => $pendingReviewDecision !== null ? self::decisionRow($pendingReviewDecision) : null,
            'decisions' => $candidate->decisions
                ->map(static fn (MemberIdentityDecision $decision): array => self::decisionRow($decision))
                ->values()
                ->all(),
            'memberOptions' => $selectableMembers
                ->map(static function (Member $member): array {
                    $signInAccount = $member->signInAccount;
                    $staffPermissionCount = $signInAccount !== null
                        ? $signInAccount->permissions->count()
                        : 0;

                    return [
                        'id' => (string) $member->id,
                        'fullName' => $member->fullName(),
                        'pmaNumber' => $member->pma_number,
                        'prcNumber' => $member->prc_number,
                        'standing' => $member->standing->value,
                        'isClosed' => $member->standing->isClosed(),
                        'hasSignInAccount' => $signInAccount !== null,
                        'signInEmail' => $signInAccount?->email,
                        'isDualRole' => $signInAccount !== null && $staffPermissionCount > 0,
                    ];
                })
                ->values()
                ->all(),
            'decisionOptions' => [
                'classifications' => [
                    [
                        'value' => MemberIdentityClassification::Placeholder->value,
                        'label' => MemberIdentityClassification::Placeholder->label(),
                    ],
                    [
                        'value' => MemberIdentityClassification::DualRole->value,
                        'label' => MemberIdentityClassification::DualRole->label(),
                    ],
                    [
                        'value' => MemberIdentityClassification::CompetingIdentifier->value,
                        'label' => MemberIdentityClassification::CompetingIdentifier->label(),
                    ],
                ],
                'outcomes' => array_map(
                    static fn (MemberIdentityDecisionOutcome $outcome): array => [
                        'value' => $outcome->value,
                        'label' => $outcome->label(),
                        'requiresTargetMember' => $outcome->requiresTargetMember(),
                        'requiresEvidenceReference' => $outcome->requiresEvidenceReference(),
                        'compatibleClassifications' => array_values(array_filter(
                            MemberIdentityClassification::decidableValues(),
                            static fn (string $classification): bool => $outcome->isCompatibleWith(
                                MemberIdentityClassification::from($classification),
                            ),
                        )),
                    ],
                    MemberIdentityDecisionOutcome::cases(),
                ),
            ],
            'permissions' => [
                'canRecordDecisions' => $canRecordDecisions,
                'canReviewChangedDecisions' => $canReviewChangedDecisions,
                'canReviewPendingNow' => $canReviewPendingNow,
                'isPendingReviewerSameAsProposer' => $pendingReviewDecision instanceof MemberIdentityDecision
                    && $pendingReviewDecision->actor_user_id === $currentUserId,
                'canApplyMappings' => $canApplyMappings,
                'canApplyApprovedMappingNow' => $canApplyApprovedMappingNow,
                'canBrowseRoster' => $canBrowseRoster,
            ],
            'gate05Notice' => [
                'code' => 'GATE-05',
                'title' => 'Existing-Account Merges Held Until GATE-05',
                'description' => 'Merging two existing Member records or transferring an active Sign-in account remains unavailable until GATE-05 authorization is granted. Synthetic decisions confer no real merge or production authority.',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function decisionSummary(MemberIdentityDecision $decision): array
    {
        return [
            'id' => (string) $decision->id,
            'decisionSequence' => $decision->decision_sequence,
            'identityClassification' => $decision->identity_classification->value,
            'decisionOutcome' => $decision->decision_outcome->value,
            'decisionOutcomeLabel' => $decision->decision_outcome->label(),
            'reviewStatus' => $decision->review_status->value,
            'reviewStatusLabel' => $decision->review_status->label(),
            'actorEmail' => $decision->actor->email,
            'decidedAt' => $decision->decided_at->utc()->toIso8601String(),
            'evidenceReference' => $decision->evidence_reference,
            'appliedAt' => $decision->applied_at?->utc()->toIso8601String(),
            'isActiveApplication' => $decision->is_active_application,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function decisionRow(MemberIdentityDecision $decision): array
    {
        return [
            'id' => (string) $decision->id,
            'decisionSequence' => $decision->decision_sequence,
            'supersedesDecisionId' => $decision->supersedes_decision_id !== null ? (string) $decision->supersedes_decision_id : null,
            'identityClassification' => $decision->identity_classification->value,
            'identityClassificationLabel' => $decision->identity_classification->label(),
            'decisionOutcome' => $decision->decision_outcome->value,
            'decisionOutcomeLabel' => $decision->decision_outcome->label(),
            'targetMember' => $decision->targetMember === null ? null : [
                'id' => (string) $decision->targetMember->id,
                'fullName' => $decision->targetMember->fullName(),
                'pmaNumber' => $decision->targetMember->pma_number,
                'prcNumber' => $decision->targetMember->prc_number,
            ],
            'correctedPmaNumber' => $decision->corrected_pma_number,
            'correctedPrcNumber' => $decision->corrected_prc_number,
            'actorEmail' => $decision->actor->email,
            'decidedAt' => $decision->decided_at->utc()->toIso8601String(),
            'rationale' => $decision->rationale,
            'evidenceReference' => $decision->evidence_reference,
            'sourceReferences' => $decision->source_references,
            'requiresReview' => $decision->requires_review,
            'reviewStatus' => $decision->review_status->value,
            'reviewStatusLabel' => $decision->review_status->label(),
            'reviewedByEmail' => $decision->reviewedBy?->email,
            'reviewedAt' => $decision->reviewed_at?->utc()->toIso8601String(),
            'reviewNotes' => $decision->review_notes,
            'reviewAuthorityReference' => $decision->review_authority_reference,
            'appliedAt' => $decision->applied_at?->utc()->toIso8601String(),
            'appliedByEmail' => $decision->appliedBy?->email,
            'isActiveApplication' => $decision->is_active_application,
            'applicationSnapshot' => $decision->application_snapshot,
        ];
    }
}
