<?php

namespace App\Actions\Certificates;

use App\Enums\CogsCertificateDispositionReasonCategory;
use App\Enums\CogsCertificateDispositionType;
use App\Enums\Permission;
use App\Models\CogsCertificate;
use App\Models\CogsCertificateDisposition;
use App\Models\User;
use App\Support\Pma\PmaStringNormalizer;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WithdrawCogsCertificate
{
    public function execute(
        User $actor,
        CogsCertificate $certificate,
        CogsCertificateDispositionReasonCategory $reasonCategory,
        string $dispositionReason,
        string $authorityReference,
        string $evidenceSummary,
        ?string $idempotencyKey = null,
    ): WithdrawCogsCertificateResult {
        if (! $actor->hasPermission(Permission::RecordCogsCertificateDispositions)) {
            throw new AuthorizationException('You are not authorized to withdraw COGS certificates.');
        }

        if ($reasonCategory->dispositionType() !== CogsCertificateDispositionType::Withdrawn) {
            throw ValidationException::withMessages([
                'reason_category' => 'Select a valid withdrawal reason category.',
            ]);
        }

        $normalizedReason = PmaStringNormalizer::optionalString($dispositionReason);
        $normalizedAuthorityReference = PmaStringNormalizer::optionalString($authorityReference);
        $normalizedEvidenceSummary = PmaStringNormalizer::optionalString($evidenceSummary);
        $normalizedIdempotencyKey = PmaStringNormalizer::optionalString($idempotencyKey);

        $errors = [];

        if ($normalizedReason === null) {
            $errors['disposition_reason'] = 'Provide a clear reason documenting why this certificate is being withdrawn.';
        }

        if ($normalizedAuthorityReference === null) {
            $errors['authority_reference'] = 'Provide an issuer authority reference authorizing this withdrawal.';
        }

        if ($normalizedEvidenceSummary === null) {
            $errors['evidence_summary'] = 'Document the verified supporting evidence relied upon for this withdrawal.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $requestFingerprint = hash('sha256', json_encode([
            'action' => 'withdraw',
            'cogs_certificate_id' => $certificate->id,
            'reason_category' => $reasonCategory->value,
            'disposition_reason' => $normalizedReason,
            'authority_reference' => $normalizedAuthorityReference,
            'evidence_summary' => $normalizedEvidenceSummary,
        ], JSON_THROW_ON_ERROR));

        $existingReplay = $this->resolveExistingReplayOrConflict($normalizedIdempotencyKey, $requestFingerprint);

        if ($existingReplay !== null) {
            return new WithdrawCogsCertificateResult(
                certificate: $existingReplay->certificate()->with(['release', 'disposition'])->firstOrFail(),
                disposition: $existingReplay,
                wasReplay: true,
            );
        }

        try {
            return DB::transaction(function () use (
                $actor,
                $certificate,
                $reasonCategory,
                $normalizedReason,
                $normalizedAuthorityReference,
                $normalizedEvidenceSummary,
                $normalizedIdempotencyKey,
                $requestFingerprint,
            ): WithdrawCogsCertificateResult {
                if (DB::getDriverName() === 'pgsql') {
                    DB::statement('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [
                        sprintf('cogs_certificate_member_fy:%d:%d', $certificate->member_id, $certificate->fiscal_year_id),
                    ]);
                }

                $lockedCertificate = CogsCertificate::query()
                    ->whereKey($certificate->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $replayInsideLock = $this->resolveExistingReplayOrConflict(
                    $normalizedIdempotencyKey,
                    $requestFingerprint,
                );

                if ($replayInsideLock !== null) {
                    return new WithdrawCogsCertificateResult(
                        certificate: $lockedCertificate->load(['release', 'disposition']),
                        disposition: $replayInsideLock,
                        wasReplay: true,
                    );
                }

                $existingDisposition = CogsCertificateDisposition::query()
                    ->where('cogs_certificate_id', $lockedCertificate->id)
                    ->first();

                if ($existingDisposition !== null) {
                    throw ValidationException::withMessages([
                        'disposition_reason' => sprintf(
                            'This COGS certificate already has an immutable disposition (%s) and cannot be withdrawn.',
                            $existingDisposition->disposition_type->label(),
                        ),
                    ]);
                }

                $disposition = CogsCertificateDisposition::query()->create([
                    'cogs_certificate_id' => $lockedCertificate->id,
                    'disposition_type' => CogsCertificateDispositionType::Withdrawn,
                    'replacement_certificate_id' => null,
                    'reason_category' => $reasonCategory,
                    'disposition_reason' => (string) $normalizedReason,
                    'authority_reference' => (string) $normalizedAuthorityReference,
                    'evidence_summary' => (string) $normalizedEvidenceSummary,
                    'recorded_by_user_id' => $actor->id,
                    'recorded_at' => CarbonImmutable::now('UTC'),
                    'original_artifact_sha256' => $lockedCertificate->artifact_sha256,
                    'idempotency_key' => $normalizedIdempotencyKey,
                    'request_fingerprint' => $requestFingerprint,
                ]);

                return new WithdrawCogsCertificateResult(
                    certificate: $lockedCertificate->load(['release', 'disposition']),
                    disposition: $disposition,
                    wasReplay: false,
                );
            });
        } catch (UniqueConstraintViolationException) {
            $existing = $this->resolveExistingReplayOrConflict($normalizedIdempotencyKey, $requestFingerprint);

            if ($existing !== null) {
                return new WithdrawCogsCertificateResult(
                    certificate: $existing->certificate()->with(['release', 'disposition'])->firstOrFail(),
                    disposition: $existing,
                    wasReplay: true,
                );
            }

            throw ValidationException::withMessages([
                'disposition_reason' => 'This COGS certificate already has a recorded disposition.',
            ]);
        }
    }

    private function resolveExistingReplayOrConflict(
        ?string $idempotencyKey,
        string $requestFingerprint,
    ): ?CogsCertificateDisposition {
        if ($idempotencyKey === null) {
            return null;
        }

        $existing = CogsCertificateDisposition::query()
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($existing === null) {
            return null;
        }

        if (hash_equals($existing->request_fingerprint, $requestFingerprint)) {
            return $existing;
        }

        throw ValidationException::withMessages([
            'idempotency_key' => 'This withdrawal request key was already used for a different certificate disposition.',
        ]);
    }
}
