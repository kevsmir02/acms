<?php

namespace App\Http\Requests;

use App\Enums\ReturnedControlBatchSourceFormat;
use App\Models\ReturnedControlBatch;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreReturnedControlBatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null) {
            return false;
        }

        return Gate::forUser($user)->allows('create', ReturnedControlBatch::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $maxSizeKb = max(1, (int) ceil((int) config('acms.returned_control_batches.max_size_bytes', 2 * 1024 * 1024) / 1024));

        return [
            'batch_label' => ['nullable', 'string', 'max:255'],
            'return_source' => ['required', 'string', 'max:255'],
            'return_source_reference' => ['nullable', 'string', 'max:500'],
            'source_format' => ['required', 'string', Rule::in(array_map(
                static fn (ReturnedControlBatchSourceFormat $format): string => $format->value,
                ReturnedControlBatchSourceFormat::cases(),
            ))],
            'export_file' => ['nullable', 'file', 'max:'.$maxSizeKb],
            'export_payload' => ['nullable', 'string'],
            'provenance_notes' => ['nullable', 'string', 'max:2000'],
            'idempotency_key' => ['nullable', 'string', 'max:128'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $hasFile = $this->file('export_file') instanceof UploadedFile;
            $rawPayload = $this->input('export_payload');
            $hasPayload = is_string($rawPayload) && trim($rawPayload) !== '';

            if (! $hasFile && ! $hasPayload) {
                $validator->errors()->add(
                    'export_file',
                    'Upload an approved JSON or CSV export file or paste the export payload.',
                );
            }

            if ($hasFile && $hasPayload) {
                $validator->errors()->add(
                    'export_file',
                    'Supply either an uploaded export file or pasted export text, not both.',
                );
            }
        });
    }

    public function batchLabel(): ?string
    {
        $value = $this->input('batch_label');

        return is_string($value) ? $value : null;
    }

    public function returnSource(): string
    {
        $value = $this->input('return_source');

        return is_string($value) ? $value : '';
    }

    public function returnSourceReference(): ?string
    {
        $value = $this->input('return_source_reference');

        return is_string($value) ? $value : null;
    }

    public function sourceFormat(): ReturnedControlBatchSourceFormat
    {
        $value = $this->input('source_format');

        return ReturnedControlBatchSourceFormat::from(is_string($value) ? $value : 'json');
    }

    public function uploadedExportFile(): ?UploadedFile
    {
        $file = $this->file('export_file');

        return $file instanceof UploadedFile ? $file : null;
    }

    public function rawExportContent(): string
    {
        $file = $this->uploadedExportFile();

        if ($file !== null) {
            $contents = file_get_contents($file->getRealPath());

            return is_string($contents) ? $contents : '';
        }

        $value = $this->input('export_payload');

        return is_string($value) ? $value : '';
    }

    public function sourceFilename(): ?string
    {
        $file = $this->uploadedExportFile();

        if ($file === null) {
            return null;
        }

        return basename($file->getClientOriginalName());
    }

    public function payloadErrorField(): string
    {
        return $this->uploadedExportFile() !== null ? 'export_file' : 'export_payload';
    }

    public function provenanceNotes(): ?string
    {
        $value = $this->input('provenance_notes');

        return is_string($value) ? $value : null;
    }

    public function idempotencyKey(): ?string
    {
        $value = $this->input('idempotency_key');

        return is_string($value) ? $value : null;
    }
}
