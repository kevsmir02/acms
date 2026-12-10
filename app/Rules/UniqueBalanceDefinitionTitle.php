<?php

namespace App\Rules;

use App\Models\BalanceDefinition;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class UniqueBalanceDefinitionTitle implements ValidationRule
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

        $query = BalanceDefinition::query()
            ->whereRaw('LOWER(BTRIM(title)) = LOWER(BTRIM(?))', [$trimmed]);

        if ($this->ignoreId !== null) {
            $query->where('id', '!=', $this->ignoreId);
        }

        if ($query->exists()) {
            $fail('A balance definition with this title already exists.');
        }
    }
}
