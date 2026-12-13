<?php

namespace App\Http\Requests;

use App\Enums\PmaFilingEvidenceMode;
use App\Enums\PmaFilingKind;
use App\Models\PmaRemittanceFiling;
use App\Support\Pma\PmaAdjustmentValidator;
use App\Support\Pma\PmaStringNormalizer;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StorePmaRemittanceFilingRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null) {
            return false;
        }

        return Gate::forUser($user)->allows('create', PmaRemittanceFiling::class);
    }

    protected function prepareForValidation(): void
    {
        $remittanceDateUnknown = filter_var(
            $this->input('remittance_date_unknown', false),
            FILTER_VALIDATE_BOOLEAN,
        );
        $filingDateUnknown = filter_var(
            $this->input('filing_date_unknown', false),
            FILTER_VALIDATE_BOOLEAN,
        );

        $rawFilingKind = PmaStringNormalizer::optionalString($this->input('filing_kind'));
        $rawAmendsFilingId = $this->input('amends_filing_id');
        $amendsFilingId = is_int($rawAmendsFilingId)
            ? $rawAmendsFilingId
            : (is_string($rawAmendsFilingId) && ctype_digit(trim($rawAmendsFilingId)) ? (int) trim($rawAmendsFilingId) : null);

        $this->merge([
            'filing_kind' => $rawFilingKind ?? PmaFilingKind::Original->value,
            'amends_filing_id' => $amendsFilingId,
            'adjustment_reason' => PmaStringNormalizer::optionalString($this->input('adjustment_reason')),
            'adjustment_authority_reference' => PmaStringNormalizer::optionalString($this->input('adjustment_authority_reference')),
            'report_reference' => is_string($this->input('report_reference'))
                ? trim($this->input('report_reference'))
                : $this->input('report_reference'),
            'remittance_date' => PmaStringNormalizer::optionalString($this->input('remittance_date')),
            'remittance_date_unknown' => $remittanceDateUnknown,
            'filing_date' => PmaStringNormalizer::optionalString($this->input('filing_date')),
            'filing_date_unknown' => $filingDateUnknown,
            'external_custody_location' => PmaStringNormalizer::optionalString($this->input('external_custody_location')),
            'external_evidence_reference' => PmaStringNormalizer::optionalString($this->input('external_evidence_reference')),
            'external_reference_attribution' => PmaStringNormalizer::optionalString($this->input('external_reference_attribution')),
            'provenance_notes' => PmaStringNormalizer::optionalString($this->input('provenance_notes')),
            'idempotency_key' => PmaStringNormalizer::optionalString($this->input('idempotency_key')),
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'filing_kind' => [
                'required',
                'string',
                Rule::in(array_map(
                    static fn (PmaFilingKind $kind): string => $kind->value,
                    PmaFilingKind::cases(),
                )),
            ],
            'amends_filing_id' => ['nullable', 'integer', 'min:1'],
            'adjustment_reason' => ['nullable', 'string', 'max:2000'],
            'adjustment_authority_reference' => ['nullable', 'string', 'max:500'],
            'report_reference' => ['required', 'string', 'max:128'],
            'evidence_mode' => [
                'required',
                'string',
                Rule::in(array_map(
                    static fn (PmaFilingEvidenceMode $mode): string => $mode->value,
                    PmaFilingEvidenceMode::cases(),
                )),
            ],
            'remittance_date_unknown' => ['required', 'boolean'],
            'remittance_date' => ['nullable', 'date_format:Y-m-d'],
            'filing_date_unknown' => ['required', 'boolean'],
            'filing_date' => ['nullable', 'date_format:Y-m-d'],
            'artifact_file' => ['required_if:evidence_mode,private_artifact', 'nullable', 'file'],
            'external_custody_location' => ['required_if:evidence_mode,external_reference', 'nullable', 'string', 'max:255'],
            'external_evidence_reference' => ['required_if:evidence_mode,external_reference', 'nullable', 'string', 'max:500'],
            'external_reference_attribution' => ['required_if:evidence_mode,external_reference', 'nullable', 'string', 'max:500'],
            'provenance_notes' => ['nullable', 'string', 'max:2000'],
            'idempotency_key' => ['nullable', 'string', 'max:128'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'report_reference.required' => 'Enter the report reference as evidenced.',
            'evidence_mode.required' => 'Select how the filing evidence is supplied.',
            'remittance_date.date_format' => 'Enter the remittance date in YYYY-MM-DD format.',
            'filing_date.date_format' => 'Enter the filing date in YYYY-MM-DD format.',
            'artifact_file.required_if' => 'Attach the filed PMA remittance report artifact (PDF, JPEG, PNG, WebP, or CSV).',
            'external_custody_location.required_if' => 'Enter the external custody location for the filed artifact.',
            'external_evidence_reference.required_if' => 'Enter the external evidence reference.',
            'external_reference_attribution.required_if' => 'Enter the attribution for the external evidence reference.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $remittanceUnknown = (bool) $this->input('remittance_date_unknown', false);
            $remittanceDate = $this->input('remittance_date');

            if ($remittanceUnknown && $remittanceDate !== null) {
                $validator->errors()->add(
                    'remittance_date',
                    'Clear the remittance date when marking the remittance date as unknown.',
                );
            }

            if (! $remittanceUnknown && $remittanceDate === null) {
                $validator->errors()->add(
                    'remittance_date',
                    'Provide an evidenced remittance date or mark the remittance date as unknown.',
                );
            }

            $filingUnknown = (bool) $this->input('filing_date_unknown', false);
            $filingDate = $this->input('filing_date');

            if ($filingUnknown && $filingDate !== null) {
                $validator->errors()->add(
                    'filing_date',
                    'Clear the filing date when marking the filing date as unknown.',
                );
            }

            if (! $filingUnknown && $filingDate === null) {
                $validator->errors()->add(
                    'filing_date',
                    'Provide an evidenced filing date or mark the filing date as unknown.',
                );
            }

            $mode = $this->input('evidence_mode');

            if ($mode === PmaFilingEvidenceMode::PrivateArtifact->value) {
                if (
                    $this->input('external_custody_location') !== null
                    || $this->input('external_evidence_reference') !== null
                    || $this->input('external_reference_attribution') !== null
                ) {
                    $validator->errors()->add(
                        'evidence_mode',
                        'Clear external custody fields when uploading a private filing artifact.',
                    );
                }
            } elseif ($mode === PmaFilingEvidenceMode::ExternalReference->value) {
                if ($this->hasFile('artifact_file')) {
                    $validator->errors()->add(
                        'artifact_file',
                        'Remove the uploaded file when recording an external custody reference.',
                    );
                }
            }

            $filingKind = $this->input('filing_kind');

            if ($filingKind === PmaFilingKind::ExternalAdjustment->value) {
                $amendsId = $this->input('amends_filing_id');
                $resolvedAmendsId = is_int($amendsId) ? $amendsId : null;
                $adjustmentErrors = PmaAdjustmentValidator::validate(
                    amendsFilingId: $resolvedAmendsId,
                    adjustmentAuthorityReference: is_string($this->input('adjustment_authority_reference'))
                        ? $this->input('adjustment_authority_reference')
                        : null,
                    adjustmentReason: is_string($this->input('adjustment_reason'))
                        ? $this->input('adjustment_reason')
                        : null,
                );

                foreach ($adjustmentErrors as $field => $message) {
                    $validator->errors()->add($field, $message);
                }
            } elseif ($filingKind === PmaFilingKind::Original->value) {
                if (
                    $this->input('amends_filing_id') !== null
                    || $this->input('adjustment_reason') !== null
                    || $this->input('adjustment_authority_reference') !== null
                ) {
                    $validator->errors()->add(
                        'filing_kind',
                        'Clear adjustment fields when recording an original filing.',
                    );
                }
            }
        });
    }

    public function filingKind(): PmaFilingKind
    {
        return PmaFilingKind::from((string) $this->validated('filing_kind'));
    }

    public function amendsFilingId(): ?int
    {
        $value = $this->validated('amends_filing_id');

        return is_int($value) ? $value : null;
    }

    public function adjustmentReason(): ?string
    {
        $value = $this->validated('adjustment_reason');

        return is_string($value) && $value !== '' ? $value : null;
    }

    public function adjustmentAuthorityReference(): ?string
    {
        $value = $this->validated('adjustment_authority_reference');

        return is_string($value) && $value !== '' ? $value : null;
    }

    public function reportReference(): string
    {
        return (string) $this->validated('report_reference');
    }

    public function evidenceMode(): PmaFilingEvidenceMode
    {
        return PmaFilingEvidenceMode::from((string) $this->validated('evidence_mode'));
    }

    public function remittanceDateUnknown(): bool
    {
        return (bool) $this->validated('remittance_date_unknown');
    }

    public function remittanceDate(): ?CarbonImmutable
    {
        $raw = $this->validated('remittance_date');

        if (! is_string($raw) || $raw === '') {
            return null;
        }

        return CarbonImmutable::createFromFormat('!Y-m-d', $raw, 'UTC');
    }

    public function filingDateUnknown(): bool
    {
        return (bool) $this->validated('filing_date_unknown');
    }

    public function filingDate(): ?CarbonImmutable
    {
        $raw = $this->validated('filing_date');

        if (! is_string($raw) || $raw === '') {
            return null;
        }

        return CarbonImmutable::createFromFormat('!Y-m-d', $raw, 'UTC');
    }

    public function artifactFile(): ?UploadedFile
    {
        $file = $this->file('artifact_file');

        return $file instanceof UploadedFile ? $file : null;
    }

    public function externalCustodyLocation(): ?string
    {
        $value = $this->validated('external_custody_location');

        return is_string($value) && $value !== '' ? $value : null;
    }

    public function externalEvidenceReference(): ?string
    {
        $value = $this->validated('external_evidence_reference');

        return is_string($value) && $value !== '' ? $value : null;
    }

    public function externalReferenceAttribution(): ?string
    {
        $value = $this->validated('external_reference_attribution');

        return is_string($value) && $value !== '' ? $value : null;
    }

    public function provenanceNotes(): ?string
    {
        $value = $this->validated('provenance_notes');

        return is_string($value) && $value !== '' ? $value : null;
    }

    public function idempotencyKey(): ?string
    {
        $value = $this->validated('idempotency_key');

        return is_string($value) && $value !== '' ? $value : null;
    }
}
