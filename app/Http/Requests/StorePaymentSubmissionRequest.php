<?php

namespace App\Http\Requests;

use App\Models\Member;
use App\Rules\ExactMoneyAmount;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

class StorePaymentSubmissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $member = $user?->member;

        if ($user === null || ! $member instanceof Member) {
            return false;
        }

        return $user->can('submitOwnPaymentProof', $member);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'obligation_ids' => ['required', 'array', 'min:1'],
            'obligation_ids.*' => ['required', 'integer', 'distinct'],
            'submitted_amount' => ['required', new ExactMoneyAmount(allowZero: false, allowNegative: false)],
            'transfer_date' => ['nullable', 'date_format:Y-m-d'],
            'additional_transfer_for_submission_id' => ['nullable', 'integer', 'min:1'],
            'proof_file' => [
                'required',
                'file',
                'mimes:jpg,jpeg,png,webp,pdf',
                'mimetypes:image/jpeg,image/png,image/webp,application/pdf',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'obligation_ids' => 'selected obligations',
            'obligation_ids.*' => 'selected obligation',
            'submitted_amount' => 'submitted amount',
            'transfer_date' => 'transfer date',
            'proof_file' => 'payment proof file',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'obligation_ids.required' => 'Select at least one unpaid obligation that this payment covers.',
            'obligation_ids.min' => 'Select at least one unpaid obligation that this payment covers.',
            'submitted_amount.required' => 'Enter the exact amount shown on your bank transfer or deposit slip.',
            'transfer_date.date_format' => 'Enter the transfer date in YYYY-MM-DD format.',
            'proof_file.required' => 'Attach a bank transfer or deposit slip file (JPEG, PNG, WebP, or PDF).',
            'proof_file.mimes' => 'Upload a valid JPEG, PNG, WebP, or PDF payment proof file.',
            'proof_file.mimetypes' => 'Upload a valid JPEG, PNG, WebP, or PDF payment proof file.',
        ];
    }

    /**
     * @return list<int>
     */
    public function obligationIds(): array
    {
        /** @var array<int|string, int|string> $raw */
        $raw = $this->validated('obligation_ids');

        return array_values(array_map('intval', $raw));
    }

    public function submittedAmount(): Money
    {
        $raw = $this->validated('submitted_amount');

        return Money::fromDecimalString(is_int($raw) ? (string) $raw : (string) $raw);
    }

    public function transferDate(): ?CarbonImmutable
    {
        $raw = $this->validated('transfer_date');

        if (! is_string($raw) || trim($raw) === '') {
            return null;
        }

        return CarbonImmutable::createFromFormat('!Y-m-d', $raw, 'UTC');
    }

    public function proofFile(): UploadedFile
    {
        /** @var UploadedFile $file */
        $file = $this->file('proof_file');

        return $file;
    }

    public function additionalTransferForSubmissionId(): ?int
    {
        $raw = $this->validated('additional_transfer_for_submission_id');

        return $raw !== null && $raw !== '' ? (int) $raw : null;
    }
}
