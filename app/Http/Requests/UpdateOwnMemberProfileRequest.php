<?php

namespace App\Http\Requests;

use App\Models\Member;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class UpdateOwnMemberProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $member = $user?->member;

        if ($user === null || ! $member instanceof Member) {
            return false;
        }

        foreach (['member_id', 'id'] as $targetKey) {
            if (! $this->has($targetKey)) {
                continue;
            }

            $submittedId = $this->input($targetKey);

            if (! is_scalar($submittedId) || (string) $submittedId !== (string) $member->id) {
                return false;
            }
        }

        return Gate::forUser($user)->allows('updateOwnProfile', $member);
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'contact_email' => ['nullable', 'string', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:64', 'regex:/^[0-9+()\s.-]+$/'],
            'mailing_address' => ['nullable', 'string', 'max:500'],
            'birth_date' => ['nullable', 'date_format:Y-m-d', 'before:today', 'after:1900-01-01'],
            'field_of_practice' => ['nullable', 'string', 'max:128'],
            'licence_expiry_date' => ['nullable', 'date_format:Y-m-d', 'after:1900-01-01'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'contact_email.email' => 'Enter a valid contact email address.',
            'phone.regex' => 'Enter a valid phone number using digits and standard punctuation.',
            'birth_date.date_format' => 'Enter a valid birth date in YYYY-MM-DD format.',
            'birth_date.before' => 'Birth date must be in the past.',
            'licence_expiry_date.date_format' => 'Enter a valid licence expiry date in YYYY-MM-DD format.',
        ];
    }

    /**
     * @return array<string, string|null>
     */
    public function editableAttributes(): array
    {
        /** @var array<string, mixed> $validated */
        $validated = $this->validated();

        $attributes = [];

        foreach ([
            'contact_email',
            'phone',
            'mailing_address',
            'birth_date',
            'field_of_practice',
            'licence_expiry_date',
        ] as $field) {
            if (! array_key_exists($field, $validated)) {
                continue;
            }

            $value = $validated[$field];
            $attributes[$field] = is_string($value) ? $value : null;
        }

        return $attributes;
    }
}
