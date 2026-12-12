<?php

namespace App\Http\Requests;

use App\Models\Member;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class ConfirmPrivateBallotRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $member = $user?->member;

        if ($user === null || ! $member instanceof Member) {
            return false;
        }

        return Gate::forUser($user)->allows('accessBallotPortal', $member);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'candidate_ids' => ['present', 'array'],
            'candidate_ids.*' => ['required', 'integer', 'min:1'],
            'idempotency_key' => ['required', 'string', 'min:8', 'max:128'],
            'expected_window_opens_at' => ['nullable', 'string', 'max:64'],
            'expected_window_closes_at' => ['nullable', 'string', 'max:64'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'candidate_ids.present' => 'Submit your ballot choices before confirming.',
            'candidate_ids.array' => 'Ballot choices must be submitted as a list of candidate selections.',
            'candidate_ids.*.integer' => 'One or more selected candidates are invalid.',
            'idempotency_key.required' => 'A confirmation reference key is required to submit your ballot safely.',
        ];
    }

    /**
     * @return list<int>
     */
    public function candidateIds(): array
    {
        $raw = $this->validated('candidate_ids', []);

        if (! is_array($raw)) {
            return [];
        }

        return array_values(array_map(
            static fn (mixed $id): int => (int) $id,
            $raw,
        ));
    }

    public function idempotencyKey(): string
    {
        return trim((string) $this->validated('idempotency_key'));
    }

    public function expectedWindowOpensAt(): ?string
    {
        $value = $this->validated('expected_window_opens_at');

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    public function expectedWindowClosesAt(): ?string
    {
        $value = $this->validated('expected_window_closes_at');

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
