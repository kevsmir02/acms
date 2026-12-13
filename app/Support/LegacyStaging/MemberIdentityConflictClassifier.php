<?php

namespace App\Support\LegacyStaging;

use App\Enums\MemberIdentityClassification;
use App\Models\LegacyIdentityCandidate;
use App\Models\LegacyImportBatch;
use App\Models\LegacyReconciliationDiscrepancy;
use App\Models\Member;
use App\Models\User;
use Illuminate\Support\Collection;

class MemberIdentityConflictClassifier
{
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

    public function isPlaceholderName(?string $value): bool
    {
        if ($value === null) {
            return false;
        }

        $normalized = strtolower(trim((string) preg_replace('/\s+/', ' ', $value)));

        if ($normalized === '') {
            return false;
        }

        if (in_array($normalized, self::PLACEHOLDER_TOKENS, true)) {
            return true;
        }

        return preg_match('/^(?:0+|[-_.*?#]+)$/', $normalized) === 1;
    }

    public function isPlaceholderIdentifier(?string $value): bool
    {
        if ($value === null) {
            return false;
        }

        $trimmed = trim($value);

        if ($trimmed === '') {
            return false;
        }

        if ($this->isPlaceholderName($trimmed)) {
            return true;
        }

        $compact = strtolower(str_replace([' ', '-', '_', '.'], '', $trimmed));

        return preg_match('/^0+$/', $compact) === 1
            || in_array($compact, ['na', 'none', 'tbd', 'unknown', 'placeholder', 'dummy', 'pending', 'temp'], true);
    }

    public function normalizeIdentifier(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        if ($trimmed === '' || $this->isPlaceholderIdentifier($trimmed)) {
            return null;
        }

        return mb_strtolower($trimmed);
    }

    /**
     * @return array{
     *     suggestedClassification: MemberIdentityClassification,
     *     signals: list<string>,
     *     isPlaceholder: bool,
     *     hasDualRoleReference: bool,
     *     mergeBlockedByGate05: bool,
     *     gate05Reason: string|null,
     *     collidingMembers: list<array<string, mixed>>,
     *     collidingCandidates: list<array<string, mixed>>,
     *     linkedDiscrepancies: list<array<string, mixed>>,
     *     sameProvenanceMember: array<string, mixed>|null,
     * }
     */
    public function assessCandidate(LegacyIdentityCandidate $candidate): array
    {
        $signals = [];

        $hasPlaceholderName = $this->isPlaceholderName($candidate->first_name)
            || $this->isPlaceholderName($candidate->last_name);
        $hasPlaceholderPma = $this->isPlaceholderIdentifier($candidate->pma_number);
        $hasPlaceholderPrc = $this->isPlaceholderIdentifier($candidate->prc_number);

        if ($hasPlaceholderName) {
            $signals[] = 'placeholder_name_token';
        }

        if ($hasPlaceholderPma) {
            $signals[] = 'placeholder_pma_number';
        }

        if ($hasPlaceholderPrc) {
            $signals[] = 'placeholder_prc_number';
        }

        $isPlaceholder = $hasPlaceholderName || $hasPlaceholderPma || $hasPlaceholderPrc;

        $normalizedPma = $this->normalizeIdentifier($candidate->pma_number);
        $normalizedPrc = $this->normalizeIdentifier($candidate->prc_number);

        if (! $isPlaceholder && $normalizedPma === null && $normalizedPrc === null) {
            $signals[] = 'missing_external_identifiers';
        }

        $sameProvenanceMemberModel = Member::query()
            ->with(['signInAccount.permissions'])
            ->withCount(['obligations', 'paymentSubmissions'])
            ->where('legacy_source_dataset', $candidate->legacy_source_dataset)
            ->where('legacy_source_collection', $candidate->legacy_source_collection)
            ->where('legacy_source_record_ref', $candidate->legacy_source_record_ref)
            ->first();

        $collidingMemberModels = collect();

        if ($normalizedPma !== null || $normalizedPrc !== null) {
            $collidingMemberModels = Member::query()
                ->with(['signInAccount.permissions'])
                ->withCount(['obligations', 'paymentSubmissions'])
                ->where(static function ($query) use ($normalizedPma, $normalizedPrc): void {
                    if ($normalizedPma !== null) {
                        $query->orWhereRaw('LOWER(BTRIM(pma_number)) = ?', [$normalizedPma]);
                    }

                    if ($normalizedPrc !== null) {
                        $query->orWhereRaw('LOWER(BTRIM(prc_number)) = ?', [$normalizedPrc]);
                    }
                })
                ->orderBy('id')
                ->get();
        }

        $collidingCandidateModels = LegacyIdentityCandidate::query()
            ->whereKeyNot($candidate->id)
            ->where(static function ($query) use ($normalizedPma, $normalizedPrc, $candidate): void {
                $added = false;

                if ($normalizedPma !== null) {
                    $query->orWhereRaw('LOWER(BTRIM(pma_number)) = ?', [$normalizedPma]);
                    $added = true;
                }

                if ($normalizedPrc !== null) {
                    $query->orWhereRaw('LOWER(BTRIM(prc_number)) = ?', [$normalizedPrc]);
                    $added = true;
                }

                if (! $added) {
                    $query
                        ->where('legacy_source_dataset', $candidate->legacy_source_dataset)
                        ->whereRaw('LOWER(BTRIM(first_name)) = LOWER(BTRIM(?))', [$candidate->first_name])
                        ->whereRaw('LOWER(BTRIM(last_name)) = LOWER(BTRIM(?))', [$candidate->last_name]);
                }
            })
            ->orderBy('id')
            ->get();

        $collidingMembers = [];
        $hasDualRoleReference = false;
        $distinctOperationalMembersWithDifferentProvenance = 0;
        $hasExistingSignInAccount = false;

        foreach ($collidingMemberModels as $member) {
            $memberPmaNorm = $this->normalizeIdentifier($member->pma_number);
            $memberPrcNorm = $this->normalizeIdentifier($member->prc_number);
            $matchedFields = [];

            if ($normalizedPma !== null && $memberPmaNorm === $normalizedPma) {
                $matchedFields[] = 'pma_number';
                $signals[] = 'collides_with_operational_member_pma';
            }

            if ($normalizedPrc !== null && $memberPrcNorm === $normalizedPrc) {
                $matchedFields[] = 'prc_number';
                $signals[] = 'collides_with_operational_member_prc';
            }

            $signInAccount = $member->signInAccount;
            $staffPermissions = $signInAccount !== null
                ? $this->extractPermissionValues($signInAccount)
                : [];
            $isDualRole = $signInAccount !== null && $staffPermissions !== [];

            if ($signInAccount !== null) {
                $hasExistingSignInAccount = true;
                $signals[] = 'existing_sign_in_account_present';
            }

            if ($isDualRole) {
                $hasDualRoleReference = true;
                $signals[] = 'operational_member_is_dual_role';
            }

            $sameProvenance = $member->legacy_source_dataset === $candidate->legacy_source_dataset
                && $member->legacy_source_collection === $candidate->legacy_source_collection
                && $member->legacy_source_record_ref === $candidate->legacy_source_record_ref;

            if (! $sameProvenance) {
                $distinctOperationalMembersWithDifferentProvenance++;
            }

            $collidingMembers[] = $this->formatMemberSummary($member, $matchedFields, $sameProvenance);
        }

        $collidingCandidates = [];

        foreach ($collidingCandidateModels as $peer) {
            $peerPmaNorm = $this->normalizeIdentifier($peer->pma_number);
            $peerPrcNorm = $this->normalizeIdentifier($peer->prc_number);
            $matchedFields = [];

            if ($normalizedPma !== null && $peerPmaNorm === $normalizedPma) {
                $matchedFields[] = 'pma_number';
                $signals[] = 'duplicate_pma_across_candidates';
            }

            if ($normalizedPrc !== null && $peerPrcNorm === $normalizedPrc) {
                $matchedFields[] = 'prc_number';
                $signals[] = 'duplicate_prc_across_candidates';
            }

            if ($matchedFields === [] && ! $isPlaceholder) {
                $matchedFields[] = 'name_without_identifiers';
                $signals[] = 'duplicate_name_without_identifiers';
            }

            if ($matchedFields !== []) {
                $collidingCandidates[] = [
                    'id' => (string) $peer->id,
                    'fullName' => $peer->fullName(),
                    'dataset' => $peer->legacy_source_dataset,
                    'collection' => $peer->legacy_source_collection,
                    'recordRef' => $peer->legacy_source_record_ref,
                    'pmaNumber' => $peer->pma_number,
                    'prcNumber' => $peer->prc_number,
                    'resolutionStatus' => $peer->resolution_status->value,
                    'matchedFields' => $matchedFields,
                ];
            }
        }

        $linkedDiscrepancies = $this->findLinkedDiscrepancies($candidate);

        $mergeBlockedByGate05 = false;
        $gate05Reason = null;

        if ($sameProvenanceMemberModel instanceof Member && $distinctOperationalMembersWithDifferentProvenance > 0) {
            $mergeBlockedByGate05 = true;
            $gate05Reason = 'Source provenance is already bound to an operational Member while identifiers collide with another operational Member; merging existing Member accounts remains held until GATE-05.';
            $signals[] = 'existing_account_merge_gate_05_required';
        } elseif (count($collidingMembers) > 1) {
            $mergeBlockedByGate05 = true;
            $gate05Reason = 'Multiple existing operational Member records share this external identifier; consolidating existing accounts remains held until GATE-05.';
            $signals[] = 'existing_account_merge_gate_05_required';
        } elseif ($hasExistingSignInAccount && count($collidingCandidates) > 0) {
            $mergeBlockedByGate05 = true;
            $gate05Reason = 'An affected operational Member already holds an active Sign-in account; any existing-account merge or account reassignment remains held until GATE-05.';
            $signals[] = 'existing_account_merge_gate_05_required';
        }

        $signals = array_values(array_unique($signals));
        sort($signals);

        $suggestedClassification = MemberIdentityClassification::CompetingIdentifier;

        if ($isPlaceholder) {
            $suggestedClassification = MemberIdentityClassification::Placeholder;
        } elseif (
            $hasDualRoleReference
            && count($collidingMembers) === 1
            && count($collidingCandidates) === 0
            && $this->namesAlignWithMember($candidate, $collidingMemberModels->first())
        ) {
            $suggestedClassification = MemberIdentityClassification::DualRole;
        }

        return [
            'suggestedClassification' => $suggestedClassification,
            'signals' => $signals,
            'isPlaceholder' => $isPlaceholder,
            'hasDualRoleReference' => $hasDualRoleReference,
            'mergeBlockedByGate05' => $mergeBlockedByGate05,
            'gate05Reason' => $gate05Reason,
            'collidingMembers' => $collidingMembers,
            'collidingCandidates' => $collidingCandidates,
            'linkedDiscrepancies' => $linkedDiscrepancies,
            'sameProvenanceMember' => $sameProvenanceMemberModel instanceof Member
                ? $this->formatMemberSummary($sameProvenanceMemberModel, [], true)
                : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function buildSourceReferencesSnapshot(
        LegacyIdentityCandidate $candidate,
        ?Member $targetMember = null,
    ): array {
        $assessment = $this->assessCandidate($candidate);

        $snapshot = [
            'candidate' => [
                'id' => (string) $candidate->id,
                'dataset' => $candidate->legacy_source_dataset,
                'collection' => $candidate->legacy_source_collection,
                'record_ref' => $candidate->legacy_source_record_ref,
                'full_name' => $candidate->fullName(),
                'pma_number' => $candidate->pma_number,
                'prc_number' => $candidate->prc_number,
                'recorded_classification' => $candidate->recorded_classification,
            ],
            'assessment_signals' => $assessment['signals'],
            'suggested_classification' => $assessment['suggestedClassification']->value,
            'merge_blocked_by_gate_05' => $assessment['mergeBlockedByGate05'],
            'colliding_member_refs' => array_map(
                static fn (array $member): array => [
                    'member_id' => $member['id'],
                    'full_name' => $member['fullName'],
                    'pma_number' => $member['pmaNumber'],
                    'prc_number' => $member['prcNumber'],
                    'has_sign_in_account' => $member['hasSignInAccount'],
                    'is_dual_role' => $member['isDualRole'],
                    'matched_fields' => $member['matchedFields'],
                    'legacy_source_record_ref' => $member['legacySourceRecordRef'],
                ],
                $assessment['collidingMembers'],
            ),
            'colliding_candidate_refs' => array_map(
                static fn (array $peer): array => [
                    'candidate_id' => $peer['id'],
                    'dataset' => $peer['dataset'],
                    'collection' => $peer['collection'],
                    'record_ref' => $peer['recordRef'],
                    'full_name' => $peer['fullName'],
                    'matched_fields' => $peer['matchedFields'],
                ],
                $assessment['collidingCandidates'],
            ),
            'linked_discrepancy_refs' => array_map(
                static fn (array $discrepancy): array => [
                    'discrepancy_id' => $discrepancy['id'],
                    'batch_id' => $discrepancy['batchId'],
                    'code' => $discrepancy['code'],
                    'status' => $discrepancy['dispositionStatus'],
                ],
                $assessment['linkedDiscrepancies'],
            ),
        ];

        if ($targetMember instanceof Member) {
            $targetMember->loadMissing(['signInAccount.permissions']);
            $signInAccount = $targetMember->signInAccount;
            $staffPermissions = $signInAccount !== null
                ? $this->extractPermissionValues($signInAccount)
                : [];

            $snapshot['target_member'] = [
                'member_id' => (string) $targetMember->id,
                'full_name' => $targetMember->fullName(),
                'pma_number' => $targetMember->pma_number,
                'prc_number' => $targetMember->prc_number,
                'standing' => $targetMember->standing->value,
                'has_sign_in_account' => $signInAccount !== null,
                'is_dual_role' => $signInAccount !== null && $staffPermissions !== [],
                'staff_permissions' => $staffPermissions,
            ];
        }

        return $snapshot;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function inspectDualRoleAccounts(): array
    {
        /** @var Collection<int, User> $dualRoleUsers */
        $dualRoleUsers = User::query()
            ->whereNotNull('member_id')
            ->whereHas('permissions')
            ->with([
                'member.classification:id,name',
                'permissions',
            ])
            ->orderBy('id')
            ->get();

        $rows = [];

        foreach ($dualRoleUsers as $user) {
            $member = $user->member;

            if (! $member instanceof Member) {
                continue;
            }

            $permissions = $this->extractPermissionValues($user);
            sort($permissions);

            $rows[] = [
                'userId' => (string) $user->id,
                'signInEmail' => $user->email,
                'memberId' => (string) $member->id,
                'memberFullName' => $member->fullName(),
                'pmaNumber' => $member->pma_number,
                'prcNumber' => $member->prc_number,
                'standing' => $member->standing->value,
                'classification' => $member->membershipClassificationLabel(),
                'staffPermissions' => $permissions,
                'staffPermissionCount' => count($permissions),
                'statusNote' => 'Single stable person holding both Member identity and Staff permissions; not a competing identity and excluded from merge workflows.',
            ];
        }

        return $rows;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function inspectOperationalCompetingIdentifiers(): array
    {
        $members = Member::query()
            ->with(['signInAccount.permissions'])
            ->withCount(['obligations', 'paymentSubmissions'])
            ->orderBy('id')
            ->get();

        /** @var array<string, list<Member>> $byPma */
        $byPma = [];
        /** @var array<string, list<Member>> $byPrc */
        $byPrc = [];

        foreach ($members as $member) {
            $pmaNorm = $this->normalizeIdentifier($member->pma_number);

            if ($pmaNorm !== null) {
                $byPma[$pmaNorm][] = $member;
            }

            $prcNorm = $this->normalizeIdentifier($member->prc_number);

            if ($prcNorm !== null) {
                $byPrc[$prcNorm][] = $member;
            }
        }

        $overlaps = [];

        foreach ($byPma as $normalizedValue => $group) {
            if (count($group) < 2) {
                continue;
            }

            $overlaps[] = [
                'identifierField' => 'pma_number',
                'identifierLabel' => 'PMA number',
                'displayValue' => (string) ($group[0]->pma_number ?? $normalizedValue),
                'normalizedValue' => $normalizedValue,
                'gate05HoldNotice' => 'Existing operational Member records share this PMA number. Both identities remain separate; merging existing Member accounts is held until GATE-05.',
                'members' => array_map(
                    fn (Member $member): array => $this->formatMemberSummary($member, ['pma_number'], false),
                    $group,
                ),
            ];
        }

        foreach ($byPrc as $normalizedValue => $group) {
            if (count($group) < 2) {
                continue;
            }

            $overlaps[] = [
                'identifierField' => 'prc_number',
                'identifierLabel' => 'PRC number',
                'displayValue' => (string) ($group[0]->prc_number ?? $normalizedValue),
                'normalizedValue' => $normalizedValue,
                'gate05HoldNotice' => 'Existing operational Member records share this PRC number. Both identities remain separate; merging existing Member accounts is held until GATE-05.',
                'members' => array_map(
                    fn (Member $member): array => $this->formatMemberSummary($member, ['prc_number'], false),
                    $group,
                ),
            ];
        }

        return $overlaps;
    }

    /**
     * @param  list<string>  $matchedFields
     * @return array<string, mixed>
     */
    private function formatMemberSummary(Member $member, array $matchedFields, bool $sameProvenance): array
    {
        $signInAccount = $member->signInAccount;
        $staffPermissions = $signInAccount !== null
            ? $this->extractPermissionValues($signInAccount)
            : [];
        sort($staffPermissions);

        return [
            'id' => (string) $member->id,
            'fullName' => $member->fullName(),
            'pmaNumber' => $member->pma_number,
            'prcNumber' => $member->prc_number,
            'standing' => $member->standing->value,
            'hasSignInAccount' => $signInAccount !== null,
            'signInEmail' => $signInAccount?->email,
            'isDualRole' => $signInAccount !== null && $staffPermissions !== [],
            'staffPermissions' => $staffPermissions,
            'obligationsCount' => (int) ($member->obligations_count ?? 0),
            'paymentSubmissionsCount' => (int) ($member->payment_submissions_count ?? 0),
            'legacySourceDataset' => $member->legacy_source_dataset,
            'legacySourceCollection' => $member->legacy_source_collection,
            'legacySourceRecordRef' => $member->legacy_source_record_ref,
            'matchedFields' => $matchedFields,
            'sameProvenance' => $sameProvenance,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function findLinkedDiscrepancies(LegacyIdentityCandidate $candidate): array
    {
        $batchIds = LegacyImportBatch::query()
            ->where('dataset_id', $candidate->legacy_source_dataset)
            ->pluck('id');

        if ($batchIds->isEmpty()) {
            return [];
        }

        $discrepancies = LegacyReconciliationDiscrepancy::query()
            ->whereIn('batch_id', $batchIds)
            ->where('legacy_source_collection', $candidate->legacy_source_collection)
            ->where('legacy_source_record_ref', $candidate->legacy_source_record_ref)
            ->orderBy('id')
            ->get();

        return array_values($discrepancies
            ->map(static fn (LegacyReconciliationDiscrepancy $discrepancy): array => [
                'id' => (string) $discrepancy->id,
                'batchId' => (string) $discrepancy->batch_id,
                'code' => $discrepancy->discrepancy_code->value,
                'classification' => $discrepancy->classification->value,
                'dispositionStatus' => $discrepancy->disposition_status->value,
                'summary' => $discrepancy->summary,
            ])
            ->all());
    }

    /** @return list<string> */
    private function extractPermissionValues(User $user): array
    {
        $values = [];

        foreach ($user->permissions as $grant) {
            $raw = $grant->getRawOriginal('permission');

            if (is_string($raw) && $raw !== '') {
                $values[] = $raw;
            }
        }

        return $values;
    }

    private function namesAlignWithMember(LegacyIdentityCandidate $candidate, ?Member $member): bool
    {
        if (! $member instanceof Member) {
            return false;
        }

        return mb_strtolower(trim($candidate->first_name)) === mb_strtolower(trim($member->first_name))
            && mb_strtolower(trim($candidate->last_name)) === mb_strtolower(trim($member->last_name));
    }
}
