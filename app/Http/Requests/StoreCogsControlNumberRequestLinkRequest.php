<?php

namespace App\Http\Requests;

use App\Models\CogsControlNumberRequestLink;
use App\Models\PmaRemittanceFiling;
use App\Support\Pma\CogsRequestLinkValidator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

class StoreCogsControlNumberRequestLinkRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null) {
            return false;
        }

        return Gate::forUser($user)->allows('create', CogsControlNumberRequestLink::class);
    }

    protected function prepareForValidation(): void
    {
        $relationshipConfirmed = filter_var(
            $this->input('relationship_confirmed', false),
            FILTER_VALIDATE_BOOLEAN,
        );

        $rawRequestReference = $this->input('request_reference');
        $rawEvidenceSource = $this->input('relationship_evidence_source');
        $rawEvidenceBasis = $this->input('relationship_evidence_basis');

        $this->merge([
            'request_reference' => is_string($rawRequestReference)
                ? CogsRequestLinkValidator::normalizeRequestReference($rawRequestReference)
                : $rawRequestReference,
            'relationship_evidence_source' => is_string($rawEvidenceSource)
                ? trim($rawEvidenceSource)
                : $rawEvidenceSource,
            'relationship_evidence_basis' => is_string($rawEvidenceBasis)
                ? trim($rawEvidenceBasis)
                : $rawEvidenceBasis,
            'external_custody_reference' => is_string($this->input('external_custody_reference'))
                ? CogsRequestLinkValidator::normalizeOptionalString($this->input('external_custody_reference'))
                : $this->input('external_custody_reference'),
            'relationship_confirmed' => $relationshipConfirmed,
            'idempotency_key' => is_string($this->input('idempotency_key'))
                ? CogsRequestLinkValidator::normalizeOptionalString($this->input('idempotency_key'))
                : $this->input('idempotency_key'),
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'request_reference' => ['required', 'string', 'max:128'],
            'relationship_evidence_source' => ['required', 'string', 'max:255'],
            'relationship_evidence_basis' => ['required', 'string', 'max:2000'],
            'external_custody_reference' => ['nullable', 'string', 'max:500'],
            'relationship_confirmed' => ['required', 'boolean'],
            'idempotency_key' => ['nullable', 'string', 'max:128'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'request_reference.required' => 'Enter the COGS control-number request reference.',
            'relationship_evidence_source.required' => 'Identify the authoritative source establishing this request relationship.',
            'relationship_evidence_basis.required' => 'Describe the evidence linking this COGS control-number request to the filing.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $requestReference = $this->input('request_reference');
            $evidenceSource = $this->input('relationship_evidence_source');
            $evidenceBasis = $this->input('relationship_evidence_basis');
            $externalReference = $this->input('external_custody_reference');
            $confirmed = (bool) $this->input('relationship_confirmed', false);

            $domainErrors = CogsRequestLinkValidator::validate(
                requestReference: is_string($requestReference) ? $requestReference : '',
                relationshipEvidenceSource: is_string($evidenceSource) ? $evidenceSource : '',
                relationshipEvidenceBasis: is_string($evidenceBasis) ? $evidenceBasis : '',
                externalCustodyReference: is_string($externalReference) ? $externalReference : null,
                relationshipConfirmed: $confirmed,
                filingReportReference: $this->resolveFilingReportReference(),
            );

            foreach ($domainErrors as $field => $message) {
                if (! $validator->errors()->has($field)) {
                    $validator->errors()->add($field, $message);
                }
            }
        });
    }

    public function requestReference(): string
    {
        return (string) $this->validated('request_reference');
    }

    public function relationshipEvidenceSource(): string
    {
        return (string) $this->validated('relationship_evidence_source');
    }

    public function relationshipEvidenceBasis(): string
    {
        return (string) $this->validated('relationship_evidence_basis');
    }

    public function externalCustodyReference(): ?string
    {
        $value = $this->validated('external_custody_reference');

        return is_string($value) && $value !== '' ? $value : null;
    }

    public function relationshipConfirmed(): bool
    {
        return (bool) $this->validated('relationship_confirmed');
    }

    public function idempotencyKey(): ?string
    {
        $value = $this->validated('idempotency_key');

        return is_string($value) && $value !== '' ? $value : null;
    }

    private function resolveFilingReportReference(): ?string
    {
        $filingParam = $this->route('filing');

        if ($filingParam instanceof PmaRemittanceFiling) {
            return $filingParam->report_reference;
        }

        if (! is_string($filingParam)) {
            return null;
        }

        $filingId = filter_var($filingParam, FILTER_VALIDATE_INT);

        if ($filingId === false || $filingId <= 0) {
            return null;
        }

        $reportReference = PmaRemittanceFiling::query()
            ->whereKey($filingId)
            ->value('report_reference');

        return is_string($reportReference) && $reportReference !== '' ? $reportReference : null;
    }
}
