<?php

namespace App\Http\Requests;

use App\Enums\MemberStanding;
use App\Enums\SocietyDesignation;
use App\Models\Member;
use App\Models\MembershipClassification;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UpdateMemberRequest extends FormRequest
{
    private ?Member $resolvedMember = null;

    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null) {
            return false;
        }

        return Gate::forUser($user)->allows('update', Member::class);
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
            'change_reason',
        ];

        $normalized = [];

        foreach (['first_name', 'last_name', 'standing'] as $requiredField) {
            if (is_string($this->input($requiredField))) {
                $normalized[$requiredField] = trim($this->input($requiredField));
            }
        }

        foreach ($nullableStrings as $field) {
            if (! $this->exists($field)) {
                continue;
            }

            $value = $this->input($field);

            if (is_string($value)) {
                $trimmed = trim($value);
                $normalized[$field] = $trimmed === '' ? null : $trimmed;
            }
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
        $currentMember = $this->targetMember();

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
                'required',
                'integer',
                static function (string $attribute, mixed $value, Closure $fail) use ($currentMember): void {
                    if (! is_numeric($value)) {
                        $fail('Select a valid membership classification.');

                        return;
                    }

                    $targetId = (int) $value;
                    $classification = MembershipClassification::query()->find($targetId);

                    if ($classification === null) {
                        $fail('Select an active membership classification.');

                        return;
                    }

                    if (! $classification->is_active && $currentMember?->membership_classification_id !== $classification->id) {
                        $fail('Deactivated classifications cannot be newly assigned to a member.');
                    }
                },
            ],
            'designations' => ['nullable', 'array'],
            'designations.*' => ['string', Rule::in(SocietyDesignation::values())],
            'standing' => ['required', 'string', Rule::in(MemberStanding::values())],
            'external_approval_reference' => ['nullable', 'string', 'max:255'],
            'change_reason' => ['nullable', 'string', 'max:500'],
            'is_disputed' => ['nullable', 'boolean'],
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
            'designations.*.in' => 'Select valid society designations only.',
            'standing.in' => 'Select a valid member standing.',
        ];
    }

    public function targetMember(): ?Member
    {
        if ($this->resolvedMember !== null) {
            return $this->resolvedMember;
        }

        $routeMember = $this->route('member');

        if (! is_string($routeMember)) {
            return null;
        }

        $memberId = filter_var($routeMember, FILTER_VALIDATE_INT);

        if ($memberId === false || $memberId <= 0) {
            return null;
        }

        $this->resolvedMember = Member::query()->find($memberId);

        return $this->resolvedMember;
    }

    /**
     * @return array{
     *     first_name: string,
     *     middle_name?: string|null,
     *     last_name: string,
     *     pma_number?: string|null,
     *     prc_number?: string|null,
     *     contact_email?: string|null,
     *     phone?: string|null,
     *     mailing_address?: string|null,
     *     birth_date?: string|null,
     *     field_of_practice?: string|null,
     *     licence_expiry_date?: string|null,
     *     membership_classification_id: int,
     *     designations: list<string>,
     *     standing: string,
     * }
     */
    public function memberAttributes(): array
    {
        /** @var array<string, mixed> $validated */
        $validated = $this->validated();

        $attributes = [
            'first_name' => is_string($validated['first_name'] ?? null) ? $validated['first_name'] : '',
            'last_name' => is_string($validated['last_name'] ?? null) ? $validated['last_name'] : '',
            'membership_classification_id' => is_numeric($validated['membership_classification_id'] ?? null)
                ? (int) $validated['membership_classification_id']
                : 0,
            'designations' => SocietyDesignation::canonicalize(
                is_array($validated['designations'] ?? null) ? $validated['designations'] : [],
            ),
            'standing' => is_string($validated['standing'] ?? null) ? $validated['standing'] : MemberStanding::Active->value,
        ];

        $optionalScalarFields = [
            'middle_name',
            'pma_number',
            'prc_number',
            'contact_email',
            'phone',
            'mailing_address',
            'birth_date',
            'field_of_practice',
            'licence_expiry_date',
        ];

        foreach ($optionalScalarFields as $field) {
            if (! $this->exists($field)) {
                continue;
            }

            $value = $validated[$field] ?? null;
            $attributes[$field] = is_string($value) ? $value : null;
        }

        return $attributes;
    }

    public function externalApprovalReference(): ?string
    {
        /** @var array<string, mixed> $validated */
        $validated = $this->validated();
        $reference = $validated['external_approval_reference'] ?? null;

        return is_string($reference) && $reference !== '' ? $reference : null;
    }

    public function changeReason(): ?string
    {
        /** @var array<string, mixed> $validated */
        $validated = $this->validated();
        $reason = $validated['change_reason'] ?? null;

        return is_string($reason) && $reason !== '' ? $reason : null;
    }

    public function isDisputed(): bool
    {
        /** @var array<string, mixed> $validated */
        $validated = $this->validated();

        return (bool) ($validated['is_disputed'] ?? false);
    }
}
