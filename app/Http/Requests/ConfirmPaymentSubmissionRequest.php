<?php

namespace App\Http\Requests;

use App\Models\PaymentSubmission;
use App\Rules\ExactMoneyAmount;
use App\Support\Money\Money;
use Illuminate\Foundation\Http\FormRequest;

class ConfirmPaymentSubmissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewVerificationQueue', PaymentSubmission::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $notes = $this->input('decision_notes');

        $this->merge([
            'decision_notes' => is_string($notes) && trim($notes) !== '' ? trim($notes) : null,
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'payment_review_attempt_id' => ['required', 'integer', 'min:1'],
            'additional_transfers' => ['sometimes', 'array', 'max:20'],
            'additional_transfers.*.payment_submission_id' => ['required', 'integer', 'min:1', 'distinct'],
            'additional_transfers.*.payment_review_attempt_id' => ['required', 'integer', 'min:1', 'distinct'],
            'allocations' => ['required', 'array', 'min:1', 'max:50'],
            'allocations.*.obligation_id' => ['required', 'integer', 'min:1', 'distinct'],
            'allocations.*.allocated_amount' => ['required', new ExactMoneyAmount(allowZero: false, allowNegative: false)],
            'decision_notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'payment_review_attempt_id' => 'payment review attempt',
            'additional_transfers' => 'related transfers',
            'additional_transfers.*.payment_submission_id' => 'related transfer submission',
            'additional_transfers.*.payment_review_attempt_id' => 'related transfer review attempt',
            'allocations' => 'confirmed obligations',
            'allocations.*.obligation_id' => 'confirmed obligation',
            'allocations.*.allocated_amount' => 'allocated amount',
            'decision_notes' => 'decision notes',
        ];
    }

    public function paymentReviewAttemptId(): int
    {
        return (int) $this->validated('payment_review_attempt_id');
    }

    /**
     * @return list<array{payment_submission_id: int, payment_review_attempt_id: int}>
     */
    public function additionalTransfers(): array
    {
        /** @var list<array{payment_submission_id: int|string, payment_review_attempt_id: int|string}> $rawTransfers */
        $rawTransfers = $this->validated('additional_transfers', []);

        $transfers = [];

        foreach ($rawTransfers as $item) {
            $transfers[] = [
                'payment_submission_id' => (int) $item['payment_submission_id'],
                'payment_review_attempt_id' => (int) $item['payment_review_attempt_id'],
            ];
        }

        return $transfers;
    }

    /**
     * @return list<array{obligation_id: int, allocated_amount: Money}>
     */
    public function confirmedAllocations(): array
    {
        /** @var list<array{obligation_id: int|string, allocated_amount: string|int}> $rawAllocations */
        $rawAllocations = $this->validated('allocations');

        $allocations = [];

        foreach ($rawAllocations as $item) {
            $allocations[] = [
                'obligation_id' => (int) $item['obligation_id'],
                'allocated_amount' => Money::fromDecimalString((string) $item['allocated_amount']),
            ];
        }

        return $allocations;
    }

    public function decisionNotes(): ?string
    {
        $notes = $this->validated('decision_notes');

        return is_string($notes) && $notes !== '' ? $notes : null;
    }
}
