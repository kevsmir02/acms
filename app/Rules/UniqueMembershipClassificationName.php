<?php

namespace App\Rules;

use App\Models\MembershipClassification;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class UniqueMembershipClassificationName implements ValidationRule
{
    public function __construct(
        private readonly ?int $ignoreId = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        $trimmed = trim($value);

        if ($trimmed === '') {
            return;
        }

        $query = MembershipClassification::query()
            ->whereRaw('LOWER(BTRIM(name)) = LOWER(BTRIM(?))', [$trimmed]);

        if ($this->ignoreId !== null) {
            $query->where('id', '!=', $this->ignoreId);
        }

        if ($query->exists()) {
            $fail('A membership classification with this name already exists.');
        }
    }
}
