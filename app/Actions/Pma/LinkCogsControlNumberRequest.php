<?php

namespace App\Actions\Pma;

use App\Models\CogsControlNumberRequest;
use App\Models\CogsControlNumberRequestLink;
use App\Models\PmaRemittanceFiling;
use App\Models\User;
use App\Support\Pma\CogsRequestLinkValidator;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class LinkCogsControlNumberRequest
{
    public function execute(
        User $actor,
        PmaRemittanceFiling $filing,
        string $requestReference,
        string $relationshipEvidenceSource,
        string $relationshipEvidenceBasis,
        ?string $externalCustodyReference,
        bool $relationshipConfirmed,
        ?string $idempotencyKey = null,
    ): LinkCogsControlNumberRequestResult {
        $validationErrors = CogsRequestLinkValidator::validate(
            requestReference: $requestReference,
            relationshipEvidenceSource: $relationshipEvidenceSource,
            relationshipEvidenceBasis: $relationshipEvidenceBasis,
            externalCustodyReference: $externalCustodyReference,
            relationshipConfirmed: $relationshipConfirmed,
            filingReportReference: $filing->report_reference,
        );

        if ($validationErrors !== []) {
            throw ValidationException::withMessages($validationErrors);
        }

        $normalizedRequestReference = CogsRequestLinkValidator::normalizeRequestReference($requestReference);
        $requestReferenceNormalized = CogsRequestLinkValidator::normalizeRequestReferenceKey($normalizedRequestReference);
        $normalizedEvidenceSource = trim($relationshipEvidenceSource);
        $normalizedEvidenceBasis = trim($relationshipEvidenceBasis);
        $normalizedExternalCustodyReference = CogsRequestLinkValidator::normalizeOptionalString($externalCustodyReference);
        $normalizedIdempotencyKey = CogsRequestLinkValidator::normalizeOptionalString($idempotencyKey);

        try {
            return DB::transaction(function () use (
                $actor,
                $filing,
                $normalizedRequestReference,
                $requestReferenceNormalized,
                $normalizedEvidenceSource,
                $normalizedEvidenceBasis,
                $normalizedExternalCustodyReference,
                $normalizedIdempotencyKey,
            ): LinkCogsControlNumberRequestResult {
                $this->acquireTransactionLocks($requestReferenceNormalized, $normalizedIdempotencyKey);

                $existingRequest = CogsControlNumberRequest::query()
                    ->where('request_reference_normalized', $requestReferenceNormalized)
                    ->first();

                if ($existingRequest !== null) {
                    $effectiveCustodyReference = $this->resolveAndAssertCanonicalCustody(
                        existingRequest: $existingRequest,
                        incomingCustodyReference: $normalizedExternalCustodyReference,
                    );
                } else {
                    $effectiveCustodyReference = $normalizedExternalCustodyReference;
                }

                $linkFingerprint = $this->computeLinkFingerprint(
                    filingId: $filing->id,
                    requestReferenceNormalized: $requestReferenceNormalized,
                    relationshipEvidenceSource: $normalizedEvidenceSource,
                    relationshipEvidenceBasis: $normalizedEvidenceBasis,
                    effectiveCustodyReference: $effectiveCustodyReference,
                );

                $existingReplay = $this->resolveExistingReplayOrConflict(
                    filing: $filing,
                    existingRequest: $existingRequest,
                    idempotencyKey: $normalizedIdempotencyKey,
                    linkFingerprint: $linkFingerprint,
                );

                if ($existingReplay !== null) {
                    $existingReplay->loadMissing('request');

                    return new LinkCogsControlNumberRequestResult($existingReplay, wasReplay: true);
                }

                $canonicalRequest = $existingRequest ?? CogsControlNumberRequest::query()->create([
                    'request_reference' => $normalizedRequestReference,
                    'request_reference_normalized' => $requestReferenceNormalized,
                    'external_custody_reference' => $effectiveCustodyReference,
                    'created_by_user_id' => $actor->id,
                ]);

                $requestLink = CogsControlNumberRequestLink::query()->create([
                    'pma_remittance_filing_id' => $filing->id,
                    'cogs_control_number_request_id' => $canonicalRequest->id,
                    'relationship_evidence_source' => $normalizedEvidenceSource,
                    'relationship_evidence_basis' => $normalizedEvidenceBasis,
                    'relationship_confirmed' => true,
                    'linked_by_user_id' => $actor->id,
                    'linked_at' => CarbonImmutable::now('UTC'),
                    'idempotency_key' => $normalizedIdempotencyKey,
                    'link_fingerprint' => $linkFingerprint,
                ]);

                $requestLink->setRelation('request', $canonicalRequest);

                return new LinkCogsControlNumberRequestResult($requestLink, wasReplay: false);
            });
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (UniqueConstraintViolationException) {
            return $this->recoverAfterUniqueConstraintConflict(
                filing: $filing,
                requestReferenceNormalized: $requestReferenceNormalized,
                normalizedEvidenceSource: $normalizedEvidenceSource,
                normalizedEvidenceBasis: $normalizedEvidenceBasis,
                normalizedExternalCustodyReference: $normalizedExternalCustodyReference,
                normalizedIdempotencyKey: $normalizedIdempotencyKey,
            );
        } catch (Throwable) {
            throw new CogsControlNumberRequestLinkPersistenceException;
        }
    }

    private function acquireTransactionLocks(
        string $requestReferenceNormalized,
        ?string $idempotencyKey,
    ): void {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $lockKeys = ['cogs_request:'.$requestReferenceNormalized];

        if ($idempotencyKey !== null) {
            $lockKeys[] = 'cogs_request_link_idem:'.$idempotencyKey;
        }

        sort($lockKeys);

        foreach ($lockKeys as $lockKey) {
            DB::statement('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [$lockKey]);
        }
    }

    private function resolveAndAssertCanonicalCustody(
        CogsControlNumberRequest $existingRequest,
        ?string $incomingCustodyReference,
    ): ?string {
        $existingCustody = $existingRequest->external_custody_reference;

        if ($incomingCustodyReference === null) {
            return $existingCustody;
        }

        $existingKey = CogsRequestLinkValidator::normalizeCustodyReferenceForComparison($existingCustody);
        $incomingKey = CogsRequestLinkValidator::normalizeCustodyReferenceForComparison($incomingCustodyReference);

        if ($existingKey === null) {
            throw ValidationException::withMessages([
                'external_custody_reference' => 'This COGS control-number request is already recorded without an external custody reference. Leave the custody reference blank to link it without altering established custody metadata.',
            ]);
        }

        if ($existingKey !== $incomingKey) {
            throw ValidationException::withMessages([
                'external_custody_reference' => 'This COGS control-number request is already recorded with a different external custody reference. Leave the custody reference blank to reuse the established reference, or verify the request identifier.',
            ]);
        }

        return $existingCustody;
    }

    private function computeLinkFingerprint(
        int $filingId,
        string $requestReferenceNormalized,
        string $relationshipEvidenceSource,
        string $relationshipEvidenceBasis,
        ?string $effectiveCustodyReference,
    ): string {
        $fingerprintPayload = [
            'pma_remittance_filing_id' => $filingId,
            'request_reference_normalized' => $requestReferenceNormalized,
            'relationship_evidence_source' => $relationshipEvidenceSource,
            'relationship_evidence_basis' => $relationshipEvidenceBasis,
            'external_custody_reference' => CogsRequestLinkValidator::normalizeCustodyReferenceForComparison($effectiveCustodyReference),
            'relationship_confirmed' => true,
        ];

        return hash('sha256', json_encode($fingerprintPayload, JSON_THROW_ON_ERROR));
    }

    private function resolveExistingReplayOrConflict(
        PmaRemittanceFiling $filing,
        ?CogsControlNumberRequest $existingRequest,
        ?string $idempotencyKey,
        string $linkFingerprint,
    ): ?CogsControlNumberRequestLink {
        if ($idempotencyKey !== null) {
            $existingByKey = CogsControlNumberRequestLink::query()
                ->with('request')
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existingByKey !== null) {
                if (
                    $existingByKey->pma_remittance_filing_id === $filing->id
                    && hash_equals($existingByKey->link_fingerprint, $linkFingerprint)
                ) {
                    return $existingByKey;
                }

                throw ValidationException::withMessages([
                    'idempotency_key' => 'This submission key has already been used for a different COGS control-number request link.',
                ]);
            }
        }

        if ($existingRequest === null) {
            return null;
        }

        $existingByPair = CogsControlNumberRequestLink::query()
            ->with('request')
            ->where('pma_remittance_filing_id', $filing->id)
            ->where('cogs_control_number_request_id', $existingRequest->id)
            ->first();

        if ($existingByPair === null) {
            return null;
        }

        if (hash_equals($existingByPair->link_fingerprint, $linkFingerprint)) {
            return $existingByPair;
        }

        throw ValidationException::withMessages([
            'request_reference' => 'This COGS control-number request reference is already linked to this filing with different evidence.',
        ]);
    }

    private function recoverAfterUniqueConstraintConflict(
        PmaRemittanceFiling $filing,
        string $requestReferenceNormalized,
        string $normalizedEvidenceSource,
        string $normalizedEvidenceBasis,
        ?string $normalizedExternalCustodyReference,
        ?string $normalizedIdempotencyKey,
    ): LinkCogsControlNumberRequestResult {
        try {
            $existingRequest = CogsControlNumberRequest::query()
                ->where('request_reference_normalized', $requestReferenceNormalized)
                ->first();

            $effectiveCustodyReference = $existingRequest !== null
                ? $this->resolveAndAssertCanonicalCustody($existingRequest, $normalizedExternalCustodyReference)
                : $normalizedExternalCustodyReference;

            $linkFingerprint = $this->computeLinkFingerprint(
                filingId: $filing->id,
                requestReferenceNormalized: $requestReferenceNormalized,
                relationshipEvidenceSource: $normalizedEvidenceSource,
                relationshipEvidenceBasis: $normalizedEvidenceBasis,
                effectiveCustodyReference: $effectiveCustodyReference,
            );

            $existing = $this->resolveExistingReplayOrConflict(
                filing: $filing,
                existingRequest: $existingRequest,
                idempotencyKey: $normalizedIdempotencyKey,
                linkFingerprint: $linkFingerprint,
            );

            if ($existing !== null) {
                $existing->loadMissing('request');

                return new LinkCogsControlNumberRequestResult($existing, wasReplay: true);
            }
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable) {
            throw new CogsControlNumberRequestLinkPersistenceException;
        }

        throw new CogsControlNumberRequestLinkPersistenceException(
            'Failed to persist COGS control-number request link due to a conflicting storage constraint.',
        );
    }
}
