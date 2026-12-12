<?php

namespace App\Http\Requests;

use App\Enums\Permission;
use Illuminate\Foundation\Http\FormRequest;

class ApplyReturnedControlBatchRowsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null) {
            return false;
        }

        return $user->hasPermission(Permission::RecordReturnedControlNumbers)
            && $user->hasPermission(Permission::IssueCogsCertificates);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'selected_row_ids' => ['required', 'array', 'min:1'],
            'selected_row_ids.*' => ['required', 'integer', 'min:1'],
            'idempotency_key' => ['nullable', 'string', 'max:128'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'selected_row_ids.required' => 'Select at least one Ready for review row to apply.',
            'selected_row_ids.array' => 'Selected rows must be submitted as a list of row identifiers.',
            'selected_row_ids.min' => 'Select at least one Ready for review row to apply.',
            'selected_row_ids.*.integer' => 'Each selected row identifier must be a valid positive integer.',
            'selected_row_ids.*.min' => 'Each selected row identifier must be a valid positive integer.',
        ];
    }

    /**
     * @return list<int>
     */
    public function selectedRowIds(): array
    {
        $raw = $this->input('selected_row_ids', []);

        if (! is_array($raw)) {
            return [];
        }

        $ids = [];

        foreach ($raw as $value) {
            if (is_numeric($value) && (int) $value > 0) {
                $ids[] = (int) $value;
            }
        }

        return array_values(array_unique($ids));
    }

    public function idempotencyKey(): ?string
    {
        $raw = $this->input('idempotency_key');

        if (! is_string($raw)) {
            return null;
        }

        $trimmed = trim($raw);

        return $trimmed === '' ? null : $trimmed;
    }
}
