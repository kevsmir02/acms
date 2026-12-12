<?php

namespace App\Http\Requests;

use App\Enums\ElectionVoterContactChannelStatus;
use App\Enums\ElectionVoterRollAdmissionBasis;
use App\Enums\ElectionVoterRollEntryStatus;
use App\Enums\Permission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreElectionVoterRollEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission(Permission::ManageElectionVoterRoll) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'entry_status' => [
                'required',
                'string',
                Rule::in([
                    ElectionVoterRollEntryStatus::Admitted->value,
                    ElectionVoterRollEntryStatus::HeldUnresolved->value,
                ]),
            ],
            'admission_basis' => [
                'required',
                'string',
                Rule::in(array_map(
                    static fn (ElectionVoterRollAdmissionBasis $basis): string => $basis->value,
                    array_merge(
                        ElectionVoterRollAdmissionBasis::admissionCases(),
                        ElectionVoterRollAdmissionBasis::holdCases(),
                    ),
                )),
            ],
            'member_id' => ['nullable', 'integer', 'min:1'],
            'legacy_identity_candidate_id' => ['nullable', 'integer', 'min:1'],
            'source_reference' => ['required', 'string', 'max:255'],
            'authority_reference' => ['required', 'string', 'max:255'],
            'contact_channel_status' => [
                'nullable',
                'string',
                Rule::in(array_map(
                    static fn (ElectionVoterContactChannelStatus $status): string => $status->value,
                    ElectionVoterContactChannelStatus::cases(),
                )),
            ],
            'unresolved_identity_label' => ['nullable', 'string', 'max:255'],
            'unresolved_identifier_reference' => ['nullable', 'string', 'max:128'],
            'exception_evidence' => ['nullable', 'string', 'max:1000'],
            'exception_authority_reference' => ['nullable', 'string', 'max:255'],
            'change_reason' => ['nullable', 'string', 'max:1000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $memberId = $this->input('member_id');
        $candidateId = $this->input('legacy_identity_candidate_id');

        $this->merge([
            'entry_status' => is_string($this->input('entry_status')) ? trim($this->input('entry_status')) : '',
            'admission_basis' => is_string($this->input('admission_basis')) ? trim($this->input('admission_basis')) : '',
            'member_id' => $memberId === '' || $memberId === null ? null : $memberId,
            'legacy_identity_candidate_id' => $candidateId === '' || $candidateId === null ? null : $candidateId,
            'source_reference' => is_string($this->input('source_reference')) ? trim($this->input('source_reference')) : '',
            'authority_reference' => is_string($this->input('authority_reference')) ? trim($this->input('authority_reference')) : '',
            'contact_channel_status' => is_string($this->input('contact_channel_status')) && trim($this->input('contact_channel_status')) !== ''
                ? trim($this->input('contact_channel_status'))
                : ElectionVoterContactChannelStatus::NotAssessed->value,
            'unresolved_identity_label' => $this->nullableTrimmed('unresolved_identity_label'),
            'unresolved_identifier_reference' => $this->nullableTrimmed('unresolved_identifier_reference'),
            'exception_evidence' => $this->nullableTrimmed('exception_evidence'),
            'exception_authority_reference' => $this->nullableTrimmed('exception_authority_reference'),
            'change_reason' => $this->nullableTrimmed('change_reason'),
        ]);
    }

    public function entryStatus(): ElectionVoterRollEntryStatus
    {
        return ElectionVoterRollEntryStatus::from((string) $this->validated('entry_status'));
    }

    public function admissionBasis(): ElectionVoterRollAdmissionBasis
    {
        return ElectionVoterRollAdmissionBasis::from((string) $this->validated('admission_basis'));
    }

    public function memberId(): ?int
    {
        $value = $this->validated('member_id');

        return is_numeric($value) ? (int) $value : null;
    }

    public function legacyIdentityCandidateId(): ?int
    {
        $value = $this->validated('legacy_identity_candidate_id');

        return is_numeric($value) ? (int) $value : null;
    }

    public function sourceReference(): string
    {
        return (string) $this->validated('source_reference');
    }

    public function authorityReference(): string
    {
        return (string) $this->validated('authority_reference');
    }

    public function contactChannelStatus(): ElectionVoterContactChannelStatus
    {
        $value = $this->validated('contact_channel_status');

        return is_string($value) && $value !== ''
            ? ElectionVoterContactChannelStatus::from($value)
            : ElectionVoterContactChannelStatus::NotAssessed;
    }

    public function unresolvedIdentityLabel(): ?string
    {
        $value = $this->validated('unresolved_identity_label');

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    public function unresolvedIdentifierReference(): ?string
    {
        $value = $this->validated('unresolved_identifier_reference');

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    public function exceptionEvidence(): ?string
    {
        $value = $this->validated('exception_evidence');

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    public function exceptionAuthorityReference(): ?string
    {
        $value = $this->validated('exception_authority_reference');

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    public function changeReason(): ?string
    {
        $value = $this->validated('change_reason');

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    private function nullableTrimmed(string $key): ?string
    {
        $value = $this->input($key);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
