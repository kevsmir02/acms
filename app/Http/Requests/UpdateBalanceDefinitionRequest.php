<?php

namespace App\Http\Requests;

use App\Models\BalanceDefinition;
use App\Rules\UniqueBalanceDefinitionTitle;
use Illuminate\Foundation\Http\FormRequest;

class UpdateBalanceDefinitionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', BalanceDefinition::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $title = $this->input('title');
        $description = $this->input('description');

        $normalizedDescription = is_string($description) ? trim($description) : $description;

        $this->merge([
            'title' => is_string($title) ? trim($title) : $title,
            'description' => $normalizedDescription === '' ? null : $normalizedDescription,
        ]);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $routeParam = $this->route('balanceDefinition');
        $ignoreId = is_numeric($routeParam) ? (int) $routeParam : null;

        return [
            'title' => ['required', 'string', 'max:160', new UniqueBalanceDefinitionTitle($ignoreId)],
            'description' => ['nullable', 'string', 'max:500'],
        ];
    }

    /** @return array{title: string, description: string|null} */
    public function balanceDefinitionAttributes(): array
    {
        /** @var array{title: string, description?: string|null} $validated */
        $validated = $this->validated();

        return [
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
        ];
    }
}
