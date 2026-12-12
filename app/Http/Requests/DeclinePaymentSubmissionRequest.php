<?php

namespace App\Http\Requests;

use App\Enums\PaymentDeclineReason;
use App\Models\PaymentSubmission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DeclinePaymentSubmissionRequest extends FormRequest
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
            'decline_reason' => [
                'required',
                'string',
                Rule::in(array_map(
                    static fn (PaymentDeclineReason $reason): string => $reason->value,
                    PaymentDeclineReason::cases(),
                )),
            ],
            'decision_notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'payment_review_attempt_id' => 'payment review attempt',
            'decline_reason' => 'decline reason',
            'decision_notes' => 'decision notes',
        ];
    }

    public function paymentReviewAttemptId(): int
    {
        return (int) $this->validated('payment_review_attempt_id');
    }

    public function declineReason(): PaymentDeclineReason
    {
        return PaymentDeclineReason::from((string) $this->validated('decline_reason'));
    }

    public function decisionNotes(): ?string
    {
        $notes = $this->validated('decision_notes');

        return is_string($notes) && $notes !== '' ? $notes : null;
    }
}
