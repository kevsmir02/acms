<?php

namespace App\Http\Requests;

use App\Enums\AccountAssistedVerificationMethod;
use App\Enums\AccountChannelFailureReason;
use App\Enums\AccountVerificationPurpose;
use App\Models\Member;
use App\Support\Accounts\AccountActivationGateGuard;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AuthorizeAssistedAccountAccessRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null) {
            return false;
        }

        if (! Gate::forUser($user)->allows('assistAccountAccess', Member::class)) {
            return false;
        }

        return app(AccountActivationGateGuard::class)->canIssue();
    }

    protected function prepareForValidation(): void
    {
        $purpose = $this->input('purpose');
        $confirmedMemberId = $this->input('confirmed_member_id');
        $email = $this->input('target_email');
        $failureReason = $this->input('channel_failure_reason');
        $method = $this->input('verification_method');
        $evidence = $this->input('evidence_reference');
        $verifiedAt = $this->input('evidence_verified_at');

        $this->merge([
            'purpose' => is_string($purpose) ? trim($purpose) : $purpose,
            'confirmed_member_id' => is_string($confirmedMemberId) ? trim($confirmedMemberId) : $confirmedMemberId,
            'target_email' => is_string($email) ? Str::lower(trim($email)) : $email,
            'channel_failure_reason' => is_string($failureReason) ? trim($failureReason) : $failureReason,
            'verification_method' => is_string($method) ? trim($method) : $method,
            'evidence_reference' => is_string($evidence) ? trim($evidence) : $evidence,
            'evidence_verified_at' => is_string($verifiedAt) ? trim($verifiedAt) : $verifiedAt,
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'purpose' => ['required', 'string', Rule::enum(AccountVerificationPurpose::class)],
            'confirmed_member_id' => ['required', 'integer', 'min:1'],
            'target_email' => ['required', 'string', 'email', 'max:255'],
            'channel_failure_reason' => ['required', 'string', Rule::enum(AccountChannelFailureReason::class)],
            'verification_method' => ['required', 'string', Rule::enum(AccountAssistedVerificationMethod::class)],
            'evidence_reference' => ['required', 'string', 'min:3', 'max:255'],
            'evidence_verified_at' => ['required', 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'purpose.required' => 'Select whether this assisted handoff is for account activation or account recovery.',
            'confirmed_member_id.required' => 'Confirm the target member identity before issuing an assisted handoff.',
            'target_email.required' => 'Enter the Sign-in email address for this assisted handoff.',
            'target_email.email' => 'Enter a valid Sign-in email address.',
            'channel_failure_reason.required' => 'Record why the member lacks a trusted self-service email channel.',
            'verification_method.required' => 'Select the approved identity verification method used.',
            'evidence_reference.required' => 'Provide an approved external identity verification evidence reference.',
            'evidence_reference.min' => 'Identity verification evidence reference must be at least 3 characters.',
            'evidence_verified_at.required' => 'Record when the member’s identity evidence was verified.',
            'evidence_verified_at.date' => 'Provide a valid identity verification date and time.',
        ];
    }
}
