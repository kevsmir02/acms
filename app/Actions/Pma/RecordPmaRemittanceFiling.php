<?php

namespace App\Actions\Pma;

use App\Enums\PmaFilingEvidenceMode;
use App\Models\PmaRemittanceFiling;
use App\Models\User;
use App\Support\Pma\PmaRemittanceFilingArtifactStorage;
use App\Support\Pma\StoredPmaFilingArtifact;
use App\Support\Pma\ValidatedPmaFilingArtifact;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class RecordPmaRemittanceFiling
{
    public function __construct(
        private readonly PmaRemittanceFilingArtifactStorage $artifactStorage,
    ) {}

    public function execute(
        User $actor,
        string $reportReference,
        PmaFilingEvidenceMode $evidenceMode,
        ?CarbonImmutable $remittanceDate,
        bool $remittanceDateUnknown,
        ?CarbonImmutable $filingDate,
        bool $filingDateUnknown,
        ?UploadedFile $artifactFile,
        ?string $externalCustodyLocation,
        ?string $externalEvidenceReference,
        ?string $externalReferenceAttribution,
        ?string $provenanceNotes,
        ?string $idempotencyKey = null,
    ): RecordPmaRemittanceFilingResult {
        $normalizedReportReference = trim($reportReference);

        if ($normalizedReportReference === '') {
            throw ValidationException::withMessages([
                'report_reference' => 'Enter the report identifier as evidenced.',
            ]);
        }

        $this->assertValidDatePair($remittanceDate, $remittanceDateUnknown, 'remittance_date', 'remittance');
        $this->assertValidDatePair($filingDate, $filingDateUnknown, 'filing_date', 'filing');

        $normalizedNotes = $this->normalizeOptionalString($provenanceNotes);
        $normalizedIdempotencyKey = $this->normalizeOptionalString($idempotencyKey);

        $remittanceDateString = $remittanceDateUnknown ? null : $remittanceDate?->toDateString();
        $filingDateString = $filingDateUnknown ? null : $filingDate?->toDateString();

        /** @var ValidatedPmaFilingArtifact|null $validatedArtifact */
        $validatedArtifact = null;
        $normalizedCustodyLocation = null;
        $normalizedExternalReference = null;
        $normalizedAttribution = null;

        if ($evidenceMode === PmaFilingEvidenceMode::PrivateArtifact) {
            if ($artifactFile === null) {
                throw ValidationException::withMessages([
                    'artifact_file' => 'Attach the filed PMA remittance report file.',
                ]);
            }

            $validatedArtifact = $this->artifactStorage->validate($artifactFile);

            $fingerprintPayload = [
                'evidence_mode' => $evidenceMode->value,
                'report_reference' => $normalizedReportReference,
                'remittance_date' => $remittanceDateString,
                'remittance_date_unknown' => $remittanceDateUnknown,
                'filing_date' => $filingDateString,
                'filing_date_unknown' => $filingDateUnknown,
                'artifact_sha256' => $validatedArtifact->sha256,
                'artifact_mime_type' => $validatedArtifact->mimeType,
                'artifact_size_bytes' => $validatedArtifact->sizeBytes,
                'provenance_notes' => $normalizedNotes,
            ];
        } else {
            if ($artifactFile !== null) {
                throw ValidationException::withMessages([
                    'artifact_file' => 'Remove the uploaded file when recording an external custody reference.',
                ]);
            }

            $normalizedCustodyLocation = $this->normalizeOptionalString($externalCustodyLocation);
            $normalizedExternalReference = $this->normalizeOptionalString($externalEvidenceReference);
            $normalizedAttribution = $this->normalizeOptionalString($externalReferenceAttribution);

            if ($normalizedCustodyLocation === null) {
                throw ValidationException::withMessages([
                    'external_custody_location' => 'Enter the approved external custody location.',
                ]);
            }

            if ($normalizedExternalReference === null) {
                throw ValidationException::withMessages([
                    'external_evidence_reference' => 'Enter the external evidence reference.',
                ]);
            }

            if ($normalizedAttribution === null) {
                throw ValidationException::withMessages([
                    'external_reference_attribution' => 'Enter who attested or holds the external evidence reference.',
                ]);
            }

            $fingerprintPayload = [
                'evidence_mode' => $evidenceMode->value,
                'report_reference' => $normalizedReportReference,
                'remittance_date' => $remittanceDateString,
                'remittance_date_unknown' => $remittanceDateUnknown,
                'filing_date' => $filingDateString,
                'filing_date_unknown' => $filingDateUnknown,
                'external_custody_location' => $normalizedCustodyLocation,
                'external_evidence_reference' => $normalizedExternalReference,
                'external_reference_attribution' => $normalizedAttribution,
                'provenance_notes' => $normalizedNotes,
            ];
        }

        $evidenceFingerprint = hash('sha256', json_encode($fingerprintPayload, JSON_THROW_ON_ERROR));

        $existingReplay = $this->resolveExistingReplayOrConflict($normalizedIdempotencyKey, $evidenceFingerprint);

        if ($existingReplay !== null) {
            return new RecordPmaRemittanceFilingResult($existingReplay, wasReplay: true);
        }

        /** @var StoredPmaFilingArtifact|null $storedArtifact */
        $storedArtifact = null;

        try {
            if ($validatedArtifact !== null) {
                $storedArtifact = $this->artifactStorage->store($validatedArtifact);
            }

            /** @var PmaRemittanceFiling $filing */
            $filing = DB::transaction(function () use (
                $actor,
                $evidenceMode,
                $normalizedReportReference,
                $remittanceDateString,
                $remittanceDateUnknown,
                $filingDateString,
                $filingDateUnknown,
                $storedArtifact,
                $normalizedCustodyLocation,
                $normalizedExternalReference,
                $normalizedAttribution,
                $normalizedNotes,
                $normalizedIdempotencyKey,
                $evidenceFingerprint,
            ): PmaRemittanceFiling {
                return PmaRemittanceFiling::query()->create([
                    'evidence_mode' => $evidenceMode,
                    'report_reference' => $normalizedReportReference,
                    'remittance_date' => $remittanceDateString,
                    'remittance_date_unknown' => $remittanceDateUnknown,
                    'filing_date' => $filingDateString,
                    'filing_date_unknown' => $filingDateUnknown,
                    'artifact_disk' => $storedArtifact?->disk,
                    'artifact_storage_key' => $storedArtifact?->storageKey,
                    'artifact_original_filename' => $storedArtifact?->originalFilename,
                    'artifact_mime_type' => $storedArtifact?->mimeType,
                    'artifact_size_bytes' => $storedArtifact?->sizeBytes,
                    'artifact_sha256' => $storedArtifact?->sha256,
                    'external_custody_location' => $normalizedCustodyLocation,
                    'external_evidence_reference' => $normalizedExternalReference,
                    'external_reference_attribution' => $normalizedAttribution,
                    'provenance_notes' => $normalizedNotes,
                    'recorded_by_user_id' => $actor->id,
                    'recorded_at' => CarbonImmutable::now('UTC'),
                    'idempotency_key' => $normalizedIdempotencyKey,
                    'evidence_fingerprint' => $evidenceFingerprint,
                ]);
            });

            return new RecordPmaRemittanceFilingResult($filing, wasReplay: false);
        } catch (UniqueConstraintViolationException $exception) {
            if ($storedArtifact !== null) {
                $this->artifactStorage->deleteQuietly($storedArtifact);
                $storedArtifact = null;
            }

            $existing = $this->resolveExistingReplayOrConflict($normalizedIdempotencyKey, $evidenceFingerprint);

            if ($existing !== null) {
                return new RecordPmaRemittanceFilingResult($existing, wasReplay: true);
            }

            throw $exception;
        } catch (Throwable $exception) {
            if ($storedArtifact !== null) {
                $this->artifactStorage->deleteQuietly($storedArtifact);
            }

            throw $exception;
        }
    }

    private function resolveExistingReplayOrConflict(
        ?string $idempotencyKey,
        string $evidenceFingerprint,
    ): ?PmaRemittanceFiling {
        if ($idempotencyKey !== null) {
            $existingByKey = PmaRemittanceFiling::query()
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existingByKey !== null) {
                if (hash_equals($existingByKey->evidence_fingerprint, $evidenceFingerprint)) {
                    return $existingByKey;
                }

                throw ValidationException::withMessages([
                    'idempotency_key' => 'This submission key has already been used for a different filing record.',
                ]);
            }
        }

        return PmaRemittanceFiling::query()
            ->where('evidence_fingerprint', $evidenceFingerprint)
            ->first();
    }

    private function assertValidDatePair(
        ?CarbonImmutable $date,
        bool $dateUnknown,
        string $field,
        string $label,
    ): void {
        if ($dateUnknown && $date !== null) {
            throw ValidationException::withMessages([
                $field => sprintf('Clear the %s date when marking it as unknown.', $label),
            ]);
        }

        if (! $dateUnknown && $date === null) {
            throw ValidationException::withMessages([
                $field => sprintf('Provide an evidenced %s date or mark it as unknown.', $label),
            ]);
        }
    }

    private function normalizeOptionalString(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
