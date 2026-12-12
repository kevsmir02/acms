<?php

namespace App\Http\Requests;

use App\Models\Member;
use App\Models\PaymentSubmission;
use App\Rules\ExactMoneyAmount;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

class ReplacePaymentSubmissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $member = $user?->member;

        if ($user === null || ! $member instanceof Member) {
            return false;
        }

        $submissionParam = $this->route('submission');
        $submissionId = filter_var($submissionParam, FILTER_VALIDATE_INT);

        if ($submissionId === false || $submissionId <= 0) {
            return false;
        }

        $record = PaymentSubmission::query()->find($submissionId);

        if (! $record instanceof PaymentSubmission) {
            return false;
        }

        return $user->can('replaceOwn', $record);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'obligation_ids' => ['sometimes', 'array', 'min:1'],
            'obligation_ids.*' => ['required', 'integer', 'distinct'],
            'submitted_amount' => ['required', new ExactMoneyAmount(allowZero: false, allowNegative: false)],
            'transfer_date' => ['nullable', 'date_format:Y-m-d'],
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
            'submitted_amount' => 'replacement amount',
            'transfer_date' => 'replacement transfer date',
            'proof_file' => 'replacement payment proof file',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'obligation_ids.min' => 'Select at least one unpaid obligation that this payment covers.',
            'submitted_amount.required' => 'Enter the exact amount shown on the replacement bank transfer or deposit slip.',
            'transfer_date.date_format' => 'Enter the transfer date in YYYY-MM-DD format.',
            'proof_file.required' => 'Attach a replacement bank transfer or deposit slip file (JPEG, PNG, WebP, or PDF).',
            'proof_file.mimes' => 'Upload a valid JPEG, PNG, WebP, or PDF payment proof file.',
            'proof_file.mimetypes' => 'Upload a valid JPEG, PNG, WebP, or PDF payment proof file.',
        ];
    }

    /**
     * @return list<int>|null
     */
    public function obligationIds(): ?array
    {
        if (! $this->exists('obligation_ids')) {
            return null;
        }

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
}
