<?php

namespace App\Http\Requests;

use App\Models\Obligation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PreviewDuesAssessmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('assign', Obligation::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'fee_schedule_id' => ['required', 'integer', 'exists:fee_schedules,id'],
            'target_mode' => ['required', 'string', Rule::in(['batch', 'cohort'])],
            'member_ids' => ['exclude_unless:target_mode,batch', 'required', 'array', 'min:1'],
            'member_ids.*' => ['exclude_unless:target_mode,batch', 'integer', 'exists:members,id'],
            'membership_classification_id' => ['exclude_unless:target_mode,cohort', 'nullable', 'integer', 'exists:membership_classifications,id'],
        ];
    }

    /**
     * @return array{
     *     fee_schedule_id: int,
     *     target_mode: 'batch'|'cohort',
     *     member_id: null,
     *     member_ids: list<int>,
     *     membership_classification_id: int|null,
     * }
     */
    public function previewPayload(): array
    {
        /** @var array{
         *     fee_schedule_id: int|string,
         *     target_mode: 'batch'|'cohort',
         *     member_ids?: list<int|string>|null,
         *     membership_classification_id?: int|string|null,
         * } $validated
         */
        $validated = $this->validated();

        $memberIds = [];

        foreach ($validated['member_ids'] ?? [] as $rawId) {
            $memberIds[] = (int) $rawId;
        }

        return [
            'fee_schedule_id' => (int) $validated['fee_schedule_id'],
            'target_mode' => $validated['target_mode'],
            'member_id' => null,
            'member_ids' => $memberIds,
            'membership_classification_id' => isset($validated['membership_classification_id'])
                ? (int) $validated['membership_classification_id']
                : null,
        ];
    }
}
