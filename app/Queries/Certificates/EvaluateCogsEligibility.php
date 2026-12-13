<?php

namespace App\Queries\Certificates;

use App\Enums\CogsEligibilityCheckCode;
use App\Enums\CogsEligibilityFindingState;
use App\Enums\CogsEligibilityOverallStatus;
use App\Enums\LegacyDiscrepancyDispositionStatus;
use App\Enums\LegacyMediaCategory;
use App\Enums\LegacyMediaDisposition;
use App\Enums\LegacySourceCollection;
use App\Enums\MemberIdentityDecisionOutcome;
use App\Enums\MemberIdentityDecisionReviewStatus;
use App\Enums\MemberIdentityResolutionStatus;
use App\Enums\MemberStanding;
use App\Enums\ObligationKind;
use App\Enums\ObligationProvenanceSource;
use App\Enums\ObligationStatus;
use App\Enums\PaymentReviewDecision;
use App\Enums\PaymentSubmissionStatus;
use App\Enums\PrcLicenceVerificationStatus;
use App\Models\ConfirmedPayment;
use App\Models\FiscalYear;
use App\Models\LegacyIdentityCandidate;
use App\Models\LegacyMediaArtifact;
use App\Models\LegacyReconciliationDiscrepancy;
use App\Models\Member;
use App\Models\MemberIdentityDecision;
use App\Models\Obligation;
use App\Models\PaymentAllocation;
use App\Models\PaymentReviewAttempt;
use App\Models\PaymentSubmission;
use App\Models\PrcLicenceVerification;
use App\Support\Certificates\CogsEligibilityEvaluation;
use App\Support\Certificates\CogsEligibilityFinding;
use App\Support\Finance\ManilaReportMonth;
use App\Support\Money\MoneyTotal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

class EvaluateCogsEligibility
{
    public function evaluate(
        Member $member,
        FiscalYear $fiscalYear,
        ?CarbonImmutable $evaluatedAt = null,
    ): CogsEligibilityEvaluation {
        $evaluatedAtUtc = ($evaluatedAt ?? CarbonImmutable::now('UTC'))->utc();

        $freshMember = Member::query()
            ->with('classification:id,name')
            ->findOrFail($member->id);

        $results = $this->evaluateLoadedMembers(
            new EloquentCollection([$freshMember]),
            $fiscalYear,
            $evaluatedAtUtc,
        );

        return $results[$freshMember->id];
    }

    /**
     * @param  EloquentCollection<int, Member>  $members
     * @return array<int, CogsEligibilityEvaluation>
     */
    public function evaluateMany(
        EloquentCollection $members,
        FiscalYear $fiscalYear,
        ?CarbonImmutable $evaluatedAt = null,
    ): array {
        if ($members->isEmpty()) {
            return [];
        }

        $members->loadMissing('classification:id,name');
        $evaluatedAtUtc = ($evaluatedAt ?? CarbonImmutable::now('UTC'))->utc();

        return $this->evaluateLoadedMembers($members, $fiscalYear, $evaluatedAtUtc);
    }

    /**
     * @param  EloquentCollection<int, Member>  $members
     * @return array<int, CogsEligibilityEvaluation>
     */
    private function evaluateLoadedMembers(
        EloquentCollection $members,
        FiscalYear $fiscalYear,
        CarbonImmutable $evaluatedAtUtc,
    ): array {
        $evaluationDateManila = $evaluatedAtUtc
            ->setTimezone(ManilaReportMonth::TIMEZONE)
            ->toDateString();

        /** @var list<int> $memberIds */
        $memberIds = $members->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();

        $activeObligations = Obligation::query()
            ->with([
                'fiscalYear:id,label,starts_on,ends_on',
                'balanceDefinition:id,title',
                'assignedBy:id,email',
                'paymentAllocation.confirmedPayment.approvedBy:id,email',
                'paymentAllocation.confirmedPayment.paymentReviewAttempt.decidedBy:id,email',
            ])
            ->whereIn('member_id', $memberIds)
            ->where('status', ObligationStatus::Active->value)
            ->orderByDesc('assigned_at')
            ->orderByDesc('id')
            ->get();

        $activeObligationsByMember = $activeObligations->groupBy('member_id');

        $submissionsByMember = PaymentSubmission::query()
            ->with([
                'currentAttempt.decidedBy:id,email',
                'obligationLinks:id,payment_submission_id,obligation_id',
                'confirmedPayment.approvedBy:id,email',
                'confirmedPayment.allocationCorrections:id,confirmed_payment_id',
                'confirmedPaymentTransfer.confirmedPayment.allocationCorrections:id,confirmed_payment_id',
            ])
            ->whereIn('member_id', $memberIds)
            ->orderByDesc('id')
            ->get()
            ->groupBy('member_id');

        $verificationsByMember = PrcLicenceVerification::query()
            ->with('verifiedBy:id,email')
            ->whereIn('member_id', $memberIds)
            ->orderByDesc('verified_at')
            ->orderByDesc('id')
            ->get()
            ->groupBy('member_id');

        $openDiscrepanciesByTriple = $this->loadOpenLegacyDiscrepancies($members, $activeObligations);
        $recoveredProofsByMember = $this->loadRecoveredLegacyProofs($memberIds);
        $disputedIdentitiesByMember = $this->loadDisputedMemberIdentities($memberIds);

        $evaluations = [];

        foreach ($members as $member) {
            /** @var Collection<int, Obligation> $memberObligations */
            $memberObligations = $activeObligationsByMember->get($member->id, collect());
            /** @var Collection<int, PaymentSubmission> $memberSubmissions */
            $memberSubmissions = $submissionsByMember->get($member->id, collect());
            /** @var Collection<int, PrcLicenceVerification> $memberVerifications */
            $memberVerifications = $verificationsByMember->get($member->id, collect());

            $evaluations[$member->id] = $this->buildEvaluation(
                $member,
                $fiscalYear,
                $evaluatedAtUtc,
                $evaluationDateManila,
                $memberObligations,
                $memberSubmissions,
                $memberVerifications,
                $openDiscrepanciesByTriple,
                $recoveredProofsByMember[$member->id] ?? ['byAttempt' => [], 'bySubmission' => []],
                $disputedIdentitiesByMember[$member->id] ?? [],
            );
        }

        return $evaluations;
    }

    /**
     * @param  Collection<int, Obligation>  $activeObligations
     * @param  Collection<int, PaymentSubmission>  $submissions
     * @param  Collection<int, PrcLicenceVerification>  $verifications
     * @param  array<string, list<LegacyReconciliationDiscrepancy>>  $openDiscrepanciesByTriple
     * @param  array{byAttempt: array<int, LegacyMediaArtifact>, bySubmission: array<int, LegacyMediaArtifact>}  $recoveredProofs
     * @param  list<array{recordType: string, recordId: string|null, label: string, detail: string, recordedByEmail: string|null, recordedAt: string|null}>  $disputedIdentities
     */
    private function buildEvaluation(
        Member $member,
        FiscalYear $fiscalYear,
        CarbonImmutable $evaluatedAtUtc,
        string $evaluationDateManila,
        Collection $activeObligations,
        Collection $submissions,
        Collection $verifications,
        array $openDiscrepanciesByTriple,
        array $recoveredProofs,
        array $disputedIdentities,
    ): CogsEligibilityEvaluation {
        /** @var array<int, list<PaymentSubmission>> $submissionsByObligation */
        $submissionsByObligation = [];

        foreach ($submissions as $submission) {
            foreach ($submission->obligationLinks as $link) {
                $submissionsByObligation[$link->obligation_id][] = $submission;
            }
        }

        $targetStartDate = $fiscalYear->starts_on->toDateString();

        /** @var list<Obligation> $targetObligations */
        $targetObligations = [];
        /** @var list<Obligation> $olderObligations */
        $olderObligations = [];

        foreach ($activeObligations as $obligation) {
            $isConvertedTargetPeriodDues = $obligation->fiscal_year_id === $fiscalYear->id
                && $obligation->obligation_kind === ObligationKind::HistoricalBalance
                && $obligation->legacy_source_dataset !== null
                && $obligation->legacy_source_collection === LegacySourceCollection::UserPayments->value
                && $obligation->provenance_source === ObligationProvenanceSource::LegacyCurrent;

            if (
                $obligation->fiscal_year_id === $fiscalYear->id
                && ($obligation->obligation_kind !== ObligationKind::HistoricalBalance || $isConvertedTargetPeriodDues)
            ) {
                $targetObligations[] = $obligation;

                continue;
            }

            if ($obligation->obligation_kind === ObligationKind::HistoricalBalance) {
                if (
                    $obligation->fiscalYear !== null
                    && $obligation->fiscalYear->starts_on->toDateString() > $targetStartDate
                ) {
                    continue;
                }

                $olderObligations[] = $obligation;

                continue;
            }

            if ($obligation->fiscal_year_id === null) {
                $olderObligations[] = $obligation;

                continue;
            }

            if (
                $obligation->fiscalYear !== null
                && $obligation->fiscalYear->starts_on->toDateString() < $targetStartDate
            ) {
                $olderObligations[] = $obligation;
            }
        }

        $standingFinding = $this->evaluateStanding($member, $disputedIdentities);
        $periodDuesFinding = $this->evaluatePeriodDues(
            $fiscalYear,
            $targetObligations,
            $submissionsByObligation,
            $openDiscrepanciesByTriple,
        );
        $olderArrearsFinding = $this->evaluateOlderArrears(
            $member,
            $fiscalYear,
            $olderObligations,
            $submissionsByObligation,
            $openDiscrepanciesByTriple,
        );
        $paymentProofsFinding = $this->evaluateApprovedPaymentProofs(
            $fiscalYear,
            $targetObligations,
            $olderObligations,
            $submissionsByObligation,
            $recoveredProofs,
        );
        $latestVerification = $verifications->first();
        $prcFinding = $this->evaluateVerifiedPrcLicence(
            $member,
            $latestVerification,
            $evaluationDateManila,
        );

        $findingsByCode = [
            CogsEligibilityCheckCode::MemberStanding->value => $standingFinding,
            CogsEligibilityCheckCode::PeriodDues->value => $periodDuesFinding,
            CogsEligibilityCheckCode::OlderArrears->value => $olderArrearsFinding,
            CogsEligibilityCheckCode::ApprovedPaymentProofs->value => $paymentProofsFinding,
            CogsEligibilityCheckCode::VerifiedPrcLicence->value => $prcFinding,
        ];

        $overallStatus = $this->resolveOverallStatus($findingsByCode);

        return new CogsEligibilityEvaluation(
            member: $member,
            fiscalYear: $fiscalYear,
            evaluatedAtUtc: $evaluatedAtUtc,
            evaluationDateManila: $evaluationDateManila,
            overallStatus: $overallStatus,
            findingsByCode: $findingsByCode,
            latestPrcVerification: $latestVerification,
            prcVerificationHistory: $verifications,
        );
    }

    /**
     * @param  list<array{recordType: string, recordId: string|null, label: string, detail: string, recordedByEmail: string|null, recordedAt: string|null}>  $disputedIdentities
     */
    private function evaluateStanding(Member $member, array $disputedIdentities): CogsEligibilityFinding
    {
        $attribution = [[
            'recordType' => 'member',
            'recordId' => (string) $member->id,
            'label' => 'Current Member Standing',
            'detail' => sprintf(
                '%s · Classification: %s',
                $member->standing->label(),
                $member->membershipClassificationLabel(),
            ),
            'recordedByEmail' => null,
            'recordedAt' => $member->updated_at?->utc()->toIso8601String(),
        ]];

        if ($member->standing === MemberStanding::Active) {
            if ($disputedIdentities !== []) {
                return new CogsEligibilityFinding(
                    code: CogsEligibilityCheckCode::MemberStanding,
                    state: CogsEligibilityFindingState::Review,
                    reasonCode: 'disputed_member_identity',
                    staffSummary: sprintf(
                        'Member standing is Active, but %d disputed or pending identity resolution record(s) require review before COGS clearance.',
                        count($disputedIdentities),
                    ),
                    memberSummary: 'Your membership identity record is currently under Secretariat review before a Certificate of Good Standing can be issued.',
                    memberNextStep: 'Contact ACMS Secretariat to complete identity verification review.',
                    memberActionRoute: null,
                    attribution: array_merge($attribution, $disputedIdentities),
                );
            }

            return new CogsEligibilityFinding(
                code: CogsEligibilityCheckCode::MemberStanding,
                state: CogsEligibilityFindingState::Satisfied,
                reasonCode: 'active_standing',
                staffSummary: 'Member standing is Active.',
                memberSummary: 'Your membership standing is Active.',
                memberNextStep: null,
                memberActionRoute: null,
                attribution: $attribution,
            );
        }

        if ($member->standing === MemberStanding::Deceased) {
            return new CogsEligibilityFinding(
                code: CogsEligibilityCheckCode::MemberStanding,
                state: CogsEligibilityFindingState::Unsatisfied,
                reasonCode: 'closed_deceased_standing',
                staffSummary: 'Member standing is Deceased (closed). Closed membership records are not eligible for COGS clearance.',
                memberSummary: 'This membership record is closed (Deceased) and is not eligible for a Certificate of Good Standing.',
                memberNextStep: null,
                memberActionRoute: null,
                attribution: $attribution,
            );
        }

        return new CogsEligibilityFinding(
            code: CogsEligibilityCheckCode::MemberStanding,
            state: CogsEligibilityFindingState::Unsatisfied,
            reasonCode: 'non_active_standing',
            staffSummary: sprintf(
                'Member standing is %s. Active standing is required for COGS eligibility.',
                $member->standing->label(),
            ),
            memberSummary: sprintf(
                'Your membership standing is currently %s. Active standing is required before a Certificate of Good Standing can be issued.',
                $member->standing->label(),
            ),
            memberNextStep: 'Contact ACMS Secretariat to verify or restore your active membership standing.',
            memberActionRoute: null,
            attribution: $attribution,
        );
    }

    /**
     * @param  list<Obligation>  $targetObligations
     * @param  array<int, list<PaymentSubmission>>  $submissionsByObligation
     * @param  array<string, list<LegacyReconciliationDiscrepancy>>  $openDiscrepanciesByTriple
     */
    private function evaluatePeriodDues(
        FiscalYear $fiscalYear,
        array $targetObligations,
        array $submissionsByObligation,
        array $openDiscrepanciesByTriple,
    ): CogsEligibilityFinding {
        if ($targetObligations === []) {
            return new CogsEligibilityFinding(
                code: CogsEligibilityCheckCode::PeriodDues,
                state: CogsEligibilityFindingState::Review,
                reasonCode: 'unknown_assessment',
                staffSummary: sprintf(
                    'No active dues assessment or documented exemption is recorded for %s. Staff review is required to confirm whether dues apply or an exemption should be documented.',
                    $fiscalYear->label,
                ),
                memberSummary: sprintf(
                    'Your dues assessment for %s is not yet recorded and is pending staff review.',
                    $fiscalYear->label,
                ),
                memberNextStep: sprintf(
                    'Contact ACMS Secretariat if you expect an assessment or documented exemption for %s.',
                    $fiscalYear->label,
                ),
                memberActionRoute: null,
                attribution: [[
                    'recordType' => 'fiscal_year',
                    'recordId' => (string) $fiscalYear->id,
                    'label' => $fiscalYear->label,
                    'detail' => 'No active target-period obligation found on record.',
                    'recordedByEmail' => null,
                    'recordedAt' => null,
                ]],
            );
        }

        $attribution = [];
        $disputedCount = 0;
        $undocumentedZeroCount = 0;
        $incompleteSettlementCount = 0;
        $unpaidObligations = [];
        $unpaidAmounts = [];
        $awaitingCount = 0;
        $declinedCount = 0;
        $exemptCount = 0;
        $paidCount = 0;

        foreach ($targetObligations as $obligation) {
            $relatedSubmissions = $submissionsByObligation[$obligation->id] ?? [];
            $analysis = $this->analyzeObligation($obligation, $relatedSubmissions, $openDiscrepanciesByTriple);
            $attribution[] = $this->obligationAttributionItem($obligation, $analysis);

            if ($analysis['isDisputed'] || $analysis['hasOpenLegacyDiscrepancy']) {
                $disputedCount++;
            } elseif ($analysis['isUndocumentedZero']) {
                $undocumentedZeroCount++;
            } elseif ($analysis['hasIncompleteSettlement']) {
                $incompleteSettlementCount++;
            } elseif ($analysis['isDocumentedExemption']) {
                $exemptCount++;
            } elseif ($analysis['isSettledByAllocation']) {
                $paidCount++;
            } else {
                $unpaidObligations[] = $obligation;
                $unpaidAmounts[] = $obligation->amount_owed;

                if ($analysis['hasAwaitingSubmission']) {
                    $awaitingCount++;
                } elseif ($analysis['hasDeclinedSubmission']) {
                    $declinedCount++;
                }
            }
        }

        if ($unpaidObligations !== []) {
            $totalUnpaid = MoneyTotal::sum($unpaidAmounts)->toDecimalString();
            $count = count($unpaidObligations);

            $formattedUnpaid = $this->formatExactMoney($totalUnpaid);

            if ($awaitingCount === $count) {
                $memberSummary = sprintf(
                    'Payment proof for %s dues (PHP %s) has been submitted and is awaiting staff verification.',
                    $fiscalYear->label,
                    $formattedUnpaid,
                );
                $memberNextStep = 'Wait for payment verification to complete or check submission details in My Obligations.';
            } elseif ($declinedCount > 0) {
                $memberSummary = sprintf(
                    'Your payment submission for %s dues (PHP %s) was declined and requires a replacement payment proof.',
                    $fiscalYear->label,
                    $formattedUnpaid,
                );
                $memberNextStep = 'Open My Obligations to review the decline reason and submit a replacement proof.';
            } else {
                $memberSummary = sprintf(
                    'Outstanding %s dues totaling PHP %s remain unpaid.',
                    $fiscalYear->label,
                    $formattedUnpaid,
                );
                $memberNextStep = 'Open My Obligations to submit payment proof for your current fiscal period dues.';
            }

            return new CogsEligibilityFinding(
                code: CogsEligibilityCheckCode::PeriodDues,
                state: CogsEligibilityFindingState::Unsatisfied,
                reasonCode: 'unpaid_period_dues',
                staffSummary: sprintf(
                    '%d active obligation(s) for %s remain unsettled (PHP %s outstanding).',
                    $count,
                    $fiscalYear->label,
                    $totalUnpaid,
                ),
                memberSummary: $memberSummary,
                memberNextStep: $memberNextStep,
                memberActionRoute: 'obligations',
                attribution: $attribution,
            );
        }

        if ($disputedCount > 0) {
            return new CogsEligibilityFinding(
                code: CogsEligibilityCheckCode::PeriodDues,
                state: CogsEligibilityFindingState::Review,
                reasonCode: 'disputed_period_assessment',
                staffSummary: sprintf(
                    '%d obligation(s) for %s are flagged for staff review or linked to an open reconciliation discrepancy.',
                    $disputedCount,
                    $fiscalYear->label,
                ),
                memberSummary: sprintf(
                    'Your dues assessment for %s is currently under staff review.',
                    $fiscalYear->label,
                ),
                memberNextStep: 'Wait for ACMS staff to complete the assessment review or contact Secretariat if requested.',
                memberActionRoute: null,
                attribution: $attribution,
            );
        }

        if ($undocumentedZeroCount > 0) {
            return new CogsEligibilityFinding(
                code: CogsEligibilityCheckCode::PeriodDues,
                state: CogsEligibilityFindingState::Review,
                reasonCode: 'undocumented_zero_assessment',
                staffSummary: sprintf(
                    '%d zero-amount obligation(s) for %s lack a documented exemption basis and require staff review.',
                    $undocumentedZeroCount,
                    $fiscalYear->label,
                ),
                memberSummary: sprintf(
                    'Your %s dues assessment is pending staff review to confirm its exemption basis.',
                    $fiscalYear->label,
                ),
                memberNextStep: 'Contact ACMS Secretariat if confirmation of your exemption status is needed.',
                memberActionRoute: null,
                attribution: $attribution,
            );
        }

        if ($incompleteSettlementCount > 0) {
            return new CogsEligibilityFinding(
                code: CogsEligibilityCheckCode::PeriodDues,
                state: CogsEligibilityFindingState::Review,
                reasonCode: 'incomplete_period_settlement',
                staffSummary: sprintf(
                    '%d obligation(s) for %s have incomplete or partial payment allocation evidence requiring staff review.',
                    $incompleteSettlementCount,
                    $fiscalYear->label,
                ),
                memberSummary: sprintf(
                    'Your %s payment record is currently under staff review.',
                    $fiscalYear->label,
                ),
                memberNextStep: 'Contact ACMS Secretariat if additional payment details are required.',
                memberActionRoute: null,
                attribution: $attribution,
            );
        }

        if ($exemptCount > 0 && $paidCount === 0) {
            return new CogsEligibilityFinding(
                code: CogsEligibilityCheckCode::PeriodDues,
                state: CogsEligibilityFindingState::Satisfied,
                reasonCode: 'documented_exemption',
                staffSummary: sprintf(
                    '%s dues cleared via %d documented exemption obligation(s).',
                    $fiscalYear->label,
                    $exemptCount,
                ),
                memberSummary: sprintf(
                    'Your %s dues requirement is cleared under a documented exemption.',
                    $fiscalYear->label,
                ),
                memberNextStep: null,
                memberActionRoute: null,
                attribution: $attribution,
            );
        }

        if ($exemptCount > 0) {
            return new CogsEligibilityFinding(
                code: CogsEligibilityCheckCode::PeriodDues,
                state: CogsEligibilityFindingState::Satisfied,
                reasonCode: 'paid_and_exempt',
                staffSummary: sprintf(
                    '%s dues cleared via %d confirmed paid obligation(s) and %d documented exemption(s).',
                    $fiscalYear->label,
                    $paidCount,
                    $exemptCount,
                ),
                memberSummary: sprintf(
                    'Your %s dues requirement is cleared through confirmed payment and documented exemption.',
                    $fiscalYear->label,
                ),
                memberNextStep: null,
                memberActionRoute: null,
                attribution: $attribution,
            );
        }

        return new CogsEligibilityFinding(
            code: CogsEligibilityCheckCode::PeriodDues,
            state: CogsEligibilityFindingState::Satisfied,
            reasonCode: 'paid_in_full',
            staffSummary: sprintf(
                '%s dues paid in full (%d confirmed obligation allocation(s)).',
                $fiscalYear->label,
                $paidCount,
            ),
            memberSummary: sprintf(
                'Your %s dues are paid and confirmed.',
                $fiscalYear->label,
            ),
            memberNextStep: null,
            memberActionRoute: null,
            attribution: $attribution,
        );
    }

    /**
     * @param  list<Obligation>  $olderObligations
     * @param  array<int, list<PaymentSubmission>>  $submissionsByObligation
     * @param  array<string, list<LegacyReconciliationDiscrepancy>>  $openDiscrepanciesByTriple
     */
    private function evaluateOlderArrears(
        Member $member,
        FiscalYear $fiscalYear,
        array $olderObligations,
        array $submissionsByObligation,
        array $openDiscrepanciesByTriple,
    ): CogsEligibilityFinding {
        $attribution = [];
        $unpaidObligations = [];
        $unpaidAmounts = [];
        $disputedCount = 0;
        $reviewCount = 0;
        $settledPriorCount = 0;

        $memberLegacyKey = $this->legacyTripleKey(
            $member->legacy_source_dataset,
            $member->legacy_source_collection,
            $member->legacy_source_record_ref,
        );

        if ($memberLegacyKey !== null && isset($openDiscrepanciesByTriple[$memberLegacyKey])) {
            foreach ($openDiscrepanciesByTriple[$memberLegacyKey] as $discrepancy) {
                $reviewCount++;
                $attribution[] = [
                    'recordType' => 'legacy_discrepancy',
                    'recordId' => (string) $discrepancy->id,
                    'label' => ucfirst(str_replace('_', ' ', $discrepancy->discrepancy_code->value)),
                    'detail' => sprintf(
                        'Disposition: %s · %s',
                        ucfirst(str_replace('_', ' ', $discrepancy->disposition_status->value)),
                        $discrepancy->summary,
                    ),
                    'recordedByEmail' => null,
                    'recordedAt' => $discrepancy->detected_at->utc()->toIso8601String(),
                ];
            }
        }

        foreach ($olderObligations as $obligation) {
            $relatedSubmissions = $submissionsByObligation[$obligation->id] ?? [];
            $analysis = $this->analyzeObligation($obligation, $relatedSubmissions, $openDiscrepanciesByTriple);
            $attribution[] = $this->obligationAttributionItem($obligation, $analysis);

            if ($analysis['isDisputed'] || $analysis['hasOpenLegacyDiscrepancy']) {
                $disputedCount++;
            } elseif ($analysis['isUndocumentedZero'] || $analysis['hasIncompleteSettlement']) {
                $reviewCount++;
            } elseif ($analysis['isSettledByAllocation'] || $analysis['isDocumentedExemption']) {
                $settledPriorCount++;
            } else {
                $unpaidObligations[] = $obligation;
                $unpaidAmounts[] = $obligation->amount_owed;
            }
        }

        if ($unpaidObligations !== []) {
            $totalArrears = MoneyTotal::sum($unpaidAmounts)->toDecimalString();

            return new CogsEligibilityFinding(
                code: CogsEligibilityCheckCode::OlderArrears,
                state: CogsEligibilityFindingState::Unsatisfied,
                reasonCode: 'unpaid_older_arrears',
                staffSummary: sprintf(
                    '%d unpaid prior balance or older arrears obligation(s) totaling PHP %s block COGS eligibility for %s.',
                    count($unpaidObligations),
                    $totalArrears,
                    $fiscalYear->label,
                ),
                memberSummary: sprintf(
                    'Prior-period arrears totaling PHP %s must be settled before your certificate can be cleared.',
                    $this->formatExactMoney($totalArrears),
                ),
                memberNextStep: 'Open My Obligations to settle outstanding prior-period balances.',
                memberActionRoute: 'obligations',
                attribution: $attribution,
            );
        }

        if ($disputedCount > 0) {
            return new CogsEligibilityFinding(
                code: CogsEligibilityCheckCode::OlderArrears,
                state: CogsEligibilityFindingState::Review,
                reasonCode: 'disputed_balance',
                staffSummary: sprintf(
                    '%d prior balance or older obligation(s) are disputed or flagged for staff review.',
                    $disputedCount,
                ),
                memberSummary: 'A prior-period balance on your account is currently under staff review.',
                memberNextStep: 'Wait for ACMS staff to resolve the balance review or contact Secretariat if additional documentation is requested.',
                memberActionRoute: null,
                attribution: $attribution,
            );
        }

        if ($reviewCount > 0) {
            return new CogsEligibilityFinding(
                code: CogsEligibilityCheckCode::OlderArrears,
                state: CogsEligibilityFindingState::Review,
                reasonCode: 'prior_balance_review_required',
                staffSummary: sprintf(
                    '%d prior balance or legacy reconciliation item(s) require staff review before clearance.',
                    $reviewCount,
                ),
                memberSummary: 'A prior-period record on your account is currently under staff review.',
                memberNextStep: 'Contact ACMS Secretariat if clarification on prior-period records is needed.',
                memberActionRoute: null,
                attribution: $attribution,
            );
        }

        $staffSummary = $settledPriorCount > 0
            ? sprintf('No unpaid or disputed older arrears (%d prior obligation(s) cleared).', $settledPriorCount)
            : 'No unpaid or disputed older arrears or historical balances on record.';

        return new CogsEligibilityFinding(
            code: CogsEligibilityCheckCode::OlderArrears,
            state: CogsEligibilityFindingState::Satisfied,
            reasonCode: 'no_older_arrears',
            staffSummary: $staffSummary,
            memberSummary: 'No unpaid prior-period balances are pending on your account.',
            memberNextStep: null,
            memberActionRoute: null,
            attribution: $attribution,
        );
    }

    /**
     * @param  list<Obligation>  $targetObligations
     * @param  list<Obligation>  $olderObligations
     * @param  array<int, list<PaymentSubmission>>  $submissionsByObligation
     * @param  array{byAttempt: array<int, LegacyMediaArtifact>, bySubmission: array<int, LegacyMediaArtifact>}  $recoveredProofs
     */
    private function evaluateApprovedPaymentProofs(
        FiscalYear $fiscalYear,
        array $targetObligations,
        array $olderObligations,
        array $submissionsByObligation,
        array $recoveredProofs,
    ): CogsEligibilityFinding {
        $relevantObligations = array_merge($targetObligations, $olderObligations);
        $attribution = [];

        $awaitingSubmissions = [];
        $declinedUnpaidCount = 0;
        $missingProofUnpaidCount = 0;
        $incompleteProofEvidenceCount = 0;
        $disputedPendingCount = 0;
        $approvedPaymentCount = 0;
        $documentedExemptCount = 0;

        foreach ($relevantObligations as $obligation) {
            $relatedSubmissions = $submissionsByObligation[$obligation->id] ?? [];
            $allocation = $obligation->paymentAllocation;
            $confirmedPayment = $allocation?->confirmedPayment;

            foreach ($relatedSubmissions as $submission) {
                if ($submission->status === PaymentSubmissionStatus::AwaitingReview) {
                    $awaitingSubmissions[$submission->id] = $submission;
                }
            }

            if ($obligation->needs_review && ($allocation === null || $confirmedPayment === null)) {
                $disputedPendingCount++;

                continue;
            }

            if ($obligation->amount_owed->isZero()) {
                if ($this->hasDocumentedExemptionBasis($obligation)) {
                    $documentedExemptCount++;
                }

                continue;
            }

            if (
                $allocation instanceof PaymentAllocation
                && $confirmedPayment instanceof ConfirmedPayment
                && $allocation->allocated_amount->minorUnits() >= $obligation->amount_owed->minorUnits()
            ) {
                $attempt = $confirmedPayment->paymentReviewAttempt;
                $recoveredArtifact = null;

                if ($confirmedPayment->legacy_source_dataset !== null) {
                    if ($attempt instanceof PaymentReviewAttempt && isset($recoveredProofs['byAttempt'][$attempt->id])) {
                        $recoveredArtifact = $recoveredProofs['byAttempt'][$attempt->id];
                    } elseif (
                        $confirmedPayment->payment_submission_id !== null
                        && isset($recoveredProofs['bySubmission'][$confirmedPayment->payment_submission_id])
                    ) {
                        $recoveredArtifact = $recoveredProofs['bySubmission'][$confirmedPayment->payment_submission_id];
                    }
                }

                $attemptProofMissingWithoutRecovery = $attempt instanceof PaymentReviewAttempt
                    && $attempt->proof_file_missing
                    && ! $recoveredArtifact instanceof LegacyMediaArtifact;

                $hasMissingProofEvidence = (
                    $attempt instanceof PaymentReviewAttempt
                    && ($attempt->decision !== PaymentReviewDecision::Approved || $attemptProofMissingWithoutRecovery)
                ) || (
                    $attempt === null
                    && $confirmedPayment->legacy_source_dataset !== null
                    && ! $recoveredArtifact instanceof LegacyMediaArtifact
                ) || (
                    $confirmedPayment->approved_by_user_id === null
                    && $confirmedPayment->legacy_source_dataset === null
                );

                if ($hasMissingProofEvidence) {
                    $incompleteProofEvidenceCount++;
                    $attribution[] = [
                        'recordType' => 'confirmed_payment',
                        'recordId' => (string) $confirmedPayment->id,
                        'label' => sprintf('Confirmed Payment #%d (proof review needed)', $confirmedPayment->id),
                        'detail' => sprintf(
                            'Allocated PHP %s to %s · Proof file or approver attribution requires review.',
                            $allocation->allocated_amount->toDecimalString(),
                            $this->obligationTitle($obligation),
                        ),
                        'recordedByEmail' => $confirmedPayment->approvedBy?->email,
                        'recordedAt' => $confirmedPayment->approved_at?->utc()->toIso8601String(),
                    ];
                } else {
                    $approvedPaymentCount++;
                    $proofDetail = $recoveredArtifact instanceof LegacyMediaArtifact
                        ? sprintf('Recovered Legacy Proof Artifact #%d (SHA-256 verified)', $recoveredArtifact->id)
                        : ($attempt instanceof PaymentReviewAttempt
                            ? sprintf('Approved Review Attempt #%d', $attempt->attempt_number)
                            : sprintf('Converted Legacy Source: %s', $confirmedPayment->legacy_source_dataset ?? 'Operational record'));

                    $attribution[] = [
                        'recordType' => 'confirmed_payment',
                        'recordId' => (string) $confirmedPayment->id,
                        'label' => sprintf('Confirmed Payment #%d', $confirmedPayment->id),
                        'detail' => sprintf(
                            'Allocated PHP %s to %s · %s',
                            $allocation->allocated_amount->toDecimalString(),
                            $this->obligationTitle($obligation),
                            $proofDetail,
                        ),
                        'recordedByEmail' => $confirmedPayment->approvedBy?->email,
                        'recordedAt' => $confirmedPayment->approved_at?->utc()->toIso8601String(),
                    ];
                }

                continue;
            }

            $hasAwaitingForObligation = false;
            $latestSubmission = $relatedSubmissions[0] ?? null;

            foreach ($relatedSubmissions as $submission) {
                if ($submission->status === PaymentSubmissionStatus::AwaitingReview) {
                    $hasAwaitingForObligation = true;
                }
            }

            if ($hasAwaitingForObligation) {
                continue;
            }

            if ($latestSubmission !== null && $latestSubmission->status === PaymentSubmissionStatus::Declined) {
                $declinedUnpaidCount++;
                $attempt = $latestSubmission->currentAttempt;
                $attribution[] = [
                    'recordType' => 'payment_submission',
                    'recordId' => (string) $latestSubmission->id,
                    'label' => sprintf('Declined Payment Submission #%d', $latestSubmission->id),
                    'detail' => sprintf(
                        'PHP %s for %s · %s',
                        $latestSubmission->submitted_amount->toDecimalString(),
                        $this->obligationTitle($obligation),
                        $attempt?->decline_reason?->label() ?? 'Declined',
                    ),
                    'recordedByEmail' => $attempt?->decidedBy?->email,
                    'recordedAt' => $attempt?->decided_at?->utc()->toIso8601String(),
                ];
            } else {
                $missingProofUnpaidCount++;
                $attribution[] = [
                    'recordType' => 'obligation',
                    'recordId' => (string) $obligation->id,
                    'label' => $this->obligationTitle($obligation),
                    'detail' => sprintf(
                        'PHP %s unpaid with no approved payment proof.',
                        $obligation->amount_owed->toDecimalString(),
                    ),
                    'recordedByEmail' => null,
                    'recordedAt' => $obligation->assigned_at?->utc()->toIso8601String(),
                ];
            }
        }

        foreach ($awaitingSubmissions as $submission) {
            $attribution[] = [
                'recordType' => 'payment_submission',
                'recordId' => (string) $submission->id,
                'label' => sprintf('Payment Submission #%d (Awaiting Review)', $submission->id),
                'detail' => sprintf(
                    'PHP %s submitted for verification.',
                    $submission->submitted_amount->toDecimalString(),
                ),
                'recordedByEmail' => null,
                'recordedAt' => $submission->currentAttempt?->submitted_at?->utc()->toIso8601String(),
            ];
        }

        if ($declinedUnpaidCount > 0) {
            return new CogsEligibilityFinding(
                code: CogsEligibilityCheckCode::ApprovedPaymentProofs,
                state: CogsEligibilityFindingState::Unsatisfied,
                reasonCode: 'payment_proof_declined',
                staffSummary: sprintf(
                    '%d unpaid obligation(s) have a declined payment submission awaiting replacement proof.',
                    $declinedUnpaidCount,
                ),
                memberSummary: 'Your latest payment proof was declined and requires a replacement submission.',
                memberNextStep: 'Open My Obligations to submit a replacement payment proof.',
                memberActionRoute: 'obligations',
                attribution: $attribution,
            );
        }

        if ($missingProofUnpaidCount > 0) {
            return new CogsEligibilityFinding(
                code: CogsEligibilityCheckCode::ApprovedPaymentProofs,
                state: CogsEligibilityFindingState::Unsatisfied,
                reasonCode: 'payment_proof_missing',
                staffSummary: sprintf(
                    '%d unpaid obligation(s) have no approved payment proof on record.',
                    $missingProofUnpaidCount,
                ),
                memberSummary: 'Approved payment proof is required for your remaining unpaid obligations.',
                memberNextStep: 'Open My Obligations to upload payment proof for verification.',
                memberActionRoute: 'obligations',
                attribution: $attribution,
            );
        }

        if ($awaitingSubmissions !== []) {
            return new CogsEligibilityFinding(
                code: CogsEligibilityCheckCode::ApprovedPaymentProofs,
                state: CogsEligibilityFindingState::Review,
                reasonCode: 'payment_proof_awaiting_review',
                staffSummary: sprintf(
                    '%d payment submission(s) covering relevant obligations are awaiting staff payment verification.',
                    count($awaitingSubmissions),
                ),
                memberSummary: 'Your submitted payment proof is currently awaiting staff verification.',
                memberNextStep: 'Wait for payment verification to complete; you can check status in My Obligations.',
                memberActionRoute: 'obligations',
                attribution: $attribution,
            );
        }

        if ($incompleteProofEvidenceCount > 0) {
            return new CogsEligibilityFinding(
                code: CogsEligibilityCheckCode::ApprovedPaymentProofs,
                state: CogsEligibilityFindingState::Review,
                reasonCode: 'incomplete_payment_proof_evidence',
                staffSummary: sprintf(
                    '%d confirmed payment(s) have missing proof file or approver evidence requiring staff review.',
                    $incompleteProofEvidenceCount,
                ),
                memberSummary: 'Your payment proof record is currently under staff review.',
                memberNextStep: 'Contact ACMS Secretariat if an updated payment receipt copy is needed.',
                memberActionRoute: null,
                attribution: $attribution,
            );
        }

        if ($disputedPendingCount > 0) {
            return new CogsEligibilityFinding(
                code: CogsEligibilityCheckCode::ApprovedPaymentProofs,
                state: CogsEligibilityFindingState::Review,
                reasonCode: 'disputed_obligation_proof_pending',
                staffSummary: sprintf(
                    'Payment proof requirement cannot be finalized while %d obligation(s) remain flagged for review.',
                    $disputedPendingCount,
                ),
                memberSummary: 'Payment proof confirmation is paused while your account balance review is in progress.',
                memberNextStep: 'Wait for staff to resolve the balance review.',
                memberActionRoute: null,
                attribution: $attribution,
            );
        }

        if ($targetObligations === []) {
            return new CogsEligibilityFinding(
                code: CogsEligibilityCheckCode::ApprovedPaymentProofs,
                state: CogsEligibilityFindingState::Review,
                reasonCode: 'assessment_basis_unknown',
                staffSummary: sprintf(
                    'Cannot confirm payment proof clearance until %s dues assessment or exemption is recorded.',
                    $fiscalYear->label,
                ),
                memberSummary: sprintf(
                    'Payment verification status for %s is pending staff review of your dues assessment.',
                    $fiscalYear->label,
                ),
                memberNextStep: null,
                memberActionRoute: null,
                attribution: $attribution,
            );
        }

        if ($approvedPaymentCount === 0 && $documentedExemptCount > 0) {
            return new CogsEligibilityFinding(
                code: CogsEligibilityCheckCode::ApprovedPaymentProofs,
                state: CogsEligibilityFindingState::Satisfied,
                reasonCode: 'no_payment_proof_required_exempt',
                staffSummary: 'No payment proof required because applicable dues are covered by a documented exemption.',
                memberSummary: 'No payment proof is required under your documented exemption.',
                memberNextStep: null,
                memberActionRoute: null,
                attribution: $attribution,
            );
        }

        return new CogsEligibilityFinding(
            code: CogsEligibilityCheckCode::ApprovedPaymentProofs,
            state: CogsEligibilityFindingState::Satisfied,
            reasonCode: 'approved_proofs_verified',
            staffSummary: sprintf(
                '%d confirmed payment proof(s) verified and allocated across applicable obligations.',
                $approvedPaymentCount,
            ),
            memberSummary: 'All required payment proofs have been verified and approved.',
            memberNextStep: null,
            memberActionRoute: null,
            attribution: $attribution,
        );
    }

    private function evaluateVerifiedPrcLicence(
        Member $member,
        ?PrcLicenceVerification $latestVerification,
        string $evaluationDateManila,
    ): CogsEligibilityFinding {
        if ($latestVerification === null) {
            $profileExpiry = $member->licence_expiry_date?->toDateString();
            $staffSummary = $profileExpiry !== null
                ? sprintf(
                    'No authorized PRC licence verification is on record. Profile licence expiry date (%s) is unverified and cannot clear this check.',
                    $profileExpiry,
                )
                : 'No authorized PRC licence verification is on record.';

            return new CogsEligibilityFinding(
                code: CogsEligibilityCheckCode::VerifiedPrcLicence,
                state: CogsEligibilityFindingState::Unsatisfied,
                reasonCode: 'prc_unverified',
                staffSummary: $staffSummary,
                memberSummary: 'Your PRC licence has not yet been verified by authorized ACMS staff. Updating your profile expiry date alone does not clear this requirement.',
                memberNextStep: 'Provide current PRC licence renewal evidence to ACMS Secretariat for authorized verification.',
                memberActionRoute: 'profile',
                attribution: [[
                    'recordType' => 'member_profile',
                    'recordId' => (string) $member->id,
                    'label' => 'Unverified Profile Licence Metadata',
                    'detail' => sprintf(
                        'Profile PRC #: %s · Unverified profile expiry: %s',
                        $member->prc_number ?? 'Not recorded',
                        $profileExpiry ?? 'Not recorded',
                    ),
                    'recordedByEmail' => null,
                    'recordedAt' => null,
                ]],
            );
        }

        $verifiedExpiryString = $latestVerification->verified_expiry_date?->toDateString();
        $attribution = [[
            'recordType' => 'prc_licence_verification',
            'recordId' => (string) $latestVerification->id,
            'label' => sprintf(
                'PRC Verification #%d (%s)',
                $latestVerification->id,
                $latestVerification->verification_status->label(),
            ),
            'detail' => sprintf(
                'Source: %s · Ref: %s · Verified expiry: %s%s',
                $latestVerification->evidence_source,
                $latestVerification->external_evidence_reference,
                $verifiedExpiryString ?? 'None',
                $latestVerification->verified_prc_number !== null
                    ? sprintf(' · Verified PRC #: %s', $latestVerification->verified_prc_number)
                    : '',
            ),
            'recordedByEmail' => $latestVerification->verifiedBy?->email,
            'recordedAt' => $latestVerification->verified_at->utc()->toIso8601String(),
        ]];

        if ($latestVerification->verification_status === PrcLicenceVerificationStatus::Rejected) {
            return new CogsEligibilityFinding(
                code: CogsEligibilityCheckCode::VerifiedPrcLicence,
                state: CogsEligibilityFindingState::Unsatisfied,
                reasonCode: 'prc_rejected',
                staffSummary: sprintf(
                    'Latest PRC licence verification (#%d) was rejected based on %s (%s).',
                    $latestVerification->id,
                    $latestVerification->evidence_source,
                    $latestVerification->external_evidence_reference,
                ),
                memberSummary: 'Your latest PRC licence verification could not be accepted. Current valid PRC licence evidence is required.',
                memberNextStep: 'Submit current, valid PRC licence evidence to ACMS Secretariat for verification.',
                memberActionRoute: null,
                attribution: $attribution,
            );
        }

        if ($latestVerification->verification_status === PrcLicenceVerificationStatus::RequiresReview) {
            return new CogsEligibilityFinding(
                code: CogsEligibilityCheckCode::VerifiedPrcLicence,
                state: CogsEligibilityFindingState::Review,
                reasonCode: 'prc_requires_review',
                staffSummary: sprintf(
                    'Latest PRC licence verification (#%d) is marked Requires review (%s · %s).',
                    $latestVerification->id,
                    $latestVerification->evidence_source,
                    $latestVerification->external_evidence_reference,
                ),
                memberSummary: 'Your PRC licence verification is currently under staff review.',
                memberNextStep: 'Contact ACMS Secretariat if additional PRC licence documentation is requested.',
                memberActionRoute: null,
                attribution: $attribution,
            );
        }

        if ($verifiedExpiryString === null || $verifiedExpiryString < $evaluationDateManila) {
            return new CogsEligibilityFinding(
                code: CogsEligibilityCheckCode::VerifiedPrcLicence,
                state: CogsEligibilityFindingState::Unsatisfied,
                reasonCode: 'prc_expired',
                staffSummary: sprintf(
                    'Verified PRC licence expired on %s (evaluated %s Asia/Manila). Renewed PRC evidence must be verified before clearance.',
                    $verifiedExpiryString ?? 'unknown date',
                    $evaluationDateManila,
                ),
                memberSummary: sprintf(
                    'Your verified PRC licence expired on %s. Renewed PRC licence verification is required before certificate release.',
                    $verifiedExpiryString ?? 'an earlier date',
                ),
                memberNextStep: 'Renew your PRC licence and submit updated evidence to ACMS Secretariat for verification.',
                memberActionRoute: null,
                attribution: $attribution,
            );
        }

        if (
            $latestVerification->verified_prc_number !== null
            && $member->prc_number !== null
            && $this->normalizeIdentifier($latestVerification->verified_prc_number) !== $this->normalizeIdentifier($member->prc_number)
        ) {
            return new CogsEligibilityFinding(
                code: CogsEligibilityCheckCode::VerifiedPrcLicence,
                state: CogsEligibilityFindingState::Review,
                reasonCode: 'prc_number_mismatch',
                staffSummary: sprintf(
                    'Verified PRC number (%s) differs from member profile PRC number (%s). Staff reconciliation is required.',
                    $latestVerification->verified_prc_number,
                    $member->prc_number,
                ),
                memberSummary: 'Your PRC licence identifier is currently under staff review to reconcile your membership record.',
                memberNextStep: 'Contact ACMS Secretariat to confirm your PRC licence number.',
                memberActionRoute: null,
                attribution: $attribution,
            );
        }

        return new CogsEligibilityFinding(
            code: CogsEligibilityCheckCode::VerifiedPrcLicence,
            state: CogsEligibilityFindingState::Satisfied,
            reasonCode: 'prc_verified_current',
            staffSummary: sprintf(
                'Current PRC licence verified valid through %s via %s (Ref: %s).',
                $verifiedExpiryString,
                $latestVerification->evidence_source,
                $latestVerification->external_evidence_reference,
            ),
            memberSummary: sprintf(
                'Your PRC licence is verified and valid through %s.',
                $verifiedExpiryString,
            ),
            memberNextStep: null,
            memberActionRoute: null,
            attribution: $attribution,
        );
    }

    /**
     * @param  array<string, CogsEligibilityFinding>  $findingsByCode
     */
    private function resolveOverallStatus(array $findingsByCode): CogsEligibilityOverallStatus
    {
        $hasReview = false;

        foreach ($findingsByCode as $finding) {
            if ($finding->state === CogsEligibilityFindingState::Unsatisfied) {
                return CogsEligibilityOverallStatus::NotEligible;
            }

            if ($finding->state === CogsEligibilityFindingState::Review) {
                $hasReview = true;
            }
        }

        return $hasReview
            ? CogsEligibilityOverallStatus::RequiresReview
            : CogsEligibilityOverallStatus::ClearedForEligibility;
    }

    /**
     * @param  list<PaymentSubmission>  $relatedSubmissions
     * @param  array<string, list<LegacyReconciliationDiscrepancy>>  $openDiscrepanciesByTriple
     * @return array{
     *     isDisputed: bool,
     *     hasOpenLegacyDiscrepancy: bool,
     *     isDocumentedExemption: bool,
     *     isUndocumentedZero: bool,
     *     isSettledByAllocation: bool,
     *     hasIncompleteSettlement: bool,
     *     hasAwaitingSubmission: bool,
     *     hasDeclinedSubmission: bool,
     *     statusLabel: string,
     * }
     */
    private function analyzeObligation(
        Obligation $obligation,
        array $relatedSubmissions,
        array $openDiscrepanciesByTriple,
    ): array {
        $tripleKey = $this->legacyTripleKey(
            $obligation->legacy_source_dataset,
            $obligation->legacy_source_collection,
            $obligation->legacy_source_record_ref,
        );
        $hasOpenLegacyDiscrepancy = $tripleKey !== null && isset($openDiscrepanciesByTriple[$tripleKey]);

        $allocation = $obligation->paymentAllocation;
        $confirmedPayment = $allocation?->confirmedPayment;

        $isZero = $obligation->amount_owed->isZero();
        $isDocumentedExemption = $isZero && $this->hasDocumentedExemptionBasis($obligation);
        $isUndocumentedZero = $isZero && ! $isDocumentedExemption;

        $isSettledByAllocation = ! $isZero
            && $allocation instanceof PaymentAllocation
            && $confirmedPayment instanceof ConfirmedPayment
            && $allocation->allocated_amount->minorUnits() >= $obligation->amount_owed->minorUnits();

        $hasPartialAllocation = ! $isZero
            && $allocation instanceof PaymentAllocation
            && $allocation->allocated_amount->minorUnits() < $obligation->amount_owed->minorUnits();

        $hasConfirmedSubmissionWithoutAllocation = false;
        $hasAwaitingSubmission = false;

        foreach ($relatedSubmissions as $submission) {
            if ($submission->status === PaymentSubmissionStatus::AwaitingReview) {
                $hasAwaitingSubmission = true;
            }

            if (
                $submission->status === PaymentSubmissionStatus::Confirmed
                && ! $isSettledByAllocation
                && ! $submission->hasReallocatedConfirmedPayment()
            ) {
                $hasConfirmedSubmissionWithoutAllocation = true;
            }
        }

        $latestSubmission = $relatedSubmissions[0] ?? null;
        $hasDeclinedSubmission = ! $isSettledByAllocation
            && ! $hasAwaitingSubmission
            && $latestSubmission !== null
            && $latestSubmission->status === PaymentSubmissionStatus::Declined;

        $hasIncompleteSettlement = $hasPartialAllocation || $hasConfirmedSubmissionWithoutAllocation;

        $statusLabel = match (true) {
            $obligation->needs_review => 'Flagged for review',
            $hasOpenLegacyDiscrepancy => 'Open legacy discrepancy',
            $isDocumentedExemption => 'Documented exemption',
            $isUndocumentedZero => 'Undocumented ₱0.00 obligation',
            $isSettledByAllocation => 'Paid (confirmed allocation)',
            $hasIncompleteSettlement => 'Incomplete settlement evidence',
            $hasAwaitingSubmission => 'Awaiting payment verification',
            $hasDeclinedSubmission => 'Payment submission declined',
            default => 'Unpaid',
        };

        return [
            'isDisputed' => $obligation->needs_review,
            'hasOpenLegacyDiscrepancy' => $hasOpenLegacyDiscrepancy,
            'isDocumentedExemption' => $isDocumentedExemption,
            'isUndocumentedZero' => $isUndocumentedZero,
            'isSettledByAllocation' => $isSettledByAllocation,
            'hasIncompleteSettlement' => $hasIncompleteSettlement,
            'hasAwaitingSubmission' => $hasAwaitingSubmission,
            'hasDeclinedSubmission' => $hasDeclinedSubmission,
            'statusLabel' => $statusLabel,
        ];
    }

    /**
     * @param  array{
     *     isDisputed: bool,
     *     hasOpenLegacyDiscrepancy: bool,
     *     isDocumentedExemption: bool,
     *     isUndocumentedZero: bool,
     *     isSettledByAllocation: bool,
     *     hasIncompleteSettlement: bool,
     *     hasAwaitingSubmission: bool,
     *     hasDeclinedSubmission: bool,
     *     statusLabel: string,
     * }  $analysis
     * @return array{
     *     recordType: string,
     *     recordId: string|null,
     *     label: string,
     *     detail: string,
     *     recordedByEmail: string|null,
     *     recordedAt: string|null,
     * }
     */
    private function obligationAttributionItem(Obligation $obligation, array $analysis): array
    {
        $period = $obligation->fiscalYear !== null
            ? $obligation->fiscalYear->label
            : ($obligation->covered_period_label ?? 'Period unspecified');

        $parts = [
            sprintf('%s · PHP %s · %s', $period, $obligation->amount_owed->toDecimalString(), $analysis['statusLabel']),
        ];

        if ($analysis['isDocumentedExemption'] && is_array($obligation->exemption_basis)) {
            $ruleLabel = $obligation->exemption_basis['ruleLabel'] ?? null;
            if (is_string($ruleLabel) && trim($ruleLabel) !== '') {
                $parts[] = 'Exemption: '.trim($ruleLabel);
            }
        }

        if ($obligation->needs_review && $obligation->review_flag_reason !== null) {
            $parts[] = 'Review reason: '.$obligation->review_flag_reason;
        }

        if ($obligation->provenance_source !== null) {
            $parts[] = 'Provenance: '.$obligation->provenance_source->label();
        }

        $allocation = $obligation->paymentAllocation;

        if ($allocation instanceof PaymentAllocation && $allocation->confirmedPayment instanceof ConfirmedPayment) {
            $parts[] = sprintf(
                'Confirmed Payment #%d (PHP %s)',
                $allocation->confirmedPayment->id,
                $allocation->allocated_amount->toDecimalString(),
            );
        }

        return [
            'recordType' => 'obligation',
            'recordId' => (string) $obligation->id,
            'label' => $this->obligationTitle($obligation),
            'detail' => implode(' · ', $parts),
            'recordedByEmail' => $obligation->assignedBy?->email,
            'recordedAt' => $obligation->assigned_at?->utc()->toIso8601String(),
        ];
    }

    private function hasDocumentedExemptionBasis(Obligation $obligation): bool
    {
        $basis = $obligation->exemption_basis;

        if (! is_array($basis)) {
            return false;
        }

        $ruleLabel = $basis['ruleLabel'] ?? null;
        if (is_string($ruleLabel) && trim($ruleLabel) !== '') {
            return true;
        }

        $notes = $basis['notes'] ?? null;
        if (is_string($notes) && trim($notes) !== '') {
            return true;
        }

        return $basis['exemptComponents'] !== [];
    }

    private function obligationTitle(Obligation $obligation): string
    {
        $snapshotName = $obligation->original_schedule_snapshot['name'] ?? null;

        if (is_string($snapshotName) && trim($snapshotName) !== '') {
            return trim($snapshotName);
        }

        if ($obligation->balanceDefinition !== null) {
            return $obligation->balanceDefinition->title;
        }

        return $obligation->obligation_kind->label();
    }

    private function normalizeIdentifier(string $value): string
    {
        return strtoupper(preg_replace('/[\s-]+/', '', trim($value)) ?? '');
    }

    private function formatExactMoney(string $decimalString): string
    {
        $negative = str_starts_with($decimalString, '-');
        $unsigned = $negative ? substr($decimalString, 1) : $decimalString;
        [$integerPart, $fractionPart] = array_pad(explode('.', $unsigned, 2), 2, '00');
        $formattedInteger = preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $integerPart) ?? $integerPart;

        return ($negative ? '-' : '').$formattedInteger.'.'.$fractionPart;
    }

    private function legacyTripleKey(?string $dataset, ?string $collection, ?string $recordRef): ?string
    {
        if ($dataset === null || $collection === null || $recordRef === null) {
            return null;
        }

        return $dataset.'|'.$collection.'|'.$recordRef;
    }

    /**
     * @param  EloquentCollection<int, Member>  $members
     * @param  EloquentCollection<int, Obligation>  $activeObligations
     * @return array<string, list<LegacyReconciliationDiscrepancy>>
     */
    private function loadOpenLegacyDiscrepancies(
        EloquentCollection $members,
        EloquentCollection $activeObligations,
    ): array {
        $datasets = [];
        $recordRefs = [];

        foreach ($members as $member) {
            if (
                $member->legacy_source_dataset !== null
                && $member->legacy_source_collection !== null
                && $member->legacy_source_record_ref !== null
            ) {
                $datasets[$member->legacy_source_dataset] = true;
                $recordRefs[$member->legacy_source_record_ref] = true;
            }
        }

        foreach ($activeObligations as $obligation) {
            if (
                $obligation->legacy_source_dataset !== null
                && $obligation->legacy_source_collection !== null
                && $obligation->legacy_source_record_ref !== null
            ) {
                $datasets[$obligation->legacy_source_dataset] = true;
                $recordRefs[$obligation->legacy_source_record_ref] = true;
            }
        }

        if ($datasets === []) {
            return [];
        }

        $discrepancies = LegacyReconciliationDiscrepancy::query()
            ->with('batch:id,dataset_id')
            ->whereIn('legacy_source_record_ref', array_keys($recordRefs))
            ->whereIn('disposition_status', [
                LegacyDiscrepancyDispositionStatus::Open->value,
                LegacyDiscrepancyDispositionStatus::RequiresExternalAdjudication->value,
            ])
            ->whereHas('batch', static function ($query) use ($datasets): void {
                $query->whereIn('dataset_id', array_keys($datasets));
            })
            ->get();

        $grouped = [];

        foreach ($discrepancies as $discrepancy) {
            $datasetId = $discrepancy->batch?->dataset_id;

            if ($datasetId === null) {
                continue;
            }

            $key = $this->legacyTripleKey(
                $datasetId,
                $discrepancy->legacy_source_collection->value,
                $discrepancy->legacy_source_record_ref,
            );

            if ($key !== null) {
                $grouped[$key][] = $discrepancy;
            }
        }

        return $grouped;
    }

    /**
     * @param  list<int>  $memberIds
     * @return array<int, array{byAttempt: array<int, LegacyMediaArtifact>, bySubmission: array<int, LegacyMediaArtifact>}>
     */
    private function loadRecoveredLegacyProofs(array $memberIds): array
    {
        if ($memberIds === []) {
            return [];
        }

        $artifacts = LegacyMediaArtifact::query()
            ->whereIn('owner_member_id', $memberIds)
            ->where('media_category', LegacyMediaCategory::Proof->value)
            ->where('disposition', LegacyMediaDisposition::Recovered->value)
            ->where('is_restricted', false)
            ->whereNotNull('storage_disk')
            ->whereNotNull('storage_key')
            ->whereNotNull('actual_sha256')
            ->where(static function ($query): void {
                $query->whereNotNull('linked_payment_review_attempt_id')
                    ->orWhereNotNull('linked_payment_submission_id');
            })
            ->orderBy('id')
            ->get();

        $indexed = [];

        foreach ($artifacts as $artifact) {
            $ownerId = $artifact->owner_member_id;

            if ($ownerId === null) {
                continue;
            }

            $indexed[$ownerId] ??= ['byAttempt' => [], 'bySubmission' => []];

            if ($artifact->linked_payment_review_attempt_id !== null && ! isset($indexed[$ownerId]['byAttempt'][$artifact->linked_payment_review_attempt_id])) {
                $indexed[$ownerId]['byAttempt'][$artifact->linked_payment_review_attempt_id] = $artifact;
            }

            if ($artifact->linked_payment_submission_id !== null && ! isset($indexed[$ownerId]['bySubmission'][$artifact->linked_payment_submission_id])) {
                $indexed[$ownerId]['bySubmission'][$artifact->linked_payment_submission_id] = $artifact;
            }
        }

        return $indexed;
    }

    /**
     * @param  list<int>  $memberIds
     * @return array<int, list<array{recordType: string, recordId: string|null, label: string, detail: string, recordedByEmail: string|null, recordedAt: string|null}>>
     */
    private function loadDisputedMemberIdentities(array $memberIds): array
    {
        if ($memberIds === []) {
            return [];
        }

        $grouped = [];
        $seenKeys = [];

        $disputedCandidates = LegacyIdentityCandidate::query()
            ->with('activeDecision:id,target_member_id')
            ->where(static function ($query) use ($memberIds): void {
                $query->whereIn('resolved_member_id', $memberIds)
                    ->orWhereHas('activeDecision', static function ($decisionQuery) use ($memberIds): void {
                        $decisionQuery->whereIn('target_member_id', $memberIds);
                    });
            })
            ->where(static function ($query): void {
                $query->whereNotNull('pending_review_decision_id')
                    ->orWhereIn('resolution_status', [
                        MemberIdentityResolutionStatus::HeldForReview->value,
                        MemberIdentityResolutionStatus::MergeHeldGate05->value,
                        MemberIdentityResolutionStatus::PendingDecisionReview->value,
                    ]);
            })
            ->orderBy('id')
            ->get();

        foreach ($disputedCandidates as $candidate) {
            $memberId = $candidate->resolved_member_id ?? $candidate->activeDecision?->target_member_id;

            if ($memberId === null || ! in_array($memberId, $memberIds, true)) {
                continue;
            }

            $key = 'candidate:'.$candidate->id;

            if (isset($seenKeys[$memberId][$key])) {
                continue;
            }

            $seenKeys[$memberId][$key] = true;
            $grouped[$memberId][] = [
                'recordType' => 'legacy_identity_candidate',
                'recordId' => (string) $candidate->id,
                'label' => sprintf('Identity Resolution Candidate #%d', $candidate->id),
                'detail' => sprintf(
                    '%s · Source: %s::%s',
                    $candidate->resolution_status->label(),
                    $candidate->legacy_source_collection,
                    $candidate->legacy_source_record_ref,
                ),
                'recordedByEmail' => null,
                'recordedAt' => $candidate->updated_at?->utc()->toIso8601String(),
            ];
        }

        $disputedDecisions = MemberIdentityDecision::query()
            ->with(['actor:id,email', 'candidate:id,active_decision_id,resolution_status,legacy_source_collection,legacy_source_record_ref'])
            ->whereIn('target_member_id', $memberIds)
            ->where(static function ($query): void {
                $query->where('review_status', MemberIdentityDecisionReviewStatus::PendingReview->value)
                    ->orWhere('decision_outcome', MemberIdentityDecisionOutcome::HoldExistingAccountMergeGate05->value);
            })
            ->orderByDesc('id')
            ->get();

        foreach ($disputedDecisions as $decision) {
            $memberId = $decision->target_member_id;
            $candidate = $decision->candidate;

            if ($memberId === null || ! $candidate instanceof LegacyIdentityCandidate) {
                continue;
            }

            $isPendingReview = $decision->review_status === MemberIdentityDecisionReviewStatus::PendingReview;
            $isActiveGate05Hold = $decision->decision_outcome === MemberIdentityDecisionOutcome::HoldExistingAccountMergeGate05
                && $candidate->active_decision_id === $decision->id;

            if (! $isPendingReview && ! $isActiveGate05Hold) {
                continue;
            }

            $key = 'candidate:'.$candidate->id;

            if (isset($seenKeys[$memberId][$key])) {
                continue;
            }

            $seenKeys[$memberId][$key] = true;
            $grouped[$memberId][] = [
                'recordType' => 'member_identity_decision',
                'recordId' => (string) $decision->id,
                'label' => sprintf('Identity Decision #%d (%s)', $decision->id, $decision->decision_outcome->label()),
                'detail' => sprintf(
                    'Review: %s · Candidate #%d (%s::%s)',
                    $decision->review_status->label(),
                    $candidate->id,
                    $candidate->legacy_source_collection,
                    $candidate->legacy_source_record_ref,
                ),
                'recordedByEmail' => $decision->actor?->email,
                'recordedAt' => $decision->decided_at->utc()->toIso8601String(),
            ];
        }

        return $grouped;
    }
}
