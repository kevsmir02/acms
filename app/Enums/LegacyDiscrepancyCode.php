<?php

namespace App\Enums;

enum LegacyDiscrepancyCode: string
{
    case DuplicateUsername = 'duplicate_username';
    case DuplicatePmaNumber = 'duplicate_pma_number';
    case SentinelZeroDate = 'sentinel_zero_date';
    case CompositeLegacyCategory = 'composite_legacy_category';
    case AmbiguousIdentityCandidate = 'ambiguous_identity_candidate';
    case ArchiveIdNamespaceCollision = 'archive_id_namespace_collision';
    case PrefilledPendingAmount = 'prefilled_pending_amount';
    case NegativeOrZeroArchiveAmount = 'negative_or_zero_archive_amount';
    case OrphanMemberReference = 'orphan_member_reference';
    case MissingProofBinary = 'missing_proof_binary';
    case MissingApprovalTimestamp = 'missing_approval_timestamp';
    case BundledFeeWithoutComponents = 'bundled_fee_without_components';
    case BalancePeriodBoundaryConflict = 'balance_period_boundary_conflict';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(
            static fn (self $code): string => $code->value,
            self::cases(),
        );
    }
}
