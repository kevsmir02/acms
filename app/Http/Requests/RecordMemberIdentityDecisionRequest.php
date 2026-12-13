<?php

namespace App\Http\Requests;

use App\Enums\MemberIdentityClassification;
use App\Enums\MemberIdentityDecisionOutcome;
use App\Models\LegacyIdentityCandidate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RecordMemberIdentityDecisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('recordDecision', LegacyIdentityCandidate::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $rationale = $this->input('rationale');
        $evidence = $this->input('evidence_reference');
        $correctedPma = $this->input('corrected_pma_number');
        $correctedPrc = $this->input('corrected_prc_number');
        $targetMemberId = $this->input('target_member_id');

        $this->merge([
            'rationale' => is_string($rationale) ? trim($rationale) : '',
            'evidence_reference' => is_string($evidence) && trim($evidence) !== '' ? trim($evidence) : null,
            'corrected_pma_number' => is_string($correctedPma) && trim($correctedPma) !== '' ? trim($correctedPma) : null,
            'corrected_prc_number' => is_string($correctedPrc) && trim($correctedPrc) !== '' ? trim($correctedPrc) : null,
            'target_member_id' => $targetMemberId === '' ? null : $targetMemberId,
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'identity_classification' => [
                'required',
                'string',
                Rule::in(MemberIdentityClassification::decidableValues()),
            ],
            'decision_outcome' => [
                'required',
                'string',
                Rule::in(MemberIdentityDecisionOutcome::values()),
            ],
            'rationale' => ['required', 'string', 'max:2000'],
            'evidence_reference' => ['nullable', 'string', 'max:128'],
            'target_member_id' => ['nullable', 'integer', 'min:1'],
            'corrected_pma_number' => ['nullable', 'string', 'max:64'],
            'corrected_prc_number' => ['nullable', 'string', 'max:64'],
        ];
    }

    public function classification(): MemberIdentityClassification
    {
        return MemberIdentityClassification::from((string) $this->validated('identity_classification'));
    }

    public function outcome(): MemberIdentityDecisionOutcome
    {
        return MemberIdentityDecisionOutcome::from((string) $this->validated('decision_outcome'));
    }

    public function rationale(): string
    {
        return (string) $this->validated('rationale');
    }

    public function evidenceReference(): ?string
    {
        $value = $this->validated('evidence_reference');

        return is_string($value) && $value !== '' ? $value : null;
    }

    public function targetMemberId(): ?int
    {
        $value = $this->validated('target_member_id');

        return is_numeric($value) ? (int) $value : null;
    }

    public function correctedPmaNumber(): ?string
    {
        $value = $this->validated('corrected_pma_number');

        return is_string($value) && $value !== '' ? $value : null;
    }

    public function correctedPrcNumber(): ?string
    {
        $value = $this->validated('corrected_prc_number');

        return is_string($value) && $value !== '' ? $value : null;
    }
}
