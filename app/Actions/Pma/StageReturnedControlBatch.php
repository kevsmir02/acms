<?php

namespace App\Actions\Pma;

use App\Enums\ReturnedControlBatchSourceFormat;
use App\Enums\ReturnedControlBatchStatus;
use App\Models\ReturnedControlBatch;
use App\Models\ReturnedControlBatchRow;
use App\Models\User;
use App\Support\Pma\PmaStringNormalizer;
use App\Support\Pma\ReturnedControlBatchExportParser;
use App\Support\Pma\ReturnedControlBatchRowEvaluator;
use App\Support\Pma\ReturnedControlNumberValidator;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class StageReturnedControlBatch
{
    public function __construct(
        private readonly ReturnedControlBatchExportParser $parser,
        private readonly ReturnedControlBatchRowEvaluator $evaluator,
    ) {}

    public function execute(
        User $actor,
        ?string $batchLabel,
        string $returnSource,
        ?string $returnSourceReference,
        ReturnedControlBatchSourceFormat $sourceFormat,
        string $rawExportContent,
        ?string $sourceFilename = null,
        ?string $provenanceNotes = null,
        ?string $idempotencyKey = null,
        string $payloadErrorField = 'export_payload',
    ): StageReturnedControlBatchResult {
        $metadataErrors = $this->validateMetadata(
            returnSource: $returnSource,
            returnSourceReference: $returnSourceReference,
            sourceFilename: $sourceFilename,
            provenanceNotes: $provenanceNotes,
            idempotencyKey: $idempotencyKey,
        );

        if ($metadataErrors !== []) {
            throw ValidationException::withMessages($metadataErrors);
        }

        $parsed = $this->parser->parse(
            rawContent: $rawExportContent,
            format: $sourceFormat,
            errorField: $payloadErrorField,
        );

        $resolvedLabel = PmaStringNormalizer::optionalString($batchLabel) ?? $parsed->exportLabel;

        if ($resolvedLabel === null) {
            throw ValidationException::withMessages([
                'batch_label' => 'Enter a descriptive label for this returned control batch.',
            ]);
        }

        if (mb_strlen($resolvedLabel, 'UTF-8') > 255) {
            throw ValidationException::withMessages([
                'batch_label' => 'Batch label must not exceed 255 characters.',
            ]);
        }

        if (ReturnedControlNumberValidator::isPlaceholderValue($resolvedLabel)) {
            throw ValidationException::withMessages([
                'batch_label' => 'Enter a descriptive batch label rather than a placeholder value.',
            ]);
        }

        $normalizedSource = trim($returnSource);
        $normalizedSourceRef = PmaStringNormalizer::optionalString($returnSourceReference);
        $normalizedFilename = PmaStringNormalizer::optionalString($sourceFilename);
        $normalizedNotes = PmaStringNormalizer::optionalString($provenanceNotes);
        $normalizedIdempotencyKey = PmaStringNormalizer::optionalString($idempotencyKey);

        $submissionFingerprint = hash('sha256', json_encode([
            'batch_label' => $resolvedLabel,
            'return_source' => $normalizedSource,
            'return_source_reference' => $normalizedSourceRef,
            'source_format' => $sourceFormat->value,
            'source_sha256' => $parsed->sourceSha256,
            'provenance_notes' => $normalizedNotes,
        ], JSON_THROW_ON_ERROR));

        try {
            return DB::transaction(function () use (
                $actor,
                $resolvedLabel,
                $normalizedSource,
                $normalizedSourceRef,
                $sourceFormat,
                $normalizedFilename,
                $parsed,
                $normalizedNotes,
                $normalizedIdempotencyKey,
                $submissionFingerprint,
            ): StageReturnedControlBatchResult {
                $this->acquireTransactionLocks($submissionFingerprint, $normalizedIdempotencyKey);

                $existingReplay = $this->resolveExistingReplayOrConflict(
                    idempotencyKey: $normalizedIdempotencyKey,
                    submissionFingerprint: $submissionFingerprint,
                );

                if ($existingReplay !== null) {
                    return new StageReturnedControlBatchResult($existingReplay, wasReplay: true);
                }

                $evaluated = $this->evaluator->evaluate($parsed);

                $batch = ReturnedControlBatch::query()->create([
                    'batch_label' => $resolvedLabel,
                    'return_source' => $normalizedSource,
                    'return_source_reference' => $normalizedSourceRef,
                    'source_format' => $sourceFormat,
                    'source_filename' => $normalizedFilename,
                    'source_sha256' => $parsed->sourceSha256,
                    'source_size_bytes' => $parsed->sourceSizeBytes,
                    'batch_status' => ReturnedControlBatchStatus::Staged,
                    'tab_count' => $evaluated->tabCount,
                    'total_row_count' => $evaluated->totalRowCount,
                    'ready_for_review_count' => $evaluated->readyForReviewCount,
                    'held_count' => $evaluated->heldCount,
                    'unsupported_count' => $evaluated->unsupportedCount,
                    'multi_report_row_count' => $evaluated->multiReportRowCount,
                    'repeated_control_row_count' => $evaluated->repeatedControlRowCount,
                    'tab_summaries' => $evaluated->tabSummaries,
                    'period_summaries' => $evaluated->periodSummaries,
                    'provenance_notes' => $normalizedNotes,
                    'staged_by_user_id' => $actor->id,
                    'staged_at' => CarbonImmutable::now('UTC'),
                    'idempotency_key' => $normalizedIdempotencyKey,
                    'submission_fingerprint' => $submissionFingerprint,
                ]);

                foreach ($evaluated->rows as $rowAttributes) {
                    ReturnedControlBatchRow::query()->create([
                        ...$rowAttributes,
                        'batch_id' => $batch->id,
                    ]);
                }

                return new StageReturnedControlBatchResult($batch, wasReplay: false);
            });
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (UniqueConstraintViolationException) {
            return $this->recoverAfterUniqueConstraintConflict(
                idempotencyKey: $normalizedIdempotencyKey,
                submissionFingerprint: $submissionFingerprint,
            );
        } catch (Throwable) {
            throw new ReturnedControlBatchPersistenceException;
        }
    }

    /**
     * @return array<string, string>
     */
    private function validateMetadata(
        string $returnSource,
        ?string $returnSourceReference,
        ?string $sourceFilename,
        ?string $provenanceNotes,
        ?string $idempotencyKey,
    ): array {
        $errors = [];

        $sourceError = ReturnedControlNumberValidator::validateReturnSource($returnSource);

        if ($sourceError !== null) {
            $errors['return_source'] = $sourceError;
        }

        $sourceRefError = ReturnedControlNumberValidator::validateReturnSourceReference($returnSourceReference);

        if ($sourceRefError !== null) {
            $errors['return_source_reference'] = $sourceRefError;
        }

        $normalizedFilename = PmaStringNormalizer::optionalString($sourceFilename);

        if ($normalizedFilename !== null && mb_strlen($normalizedFilename, 'UTF-8') > 255) {
            $errors['export_file'] = 'Export filename must not exceed 255 characters.';
        }

        $normalizedNotes = PmaStringNormalizer::optionalString($provenanceNotes);

        if ($normalizedNotes !== null && mb_strlen($normalizedNotes, 'UTF-8') > 2000) {
            $errors['provenance_notes'] = 'Provenance notes must not exceed 2000 characters.';
        }

        $normalizedKey = PmaStringNormalizer::optionalString($idempotencyKey);

        if ($normalizedKey !== null && mb_strlen($normalizedKey, 'UTF-8') > 128) {
            $errors['idempotency_key'] = 'Submission key must not exceed 128 characters.';
        }

        return $errors;
    }

    private function acquireTransactionLocks(string $submissionFingerprint, ?string $idempotencyKey): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $lockKeys = ['returned_control_batch_fp:'.$submissionFingerprint];

        if ($idempotencyKey !== null) {
            $lockKeys[] = 'returned_control_batch_idem:'.$idempotencyKey;
        }

        $lockKeys = array_values(array_unique($lockKeys));
        sort($lockKeys);

        foreach ($lockKeys as $lockKey) {
            DB::statement('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [$lockKey]);
        }
    }

    private function resolveExistingReplayOrConflict(
        ?string $idempotencyKey,
        string $submissionFingerprint,
    ): ?ReturnedControlBatch {
        if ($idempotencyKey !== null) {
            $existingByKey = ReturnedControlBatch::query()
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existingByKey !== null) {
                if (hash_equals($existingByKey->submission_fingerprint, $submissionFingerprint)) {
                    return $existingByKey;
                }

                throw ValidationException::withMessages([
                    'idempotency_key' => 'This submission key has already been used for a different returned control batch.',
                ]);
            }
        }

        return ReturnedControlBatch::query()
            ->where('submission_fingerprint', $submissionFingerprint)
            ->first();
    }

    private function recoverAfterUniqueConstraintConflict(
        ?string $idempotencyKey,
        string $submissionFingerprint,
    ): StageReturnedControlBatchResult {
        try {
            $existing = $this->resolveExistingReplayOrConflict(
                idempotencyKey: $idempotencyKey,
                submissionFingerprint: $submissionFingerprint,
            );

            if ($existing !== null) {
                return new StageReturnedControlBatchResult($existing, wasReplay: true);
            }
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable) {
            throw new ReturnedControlBatchPersistenceException;
        }

        throw new ReturnedControlBatchPersistenceException(
            'Failed to stage returned control batch due to a conflicting storage constraint.',
        );
    }
}
