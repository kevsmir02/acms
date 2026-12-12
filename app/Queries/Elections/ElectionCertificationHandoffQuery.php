<?php

namespace App\Queries\Elections;

use App\Http\Presenters\ElectionCertificationPresenter;
use App\Models\CertifiedElectionResult;
use App\Models\Election;
use App\Support\Elections\ElectionCertificationSnapshotBuilder;
use App\Support\Elections\ElectionLiveVotingGuard;
use App\Support\Elections\ElectionReportingMetadataBuilder;
use App\Support\Finance\ManilaReportMonth;
use Carbon\CarbonImmutable;

class ElectionCertificationHandoffQuery
{
    public function __construct(
        private readonly ElectionReportingMetadataBuilder $metadataBuilder,
        private readonly ElectionCertificationSnapshotBuilder $snapshotBuilder,
        private readonly ElectionLiveVotingGuard $liveVotingGuard,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function execute(
        Election $election,
        CertifiedElectionResult $certifiedResult,
        ?CarbonImmutable $asOfUtc = null,
    ): array {
        $certifiedResult->loadMissing([
            'authoritativeRollVersion:id,version_number,list_source,authority_reference,frozen_at',
            'supersedesResult:id,version_number',
            'supersededByResult:id,version_number',
            'certifiedBy:id,email',
        ]);

        $nowUtc = ($asOfUtc ?? CarbonImmutable::now('UTC'))->utc();
        $presented = ElectionCertificationPresenter::certifiedResult($certifiedResult, $this->snapshotBuilder);

        $turnoutSnapshot = $certifiedResult->turnout_basis_snapshot;
        $opensAtIso = is_string($turnoutSnapshot['voting_opens_at'] ?? null)
            ? $turnoutSnapshot['voting_opens_at']
            : $election->voting_opens_at->utc()->toIso8601String();
        $closesAtIso = is_string($turnoutSnapshot['voting_closes_at'] ?? null)
            ? $turnoutSnapshot['voting_closes_at']
            : $election->voting_closes_at->utc()->toIso8601String();

        $opensAtUtc = CarbonImmutable::parse($opensAtIso)->utc();
        $closesAtUtc = CarbonImmutable::parse($closesAtIso)->utc();

        $frozenWindow = [
            'state' => 'closed',
            'stateLabel' => 'Voting window closed',
            'opensAt' => $opensAtUtc->toIso8601String(),
            'opensAtManila' => (string) ManilaReportMonth::formatManilaTimestamp($opensAtUtc),
            'closesAt' => $closesAtUtc->toIso8601String(),
            'closesAtManila' => (string) ManilaReportMonth::formatManilaTimestamp($closesAtUtc),
            'isClosed' => true,
        ];

        $frozenRollAt = isset($turnoutSnapshot['authoritative_roll_frozen_at']) && is_string($turnoutSnapshot['authoritative_roll_frozen_at'])
            ? CarbonImmutable::parse($turnoutSnapshot['authoritative_roll_frozen_at'])->utc()
            : $certifiedResult->authoritativeRollVersion?->frozen_at;

        $frozenDenominator = [
            'hasAuthoritativeRoll' => true,
            'rollVersionId' => (string) $certifiedResult->authoritative_roll_version_id,
            'versionNumber' => $presented['authoritativeRollVersionNumber'],
            'listSource' => $presented['authoritativeRollListSource'],
            'authorityReference' => $presented['authoritativeRollAuthorityReference'],
            'frozenAt' => $frozenRollAt?->utc()->toIso8601String(),
            'frozenAtManila' => ManilaReportMonth::formatManilaTimestamp($frozenRollAt),
            'admittedCount' => $presented['turnoutBasis']['admittedDenominatorCount'],
            'heldUnresolvedCount' => $presented['turnoutBasis']['heldUnresolvedExcludedCount'],
            'removedCount' => $presented['turnoutBasis']['removedExcludedCount'],
            'frozenVersionsCount' => 1,
            'isEmpty' => $presented['turnoutBasis']['admittedDenominatorCount'] === 0,
        ];

        $governance = $this->metadataBuilder->governance(
            $nowUtc,
            ElectionCertificationWorkspaceQuery::SEPARATION_NOTICE,
        );
        $governance['certificationStatusLabel'] = $certifiedResult->is_current
            ? sprintf(
                'Official Certified Result v%d (Current · %s)',
                $certifiedResult->version_number,
                $certifiedResult->certification_date_local->toDateString(),
            )
            : sprintf(
                'Official Certified Result v%d (Superseded by v%s · Preserved Verbatim)',
                $certifiedResult->version_number,
                (string) ($presented['supersededByVersionNumber'] ?? '?'),
            );
        $governance['externalPublicationNotice'] = ElectionCertificationWorkspaceQuery::EXTERNAL_PUBLICATION_NOTICE;

        return [
            'reportCode' => sprintf('EL-CERT-V%d', $certifiedResult->version_number),
            'reportTitle' => sprintf(
                'Official Certified Election Result (v%d) — External Publication Handoff',
                $certifiedResult->version_number,
            ),
            'election' => $this->metadataBuilder->election($election),
            'window' => $frozenWindow,
            'denominator' => $frozenDenominator,
            'certifiedResult' => $presented,
            'governance' => $governance,
            'liveVotingClearance' => $this->liveVotingGuard->statusSummary(),
        ];
    }
}
