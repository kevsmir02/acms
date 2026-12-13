<?php

namespace App\Actions\Pma;

use App\Actions\Certificates\IssueCogsCertificate;
use App\Contracts\Pma\ReturnedControlBatchApplyHook;
use App\Enums\CogsEligibilityFindingState;
use App\Enums\Permission;
use App\Enums\PmaReturnedControlLinkageMode;
use App\Enums\ReturnedControlBatchApplyOutcome;
use App\Enums\ReturnedControlBatchApplyRunStatus;
use App\Enums\ReturnedControlBatchRowEligibility;
use App\Enums\ReturnedControlStagingStatus;
use App\Models\CogsCertificate;
use App\Models\FiscalYear;
use App\Models\Member;
use App\Models\ReturnedControlBatch;
use App\Models\ReturnedControlBatchApplyItem;
use App\Models\ReturnedControlBatchApplyRun;
use App\Models\ReturnedControlBatchRow;
use App\Models\ReturnedControlNumber;
use App\Models\User;
use App\Queries\Certificates\EvaluateCogsEligibility;
use App\Support\Certificates\CogsCertificateStorageException;
use App\Support\Pma\PmaStringNormalizer;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class ApplyReturnedControlBatchRows
{
    public function __construct(
        private readonly RecordReturnedControlNumber $recordReturnedControl,
        private readonly IssueCogsCertificate $issueCogsCertificate,
        private readonly EvaluateCogsEligibility $evaluateCogsEligibility,
        private readonly ReturnedControlBatchApplyHook $hook,
    ) {}

    /**
     * @param  list<int>  $selectedRowIds
     */
    public function execute(
        User $actor,
        ReturnedControlBatch $batch,
        array $selectedRowIds,
        ?string $idempotencyKey = null,
    ): ApplyReturnedControlBatchRowsResult {
        if (
            ! $actor->hasPermission(Permission::RecordReturnedControlNumbers)
            || ! $actor->hasPermission(Permission::IssueCogsCertificates)
        ) {
            throw new AuthorizationException('You are not authorized to apply returned control batch rows through individual issuance.');
        }

        $selectedRows = $this->resolveSelectedReadyRows($batch, $selectedRowIds);

        /** @var list<int> $orderedRowIds */
        $orderedRowIds = $selectedRows
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->values()
            ->all();

        $normalizedIdempotencyKey = PmaStringNormalizer::optionalString($idempotencyKey);

        if ($normalizedIdempotencyKey !== null && mb_strlen($normalizedIdempotencyKey, 'UTF-8') > 128) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'Submission key must not exceed 128 characters.',
            ]);
        }

        $requestFingerprint = hash('sha256', json_encode([
            'batch_id' => $batch->id,
            'selected_row_ids' => $orderedRowIds,
        ], JSON_THROW_ON_ERROR));

        [$run, $wasReplay] = $this->initializeOrReplayRun(
            actor: $actor,
            batch: $batch,
            orderedRowIds: $orderedRowIds,
            idempotencyKey: $normalizedIdempotencyKey,
            requestFingerprint: $requestFingerprint,
        );

        if ($wasReplay) {
            return new ApplyReturnedControlBatchRowsResult(
                run: $run->loadMissing(['appliedBy', 'items']),
                wasReplay: true,
            );
        }

        foreach ($selectedRows->values() as $index => $row) {
            try {
                $this->hook->beforeRow($run, $row, $index);

                $item = $this->processSingleRow($actor, $batch, $run, $row);

                $this->recordRunProgress($run, $row, $item);

                $this->hook->afterRow($run, $row, $item, $index);
            } catch (ReturnedControlBatchApplyInterruptedException $exception) {
                $run->status = ReturnedControlBatchApplyRunStatus::Interrupted;
                $run->interruption_reason = PmaStringNormalizer::optionalString($exception->getMessage())
                    ?? 'Batch apply run was interrupted before all selected rows were processed.';
                $run->finished_at = CarbonImmutable::now('UTC');
                $run->save();

                return new ApplyReturnedControlBatchRowsResult(
                    run: $run->fresh(['appliedBy', 'items']) ?? $run,
                    wasReplay: false,
                );
            }
        }

        $run->status = ReturnedControlBatchApplyRunStatus::Completed;
        $run->finished_at = CarbonImmutable::now('UTC');
        $run->save();

        return new ApplyReturnedControlBatchRowsResult(
            run: $run->fresh(['appliedBy', 'items']) ?? $run,
            wasReplay: false,
        );
    }

    /**
     * @param  list<int>  $selectedRowIds
     * @return EloquentCollection<int, ReturnedControlBatchRow>
     */
    private function resolveSelectedReadyRows(
        ReturnedControlBatch $batch,
        array $selectedRowIds,
    ): EloquentCollection {
        $uniqueIds = array_values(array_unique(array_filter(
            $selectedRowIds,
            static fn (int $id): bool => $id > 0,
        )));

        if ($uniqueIds === []) {
            throw ValidationException::withMessages([
                'selected_row_ids' => 'Select at least one Ready for review row to apply.',
            ]);
        }

        /** @var EloquentCollection<int, ReturnedControlBatchRow> $rows */
        $rows = ReturnedControlBatchRow::query()
            ->where('batch_id', $batch->id)
            ->whereIn('id', $uniqueIds)
            ->orderBy('row_sequence')
            ->orderBy('id')
            ->get();

        if ($rows->count() !== count($uniqueIds)) {
            throw ValidationException::withMessages([
                'selected_row_ids' => 'One or more selected rows do not belong to this returned control batch.',
            ]);
        }

        $nonReadyRow = $rows->first(
            static fn (ReturnedControlBatchRow $row): bool => $row->review_eligibility !== ReturnedControlBatchRowEligibility::ReadyForReview,
        );

        if ($nonReadyRow instanceof ReturnedControlBatchRow) {
            throw ValidationException::withMessages([
                'selected_row_ids' => 'Only rows marked Ready for review can be selected for batch issuance. Held and unsupported rows cannot be applied.',
            ]);
        }

        return $rows;
    }

    /**
     * @param  list<int>  $orderedRowIds
     * @return array{0: ReturnedControlBatchApplyRun, 1: bool}
     */
    private function initializeOrReplayRun(
        User $actor,
        ReturnedControlBatch $batch,
        array $orderedRowIds,
        ?string $idempotencyKey,
        string $requestFingerprint,
    ): array {
        try {
            return DB::transaction(function () use (
                $actor,
                $batch,
                $orderedRowIds,
                $idempotencyKey,
                $requestFingerprint,
            ): array {
                if ($idempotencyKey !== null && DB::getDriverName() === 'pgsql') {
                    DB::statement('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [
                        'returned_control_batch_apply_idem:'.$idempotencyKey,
                    ]);
                }

                $existing = $this->findExistingRunByIdempotencyKey($idempotencyKey, $requestFingerprint);

                if ($existing !== null) {
                    return [$existing, true];
                }

                $run = ReturnedControlBatchApplyRun::query()->create([
                    'batch_id' => $batch->id,
                    'applied_by_user_id' => $actor->id,
                    'status' => ReturnedControlBatchApplyRunStatus::Running,
                    'selected_row_ids' => $orderedRowIds,
                    'selected_row_count' => count($orderedRowIds),
                    'processed_row_count' => 0,
                    'applied_count' => 0,
                    'unchanged_count' => 0,
                    'conflicted_count' => 0,
                    'failed_count' => 0,
                    'last_processed_row_id' => null,
                    'interruption_reason' => null,
                    'started_at' => CarbonImmutable::now('UTC'),
                    'finished_at' => null,
                    'idempotency_key' => $idempotencyKey,
                    'request_fingerprint' => $requestFingerprint,
                ]);

                return [$run, false];
            });
        } catch (UniqueConstraintViolationException) {
            $existing = $this->findExistingRunByIdempotencyKey($idempotencyKey, $requestFingerprint);

            if ($existing !== null) {
                return [$existing, true];
            }

            throw ValidationException::withMessages([
                'idempotency_key' => 'This apply request key has already been used.',
            ]);
        }
    }

    private function findExistingRunByIdempotencyKey(
        ?string $idempotencyKey,
        string $requestFingerprint,
    ): ?ReturnedControlBatchApplyRun {
        if ($idempotencyKey === null) {
            return null;
        }

        $existing = ReturnedControlBatchApplyRun::query()
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($existing === null) {
            return null;
        }

        if (hash_equals($existing->request_fingerprint, $requestFingerprint)) {
            return $existing;
        }

        throw ValidationException::withMessages([
            'idempotency_key' => 'This apply request key has already been used for a different row selection.',
        ]);
    }

    private function processSingleRow(
        User $actor,
        ReturnedControlBatch $batch,
        ReturnedControlBatchApplyRun $run,
        ReturnedControlBatchRow $row,
    ): ReturnedControlBatchApplyItem {
        $controlIdempotencyKey = sprintf('rcb-apply:%d:row:%d:ctrl', $batch->id, $row->id);
        $issueIdempotencyKey = sprintf('rcb-apply:%d:row:%d:issue', $batch->id, $row->id);

        try {
            /** @var array{
             *     outcome: ReturnedControlBatchApplyOutcome,
             *     reason_code: string,
             *     outcome_message: string,
             *     returned_control_number_id: int|null,
             *     cogs_certificate_id: int|null,
             *     details: array<string, mixed>,
             * } $result */
            $result = DB::transaction(function () use (
                $actor,
                $batch,
                $row,
                $controlIdempotencyKey,
                $issueIdempotencyKey,
            ): array {
                if (DB::getDriverName() === 'pgsql') {
                    DB::statement('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [
                        'returned_control_batch_apply_row:'.$row->id,
                    ]);
                }

                $alreadyAppliedCertificate = $this->findAlreadyAppliedCertificateForRow($row, $issueIdempotencyKey);

                if ($alreadyAppliedCertificate instanceof CogsCertificate) {
                    return [
                        'outcome' => ReturnedControlBatchApplyOutcome::Unchanged,
                        'reason_code' => 'already_applied',
                        'outcome_message' => 'Row was already applied in an earlier run; existing preserved COGS certificate and PDF were left unchanged.',
                        'returned_control_number_id' => $alreadyAppliedCertificate->returned_control_number_id,
                        'cogs_certificate_id' => $alreadyAppliedCertificate->id,
                        'details' => [],
                    ];
                }

                $this->assertFreshRowPreconditions($row, $controlIdempotencyKey);

                [$filingId, $requestId, $requestLinkId] = $this->resolveRowLinkageArguments($row);

                $recordResult = $this->recordReturnedControl->execute(
                    actor: $actor,
                    controlNumberLiteral: (string) $row->control_number_literal,
                    returnSource: $batch->return_source,
                    returnSourceReference: $row->return_source_reference ?? $batch->return_source_reference,
                    memberId: $row->member_id,
                    reportedMemberName: $row->reported_member_name,
                    reportedPmaNumber: $row->reported_pma_number,
                    fiscalYearId: $row->fiscal_year_id,
                    reportedFiscalPeriod: $row->reported_fiscal_period,
                    externalReturnDate: $row->external_return_date?->toDateString(),
                    externalReturnDateUnknown: $row->external_return_date_unknown,
                    externalIssuanceDate: $row->external_issuance_date?->toDateString(),
                    externalIssuanceDateUnknown: $row->external_issuance_date_unknown,
                    remittanceLinkageMode: $row->remittance_linkage_mode,
                    pmaRemittanceFilingId: $filingId,
                    cogsControlNumberRequestId: $requestId,
                    cogsControlNumberRequestLinkId: $requestLinkId,
                    noRemittanceReason: $row->no_remittance_reason,
                    noRemittanceEvidenceSource: $row->no_remittance_evidence_source,
                    noRemittanceEvidenceBasis: $row->no_remittance_evidence_basis,
                    noRemittanceConfirmed: $row->no_remittance_confirmed,
                    provenanceNotes: $this->buildRowProvenanceNotes($batch, $row),
                    idempotencyKey: $controlIdempotencyKey,
                );

                $returnedControl = $recordResult->returnedControl;

                if (
                    $returnedControl->staging_status !== ReturnedControlStagingStatus::StagedForReview
                    || $returnedControl->hold_reasons !== []
                ) {
                    throw new ReturnedControlBatchRowConflictException(
                        reasonCode: 'returned_control_held',
                        message: sprintf(
                            'Fresh returned control checks placed %s on hold (%s). No control or certificate was committed.',
                            $returnedControl->control_number_literal,
                            implode(', ', $returnedControl->hold_reasons),
                        ),
                        details: [
                            'hold_reasons' => $returnedControl->hold_reasons,
                            'conflicting_returned_control_ids' => $returnedControl->match_diagnostics['conflicting_returned_control_ids'] ?? [],
                        ],
                    );
                }

                $issueResult = $this->issueCogsCertificate->execute(
                    actor: $actor,
                    returnedControl: $returnedControl,
                    certificateDate: null,
                    authorizeRelease: false,
                    releaseReason: null,
                    releaseAuthorityReference: null,
                    idempotencyKey: $issueIdempotencyKey,
                );

                if ($issueResult->wasReplay) {
                    return [
                        'outcome' => ReturnedControlBatchApplyOutcome::Unchanged,
                        'reason_code' => 'already_applied',
                        'outcome_message' => 'Row was already applied in an earlier run; existing preserved COGS certificate and PDF were left unchanged.',
                        'returned_control_number_id' => $returnedControl->id,
                        'cogs_certificate_id' => $issueResult->certificate->id,
                        'details' => [],
                    ];
                }

                return [
                    'outcome' => ReturnedControlBatchApplyOutcome::Applied,
                    'reason_code' => 'issued',
                    'outcome_message' => 'Assigned control number and preserved verified COGS synthetic specimen (awaiting separate release authorization).',
                    'returned_control_number_id' => $returnedControl->id,
                    'cogs_certificate_id' => $issueResult->certificate->id,
                    'details' => [
                        'artifact_sha256' => $issueResult->certificate->artifact_sha256,
                        'certificate_date' => $issueResult->certificate->certificate_date->toDateString(),
                    ],
                ];
            });
        } catch (ReturnedControlBatchRowConflictException $conflict) {
            $result = [
                'outcome' => ReturnedControlBatchApplyOutcome::Conflicted,
                'reason_code' => $conflict->reasonCode,
                'outcome_message' => $conflict->getMessage(),
                'returned_control_number_id' => null,
                'cogs_certificate_id' => null,
                'details' => $conflict->details,
            ];
        } catch (ValidationException $validationException) {
            $result = $this->classifyValidationException($row, $validationException);
        } catch (CogsCertificateStorageException) {
            $result = [
                'outcome' => ReturnedControlBatchApplyOutcome::Failed,
                'reason_code' => 'artifact_storage_failed',
                'outcome_message' => 'Unable to prepare and verify the private certificate PDF in storage. Row rolled back with zero orphan artifacts.',
                'returned_control_number_id' => null,
                'cogs_certificate_id' => null,
                'details' => [],
            ];
        } catch (ReturnedControlNumberPersistenceException) {
            $result = [
                'outcome' => ReturnedControlBatchApplyOutcome::Failed,
                'reason_code' => 'control_persistence_failed',
                'outcome_message' => 'Unable to persist returned control assignment in PostgreSQL. Row rolled back cleanly.',
                'returned_control_number_id' => null,
                'cogs_certificate_id' => null,
                'details' => [],
            ];
        } catch (ReturnedControlBatchApplyInterruptedException $interrupted) {
            throw $interrupted;
        } catch (Throwable $exception) {
            Log::error('Unexpected failure while applying returned control batch row.', [
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
                'batch_id' => $batch->id,
                'batch_row_id' => $row->id,
            ]);

            $result = [
                'outcome' => ReturnedControlBatchApplyOutcome::Failed,
                'reason_code' => 'row_execution_failed',
                'outcome_message' => 'Unexpected failure occurred while applying this row. Row rolled back with no certificate issued.',
                'returned_control_number_id' => null,
                'cogs_certificate_id' => null,
                'details' => [],
            ];
        }

        return ReturnedControlBatchApplyItem::query()->create([
            'apply_run_id' => $run->id,
            'batch_id' => $batch->id,
            'batch_row_id' => $row->id,
            'outcome' => $result['outcome'],
            'reason_code' => $result['reason_code'],
            'outcome_message' => $result['outcome_message'],
            'returned_control_number_id' => $result['returned_control_number_id'],
            'cogs_certificate_id' => $result['cogs_certificate_id'],
            'details' => $result['details'],
            'processed_at' => CarbonImmutable::now('UTC'),
        ]);
    }

    private function findAlreadyAppliedCertificateForRow(
        ReturnedControlBatchRow $row,
        string $issueIdempotencyKey,
    ): ?CogsCertificate {
        $priorAppliedItem = ReturnedControlBatchApplyItem::query()
            ->where('batch_row_id', $row->id)
            ->whereIn('outcome', [
                ReturnedControlBatchApplyOutcome::Applied->value,
                ReturnedControlBatchApplyOutcome::Unchanged->value,
            ])
            ->whereNotNull('cogs_certificate_id')
            ->orderByDesc('id')
            ->first();

        if ($priorAppliedItem instanceof ReturnedControlBatchApplyItem && $priorAppliedItem->cogs_certificate_id !== null) {
            $existing = CogsCertificate::query()->find($priorAppliedItem->cogs_certificate_id);

            if ($existing instanceof CogsCertificate) {
                return $existing;
            }
        }

        return CogsCertificate::query()
            ->where('idempotency_key', $issueIdempotencyKey)
            ->first();
    }

    private function assertFreshRowPreconditions(
        ReturnedControlBatchRow $row,
        string $controlIdempotencyKey,
    ): void {
        $member = $row->member_id !== null ? Member::query()->find($row->member_id) : null;
        $fiscalYear = $row->fiscal_year_id !== null ? FiscalYear::query()->find($row->fiscal_year_id) : null;

        if (! $member instanceof Member || ! $fiscalYear instanceof FiscalYear) {
            throw new ReturnedControlBatchRowConflictException(
                reasonCode: 'member_or_fiscal_year_missing',
                message: 'Canonical Member or Fiscal Year referenced by this staged row no longer exists.',
            );
        }

        if ($row->control_number_normalized !== null) {
            $existingCertByControl = CogsCertificate::query()
                ->where('control_number_normalized', $row->control_number_normalized)
                ->first();

            if ($existingCertByControl instanceof CogsCertificate) {
                throw new ReturnedControlBatchRowConflictException(
                    reasonCode: 'control_number_already_issued',
                    message: sprintf(
                        'Control number %s has already been issued on COGS certificate #%d.',
                        $row->control_number_literal ?? $row->control_number_normalized,
                        $existingCertByControl->id,
                    ),
                    details: [
                        'conflicting_cogs_certificate_id' => $existingCertByControl->id,
                    ],
                );
            }
        }

        $existingCertByMemberFy = CogsCertificate::query()
            ->where('member_id', $member->id)
            ->where('fiscal_year_id', $fiscalYear->id)
            ->first();

        if ($existingCertByMemberFy instanceof CogsCertificate) {
            throw new ReturnedControlBatchRowConflictException(
                reasonCode: 'member_fiscal_year_already_issued',
                message: sprintf(
                    'A COGS certificate (#%d) has already been issued to %s for %s.',
                    $existingCertByMemberFy->id,
                    $member->fullName(),
                    $fiscalYear->label,
                ),
                details: [
                    'conflicting_cogs_certificate_id' => $existingCertByMemberFy->id,
                ],
            );
        }

        if ($row->control_number_normalized !== null) {
            $existingControl = ReturnedControlNumber::query()
                ->where('staging_status', '!=', ReturnedControlStagingStatus::Retired->value)
                ->where('control_number_normalized', $row->control_number_normalized)
                ->where(static function ($query) use ($controlIdempotencyKey): void {
                    $query->whereNull('idempotency_key')
                        ->orWhere('idempotency_key', '<>', $controlIdempotencyKey);
                })
                ->first();

            if ($existingControl instanceof ReturnedControlNumber) {
                throw new ReturnedControlBatchRowConflictException(
                    reasonCode: 'control_number_conflict',
                    message: sprintf(
                        'Control number %s already exists as returned control #%d.',
                        $row->control_number_literal ?? $row->control_number_normalized,
                        $existingControl->id,
                    ),
                    details: [
                        'conflicting_returned_control_id' => $existingControl->id,
                    ],
                );
            }
        }

        $evaluation = $this->evaluateCogsEligibility->evaluate($member, $fiscalYear, CarbonImmutable::now('UTC'));

        if (! $evaluation->isEligible()) {
            $blockingCodes = [];
            $blockingLabels = [];

            foreach ($evaluation->orderedFindings() as $finding) {
                if ($finding->state !== CogsEligibilityFindingState::Satisfied) {
                    $blockingCodes[] = $finding->code->value;
                    $blockingLabels[] = sprintf('%s (%s)', $finding->code->label(), $finding->state->label());
                }
            }

            throw new ReturnedControlBatchRowConflictException(
                reasonCode: 'eligibility_blocked',
                message: sprintf(
                    'Fresh COGS eligibility check blocked issuance for %s (%s): %s.',
                    $member->fullName(),
                    $fiscalYear->label,
                    implode(', ', $blockingLabels),
                ),
                details: [
                    'blocking_checks' => $blockingCodes,
                    'overall_status' => $evaluation->overallStatus->value,
                ],
            );
        }
    }

    /**
     * @return array{0: int|null, 1: int|null, 2: int|null}
     */
    private function resolveRowLinkageArguments(ReturnedControlBatchRow $row): array
    {
        if ($row->remittance_linkage_mode === PmaReturnedControlLinkageMode::EvidencedNoRemittance) {
            return [
                null,
                $row->matched_request_ids[0] ?? null,
                null,
            ];
        }

        if ($row->matched_request_link_ids !== []) {
            return [
                null,
                null,
                $row->matched_request_link_ids[0],
            ];
        }

        return [
            $row->matched_filing_ids[0] ?? null,
            $row->matched_request_ids[0] ?? null,
            null,
        ];
    }

    private function buildRowProvenanceNotes(
        ReturnedControlBatch $batch,
        ReturnedControlBatchRow $row,
    ): string {
        $parts = [
            sprintf(
                'Applied from staged batch #%d (%s · %s Row #%d)',
                $batch->id,
                $batch->batch_label,
                $row->source_tab,
                $row->source_row_number,
            ),
        ];

        if ($row->is_multi_report_reference && $row->reported_filing_references !== []) {
            $parts[] = 'Reported filings: '.implode(', ', $row->reported_filing_references);
        }

        if ($row->provenance_notes !== null && trim($row->provenance_notes) !== '') {
            $parts[] = trim($row->provenance_notes);
        }

        return mb_substr(implode(' | ', $parts), 0, 2000, 'UTF-8');
    }

    /**
     * @return array{
     *     outcome: ReturnedControlBatchApplyOutcome,
     *     reason_code: string,
     *     outcome_message: string,
     *     returned_control_number_id: int|null,
     *     cogs_certificate_id: int|null,
     *     details: array<string, mixed>,
     * }
     */
    private function classifyValidationException(
        ReturnedControlBatchRow $row,
        ValidationException $exception,
    ): array {
        $errors = $exception->errors();
        $messages = [];

        foreach ($errors as $fieldMessages) {
            foreach ($fieldMessages as $msg) {
                $messages[] = $msg;
            }
        }

        $firstMessage = $messages[0] ?? 'Row validation failed during fresh issuance checks.';

        if (str_contains($firstMessage, 'Unable to prepare and verify the private certificate PDF in storage')) {
            return [
                'outcome' => ReturnedControlBatchApplyOutcome::Failed,
                'reason_code' => 'artifact_storage_failed',
                'outcome_message' => $firstMessage,
                'returned_control_number_id' => null,
                'cogs_certificate_id' => null,
                'details' => [],
            ];
        }

        $details = [];
        $reasonCode = 'issuance_conflict';

        if ($row->control_number_normalized !== null) {
            $existingCertByControl = CogsCertificate::query()
                ->where('control_number_normalized', $row->control_number_normalized)
                ->first();

            if ($existingCertByControl instanceof CogsCertificate) {
                $reasonCode = 'control_number_already_issued';
                $details['conflicting_cogs_certificate_id'] = $existingCertByControl->id;
            }
        }

        if ($reasonCode === 'issuance_conflict' && $row->member_id !== null && $row->fiscal_year_id !== null) {
            $existingCertByMemberFy = CogsCertificate::query()
                ->where('member_id', $row->member_id)
                ->where('fiscal_year_id', $row->fiscal_year_id)
                ->first();

            if ($existingCertByMemberFy instanceof CogsCertificate) {
                $reasonCode = 'member_fiscal_year_already_issued';
                $details['conflicting_cogs_certificate_id'] = $existingCertByMemberFy->id;
            }
        }

        if ($reasonCode === 'issuance_conflict') {
            if (
                isset($errors['pma_remittance_filing_id'])
                || isset($errors['cogs_control_number_request_id'])
                || isset($errors['cogs_control_number_request_link_id'])
            ) {
                $reasonCode = 'remittance_linkage_conflict';
            } elseif (
                str_contains($firstMessage, 'not cleared for COGS issuance')
                || str_contains($firstMessage, 'Live COGS eligibility')
                || str_contains($firstMessage, 'Verified PRC licence')
            ) {
                $reasonCode = 'eligibility_blocked';
            } elseif (str_contains($firstMessage, 'changed while preparing the certificate PDF')) {
                $reasonCode = 'concurrent_issuance_conflict';
            }
        }

        return [
            'outcome' => ReturnedControlBatchApplyOutcome::Conflicted,
            'reason_code' => $reasonCode,
            'outcome_message' => $firstMessage,
            'returned_control_number_id' => null,
            'cogs_certificate_id' => null,
            'details' => $details,
        ];
    }

    private function recordRunProgress(
        ReturnedControlBatchApplyRun $run,
        ReturnedControlBatchRow $row,
        ReturnedControlBatchApplyItem $item,
    ): void {
        $run->processed_row_count++;
        $run->last_processed_row_id = $row->id;

        match ($item->outcome) {
            ReturnedControlBatchApplyOutcome::Applied => $run->applied_count++,
            ReturnedControlBatchApplyOutcome::Unchanged => $run->unchanged_count++,
            ReturnedControlBatchApplyOutcome::Conflicted => $run->conflicted_count++,
            ReturnedControlBatchApplyOutcome::Failed => $run->failed_count++,
        };

        $run->save();
    }
}
