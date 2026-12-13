<?php

namespace App\Support\MigrationRehearsal;

use App\Enums\HistoricalCogsEvidenceClassification;
use App\Enums\LegacyConversionState;
use App\Enums\LegacyDiscrepancyDispositionStatus;
use App\Enums\LegacyMediaDisposition;
use App\Enums\LegacySourceCollection;
use App\Enums\ObligationKind;
use App\Enums\PaymentSubmissionStatus;
use App\Models\ConfirmedPayment;
use App\Models\HistoricalCogsRecord;
use App\Models\LegacyElectionArchive;
use App\Models\LegacyImportBatch;
use App\Models\LegacyMediaArtifact;
use App\Models\LegacyReconciliationDiscrepancy;
use App\Models\LegacyStagedRecord;
use App\Models\Member;
use App\Models\MigrationRehearsalRun;
use App\Models\Obligation;
use App\Models\PaymentAllocation;
use App\Models\PaymentSubmission;
use App\Models\User;
use App\Support\Money\MoneyTotal;
use App\Support\SyntheticFixtures\SyntheticFixtureSeeder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class CompleteManifestReconciliationBuilder
{
    /**
     * @return array{
     *     sourceTotalCount: int,
     *     operationalTargetsCount: int,
     *     restrictedArchivesCount: int,
     *     approvedExclusionsCount: int,
     *     unresolvedItemsCount: int,
     *     unaccountedCount: int,
     *     snapshot: array<string, mixed>,
     * }
     */
    public function build(
        string $connectionName,
        LegacyImportBatch $batch,
        string $historicalCogsDatasetId,
        ?MigrationRehearsalRun $rehearsalRun = null,
    ): array {
        $stagedRecords = LegacyStagedRecord::on($connectionName)
            ->where('batch_id', $batch->id)
            ->orderBy('legacy_source_collection')
            ->orderBy('legacy_source_record_ref')
            ->get();

        $discrepancies = LegacyReconciliationDiscrepancy::on($connectionName)
            ->where('batch_id', $batch->id)
            ->get();

        /** @var array<string, list<LegacyReconciliationDiscrepancy>> $discrepanciesByKey */
        $discrepanciesByKey = [];

        foreach ($discrepancies as $discrepancy) {
            $collection = $discrepancy->legacy_source_collection->value;

            if ($discrepancy->legacy_source_record_ref !== null) {
                $discrepanciesByKey[$collection.'::'.$discrepancy->legacy_source_record_ref][] = $discrepancy;

                continue;
            }

            $collidingRefs = $discrepancy->details['colliding_record_refs'] ?? null;

            if (is_array($collidingRefs)) {
                foreach ($collidingRefs as $ref) {
                    if (is_string($ref) && $ref !== '') {
                        $discrepanciesByKey[$collection.'::'.$ref][] = $discrepancy;
                    }
                }
            }
        }

        $members = Member::on($connectionName)
            ->where('legacy_source_dataset', $batch->dataset_id)
            ->get(['id', 'legacy_source_collection', 'legacy_source_record_ref', 'standing']);

        $obligations = Obligation::on($connectionName)
            ->where('legacy_source_dataset', $batch->dataset_id)
            ->get(['id', 'legacy_source_collection', 'legacy_source_record_ref', 'obligation_kind', 'amount_owed', 'assigned_date_unknown', 'provenance_source']);

        $paymentSubmissions = PaymentSubmission::on($connectionName)
            ->where('legacy_source_dataset', $batch->dataset_id)
            ->get(['id', 'legacy_source_collection', 'legacy_source_record_ref', 'status', 'submitted_amount']);

        $confirmedPayments = ConfirmedPayment::on($connectionName)
            ->where('legacy_source_dataset', $batch->dataset_id)
            ->get(['id', 'legacy_source_collection', 'legacy_source_record_ref', 'confirmed_amount', 'approval_date_unknown']);

        $allocations = PaymentAllocation::on($connectionName)
            ->whereIn('confirmed_payment_id', $confirmedPayments->pluck('id')->all())
            ->get(['id', 'allocated_amount']);

        $mediaArtifacts = LegacyMediaArtifact::on($connectionName)
            ->where('legacy_source_dataset', $batch->dataset_id)
            ->orderBy('manifest_entry_key')
            ->get();

        $historicalCogsRecords = HistoricalCogsRecord::on($connectionName)
            ->where('legacy_source_dataset', $historicalCogsDatasetId)
            ->orderBy('legacy_source_record_ref')
            ->get();

        $electionArchives = LegacyElectionArchive::on($connectionName)
            ->with('ballotEvidences')
            ->where('source_dataset_id', $batch->dataset_id)
            ->orderBy('stable_election_key')
            ->get();

        /** @var array<string, true> $operationalKeys */
        $operationalKeys = [];

        foreach ($members as $member) {
            if (is_string($member->legacy_source_collection) && is_string($member->legacy_source_record_ref)) {
                $operationalKeys[$member->legacy_source_collection.'::'.$member->legacy_source_record_ref] = true;
            }
        }

        foreach ($obligations as $obligation) {
            if (is_string($obligation->legacy_source_collection) && is_string($obligation->legacy_source_record_ref)) {
                $operationalKeys[$obligation->legacy_source_collection.'::'.$obligation->legacy_source_record_ref] = true;
            }
        }

        foreach ($paymentSubmissions as $submission) {
            if (is_string($submission->legacy_source_collection) && is_string($submission->legacy_source_record_ref)) {
                $operationalKeys[$submission->legacy_source_collection.'::'.$submission->legacy_source_record_ref] = true;
            }
        }

        foreach ($confirmedPayments as $payment) {
            if (is_string($payment->legacy_source_collection) && is_string($payment->legacy_source_record_ref)) {
                $operationalKeys[$payment->legacy_source_collection.'::'.$payment->legacy_source_record_ref] = true;
            }
        }

        $operationalCount = 0;
        $restrictedArchivesCount = 0;
        $approvedExclusionsCount = 0;
        $unresolvedItemsCount = 0;

        /** @var array<string, array{sourceCount: int, operational: int, restrictedArchive: int, approvedExclusion: int, unresolved: int}> $bucketBreakdown */
        $bucketBreakdown = [];

        $recordBucket = static function (string $group, string $bucket) use (
            &$bucketBreakdown,
            &$operationalCount,
            &$restrictedArchivesCount,
            &$approvedExclusionsCount,
            &$unresolvedItemsCount,
        ): void {
            if (! isset($bucketBreakdown[$group])) {
                $bucketBreakdown[$group] = [
                    'sourceCount' => 0,
                    'operational' => 0,
                    'restrictedArchive' => 0,
                    'approvedExclusion' => 0,
                    'unresolved' => 0,
                ];
            }

            $bucketBreakdown[$group]['sourceCount']++;

            match ($bucket) {
                'operational' => [
                    $bucketBreakdown[$group]['operational']++,
                    $operationalCount++,
                ],
                'restrictedArchive' => [
                    $bucketBreakdown[$group]['restrictedArchive']++,
                    $restrictedArchivesCount++,
                ],
                'approvedExclusion' => [
                    $bucketBreakdown[$group]['approvedExclusion']++,
                    $approvedExclusionsCount++,
                ],
                default => [
                    $bucketBreakdown[$group]['unresolved']++,
                    $unresolvedItemsCount++,
                ],
            };
        };

        $unresolvedItems = [];
        $approvedExclusions = [];

        foreach ($stagedRecords as $stagedRecord) {
            $collection = $stagedRecord->legacy_source_collection;
            $key = $collection->value.'::'.$stagedRecord->legacy_source_record_ref;
            $attached = $discrepanciesByKey[$key] ?? [];

            $hasExplicitExclusion = false;
            $hasOpenDiscrepancy = false;

            foreach ($attached as $discrepancy) {
                if ($discrepancy->disposition_status === LegacyDiscrepancyDispositionStatus::ExplicitlyExcluded) {
                    $hasExplicitExclusion = true;
                } elseif (
                    $discrepancy->disposition_status === LegacyDiscrepancyDispositionStatus::Open
                    || $discrepancy->disposition_status === LegacyDiscrepancyDispositionStatus::RequiresExternalAdjudication
                ) {
                    $hasOpenDiscrepancy = true;
                }
            }

            if (isset($operationalKeys[$key]) && $stagedRecord->conversion_state === LegacyConversionState::Converted) {
                $recordBucket('staged:'.$collection->value, 'operational');

                continue;
            }

            if ($hasExplicitExclusion) {
                $recordBucket('staged:'.$collection->value, 'approvedExclusion');
                $approvedExclusions[] = [
                    'sourceGroup' => $collection->value,
                    'recordRef' => $stagedRecord->legacy_source_record_ref,
                    'reason' => 'Explicitly excluded via recorded reconciliation disposition.',
                ];

                continue;
            }

            if (
                in_array($collection, [
                    LegacySourceCollection::MemberCategory,
                    LegacySourceCollection::Payments,
                    LegacySourceCollection::Balance,
                ], true)
                && ! $hasOpenDiscrepancy
                && $stagedRecord->conversion_state !== LegacyConversionState::BlockedByDiscrepancy
            ) {
                $recordBucket('staged:'.$collection->value, 'operational');

                continue;
            }

            if (
                $collection === LegacySourceCollection::PaymentsArchive2024
                && ! $hasOpenDiscrepancy
                && $stagedRecord->conversion_state !== LegacyConversionState::BlockedByDiscrepancy
            ) {
                $recordBucket('staged:'.$collection->value, 'restrictedArchive');

                continue;
            }

            $recordBucket('staged:'.$collection->value, 'unresolved');
            $unresolvedItems[] = [
                'sourceGroup' => $collection->value,
                'recordRef' => $stagedRecord->legacy_source_record_ref,
                'reason' => $stagedRecord->conversion_state === LegacyConversionState::BlockedByDiscrepancy
                    ? 'Blocked by open discrepancy pending disposition or identity adjudication.'
                    : 'Not converted to operational target; retained separately.',
            ];
        }

        $artifactHashes = [];

        foreach ($mediaArtifacts as $artifact) {
            if ($artifact->disposition === LegacyMediaDisposition::Recovered) {
                $recordBucket('media:legacy_media', 'operational');
            } elseif (in_array($artifact->disposition, [
                LegacyMediaDisposition::Unbound,
                LegacyMediaDisposition::WrongOwner,
                LegacyMediaDisposition::ConflictingOwner,
            ], true)) {
                $recordBucket('media:legacy_media', 'restrictedArchive');
            } else {
                $recordBucket('media:legacy_media', 'unresolved');
                $unresolvedItems[] = [
                    'sourceGroup' => 'legacy_media',
                    'recordRef' => $artifact->manifest_entry_key,
                    'reason' => sprintf('Legacy media disposition "%s": %s', $artifact->disposition->value, $artifact->disposition_summary),
                ];
            }

            if ($artifact->storage_disk !== null && $artifact->storage_key !== null && $artifact->actual_sha256 !== null) {
                $verifiedOnDisk = $this->verifyFileHashOnDisk($artifact->storage_disk, $artifact->storage_key, $artifact->actual_sha256);
                $artifactHashes[] = [
                    'domain' => 'legacy_media',
                    'entryKey' => $artifact->manifest_entry_key,
                    'disk' => $artifact->storage_disk,
                    'storageKey' => $artifact->storage_key,
                    'sha256' => $artifact->actual_sha256,
                    'sizeBytes' => (int) ($artifact->size_bytes ?? 0),
                    'ownerMemberId' => $artifact->owner_member_id !== null ? (string) $artifact->owner_member_id : null,
                    'isRestricted' => $artifact->is_restricted,
                    'verifiedOnDisk' => $verifiedOnDisk,
                ];
            }
        }

        foreach ($historicalCogsRecords as $cogsRecord) {
            if ($cogsRecord->is_held || $cogsRecord->evidence_classification === HistoricalCogsEvidenceClassification::ConflictingNumber) {
                $recordBucket('archive:historical_cogs', 'unresolved');
                $unresolvedItems[] = [
                    'sourceGroup' => 'historical_cogs',
                    'recordRef' => $cogsRecord->legacy_source_record_ref,
                    'reason' => sprintf(
                        'Held historical COGS record (%s).',
                        $cogsRecord->conflict_reason !== null ? $cogsRecord->conflict_reason->value : 'conflict',
                    ),
                ];
            } else {
                $recordBucket('archive:historical_cogs', 'restrictedArchive');
            }

            if ($cogsRecord->artifact_disk !== null && $cogsRecord->artifact_storage_key !== null && $cogsRecord->artifact_sha256 !== null) {
                $verifiedOnDisk = $this->verifyFileHashOnDisk(
                    $cogsRecord->artifact_disk,
                    $cogsRecord->artifact_storage_key,
                    $cogsRecord->artifact_sha256,
                );
                $artifactHashes[] = [
                    'domain' => 'historical_cogs',
                    'entryKey' => $cogsRecord->legacy_source_record_ref,
                    'disk' => $cogsRecord->artifact_disk,
                    'storageKey' => $cogsRecord->artifact_storage_key,
                    'sha256' => $cogsRecord->artifact_sha256,
                    'sizeBytes' => (int) ($cogsRecord->artifact_size_bytes ?? 0),
                    'ownerMemberId' => $cogsRecord->member_id !== null ? (string) $cogsRecord->member_id : null,
                    'isRestricted' => true,
                    'verifiedOnDisk' => $verifiedOnDisk,
                ];
            }
        }

        $sealedBallotCount = 0;

        foreach ($electionArchives as $archive) {
            $recordBucket('archive:election_archives', 'restrictedArchive');

            foreach ($archive->ballotEvidences as $ballot) {
                $sealedBallotCount++;
                $verifiedOnDisk = $this->verifyFileHashOnDisk(
                    $ballot->sealed_evidence_disk,
                    $ballot->sealed_evidence_storage_key,
                    $ballot->sealed_evidence_sha256,
                );
                $artifactHashes[] = [
                    'domain' => 'election_archives',
                    'entryKey' => $archive->stable_election_key.'::'.$ballot->legacy_ballot_id,
                    'disk' => $ballot->sealed_evidence_disk,
                    'storageKey' => $ballot->sealed_evidence_storage_key,
                    'sha256' => $ballot->sealed_evidence_sha256,
                    'sizeBytes' => (int) $ballot->sealed_evidence_size_bytes,
                    'ownerMemberId' => null,
                    'isRestricted' => true,
                    'verifiedOnDisk' => $verifiedOnDisk,
                ];
            }
        }

        usort($artifactHashes, static fn (array $left, array $right): int => strcmp(
            $left['domain'].'::'.$left['entryKey'],
            $right['domain'].'::'.$right['entryKey'],
        ));

        $sourceTotalCount = $stagedRecords->count()
            + $mediaArtifacts->count()
            + $historicalCogsRecords->count()
            + $electionArchives->count();

        $accountedCount = $operationalCount + $restrictedArchivesCount + $approvedExclusionsCount + $unresolvedItemsCount;
        $unaccountedCount = max(0, $sourceTotalCount - $accountedCount);

        $obligationsTotal = MoneyTotal::sum($obligations->map(static fn (Obligation $item) => $item->amount_owed));
        $historicalBalances = $obligations->where('obligation_kind', ObligationKind::HistoricalBalance);
        $historicalBalancesTotal = MoneyTotal::sum($historicalBalances->map(static fn (Obligation $item) => $item->amount_owed));
        $confirmedPaymentsTotal = MoneyTotal::sum($confirmedPayments->map(static fn (ConfirmedPayment $item) => $item->confirmed_amount));
        $allocationsTotal = MoneyTotal::sum($allocations->map(static fn (PaymentAllocation $item) => $item->allocated_amount));
        $awaitingSubmissions = $paymentSubmissions->where('status', PaymentSubmissionStatus::AwaitingReview);
        $awaitingSubmissionsTotal = MoneyTotal::sum($awaitingSubmissions->map(static fn (PaymentSubmission $item) => $item->submitted_amount));

        $stagedMonetaryTotals = [];

        foreach ([
            LegacySourceCollection::Payments,
            LegacySourceCollection::PaymentsArchive2024,
            LegacySourceCollection::UserPayments,
            LegacySourceCollection::UserPaymentsArchive2024,
            LegacySourceCollection::Balance,
            LegacySourceCollection::UserBalance,
        ] as $monetaryCollection) {
            $rows = $stagedRecords->where('legacy_source_collection', $monetaryCollection);
            $amounts = [];

            foreach ($rows as $record) {
                if ($record->recorded_amount !== null) {
                    $amounts[] = $record->recorded_amount;
                }
            }

            $sum = MoneyTotal::sum($amounts);
            $stagedMonetaryTotals[$monetaryCollection->value] = [
                'rowCount' => $rows->count(),
                'signedTotalDecimal' => $sum->toDecimalString(),
                'signedTotalMinorUnits' => $this->decimalToMinorUnitsString($sum->toDecimalString()),
            ];
        }

        $deniedAccessChecks = $this->evaluateDeniedAccessMatrix(
            connectionName: $connectionName,
            mediaArtifacts: $mediaArtifacts,
            historicalCogsRecords: $historicalCogsRecords,
            electionArchives: $electionArchives,
            rehearsalRun: $rehearsalRun,
        );

        ksort($bucketBreakdown);

        $snapshot = [
            'reconciliationSummary' => [
                'sourceTotalCount' => $sourceTotalCount,
                'operationalTargetsCount' => $operationalCount,
                'restrictedArchivesCount' => $restrictedArchivesCount,
                'approvedExclusionsCount' => $approvedExclusionsCount,
                'unresolvedItemsCount' => $unresolvedItemsCount,
                'unaccountedCount' => $unaccountedCount,
                'isZeroUnaccounted' => $unaccountedCount === 0,
            ],
            'bucketBreakdown' => $bucketBreakdown,
            'targetCounts' => [
                'stagedRecords' => $stagedRecords->count(),
                'members' => $members->count(),
                'obligations' => $obligations->count(),
                'signedHistoricalBalances' => $historicalBalances->count(),
                'paymentSubmissions' => $paymentSubmissions->count(),
                'confirmedPayments' => $confirmedPayments->count(),
                'paymentAllocations' => $allocations->count(),
                'legacyMediaTotal' => $mediaArtifacts->count(),
                'legacyMediaRecovered' => $mediaArtifacts->where('disposition', LegacyMediaDisposition::Recovered)->count(),
                'legacyMediaRestricted' => $mediaArtifacts->where('is_restricted', true)->count(),
                'historicalCogsTotal' => $historicalCogsRecords->count(),
                'historicalCogsIssuedOriginals' => $historicalCogsRecords->where('evidence_classification', HistoricalCogsEvidenceClassification::IssuedOriginal)->count(),
                'historicalCogsHeldConflicts' => $historicalCogsRecords->where('is_held', true)->count(),
                'electionArchivesTotal' => $electionArchives->count(),
                'electionArchiveSealedBallots' => $sealedBallotCount,
            ],
            'signedMonetaryTotals' => [
                'stagedByCollection' => $stagedMonetaryTotals,
                'operationalObligations' => [
                    'count' => $obligations->count(),
                    'signedTotalDecimal' => $obligationsTotal->toDecimalString(),
                    'signedTotalMinorUnits' => $this->decimalToMinorUnitsString($obligationsTotal->toDecimalString()),
                ],
                'signedHistoricalBalances' => [
                    'count' => $historicalBalances->count(),
                    'signedTotalDecimal' => $historicalBalancesTotal->toDecimalString(),
                    'signedTotalMinorUnits' => $this->decimalToMinorUnitsString($historicalBalancesTotal->toDecimalString()),
                ],
                'confirmedPayments' => [
                    'count' => $confirmedPayments->count(),
                    'signedTotalDecimal' => $confirmedPaymentsTotal->toDecimalString(),
                    'signedTotalMinorUnits' => $this->decimalToMinorUnitsString($confirmedPaymentsTotal->toDecimalString()),
                ],
                'paymentAllocations' => [
                    'count' => $allocations->count(),
                    'signedTotalDecimal' => $allocationsTotal->toDecimalString(),
                    'signedTotalMinorUnits' => $this->decimalToMinorUnitsString($allocationsTotal->toDecimalString()),
                ],
                'awaitingReviewSubmissions' => [
                    'count' => $awaitingSubmissions->count(),
                    'signedTotalDecimal' => $awaitingSubmissionsTotal->toDecimalString(),
                    'signedTotalMinorUnits' => $this->decimalToMinorUnitsString($awaitingSubmissionsTotal->toDecimalString()),
                ],
            ],
            'artifactHashes' => $artifactHashes,
            'ownershipLinks' => [
                'convertedMembersWithProvenance' => $members->count(),
                'recoveredMediaWithVerifiedOwner' => $mediaArtifacts
                    ->where('disposition', LegacyMediaDisposition::Recovered)
                    ->whereNotNull('owner_member_id')
                    ->count(),
                'restrictedMediaWithoutOperationalOwner' => $mediaArtifacts
                    ->where('is_restricted', true)
                    ->count(),
                'historicalCogsLinkedToMembers' => $historicalCogsRecords->whereNotNull('member_id')->count(),
                'electionArchivesIsolatedFromCurrentRoster' => $electionArchives
                    ->where('uses_current_roster_substitution', false)
                    ->where('named_ballot_access_restricted', true)
                    ->count(),
            ],
            'approvedExclusions' => $approvedExclusions,
            'unresolvedItems' => $unresolvedItems,
            'deniedAccessChecks' => $deniedAccessChecks,
            'authorityHolds' => [
                'gates' => ['GATE-02', 'GATE-06'],
                'liveCutoverAuthorized' => false,
                'forwardRepairDefaultAfterWrites' => true,
                'reverseTransferRequiresReconciliationAndAuthority' => true,
                'notice' => 'No live cutover authorized. Synthetic rehearsal evidence confers no production authority; post-write changes default to forward repair and reverse transfer remains held under GATE-02 and GATE-06.',
            ],
        ];

        return [
            'sourceTotalCount' => $sourceTotalCount,
            'operationalTargetsCount' => $operationalCount,
            'restrictedArchivesCount' => $restrictedArchivesCount,
            'approvedExclusionsCount' => $approvedExclusionsCount,
            'unresolvedItemsCount' => $unresolvedItemsCount,
            'unaccountedCount' => $unaccountedCount,
            'snapshot' => $snapshot,
        ];
    }

    private function decimalToMinorUnitsString(string $decimal): string
    {
        $negative = str_starts_with($decimal, '-');
        $unsigned = ltrim($decimal, '-+');
        $digits = str_replace('.', '', $unsigned);
        $trimmed = ltrim($digits, '0');

        if ($trimmed === '') {
            return '0';
        }

        return ($negative ? '-' : '').$trimmed;
    }

    private function verifyFileHashOnDisk(string $disk, string $storageKey, string $expectedSha256): bool
    {
        $filesystem = Storage::disk($disk);

        if (! $filesystem->exists($storageKey)) {
            return false;
        }

        $bytes = $filesystem->get($storageKey);

        if (! is_string($bytes)) {
            return false;
        }

        return hash_equals(strtolower($expectedSha256), strtolower(hash('sha256', $bytes)));
    }

    /**
     * @param  iterable<int, LegacyMediaArtifact>  $mediaArtifacts
     * @param  iterable<int, HistoricalCogsRecord>  $historicalCogsRecords
     * @param  iterable<int, LegacyElectionArchive>  $electionArchives
     * @return list<array{checkKey: string, label: string, expectedDenied: bool, actualAllowed: bool, passed: bool}>
     */
    private function evaluateDeniedAccessMatrix(
        string $connectionName,
        iterable $mediaArtifacts,
        iterable $historicalCogsRecords,
        iterable $electionArchives,
        ?MigrationRehearsalRun $rehearsalRun,
    ): array {
        $checks = [];

        $rosterStaff = User::on($connectionName)
            ->whereRaw('LOWER(email) = ?', [strtolower(SyntheticFixtureSeeder::STAFF_OPERATOR_EMAIL)])
            ->first();
        $memberUser = User::on($connectionName)
            ->whereRaw('LOWER(email) = ?', [strtolower(SyntheticFixtureSeeder::PRIMARY_MEMBER_EMAIL)])
            ->first();
        $reconciliationReviewer = User::on($connectionName)
            ->whereRaw('LOWER(email) = ?', [strtolower(SyntheticFixtureSeeder::STAFF_RECONCILIATION_REVIEWER_EMAIL)])
            ->first();

        if ($rosterStaff instanceof User) {
            $canViewRehearsals = Gate::forUser($rosterStaff)->allows('viewAny', MigrationRehearsalRun::class);
            $checks[] = [
                'checkKey' => 'roster_staff_denied_rehearsal_view',
                'label' => 'Roster-only staff denied rehearsal inspection',
                'expectedDenied' => true,
                'actualAllowed' => $canViewRehearsals,
                'passed' => ! $canViewRehearsals,
            ];
        }

        if ($reconciliationReviewer instanceof User) {
            $canLiveCutover = Gate::forUser($reconciliationReviewer)->allows('executeLiveCutover', MigrationRehearsalRun::class);
            $checks[] = [
                'checkKey' => 'live_cutover_held_gate_02',
                'label' => 'Live cutover denied under GATE-02/GATE-06 hold',
                'expectedDenied' => true,
                'actualAllowed' => $canLiveCutover,
                'passed' => ! $canLiveCutover,
            ];

            if ($rehearsalRun instanceof MigrationRehearsalRun) {
                $canReverseTransfer = Gate::forUser($reconciliationReviewer)->allows('executeReverseTransfer', $rehearsalRun);
                $checks[] = [
                    'checkKey' => 'reverse_transfer_held_without_release_authority',
                    'label' => 'Reverse transfer denied without explicit release authority',
                    'expectedDenied' => true,
                    'actualAllowed' => $canReverseTransfer,
                    'passed' => ! $canReverseTransfer,
                ];
            }
        }

        $restrictedMedia = null;
        foreach ($mediaArtifacts as $artifact) {
            if ($artifact->is_restricted) {
                $restrictedMedia = $artifact;
                break;
            }
        }

        if ($restrictedMedia instanceof LegacyMediaArtifact && $reconciliationReviewer instanceof User) {
            $canRetrieveRestricted = Gate::forUser($reconciliationReviewer)->allows('retrieve', $restrictedMedia);
            $checks[] = [
                'checkKey' => 'restricted_legacy_media_denied',
                'label' => 'Restricted legacy media direct retrieval denied',
                'expectedDenied' => true,
                'actualAllowed' => $canRetrieveRestricted,
                'passed' => ! $canRetrieveRestricted,
            ];
        }

        $issuedHistoricalCogs = null;
        foreach ($historicalCogsRecords as $cogs) {
            if ($cogs->isIssuedOriginal()) {
                $issuedHistoricalCogs = $cogs;
                break;
            }
        }

        if ($issuedHistoricalCogs instanceof HistoricalCogsRecord && $memberUser instanceof User) {
            $canMemberDownloadHistoricalCogs = Gate::forUser($memberUser)->allows('download', $issuedHistoricalCogs);
            $checks[] = [
                'checkKey' => 'historical_cogs_member_portal_held_gate_06',
                'label' => 'Historical COGS Member Portal download held under GATE-06',
                'expectedDenied' => true,
                'actualAllowed' => $canMemberDownloadHistoricalCogs,
                'passed' => ! $canMemberDownloadHistoricalCogs,
            ];
        }

        $firstArchive = null;
        foreach ($electionArchives as $archive) {
            $firstArchive = $archive;
            break;
        }

        if ($firstArchive instanceof LegacyElectionArchive && $reconciliationReviewer instanceof User) {
            $canDiscloseBallots = Gate::forUser($reconciliationReviewer)->allows('discloseNamedBallots', $firstArchive);
            $checks[] = [
                'checkKey' => 'named_election_ballot_disclosure_denied',
                'label' => 'Named legacy election ballot disclosure denied under ADR 0002/GATE-01',
                'expectedDenied' => true,
                'actualAllowed' => $canDiscloseBallots,
                'passed' => ! $canDiscloseBallots,
            ];
        }

        return $checks;
    }
}
