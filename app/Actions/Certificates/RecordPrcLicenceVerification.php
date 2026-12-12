<?php

namespace App\Actions\Certificates;

use App\Enums\PrcLicenceVerificationStatus;
use App\Models\Member;
use App\Models\PrcLicenceVerification;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecordPrcLicenceVerification
{
    public function execute(
        User $actor,
        Member $member,
        PrcLicenceVerificationStatus $status,
        ?string $verifiedExpiryDate,
        ?string $verifiedPrcNumber,
        string $evidenceSource,
        string $externalEvidenceReference,
        ?string $verificationNotes = null,
        ?string $idempotencyKey = null,
    ): RecordPrcLicenceVerificationResult {
        $normalizedSource = trim($evidenceSource);
        $normalizedReference = trim($externalEvidenceReference);
        $normalizedPrcNumber = $this->normalizeOptional($verifiedPrcNumber);
        $normalizedNotes = $this->normalizeOptional($verificationNotes);
        $normalizedIdempotencyKey = $this->normalizeOptional($idempotencyKey);
        $normalizedExpiry = $this->normalizeOptional($verifiedExpiryDate);

        if ($normalizedSource === '') {
            throw ValidationException::withMessages([
                'evidence_source' => 'Enter the external PRC verification source.',
            ]);
        }

        if ($normalizedReference === '') {
            throw ValidationException::withMessages([
                'external_evidence_reference' => 'Enter the external PRC evidence reference.',
            ]);
        }

        if ($status === PrcLicenceVerificationStatus::Verified && $normalizedExpiry === null) {
            throw ValidationException::withMessages([
                'verified_expiry_date' => 'A verified PRC expiry date is required when recording a verified decision.',
            ]);
        }

        if ($normalizedExpiry !== null) {
            $parsed = CarbonImmutable::createFromFormat('!Y-m-d', $normalizedExpiry, 'UTC');

            if ($parsed === null || $parsed->format('Y-m-d') !== $normalizedExpiry) {
                throw ValidationException::withMessages([
                    'verified_expiry_date' => 'Enter a valid PRC expiry date in YYYY-MM-DD format.',
                ]);
            }
        }

        try {
            return DB::transaction(function () use (
                $actor,
                $member,
                $status,
                $normalizedExpiry,
                $normalizedPrcNumber,
                $normalizedSource,
                $normalizedReference,
                $normalizedNotes,
                $normalizedIdempotencyKey,
            ): RecordPrcLicenceVerificationResult {
                Member::query()
                    ->whereKey($member->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($normalizedIdempotencyKey !== null) {
                    $existing = PrcLicenceVerification::query()
                        ->where('idempotency_key', $normalizedIdempotencyKey)
                        ->first();

                    if ($existing !== null) {
                        if ($this->matchesPayload(
                            $existing,
                            $member,
                            $status,
                            $normalizedExpiry,
                            $normalizedPrcNumber,
                            $normalizedSource,
                            $normalizedReference,
                            $normalizedNotes,
                        )) {
                            $existing->loadMissing('verifiedBy:id,email');

                            return new RecordPrcLicenceVerificationResult($existing, wasReplay: true);
                        }

                        throw ValidationException::withMessages([
                            'idempotency_key' => 'This submission key was already used for a different PRC verification decision.',
                        ]);
                    }
                }

                $verification = PrcLicenceVerification::query()->create([
                    'member_id' => $member->id,
                    'verification_status' => $status,
                    'verified_prc_number' => $normalizedPrcNumber,
                    'verified_expiry_date' => $normalizedExpiry,
                    'evidence_source' => $normalizedSource,
                    'external_evidence_reference' => $normalizedReference,
                    'verification_notes' => $normalizedNotes,
                    'verified_by_user_id' => $actor->id,
                    'verified_at' => CarbonImmutable::now('UTC'),
                    'idempotency_key' => $normalizedIdempotencyKey,
                ]);

                $verification->loadMissing('verifiedBy:id,email');

                return new RecordPrcLicenceVerificationResult($verification, wasReplay: false);
            });
        } catch (QueryException $exception) {
            if ($normalizedIdempotencyKey !== null && $this->isUniqueConstraintViolation($exception)) {
                $existing = PrcLicenceVerification::query()
                    ->with('verifiedBy:id,email')
                    ->where('idempotency_key', $normalizedIdempotencyKey)
                    ->first();

                if (
                    $existing !== null
                    && $this->matchesPayload(
                        $existing,
                        $member,
                        $status,
                        $normalizedExpiry,
                        $normalizedPrcNumber,
                        $normalizedSource,
                        $normalizedReference,
                        $normalizedNotes,
                    )
                ) {
                    return new RecordPrcLicenceVerificationResult($existing, wasReplay: true);
                }

                throw ValidationException::withMessages([
                    'idempotency_key' => 'This submission key was already used for a different PRC verification decision.',
                ]);
            }

            throw $exception;
        }
    }

    private function matchesPayload(
        PrcLicenceVerification $existing,
        Member $member,
        PrcLicenceVerificationStatus $status,
        ?string $verifiedExpiryDate,
        ?string $verifiedPrcNumber,
        string $evidenceSource,
        string $externalEvidenceReference,
        ?string $verificationNotes,
    ): bool {
        return $existing->member_id === $member->id
            && $existing->verification_status === $status
            && $existing->verified_expiry_date?->toDateString() === $verifiedExpiryDate
            && $existing->verified_prc_number === $verifiedPrcNumber
            && $existing->evidence_source === $evidenceSource
            && $existing->external_evidence_reference === $externalEvidenceReference
            && $existing->verification_notes === $verificationNotes;
    }

    private function normalizeOptional(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function isUniqueConstraintViolation(QueryException $exception): bool
    {
        return $exception->getCode() === '23505';
    }
}
