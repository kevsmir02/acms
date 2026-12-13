<?php

namespace App\Http\Controllers;

use App\Actions\Finance\ConfirmPaymentSubmission;
use App\Actions\Finance\CorrectPaidAllocation;
use App\Actions\Finance\DeclinePaymentSubmission;
use App\Actions\Finance\StalePaidAllocationCorrectionException;
use App\Actions\Finance\StalePaymentReviewAttemptException;
use App\Enums\ObligationStatus;
use App\Enums\PaymentSubmissionStatus;
use App\Enums\Permission;
use App\Http\Presenters\PaymentVerificationPresenter;
use App\Http\Requests\ConfirmPaymentSubmissionRequest;
use App\Http\Requests\CorrectPaidAllocationRequest;
use App\Http\Requests\DeclinePaymentSubmissionRequest;
use App\Models\ConfirmedPayment;
use App\Models\Member;
use App\Models\Obligation;
use App\Models\PaymentReviewAttempt;
use App\Models\PaymentSubmission;
use App\Support\Finance\MultiYearReviewAid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class StaffPaymentVerificationController
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('viewVerificationQueue', PaymentSubmission::class);

        $statusFilter = $this->resolveStatusFilter($request);
        $search = $this->resolveSearchFilter($request);
        $reviewFlag = $this->resolveReviewFlagFilter($request);
        $canSearchPrc = $user->hasPermission(Permission::BrowseRoster);

        $baseQuery = $this->buildFilteredBaseQuery($search, $reviewFlag, $canSearchPrc);

        $countsByStatus = (clone $baseQuery)
            ->selectRaw('status, COUNT(*) as aggregate_count')
            ->groupBy('status')
            ->pluck('aggregate_count', 'status')
            ->all();

        $submissionsQuery = (clone $baseQuery)
            ->with([
                'member.classification:id,name',
                'currentAttempt',
                'obligations.fiscalYear:id,label,starts_on,ends_on',
                'obligations.balanceDefinition:id,title',
                'obligations.paymentAllocation.confirmedPayment',
            ]);

        if ($statusFilter !== 'all') {
            $submissionsQuery->where('status', $statusFilter);
        }

        if ($statusFilter === PaymentSubmissionStatus::AwaitingReview->value) {
            $submissionsQuery->orderBy('created_at')->orderBy('id');
        } else {
            $submissionsQuery->orderByDesc('updated_at')->orderByDesc('id');
        }

        $paginator = $submissionsQuery
            ->paginate(25)
            ->withQueryString();

        $submissions = $paginator->getCollection();

        $memberIds = $submissions
            ->pluck('member_id')
            ->unique()
            ->values()
            ->all();

        $activeObligationsByMember = $memberIds === []
            ? collect()
            : Obligation::query()
                ->with([
                    'fiscalYear:id,label,starts_on,ends_on',
                    'balanceDefinition:id,title',
                    'paymentAllocation.confirmedPayment',
                ])
                ->whereIn('member_id', $memberIds)
                ->where('status', ObligationStatus::Active->value)
                ->orderByDesc('assigned_at')
                ->orderByDesc('id')
                ->get()
                ->groupBy('member_id');

        $allSubmissionsByMember = $memberIds === []
            ? collect()
            : PaymentSubmission::query()
                ->with([
                    'currentAttempt',
                    'obligationLinks:id,payment_submission_id,obligation_id',
                    'confirmedPayment.allocationCorrections:id,confirmed_payment_id',
                    'confirmedPaymentTransfer.confirmedPayment.allocationCorrections:id,confirmed_payment_id',
                ])
                ->whereIn('member_id', $memberIds)
                ->orderByDesc('id')
                ->get()
                ->groupBy('member_id');

        $rows = [];

        foreach ($submissions as $submission) {
            $memberObligations = $activeObligationsByMember->get($submission->member_id, collect());
            $memberSubmissions = $allSubmissionsByMember->get($submission->member_id, collect());

            $row = PaymentVerificationPresenter::queueRow(
                $submission,
                $memberObligations,
                $memberSubmissions,
            );

            if ($row !== null) {
                $rows[] = $row;
            }
        }

        $links = $paginator->linkCollection()
            ->map(static fn (array $link): array => [
                'url' => is_string($link['url'] ?? null) ? $link['url'] : null,
                'label' => is_string($link['label'] ?? null) ? $link['label'] : '',
                'active' => (bool) ($link['active'] ?? false),
            ])
            ->values()
            ->all();

        $awaitingCount = (int) ($countsByStatus[PaymentSubmissionStatus::AwaitingReview->value] ?? 0);
        $confirmedCount = (int) ($countsByStatus[PaymentSubmissionStatus::Confirmed->value] ?? 0);
        $declinedCount = (int) ($countsByStatus[PaymentSubmissionStatus::Declined->value] ?? 0);

        return Inertia::render('staff/finance/verifications/index', [
            'submissions' => $rows,
            'pagination' => [
                'currentPage' => $paginator->currentPage(),
                'lastPage' => $paginator->lastPage(),
                'perPage' => $paginator->perPage(),
                'total' => $paginator->total(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
                'prevPageUrl' => $paginator->previousPageUrl(),
                'nextPageUrl' => $paginator->nextPageUrl(),
                'links' => $links,
            ],
            'filters' => [
                'status' => $statusFilter,
                'search' => $search,
                'reviewFlag' => $reviewFlag,
            ],
            'counts' => [
                'awaitingReview' => $awaitingCount,
                'confirmed' => $confirmedCount,
                'declined' => $declinedCount,
                'all' => $awaitingCount + $confirmedCount + $declinedCount,
            ],
        ]);
    }

    public function show(Request $request, string $submission): Response
    {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('viewVerificationQueue', PaymentSubmission::class);

        $statusFilter = $this->resolveStatusFilter($request);
        $returnQuery = $this->resolveReturnQuery($request, $statusFilter);
        $record = $this->findSubmissionOrFail($submission);

        Gate::forUser($user)->authorize('viewForVerification', $record);

        $record->load([
            'member.classification:id,name',
            'createdBy:id,email',
            'currentAttempt.submittedBy:id,email',
            'currentAttempt.decidedBy:id,email',
            'currentAttempt.paymentSubmission:id,member_id',
            'currentAttempt.recoveredLegacyMediaArtifacts.ownerMember:id,standing',
            'attempts.submittedBy:id,email',
            'attempts.decidedBy:id,email',
            'attempts.paymentSubmission:id,member_id',
            'attempts.recoveredLegacyMediaArtifacts.ownerMember:id,standing',
            'obligations.fiscalYear:id,label,starts_on,ends_on',
            'obligations.balanceDefinition:id,title',
            'obligations.paymentAllocation.confirmedPayment',
            'confirmedPayment.approvedBy:id,email',
            'confirmedPayment.allocations.obligation.fiscalYear:id,label',
            'confirmedPayment.allocations.obligation.balanceDefinition:id,title',
            'confirmedPayment.allocationCorrections.actor:id,email',
            'confirmedPayment.transfers.paymentReviewAttempt:id,payment_submission_id,attempt_number,is_current,proof_storage_key,proof_file_missing,proof_mime_type,proof_size_bytes,proof_sha256,submitted_at,submitted_date_unknown,submitted_by_role',
            'confirmedPayment.transfers.paymentReviewAttempt.paymentSubmission:id,member_id',
            'confirmedPayment.transfers.paymentReviewAttempt.recoveredLegacyMediaArtifacts.ownerMember:id,standing',
            'confirmedPayment.transfers.allocations.obligation.fiscalYear:id,label',
            'confirmedPayment.transfers.allocations.obligation.balanceDefinition:id,title',
            'confirmedPaymentTransfer.confirmedPayment.approvedBy:id,email',
            'confirmedPaymentTransfer.confirmedPayment.allocations.obligation.fiscalYear:id,label',
            'confirmedPaymentTransfer.confirmedPayment.allocations.obligation.balanceDefinition:id,title',
            'confirmedPaymentTransfer.confirmedPayment.allocationCorrections.actor:id,email',
            'confirmedPaymentTransfer.confirmedPayment.transfers.paymentReviewAttempt:id,payment_submission_id,attempt_number,is_current,proof_storage_key,proof_file_missing,proof_mime_type,proof_size_bytes,proof_sha256,submitted_at,submitted_date_unknown,submitted_by_role',
            'confirmedPaymentTransfer.confirmedPayment.transfers.paymentReviewAttempt.paymentSubmission:id,member_id',
            'confirmedPaymentTransfer.confirmedPayment.transfers.paymentReviewAttempt.recoveredLegacyMediaArtifacts.ownerMember:id,standing',
            'confirmedPaymentTransfer.confirmedPayment.transfers.allocations.obligation.fiscalYear:id,label',
            'confirmedPaymentTransfer.confirmedPayment.transfers.allocations.obligation.balanceDefinition:id,title',
        ]);

        $memberActiveObligations = Obligation::query()
            ->with([
                'fiscalYear:id,label,starts_on,ends_on',
                'balanceDefinition:id,title',
                'paymentAllocation.confirmedPayment',
            ])
            ->where('member_id', $record->member_id)
            ->where('status', ObligationStatus::Active->value)
            ->orderByDesc('assigned_at')
            ->orderByDesc('id')
            ->get();

        $memberSubmissions = PaymentSubmission::query()
            ->with([
                'currentAttempt.submittedBy:id,email',
                'obligationLinks:id,payment_submission_id,obligation_id',
                'confirmedPayment.allocationCorrections:id,confirmed_payment_id',
                'confirmedPaymentTransfer.confirmedPayment.allocationCorrections:id,confirmed_payment_id',
            ])
            ->where('member_id', $record->member_id)
            ->orderByDesc('id')
            ->get();

        return Inertia::render(
            'staff/finance/verifications/show',
            PaymentVerificationPresenter::detailPage(
                $record,
                $memberActiveObligations,
                $memberSubmissions,
                $this->buildQueueContext($record, $statusFilter, $returnQuery),
                $user->hasPermission(Permission::VerifyPayments),
                $user->hasPermission(Permission::CorrectPaidAllocations),
                viewer: $user,
            ),
        );
    }

    public function confirm(
        ConfirmPaymentSubmissionRequest $request,
        string $submission,
        ConfirmPaymentSubmission $confirmPaymentSubmission,
    ): RedirectResponse|JsonResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('viewVerificationQueue', PaymentSubmission::class);

        $statusFilter = $this->resolveStatusFilter($request);
        $returnQuery = $this->resolveReturnQuery($request, $statusFilter);
        $record = $this->findSubmissionOrFail($submission);

        Gate::forUser($user)->authorize('confirm', $record);

        $additionalTransfers = $request->additionalTransfers();

        try {
            $confirmPaymentSubmission->execute(
                $user,
                $record,
                $request->paymentReviewAttemptId(),
                $request->confirmedAllocations(),
                $request->decisionNotes(),
                $additionalTransfers,
            );
        } catch (StalePaymentReviewAttemptException $exception) {
            return $this->staleAttemptResponse($request, $exception);
        }

        $transferCount = count($additionalTransfers) + 1;
        $statusMessage = $transferCount > 1
            ? sprintf(
                'Aggregate payment settlement confirmed across %d transfers and allocations recorded.',
                $transferCount,
            )
            : 'Payment submission confirmed and allocations recorded.';

        return redirect()
            ->route('staff.finance.verifications.show', $this->detailRouteParameters($record, $returnQuery))
            ->with('status', $statusMessage);
    }

    public function decline(
        DeclinePaymentSubmissionRequest $request,
        string $submission,
        DeclinePaymentSubmission $declinePaymentSubmission,
    ): RedirectResponse|JsonResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        Gate::forUser($user)->authorize('viewVerificationQueue', PaymentSubmission::class);

        $statusFilter = $this->resolveStatusFilter($request);
        $returnQuery = $this->resolveReturnQuery($request, $statusFilter);
        $record = $this->findSubmissionOrFail($submission);

        Gate::forUser($user)->authorize('decline', $record);

        try {
            $declinePaymentSubmission->execute(
                $user,
                $record,
                $request->paymentReviewAttemptId(),
                $request->declineReason(),
                $request->decisionNotes(),
            );
        } catch (StalePaymentReviewAttemptException $exception) {
            return $this->staleAttemptResponse($request, $exception);
        }

        return redirect()
            ->route('staff.finance.verifications.show', $this->detailRouteParameters($record, $returnQuery))
            ->with('status', 'Payment submission has been declined and review history preserved.');
    }

    public function correctAllocation(
        CorrectPaidAllocationRequest $request,
        string $submission,
        CorrectPaidAllocation $correctPaidAllocation,
    ): RedirectResponse|JsonResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        $statusFilter = $this->resolveStatusFilter($request);
        $returnQuery = $this->resolveReturnQuery($request, $statusFilter);
        $record = $this->findSubmissionOrFail($submission);

        Gate::forUser($user)->authorize('correctPaidAllocation', $record);

        $record->load([
            'confirmedPayment',
            'confirmedPaymentTransfer.confirmedPayment',
        ]);

        $confirmedPayment = $record->resolveConfirmedPayment();

        if (! $confirmedPayment instanceof ConfirmedPayment) {
            throw ValidationException::withMessages([
                'source_obligation_id' => 'Only confirmed payments with recorded allocations can undergo a paid allocation correction.',
            ]);
        }

        try {
            $result = $correctPaidAllocation->execute(
                $user,
                $confirmedPayment,
                $request->sourceObligationId(),
                $request->targetObligationId(),
                $request->correctionDisposition(),
                $request->correctionScope(),
                $request->externalAuthorityReference(),
                $request->reason(),
                $request->effectiveDateLocal(),
                $request->expectedAllocationVersion(),
                $request->idempotencyKey(),
            );
        } catch (StalePaidAllocationCorrectionException $exception) {
            if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                return response()->json([
                    'message' => $exception->getMessage(),
                    'errors' => [
                        'expected_allocation_version' => [$exception->getMessage()],
                    ],
                ], 409);
            }

            throw ValidationException::withMessages([
                'expected_allocation_version' => $exception->getMessage(),
            ]);
        }

        $statusMessage = $result->wasReplay
            ? 'Paid allocation correction was already recorded for this submission (idempotent replay preserved).'
            : sprintf(
                'Paid allocation correction #%d recorded under authority %s. Original confirmed payment and audit history remain preserved.',
                $result->correction->id,
                $result->correction->external_authority_reference,
            );

        return redirect()
            ->route('staff.finance.verifications.show', $this->detailRouteParameters($record, $returnQuery))
            ->with('status', $statusMessage);
    }

    /**
     * @return Builder<PaymentSubmission>
     */
    private function buildFilteredBaseQuery(string $search, ?string $reviewFlag, bool $canSearchPrc): Builder
    {
        $query = PaymentSubmission::query()
            ->whereHas('currentAttempt')
            ->whereHas('member');

        if ($search !== '') {
            $pattern = '%'.$this->escapeLikePattern($search).'%';
            $numericCandidate = ltrim($search, '#');
            $submissionId = filter_var($numericCandidate, FILTER_VALIDATE_INT);

            $query->where(static function (Builder $builder) use ($pattern, $submissionId, $canSearchPrc): void {
                if ($submissionId !== false && $submissionId > 0) {
                    $builder->where('payment_submissions.id', $submissionId)
                        ->orWhereHas('member', static function (Builder $memberQuery) use ($pattern, $canSearchPrc): void {
                            self::applyMemberSearch($memberQuery, $pattern, $canSearchPrc);
                        });

                    return;
                }

                $builder->whereHas('member', static function (Builder $memberQuery) use ($pattern, $canSearchPrc): void {
                    self::applyMemberSearch($memberQuery, $pattern, $canSearchPrc);
                });
            });
        }

        if ($reviewFlag === null) {
            return $query;
        }

        $submittedSql = 'COALESCE((SELECT pra.submitted_amount FROM payment_review_attempts pra WHERE pra.payment_submission_id = payment_submissions.id AND pra.is_current = true LIMIT 1), payment_submissions.submitted_amount)';
        $claimedSql = 'COALESCE((SELECT SUM(o.amount_owed) FROM payment_submission_obligations pso INNER JOIN obligations o ON o.id = pso.obligation_id WHERE pso.payment_submission_id = payment_submissions.id), 0)';

        if ($reviewFlag === 'shortfall') {
            $query->whereRaw("{$submittedSql} < {$claimedSql}");
        } elseif ($reviewFlag === 'excess') {
            $query->whereRaw("{$submittedSql} > {$claimedSql}");
        } elseif ($reviewFlag === 'exact_match') {
            $query->whereRaw("{$submittedSql} = {$claimedSql}");
        } elseif ($reviewFlag === 'variance') {
            $query->whereRaw("{$submittedSql} <> {$claimedSql}");
        } elseif ($reviewFlag === 'multi_year_arrears') {
            $matchingIds = $this->resolveMultiYearArrearsSubmissionIds(clone $query);

            if ($matchingIds === []) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereIn('payment_submissions.id', $matchingIds);
            }
        }

        return $query;
    }

    /**
     * @param  Builder<PaymentSubmission>  $candidateQuery
     * @return list<int>
     */
    private function resolveMultiYearArrearsSubmissionIds(Builder $candidateQuery): array
    {
        $candidates = $candidateQuery
            ->with([
                'obligations:id,fiscal_year_id,obligation_kind,covered_period_label,original_schedule_snapshot',
                'obligations.fiscalYear:id,label,starts_on,ends_on',
            ])
            ->get(['id', 'member_id']);

        if ($candidates->isEmpty()) {
            return [];
        }

        $memberIds = $candidates
            ->pluck('member_id')
            ->unique()
            ->values()
            ->all();

        $activeObligationsByMember = Obligation::query()
            ->with([
                'fiscalYear:id,label,starts_on,ends_on',
                'balanceDefinition:id,title',
                'paymentAllocation.confirmedPayment',
            ])
            ->whereIn('member_id', $memberIds)
            ->where('status', ObligationStatus::Active->value)
            ->orderByDesc('assigned_at')
            ->orderByDesc('id')
            ->get()
            ->groupBy('member_id');

        $allSubmissionsByMember = PaymentSubmission::query()
            ->with([
                'currentAttempt',
                'obligationLinks:id,payment_submission_id,obligation_id',
                'confirmedPayment.allocationCorrections:id,confirmed_payment_id',
                'confirmedPaymentTransfer.confirmedPayment.allocationCorrections:id,confirmed_payment_id',
            ])
            ->whereIn('member_id', $memberIds)
            ->orderByDesc('id')
            ->get()
            ->groupBy('member_id');

        $matchingIds = [];

        foreach ($candidates as $candidate) {
            $referencedIds = array_values(
                $candidate->obligations
                    ->pluck('id')
                    ->map(static fn (mixed $id): int => (int) $id)
                    ->all(),
            );

            $reviewAid = MultiYearReviewAid::build(
                $activeObligationsByMember->get($candidate->member_id, collect()),
                $allSubmissionsByMember->get($candidate->member_id, collect()),
                $referencedIds,
            );

            if ($reviewAid['summary']['isSingleYearSettlementAcrossMultiYearArrears']) {
                $matchingIds[] = (int) $candidate->id;
            }
        }

        return $matchingIds;
    }

    /**
     * @param  Builder<Member>  $memberQuery
     */
    private static function applyMemberSearch(Builder $memberQuery, string $pattern, bool $canSearchPrc): void
    {
        $memberQuery
            ->whereRaw("first_name ILIKE ? ESCAPE '\\'", [$pattern])
            ->orWhereRaw("middle_name ILIKE ? ESCAPE '\\'", [$pattern])
            ->orWhereRaw("last_name ILIKE ? ESCAPE '\\'", [$pattern])
            ->orWhereRaw("CONCAT_WS(' ', first_name, NULLIF(middle_name, ''), last_name) ILIKE ? ESCAPE '\\'", [$pattern])
            ->orWhereRaw("CONCAT_WS(' ', first_name, last_name) ILIKE ? ESCAPE '\\'", [$pattern])
            ->orWhereRaw("CONCAT_WS(', ', last_name, CONCAT_WS(' ', first_name, NULLIF(middle_name, ''))) ILIKE ? ESCAPE '\\'", [$pattern])
            ->orWhereRaw("pma_number ILIKE ? ESCAPE '\\'", [$pattern]);

        if ($canSearchPrc) {
            $memberQuery->orWhereRaw("prc_number ILIKE ? ESCAPE '\\'", [$pattern]);
        }
    }

    private function staleAttemptResponse(
        Request $request,
        StalePaymentReviewAttemptException $exception,
    ): JsonResponse {
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'message' => $exception->getMessage(),
                'errors' => [
                    'payment_review_attempt_id' => [$exception->getMessage()],
                ],
            ], 409);
        }

        throw ValidationException::withMessages([
            'payment_review_attempt_id' => $exception->getMessage(),
        ]);
    }

    private function resolveStatusFilter(Request $request): string
    {
        $rawStatus = $request->query('status');
        $allowedStatuses = [
            PaymentSubmissionStatus::AwaitingReview->value,
            PaymentSubmissionStatus::Confirmed->value,
            PaymentSubmissionStatus::Declined->value,
            'all',
        ];

        return is_string($rawStatus) && in_array($rawStatus, $allowedStatuses, true)
            ? $rawStatus
            : PaymentSubmissionStatus::AwaitingReview->value;
    }

    private function resolveSearchFilter(Request $request): string
    {
        $rawSearch = $request->query('search');

        return is_string($rawSearch) ? mb_substr(trim($rawSearch), 0, 128) : '';
    }

    private function resolveReviewFlagFilter(Request $request): ?string
    {
        $rawFlag = $request->query('review_flag');
        $allowedFlags = [
            'variance',
            'shortfall',
            'excess',
            'exact_match',
            'multi_year_arrears',
        ];

        return is_string($rawFlag) && in_array($rawFlag, $allowedFlags, true)
            ? $rawFlag
            : null;
    }

    /**
     * @return array<string, string>
     */
    private function resolveReturnQuery(Request $request, string $statusFilter): array
    {
        $query = [];

        if ($statusFilter !== PaymentSubmissionStatus::AwaitingReview->value) {
            $query['status'] = $statusFilter;
        }

        $search = $this->resolveSearchFilter($request);

        if ($search !== '') {
            $query['search'] = $search;
        }

        $reviewFlag = $this->resolveReviewFlagFilter($request);

        if ($reviewFlag !== null) {
            $query['review_flag'] = $reviewFlag;
        }

        $rawPage = $request->query('page');
        $page = is_string($rawPage) ? filter_var($rawPage, FILTER_VALIDATE_INT) : false;

        if ($page !== false && $page > 1) {
            $query['page'] = (string) $page;
        }

        return $query;
    }

    /**
     * @param  array<string, string>  $returnQuery
     * @return array<string, int|string>
     */
    private function detailRouteParameters(PaymentSubmission $record, array $returnQuery): array
    {
        return array_merge(['submission' => $record->id], $returnQuery);
    }

    /**
     * @param  array<string, string>  $returnQuery
     * @return array{
     *     returnStatus: string,
     *     returnQuery: array<string, string>,
     *     remainingAwaitingReviewCount: int,
     *     otherAwaitingReviewCount: int,
     *     nextAwaitingReview: array{
     *         id: string,
     *         memberName: string,
     *         submittedAmount: string,
     *         attemptNumber: int,
     *     }|null,
     * }
     */
    private function buildQueueContext(
        PaymentSubmission $record,
        string $statusFilter,
        array $returnQuery,
    ): array {
        $awaitingStatus = PaymentSubmissionStatus::AwaitingReview->value;

        $remainingAwaitingReviewCount = PaymentSubmission::query()
            ->where('status', $awaitingStatus)
            ->count();

        $otherAwaitingReviewCount = PaymentSubmission::query()
            ->where('status', $awaitingStatus)
            ->whereKeyNot($record->id)
            ->count();

        $nextSubmission = null;

        if ($otherAwaitingReviewCount > 0) {
            if ($record->created_at !== null) {
                $nextSubmission = PaymentSubmission::query()
                    ->with(['member', 'currentAttempt'])
                    ->where('status', $awaitingStatus)
                    ->whereKeyNot($record->id)
                    ->where(static function (Builder $query) use ($record): void {
                        $query->where('created_at', '>', $record->created_at)
                            ->orWhere(static function (Builder $tieQuery) use ($record): void {
                                $tieQuery->where('created_at', '=', $record->created_at)
                                    ->where('id', '>', $record->id);
                            });
                    })
                    ->orderBy('created_at')
                    ->orderBy('id')
                    ->first();
            }

            if (! $nextSubmission instanceof PaymentSubmission) {
                $nextSubmission = PaymentSubmission::query()
                    ->with(['member', 'currentAttempt'])
                    ->where('status', $awaitingStatus)
                    ->whereKeyNot($record->id)
                    ->orderBy('created_at')
                    ->orderBy('id')
                    ->first();
            }
        }

        $nextAwaitingReview = null;

        if ($nextSubmission instanceof PaymentSubmission) {
            $nextAttempt = $nextSubmission->currentAttempt;
            $nextAmount = $nextAttempt instanceof PaymentReviewAttempt
                ? $nextAttempt->submitted_amount
                : $nextSubmission->submitted_amount;

            $nextAwaitingReview = [
                'id' => (string) $nextSubmission->id,
                'memberName' => $nextSubmission->member?->fullName() ?? 'Unknown member',
                'submittedAmount' => $nextAmount->toDecimalString(),
                'attemptNumber' => $nextAttempt instanceof PaymentReviewAttempt
                    ? $nextAttempt->attempt_number
                    : 1,
            ];
        }

        return [
            'returnStatus' => $statusFilter,
            'returnQuery' => $returnQuery,
            'remainingAwaitingReviewCount' => $remainingAwaitingReviewCount,
            'otherAwaitingReviewCount' => $otherAwaitingReviewCount,
            'nextAwaitingReview' => $nextAwaitingReview,
        ];
    }

    private function escapeLikePattern(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }

    private function findSubmissionOrFail(string $submission): PaymentSubmission
    {
        $submissionId = filter_var($submission, FILTER_VALIDATE_INT);

        if ($submissionId === false || $submissionId <= 0) {
            abort(404);
        }

        return PaymentSubmission::query()->findOrFail($submissionId);
    }
}
