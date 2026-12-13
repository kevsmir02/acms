<?php

namespace App\Actions\Pma;

use App\Enums\PmaFilingEvidenceMode;
use App\Enums\PmaFilingKind;
use App\Models\PmaRemittanceFiling;
use App\Models\User;
use App\Support\Pma\PmaAdjustmentValidator;
use App\Support\Pma\PmaRemittanceFilingArtifactStorage;
use App\Support\Pma\PmaStringNormalizer;
use App\Support\Pma\StoredPmaFilingArtifact;
use App\Support\Pma\ValidatedPmaFilingArtifact;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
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
        PmaFilingKind $filingKind = PmaFilingKind::Original,
        ?int $amendsFilingId = null,
        ?string $adjustmentReason = null,
        ?string $adjustmentAuthorityReference = null,
    ): RecordPmaRemittanceFilingResult {
        $normalizedReportReference = trim($reportReference);

        if ($normalizedReportReference === '') {
            throw ValidationException::withMessages([
                'report_reference' => 'Enter the report identifier as evidenced.',
            ]);
        }

        $normalizedAdjustmentReason = PmaStringNormalizer::optionalString($adjustmentReason);
        $normalizedAdjustmentAuthority = PmaStringNormalizer::optionalString($adjustmentAuthorityReference);

        if ($filingKind === PmaFilingKind::ExternalAdjustment) {
            $adjustmentErrors = PmaAdjustmentValidator::validate(
                amendsFilingId: $amendsFilingId,
                adjustmentAuthorityReference: $normalizedAdjustmentAuthority,
                adjustmentReason: $normalizedAdjustmentReason,
            );

            if ($adjustmentErrors !== []) {
                throw ValidationException::withMessages($adjustmentErrors);
            }

            if ($amendsFilingId === null || ! PmaRemittanceFiling::query()->whereKey($amendsFilingId)->exists()) {
                throw ValidationException::withMessages([
                    'amends_filing_id' => 'The referenced parent Filed PMA remittance report could not be found.',
                ]);
            }
        } elseif ($amendsFilingId !== null || $normalizedAdjustmentReason !== null || $normalizedAdjustmentAuthority !== null) {
            throw ValidationException::withMessages([
                'filing_kind' => 'Original filings cannot include adjustment parent, reason, or authority fields.',
            ]);
        }

        $this->assertValidDatePair($remittanceDate, $remittanceDateUnknown, 'remittance_date', 'remittance');
        $this->assertValidDatePair($filingDate, $filingDateUnknown, 'filing_date', 'filing');

        $normalizedNotes = PmaStringNormalizer::optionalString($provenanceNotes);
        $normalizedIdempotencyKey = PmaStringNormalizer::optionalString($idempotencyKey);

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

            $normalizedCustodyLocation = PmaStringNormalizer::optionalString($externalCustodyLocation);
            $normalizedExternalReference = PmaStringNormalizer::optionalString($externalEvidenceReference);
            $normalizedAttribution = PmaStringNormalizer::optionalString($externalReferenceAttribution);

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

        if ($filingKind === PmaFilingKind::ExternalAdjustment) {
            $fingerprintPayload['filing_kind'] = $filingKind->value;
            $fingerprintPayload['amends_filing_id'] = $amendsFilingId;
            $fingerprintPayload['adjustment_reason'] = $normalizedAdjustmentReason;
            $fingerprintPayload['adjustment_authority_reference'] = $normalizedAdjustmentAuthority;
        }

        $evidenceFingerprint = hash('sha256', json_encode($fingerprintPayload, JSON_THROW_ON_ERROR));

        try {
            $existingReplay = $this->resolveExistingReplayOrConflict($normalizedIdempotencyKey, $evidenceFingerprint);
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable) {
            throw new PmaRemittanceFilingPersistenceException;
        }

        if ($existingReplay !== null) {
            return new RecordPmaRemittanceFilingResult($existingReplay, wasReplay: true);
        }

        /** @var StoredPmaFilingArtifact|null $stagedArtifact */
        $stagedArtifact = null;
        $committedStorageKey = null;
        $holdsLifecycleLock = false;

        try {
            if ($validatedArtifact !== null) {
                $this->artifactStorage->acquireSharedLifecycleLock();
                $holdsLifecycleLock = true;
                $stagedArtifact = $this->artifactStorage->stage($validatedArtifact);
                $committedStorageKey = $this->artifactStorage->committedStorageKey($stagedArtifact);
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
                $stagedArtifact,
                $committedStorageKey,
                $normalizedCustodyLocation,
                $normalizedExternalReference,
                $normalizedAttribution,
                $normalizedNotes,
                $normalizedIdempotencyKey,
                $evidenceFingerprint,
                $filingKind,
                $amendsFilingId,
                $normalizedAdjustmentReason,
                $normalizedAdjustmentAuthority,
            ): PmaRemittanceFiling {
                $createdFiling = PmaRemittanceFiling::query()->create([
                    'evidence_mode' => $evidenceMode,
                    'filing_kind' => $filingKind,
                    'amends_filing_id' => $filingKind === PmaFilingKind::ExternalAdjustment ? $amendsFilingId : null,
                    'adjustment_reason' => $filingKind === PmaFilingKind::ExternalAdjustment ? $normalizedAdjustmentReason : null,
                    'adjustment_authority_reference' => $filingKind === PmaFilingKind::ExternalAdjustment ? $normalizedAdjustmentAuthority : null,
                    'report_reference' => $normalizedReportReference,
                    'remittance_date' => $remittanceDateString,
                    'remittance_date_unknown' => $remittanceDateUnknown,
                    'filing_date' => $filingDateString,
                    'filing_date_unknown' => $filingDateUnknown,
                    'artifact_disk' => $stagedArtifact?->disk,
                    'artifact_storage_key' => $committedStorageKey,
                    'artifact_original_filename' => $stagedArtifact?->originalFilename,
                    'artifact_mime_type' => $stagedArtifact?->mimeType,
                    'artifact_size_bytes' => $stagedArtifact?->sizeBytes,
                    'artifact_sha256' => $stagedArtifact?->sha256,
                    'external_custody_location' => $normalizedCustodyLocation,
                    'external_evidence_reference' => $normalizedExternalReference,
                    'external_reference_attribution' => $normalizedAttribution,
                    'provenance_notes' => $normalizedNotes,
                    'recorded_by_user_id' => $actor->id,
                    'recorded_at' => CarbonImmutable::now('UTC'),
                    'idempotency_key' => $normalizedIdempotencyKey,
                    'evidence_fingerprint' => $evidenceFingerprint,
                ]);

                if ($stagedArtifact !== null && $committedStorageKey !== null) {
                    $this->artifactStorage->commitStaged($stagedArtifact, $committedStorageKey);
                }

                return $createdFiling;
            });

            return new RecordPmaRemittanceFilingResult($filing, wasReplay: false);
        } catch (ValidationException $exception) {
            $this->cleanupUncommittedArtifacts($stagedArtifact, $committedStorageKey);

            throw $exception;
        } catch (UniqueConstraintViolationException) {
            $this->cleanupUncommittedArtifacts($stagedArtifact, $committedStorageKey);

            try {
                $existing = $this->resolveExistingReplayOrConflict($normalizedIdempotencyKey, $evidenceFingerprint);
            } catch (ValidationException $exception) {
                throw $exception;
            } catch (Throwable) {
                throw new PmaRemittanceFilingPersistenceException;
            }

            if ($existing !== null) {
                return new RecordPmaRemittanceFilingResult($existing, wasReplay: true);
            }

            throw new PmaRemittanceFilingPersistenceException(
                'Failed to persist PMA remittance filing evidence due to a conflicting storage constraint.',
            );
        } catch (Throwable) {
            $this->cleanupUncommittedArtifacts($stagedArtifact, $committedStorageKey);

            throw new PmaRemittanceFilingPersistenceException;
        } finally {
            if ($holdsLifecycleLock) {
                $this->artifactStorage->releaseSharedLifecycleLock();
            }
        }
    }

    private function cleanupUncommittedArtifacts(?StoredPmaFilingArtifact $stagedArtifact, ?string $committedStorageKey): void
    {
        if ($stagedArtifact === null) {
            return;
        }

        $this->artifactStorage->deleteQuietly($stagedArtifact);

        if ($committedStorageKey === null || $committedStorageKey === $stagedArtifact->storageKey) {
            return;
        }

        try {
            $isCommittedInDatabase = PmaRemittanceFiling::query()
                ->where('artifact_storage_key', $committedStorageKey)
                ->exists();
        } catch (Throwable) {
            Log::warning('Preserved promoted PMA remittance filing artifact after ambiguous database commit outcome.');

            return;
        }

        if ($isCommittedInDatabase) {
            Log::warning('Preserved promoted PMA remittance filing artifact because the database filing record is committed.');

            return;
        }

        $this->artifactStorage->deleteKeyQuietly($stagedArtifact->disk, $committedStorageKey);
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
}
