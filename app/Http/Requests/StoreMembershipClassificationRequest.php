<?php

namespace App\Http\Requests;

use App\Models\MembershipClassification;
use App\Rules\UniqueMembershipClassificationName;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StoreMembershipClassificationRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && Gate::forUser($user)->allows('create', MembershipClassification::class);
    }

    protected function prepareForValidation(): void
    {
        $name = $this->input('name');
        $description = $this->input('description');

        $this->merge([
            'name' => is_string($name) ? trim($name) : $name,
            'description' => is_string($description)
                ? (trim($description) === '' ? null : trim($description))
                : $description,
        ]);
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:128', new UniqueMembershipClassificationName],
            'description' => ['nullable', 'string', 'max:500'],
        ];
    }

    /** @return array{name: string, description: string|null} */
    public function classificationAttributes(): array
    {
        $validated = $this->validated();

        return [
            'name' => (string) $validated['name'],
            'description' => isset($validated['description']) && is_string($validated['description'])
                ? $validated['description']
                : null,
        ];
    }
}
