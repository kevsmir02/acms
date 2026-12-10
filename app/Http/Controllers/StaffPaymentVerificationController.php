<?php

namespace App\Http\Controllers;

use App\Actions\Finance\ConfirmPaymentSubmission;
use App\Actions\Finance\DeclinePaymentSubmission;
use App\Actions\Finance\StalePaymentReviewAttemptException;
use App\Enums\ObligationStatus;
use App\Enums\PaymentSubmissionStatus;
use App\Http\Presenters\PaymentVerificationPresenter;
use App\Http\Requests\ConfirmPaymentSubmissionRequest;
use App\Http\Requests\DeclinePaymentSubmissionRequest;
use App\Models\Obligation;
use App\Models\PaymentSubmission;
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

        $rawStatus = $request->query('status');
        $allowedStatuses = [
            PaymentSubmissionStatus::AwaitingReview->value,
            PaymentSubmissionStatus::Confirmed->value,
            PaymentSubmissionStatus::Declined->value,
            'all',
        ];
        $statusFilter = is_string($rawStatus) && in_array($rawStatus, $allowedStatuses, true)
            ? $rawStatus
            : PaymentSubmissionStatus::AwaitingReview->value;

        $countsByStatus = PaymentSubmission::query()
            ->selectRaw('status, COUNT(*) as aggregate_count')
            ->groupBy('status')
            ->pluck('aggregate_count', 'status')
            ->all();

        $submissionsQuery = PaymentSubmission::query()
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

        $submissions = $submissionsQuery->get();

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

        return Inertia::render('staff/finance/verifications/index', [
            'submissions' => $rows,
            'filters' => [
                'status' => $statusFilter,
            ],
            'counts' => [
                'awaitingReview' => (int) ($countsByStatus[PaymentSubmissionStatus::AwaitingReview->value] ?? 0),
                'confirmed' => (int) ($countsByStatus[PaymentSubmissionStatus::Confirmed->value] ?? 0),
                'declined' => (int) ($countsByStatus[PaymentSubmissionStatus::Declined->value] ?? 0),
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

        $record = $this->findSubmissionOrFail($submission);

        Gate::forUser($user)->authorize('viewForVerification', $record);

        $record->load([
            'member.classification:id,name',
            'createdBy:id,email',
            'currentAttempt.submittedBy:id,email',
            'currentAttempt.decidedBy:id,email',
            'attempts.submittedBy:id,email',
            'attempts.decidedBy:id,email',
            'obligations.fiscalYear:id,label,starts_on,ends_on',
            'obligations.balanceDefinition:id,title',
            'obligations.paymentAllocation.confirmedPayment',
            'confirmedPayment.approvedBy:id,email',
            'confirmedPayment.allocations.obligation.fiscalYear:id,label',
            'confirmedPayment.allocations.obligation.balanceDefinition:id,title',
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
                'currentAttempt',
                'obligationLinks:id,payment_submission_id,obligation_id',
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

        $record = $this->findSubmissionOrFail($submission);

        Gate::forUser($user)->authorize('confirm', $record);

        try {
            $confirmPaymentSubmission->execute(
                $user,
                $record,
                $request->paymentReviewAttemptId(),
                $request->confirmedAllocations(),
                $request->decisionNotes(),
            );
        } catch (StalePaymentReviewAttemptException $exception) {
            return $this->staleAttemptResponse($request, $exception);
        }

        return redirect()
            ->route('staff.finance.verifications.show', ['submission' => $record->id])
            ->with('status', 'Payment submission confirmed and allocations recorded.');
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
            ->route('staff.finance.verifications.show', ['submission' => $record->id])
            ->with('status', 'Payment submission has been declined and review history preserved.');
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

    private function findSubmissionOrFail(string $submission): PaymentSubmission
    {
        $submissionId = filter_var($submission, FILTER_VALIDATE_INT);

        if ($submissionId === false || $submissionId <= 0) {
            abort(404);
        }

        return PaymentSubmission::query()->findOrFail($submissionId);
    }
}
