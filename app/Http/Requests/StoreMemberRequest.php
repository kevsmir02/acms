<?php

namespace App\Http\Requests;

use App\Enums\SocietyDesignation;
use App\Models\Member;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null) {
            return false;
        }

        return Gate::forUser($user)->allows('create', Member::class);
    }

    protected function prepareForValidation(): void
    {
        $nullableStrings = [
            'middle_name',
            'pma_number',
            'prc_number',
            'contact_email',
            'phone',
            'mailing_address',
            'birth_date',
            'field_of_practice',
            'licence_expiry_date',
            'external_approval_reference',
        ];

        $normalized = [];

        foreach (['first_name', 'last_name'] as $requiredField) {
            if (is_string($this->input($requiredField))) {
                $normalized[$requiredField] = trim($this->input($requiredField));
            }
        }

        foreach ($nullableStrings as $field) {
            $value = $this->input($field);

            if (is_string($value)) {
                $trimmed = trim($value);
                $normalized[$field] = $trimmed === '' ? null : $trimmed;
            }
        }

        $classificationInput = $this->input('membership_classification_id');

        if ($classificationInput === '' || $classificationInput === null) {
            $normalized['membership_classification_id'] = null;
        }

        if ($normalized !== []) {
            $this->merge($normalized);
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:128'],
            'middle_name' => ['nullable', 'string', 'max:128'],
            'last_name' => ['required', 'string', 'max:128'],
            'pma_number' => ['nullable', 'string', 'max:64'],
            'prc_number' => ['nullable', 'string', 'max:64'],
            'contact_email' => ['nullable', 'string', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:64', 'regex:/^[0-9+()\s.-]+$/'],
            'mailing_address' => ['nullable', 'string', 'max:500'],
            'birth_date' => ['nullable', 'date_format:Y-m-d', 'before:today', 'after:1900-01-01'],
            'field_of_practice' => ['nullable', 'string', 'max:128'],
            'licence_expiry_date' => ['nullable', 'date_format:Y-m-d', 'after:1900-01-01'],
            'membership_classification_id' => [
                'nullable',
                'integer',
                Rule::exists('membership_classifications', 'id')->where('is_active', true),
            ],
            'designations' => ['nullable', 'array'],
            'designations.*' => ['string', Rule::in(SocietyDesignation::values())],
            'external_approval_reference' => ['nullable', 'string', 'max:255'],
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
            'membership_classification_id.exists' => 'Select an active membership classification.',
            'designations.*.in' => 'Select valid society designations only.',
        ];
    }

    /**
     * @return array{
     *     first_name: string,
     *     middle_name: string|null,
     *     last_name: string,
     *     pma_number: string|null,
     *     prc_number: string|null,
     *     contact_email: string|null,
     *     phone: string|null,
     *     mailing_address: string|null,
     *     birth_date: string|null,
     *     field_of_practice: string|null,
     *     licence_expiry_date: string|null,
     *     membership_classification_id: int|null,
     *     designations: list<string>,
     * }
     */
    public function memberAttributes(): array
    {
        /** @var array<string, mixed> $validated */
        $validated = $this->validated();

        $classificationId = $validated['membership_classification_id'] ?? null;
        $rawDesignations = is_array($validated['designations'] ?? null) ? $validated['designations'] : [];

        return [
            'first_name' => is_string($validated['first_name'] ?? null) ? $validated['first_name'] : '',
            'middle_name' => is_string($validated['middle_name'] ?? null) ? $validated['middle_name'] : null,
            'last_name' => is_string($validated['last_name'] ?? null) ? $validated['last_name'] : '',
            'pma_number' => is_string($validated['pma_number'] ?? null) ? $validated['pma_number'] : null,
            'prc_number' => is_string($validated['prc_number'] ?? null) ? $validated['prc_number'] : null,
            'contact_email' => is_string($validated['contact_email'] ?? null) ? $validated['contact_email'] : null,
            'phone' => is_string($validated['phone'] ?? null) ? $validated['phone'] : null,
            'mailing_address' => is_string($validated['mailing_address'] ?? null) ? $validated['mailing_address'] : null,
            'birth_date' => is_string($validated['birth_date'] ?? null) ? $validated['birth_date'] : null,
            'field_of_practice' => is_string($validated['field_of_practice'] ?? null) ? $validated['field_of_practice'] : null,
            'licence_expiry_date' => is_string($validated['licence_expiry_date'] ?? null) ? $validated['licence_expiry_date'] : null,
            'membership_classification_id' => is_numeric($classificationId) ? (int) $classificationId : null,
            'designations' => SocietyDesignation::canonicalize($rawDesignations),
        ];
    }

    public function externalApprovalReference(): ?string
    {
        /** @var array<string, mixed> $validated */
        $validated = $this->validated();
        $reference = $validated['external_approval_reference'] ?? null;

        return is_string($reference) && $reference !== '' ? $reference : null;
    }
}
