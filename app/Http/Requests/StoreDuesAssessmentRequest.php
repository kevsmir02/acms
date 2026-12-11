<?php

namespace App\Http\Requests;

use App\Models\Obligation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDuesAssessmentRequest extends FormRequest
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
            'target_mode' => ['required', 'string', Rule::in(['individual', 'batch', 'cohort'])],
            'member_id' => ['exclude_unless:target_mode,individual', 'required', 'integer', 'exists:members,id'],
            'member_ids' => ['exclude_unless:target_mode,batch', 'required', 'array', 'min:1'],
            'member_ids.*' => ['exclude_unless:target_mode,batch', 'integer', 'exists:members,id'],
            'membership_classification_id' => ['exclude_unless:target_mode,cohort', 'nullable', 'integer', 'exists:membership_classifications,id'],
            'preview_fingerprint' => ['exclude_if:target_mode,individual', 'required', 'string'],
            'confirmed_preview' => ['exclude_if:target_mode,individual', 'required', 'accepted'],
        ];
    }

    /**
     * @return array{
     *     fee_schedule_id: int,
     *     target_mode: 'individual'|'batch'|'cohort',
     *     member_id: int|null,
     *     member_ids: list<int>,
     *     membership_classification_id: int|null,
     *     preview_fingerprint: string|null,
     *     confirmed_preview: bool,
     * }
     */
    public function assignmentPayload(): array
    {
        /** @var array{
         *     fee_schedule_id: int|string,
         *     target_mode: 'individual'|'batch'|'cohort',
         *     member_id?: int|string|null,
         *     member_ids?: list<int|string>|null,
         *     membership_classification_id?: int|string|null,
         *     preview_fingerprint?: string|null,
         *     confirmed_preview?: mixed,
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
            'member_id' => isset($validated['member_id']) ? (int) $validated['member_id'] : null,
            'member_ids' => $memberIds,
            'membership_classification_id' => isset($validated['membership_classification_id'])
                ? (int) $validated['membership_classification_id']
                : null,
            'preview_fingerprint' => $validated['preview_fingerprint'] ?? null,
            'confirmed_preview' => isset($validated['confirmed_preview'])
                ? filter_var($validated['confirmed_preview'], FILTER_VALIDATE_BOOLEAN)
                : false,
        ];
    }
}
