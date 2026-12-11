<?php

namespace App\Actions\Pma;

use App\Models\CogsControlNumberRequestLink;
use App\Models\PmaRemittanceFiling;
use App\Models\User;
use App\Support\Pma\CogsRequestLinkValidator;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LinkCogsControlNumberRequest
{
    public function execute(
        User $actor,
        PmaRemittanceFiling $filing,
        string $requestReference,
        string $relationshipEvidenceBasis,
        ?string $externalCustodyReference,
        bool $relationshipConfirmed,
        ?string $idempotencyKey = null,
    ): LinkCogsControlNumberRequestResult {
        $validationErrors = CogsRequestLinkValidator::validate(
            requestReference: $requestReference,
            relationshipEvidenceBasis: $relationshipEvidenceBasis,
            externalCustodyReference: $externalCustodyReference,
            relationshipConfirmed: $relationshipConfirmed,
            filingReportReference: $filing->report_reference,
        );

        if ($validationErrors !== []) {
            throw ValidationException::withMessages($validationErrors);
        }

        $normalizedRequestReference = CogsRequestLinkValidator::normalizeRequestReference($requestReference);
        $requestReferenceNormalized = CogsRequestLinkValidator::canonicalRequestReference($requestReference);
        $normalizedEvidenceBasis = trim($relationshipEvidenceBasis);
        $normalizedExternalCustodyReference = CogsRequestLinkValidator::normalizeOptionalString($externalCustodyReference);
        $normalizedIdempotencyKey = CogsRequestLinkValidator::normalizeOptionalString($idempotencyKey);

        $fingerprintPayload = [
            'pma_remittance_filing_id' => $filing->id,
            'request_reference' => $normalizedRequestReference,
            'request_reference_normalized' => $requestReferenceNormalized,
            'relationship_evidence_basis' => $normalizedEvidenceBasis,
            'external_custody_reference' => $normalizedExternalCustodyReference,
            'relationship_confirmed' => true,
        ];

        $linkFingerprint = hash('sha256', json_encode($fingerprintPayload, JSON_THROW_ON_ERROR));

        $existingReplay = $this->resolveExistingReplayOrConflict(
            filing: $filing,
            requestReferenceNormalized: $requestReferenceNormalized,
            idempotencyKey: $normalizedIdempotencyKey,
            linkFingerprint: $linkFingerprint,
        );

        if ($existingReplay !== null) {
            return new LinkCogsControlNumberRequestResult($existingReplay, wasReplay: true);
        }

        try {
            /** @var CogsControlNumberRequestLink $requestLink */
            $requestLink = DB::transaction(static function () use (
                $actor,
                $filing,
                $normalizedRequestReference,
                $requestReferenceNormalized,
                $normalizedEvidenceBasis,
                $normalizedExternalCustodyReference,
                $normalizedIdempotencyKey,
                $linkFingerprint,
            ): CogsControlNumberRequestLink {
                return CogsControlNumberRequestLink::query()->create([
                    'pma_remittance_filing_id' => $filing->id,
                    'request_reference' => $normalizedRequestReference,
                    'request_reference_normalized' => $requestReferenceNormalized,
                    'relationship_evidence_basis' => $normalizedEvidenceBasis,
                    'external_custody_reference' => $normalizedExternalCustodyReference,
                    'relationship_confirmed' => true,
                    'linked_by_user_id' => $actor->id,
                    'linked_at' => CarbonImmutable::now('UTC'),
                    'idempotency_key' => $normalizedIdempotencyKey,
                    'link_fingerprint' => $linkFingerprint,
                ]);
            });

            return new LinkCogsControlNumberRequestResult($requestLink, wasReplay: false);
        } catch (UniqueConstraintViolationException $exception) {
            $existing = $this->resolveExistingReplayOrConflict(
                filing: $filing,
                requestReferenceNormalized: $requestReferenceNormalized,
                idempotencyKey: $normalizedIdempotencyKey,
                linkFingerprint: $linkFingerprint,
            );

            if ($existing !== null) {
                return new LinkCogsControlNumberRequestResult($existing, wasReplay: true);
            }

            throw $exception;
        }
    }

    private function resolveExistingReplayOrConflict(
        PmaRemittanceFiling $filing,
        string $requestReferenceNormalized,
        ?string $idempotencyKey,
        string $linkFingerprint,
    ): ?CogsControlNumberRequestLink {
        if ($idempotencyKey !== null) {
            $existingByKey = CogsControlNumberRequestLink::query()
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

        $existingByReference = CogsControlNumberRequestLink::query()
            ->where('request_reference_normalized', $requestReferenceNormalized)
            ->first();

        if ($existingByReference === null) {
            return null;
        }

        if ($existingByReference->pma_remittance_filing_id !== $filing->id) {
            throw ValidationException::withMessages([
                'request_reference' => 'This COGS control-number request reference is already linked to another PMA remittance filing.',
            ]);
        }

        if (hash_equals($existingByReference->link_fingerprint, $linkFingerprint)) {
            return $existingByReference;
        }

        throw ValidationException::withMessages([
            'request_reference' => 'This COGS control-number request reference is already linked to this filing with different evidence.',
        ]);
    }
}
