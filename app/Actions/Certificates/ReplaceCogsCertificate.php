<?php

namespace App\Actions\Certificates;

use App\Enums\CogsCertificateDispositionReasonCategory;
use App\Enums\CogsCertificateDispositionType;
use App\Enums\Permission;
use App\Models\CogsCertificate;
use App\Models\CogsCertificateDisposition;
use App\Models\ReturnedControlNumber;
use App\Models\User;
use App\Support\Pma\PmaStringNormalizer;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

class ReplaceCogsCertificate
{
    public function __construct(
        private readonly IssueCogsCertificate $issueCertificate,
    ) {}

    public function execute(
        User $actor,
        CogsCertificate $targetCertificate,
        ReturnedControlNumber $replacementControl,
        CogsCertificateDispositionReasonCategory $reasonCategory,
        string $dispositionReason,
        string $authorityReference,
        string $evidenceSummary,
        ?string $certificateDate = null,
        bool $authorizeRelease = false,
        ?string $releaseReason = null,
        ?string $releaseAuthorityReference = null,
        ?string $idempotencyKey = null,
    ): ReplaceCogsCertificateResult {
        if (
            ! $actor->hasPermission(Permission::RecordCogsCertificateDispositions)
            || ! $actor->hasPermission(Permission::IssueCogsCertificates)
        ) {
            throw new AuthorizationException('You are not authorized to record evidenced COGS certificate replacements.');
        }

        if ($authorizeRelease && ! $actor->hasPermission(Permission::ReleaseCogsCertificates)) {
            throw new AuthorizationException('You are not authorized to release replacement COGS certificates.');
        }

        if ($reasonCategory->dispositionType() !== CogsCertificateDispositionType::Replaced) {
            throw ValidationException::withMessages([
                'reason_category' => 'Select a valid replacement correction category.',
            ]);
        }

        $normalizedReason = PmaStringNormalizer::optionalString($dispositionReason);
        $normalizedAuthorityReference = PmaStringNormalizer::optionalString($authorityReference);
        $normalizedEvidenceSummary = PmaStringNormalizer::optionalString($evidenceSummary);

        $errors = [];

        if ($normalizedReason === null) {
            $errors['disposition_reason'] = 'Provide a clear reason documenting why this replacement certificate is required.';
        }

        if ($normalizedAuthorityReference === null) {
            $errors['authority_reference'] = 'Provide an issuer authority reference authorizing this replacement disposition.';
        }

        if ($normalizedEvidenceSummary === null) {
            $errors['evidence_summary'] = 'Document the verified supporting evidence relied upon for this replacement.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $issueResult = $this->issueCertificate->execute(
            actor: $actor,
            returnedControl: $replacementControl,
            certificateDate: $certificateDate,
            authorizeRelease: $authorizeRelease,
            releaseReason: $releaseReason,
            releaseAuthorityReference: $releaseAuthorityReference,
            idempotencyKey: $idempotencyKey,
            replacement: new CogsCertificateReplacementContext(
                targetCertificate: $targetCertificate,
                reasonCategory: $reasonCategory,
                dispositionReason: (string) $normalizedReason,
                authorityReference: (string) $normalizedAuthorityReference,
                evidenceSummary: (string) $normalizedEvidenceSummary,
            ),
        );

        $original = CogsCertificate::query()
            ->with(['disposition', 'release'])
            ->findOrFail($targetCertificate->id);

        $disposition = $original->disposition;

        if (! $disposition instanceof CogsCertificateDisposition) {
            $disposition = CogsCertificateDisposition::query()
                ->where('cogs_certificate_id', $original->id)
                ->firstOrFail();
        }

        return new ReplaceCogsCertificateResult(
            originalCertificate: $original,
            replacementCertificate: $issueResult->certificate,
            disposition: $disposition,
            wasReplay: $issueResult->wasReplay,
        );
    }
}
