<?php

namespace App\Http\Requests;

use App\Models\Member;
use App\Support\SyntheticFixtures\SyntheticAccountProvisioningGuard;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StoreMemberSignInAccountRequest extends FormRequest
{
    private ?Member $resolvedMember = null;

    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null) {
            return false;
        }

        if (! Gate::forUser($user)->allows('provisionSignInAccount', Member::class)) {
            return false;
        }

        return app(SyntheticAccountProvisioningGuard::class)->isAllowed();
    }

    protected function prepareForValidation(): void
    {
        $email = $this->input('email');

        if (is_string($email)) {
            $this->merge([
                'email' => Str::lower(trim($email)),
            ]);
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $member = $this->targetMember();

        return [
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => [
                'required',
                'string',
                'min:12',
                'max:255',
                'confirmed',
                static function (string $attribute, mixed $value, Closure $fail) use ($member): void {
                    if (! is_string($value) || $member === null) {
                        return;
                    }

                    $normalizedPassword = self::normalizeToken($value);

                    foreach ([$member->pma_number, $member->prc_number] as $identifier) {
                        if (! is_string($identifier) || trim($identifier) === '') {
                            continue;
                        }

                        $normalizedIdentifier = self::normalizeToken($identifier);

                        if (
                            $normalizedIdentifier !== ''
                            && (
                                $normalizedPassword === $normalizedIdentifier
                                || str_contains($normalizedPassword, $normalizedIdentifier)
                            )
                        ) {
                            $fail('Password must be independent of the member PMA and PRC numbers.');

                            return;
                        }
                    }
                },
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.email' => 'Enter a valid sign-in email address.',
            'email.unique' => 'This sign-in email address is already in use.',
            'password.min' => 'Password must be at least 12 characters.',
            'password.confirmed' => 'Password confirmation does not match.',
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

    private static function normalizeToken(string $value): string
    {
        return strtolower((string) preg_replace('/[^a-z0-9]/i', '', $value));
    }
}
