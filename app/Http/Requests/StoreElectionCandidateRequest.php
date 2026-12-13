<?php

namespace App\Http\Requests;

use App\Enums\Permission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Validator;

class StoreElectionCandidateRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && $user->hasPermission(Permission::ManageElectionSetup);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'election_position_id' => ['required', 'integer', 'min:1'],
            'member_id' => ['nullable', 'integer', 'min:1'],
            'display_name' => ['nullable', 'string', 'max:180'],
            'candidate_code' => ['nullable', 'string', 'max:64'],
            'biography' => ['nullable', 'string', 'max:2000'],
            'photo' => ['nullable', 'file', 'max:5120', 'mimes:jpg,jpeg,png,webp'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'approval_source' => ['required', 'string', 'max:255'],
            'approval_reference' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'election_position_id.required' => 'Select the approved position for this candidate.',
            'approval_source.required' => 'Enter the source certifying this candidate on the approved slate.',
            'approval_reference.required' => 'Enter the approval reference for this candidate.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            foreach (['approval_source', 'approval_reference'] as $field) {
                $value = $this->input($field);

                if (is_string($value) && trim($value) === '') {
                    $validator->errors()->add($field, 'This field cannot be blank.');
                }
            }

            $memberId = $this->memberId();
            $displayName = $this->displayName();

            if ($memberId === null && $displayName === null) {
                $validator->errors()->add('display_name', 'Enter the approved candidate display name or link a member record.');
            }
        });
    }

    public function positionId(): int
    {
        return (int) $this->integer('election_position_id');
    }

    public function memberId(): ?int
    {
        $raw = $this->input('member_id');

        if ($raw === null || $raw === '') {
            return null;
        }

        $parsed = filter_var($raw, FILTER_VALIDATE_INT);

        return $parsed !== false && $parsed > 0 ? $parsed : null;
    }

    public function displayName(): ?string
    {
        $raw = $this->input('display_name');

        if (! is_string($raw) || trim($raw) === '') {
            return null;
        }

        return trim($raw);
    }

    public function candidateCode(): ?string
    {
        $raw = $this->input('candidate_code');

        if (! is_string($raw) || trim($raw) === '') {
            return null;
        }

        return trim($raw);
    }

    public function sortOrder(): int
    {
        $raw = $this->input('sort_order');

        if ($raw === null || $raw === '') {
            return 0;
        }

        return (int) $this->integer('sort_order');
    }

    public function approvalSource(): string
    {
        return trim((string) $this->string('approval_source'));
    }

    public function approvalReference(): string
    {
        return trim((string) $this->string('approval_reference'));
    }

    public function biography(): ?string
    {
        $raw = $this->input('biography');

        if (! is_string($raw) || trim($raw) === '') {
            return null;
        }

        return trim($raw);
    }

    public function photoFile(): ?UploadedFile
    {
        $file = $this->file('photo');

        return $file instanceof UploadedFile ? $file : null;
    }
}
