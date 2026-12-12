<?php

namespace App\Http\Requests;

use App\Enums\AccountContactChannelOwnership;
use App\Models\Member;
use App\Support\Accounts\AccountActivationGateGuard;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AuthorizeMemberAccountRecoveryRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null) {
            return false;
        }

        if (! Gate::forUser($user)->allows('provisionSignInAccount', Member::class)) {
            return false;
        }

        return app(AccountActivationGateGuard::class)->canIssue();
    }

    protected function prepareForValidation(): void
    {
        $email = $this->input('target_email');
        $evidence = $this->input('evidence_reference');
        $ownership = $this->input('channel_ownership');

        $this->merge([
            'target_email' => is_string($email) ? Str::lower(trim($email)) : $email,
            'evidence_reference' => is_string($evidence) ? trim($evidence) : $evidence,
            'channel_ownership' => is_string($ownership) ? trim($ownership) : $ownership,
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'target_email' => ['required', 'string', 'email', 'max:255'],
            'channel_ownership' => ['required', 'string', Rule::enum(AccountContactChannelOwnership::class)],
            'evidence_reference' => ['required', 'string', 'min:3', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'target_email.required' => 'Enter the member’s bound sign-in account email address.',
            'target_email.email' => 'Enter a valid sign-in account email address.',
            'channel_ownership.required' => 'Confirm contact channel ownership before issuing recovery.',
            'evidence_reference.required' => 'Provide a minimal verification evidence reference.',
            'evidence_reference.min' => 'Verification evidence reference must be at least 3 characters.',
        ];
    }
}
