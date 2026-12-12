<?php

namespace App\Actions\Certificates;

use App\Enums\CogsCertificateReleaseStatus;
use App\Enums\CogsSpecimenMode;
use App\Enums\Permission;
use App\Enums\ReturnedControlStagingStatus;
use App\Models\CogsCertificate;
use App\Models\CogsCertificateRelease;
use App\Models\FiscalYear;
use App\Models\Member;
use App\Models\PrcLicenceVerification;
use App\Models\ReturnedControlNumber;
use App\Models\User;
use App\Queries\Certificates\EvaluateCogsEligibility;
use App\Support\Certificates\CogsCertificateArtifactStorage;
use App\Support\Certificates\CogsCertificateStorageException;
use App\Support\Certificates\CogsEligibilityBasisSnapshotBuilder;
use App\Support\Certificates\CogsEligibilityEvaluation;
use App\Support\Certificates\CogsRenderedInputs;
use App\Support\Certificates\StoredCogsCertificateArtifact;
use App\Support\Certificates\SyntheticCogsPdfGenerator;
use App\Support\Finance\ManilaReportMonth;
use App\Support\Pma\PmaStringNormalizer;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class IssueCogsCertificate
{
    public function __construct(
        private readonly EvaluateCogsEligibility $evaluator,
        private readonly SyntheticCogsPdfGenerator $pdfGenerator,
        private readonly CogsCertificateArtifactStorage $artifactStorage,
    ) {}

    public function execute(
        User $actor,
        ReturnedControlNumber $returnedControl,
        ?string $certificateDate = null,
        bool $authorizeRelease = false,
        ?string $releaseReason = null,
        ?string $releaseAuthorityReference = null,
        ?string $idempotencyKey = null,
    ): IssueCogsCertificateResult {
        if (! $actor->hasPermission(Permission::IssueCogsCertificates)) {
            throw new AuthorizationException('You are not authorized to issue COGS certificates.');
        }

        if ($authorizeRelease && ! $actor->hasPermission(Permission::ReleaseCogsCertificates)) {
            throw new AuthorizationException('You are not authorized to release COGS certificates.');
        }

        $normalizedReleaseReason = $authorizeRelease
            ? PmaStringNormalizer::optionalString($releaseReason)
            : null;
        $normalizedReleaseAuthorityReference = $authorizeRelease
            ? PmaStringNormalizer::optionalString($releaseAuthorityReference)
            : null;

        if ($authorizeRelease && $normalizedReleaseReason === null) {
            throw ValidationException::withMessages([
                'release_reason' => 'Provide an explicit release authorization reason when releasing alongside issuance.',
            ]);
        }

        $normalizedIdempotencyKey = PmaStringNormalizer::optionalString($idempotencyKey);

        $controlRecord = ReturnedControlNumber::query()
            ->with(['member.classification:id,name', 'fiscalYear', 'cogsCertificate.release'])
            ->findOrFail($returnedControl->id);

        $resolvedCertificateDate = $this->resolveCertificateDate($controlRecord, $certificateDate);

        $requestFingerprint = hash('sha256', json_encode([
            'returned_control_number_id' => $controlRecord->id,
            'member_id' => $controlRecord->member_id,
            'fiscal_year_id' => $controlRecord->fiscal_year_id,
            'certificate_date' => $resolvedCertificateDate,
            'authorize_release' => $authorizeRelease,
        ], JSON_THROW_ON_ERROR));

        $existingReplay = $this->resolveExistingReplayOrConflict($normalizedIdempotencyKey, $requestFingerprint);

        if ($existingReplay !== null) {
            return new IssueCogsCertificateResult(
                certificate: $existingReplay->loadMissing('release'),
                wasReplay: true,
            );
        }

        $this->assertControlAssignable($controlRecord);

        $member = $controlRecord->member;
        $fiscalYear = $controlRecord->fiscalYear;

        if (! $member instanceof Member || ! $fiscalYear instanceof FiscalYear) {
            throw ValidationException::withMessages([
                'returned_control_number_id' => 'Returned control number must resolve to a canonical Member and Fiscal Year before issuance.',
            ]);
        }

        $this->assertFiscalYearExpiresMay31($fiscalYear);

        $initialEvaluation = $this->evaluator->evaluate($member, $fiscalYear, CarbonImmutable::now('UTC'));
        $this->assertEligibleForIssuance($initialEvaluation);

        $latestPrc = $initialEvaluation->latestPrcVerification;

        if (! $latestPrc instanceof PrcLicenceVerification) {
            throw ValidationException::withMessages([
                'returned_control_number_id' => 'Verified PRC licence evidence is required before issuing a COGS certificate.',
            ]);
        }

        $initialInputs = CogsRenderedInputs::fromRecords(
            member: $member,
            fiscalYear: $fiscalYear,
            returnedControl: $controlRecord,
            prcVerification: $latestPrc,
            certificateDate: $resolvedCertificateDate,
        );
        $initialInputsDigest = $initialInputs->digest();
        $pdfBytes = $this->pdfGenerator->render($initialInputs);
        $filename = $this->buildArtifactFilename($controlRecord, $fiscalYear);

        /** @var StoredCogsCertificateArtifact|null $stagedArtifact */
        $stagedArtifact = null;
        $committedStorageKey = null;
        $holdsLifecycleLock = false;

        try {
            $this->artifactStorage->acquireSharedLifecycleLock();
            $holdsLifecycleLock = true;
            $stagedArtifact = $this->artifactStorage->stagePdf($pdfBytes, $filename);
            $committedStorageKey = $this->artifactStorage->committedStorageKey($stagedArtifact);

            /** @var array{certificate: CogsCertificate, wasReplay: bool} $outcome */
            $outcome = DB::transaction(function () use (
                $actor,
                $controlRecord,
                $member,
                $fiscalYear,
                $resolvedCertificateDate,
                $authorizeRelease,
                $normalizedReleaseReason,
                $normalizedReleaseAuthorityReference,
                $normalizedIdempotencyKey,
                $requestFingerprint,
                $initialInputs,
                $initialInputsDigest,
                $stagedArtifact,
                $committedStorageKey,
            ): array {
                $this->acquireIssuanceLocks(
                    $controlRecord->control_number_normalized,
                    $member->id,
                    $fiscalYear->id,
                );

                $lockedFiscalYear = FiscalYear::query()
                    ->whereKey($fiscalYear->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $lockedMember = Member::query()
                    ->with('classification:id,name')
                    ->whereKey($member->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $lockedControl = ReturnedControlNumber::query()
                    ->whereKey($controlRecord->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                PrcLicenceVerification::query()
                    ->where('member_id', $lockedMember->id)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                $replayInsideLock = $this->resolveExistingReplayOrConflict(
                    $normalizedIdempotencyKey,
                    $requestFingerprint,
                );

                if ($replayInsideLock !== null) {
                    return [
                        'certificate' => $replayInsideLock->loadMissing('release'),
                        'wasReplay' => true,
                    ];
                }

                $this->assertControlAssignable($lockedControl);

                if (
                    $lockedControl->member_id !== $lockedMember->id
                    || $lockedControl->fiscal_year_id !== $lockedFiscalYear->id
                ) {
                    throw ValidationException::withMessages([
                        'returned_control_number_id' => 'Returned control matching changed while preparing the certificate PDF. Reload and retry.',
                    ]);
                }

                $this->assertNoDuplicateIssuance($lockedControl, $lockedMember, $lockedFiscalYear);
                $this->assertFiscalYearExpiresMay31($lockedFiscalYear);

                $commitNowUtc = CarbonImmutable::now('UTC');
                $recheckedEvaluation = $this->evaluator->evaluate(
                    $lockedMember,
                    $lockedFiscalYear,
                    $commitNowUtc,
                );

                $this->assertEligibleForIssuance(
                    $recheckedEvaluation,
                    'Live COGS eligibility or PRC licence status changed while preparing the certificate PDF. Reload and retry.',
                );

                $recheckedPrc = $recheckedEvaluation->latestPrcVerification;

                if (! $recheckedPrc instanceof PrcLicenceVerification) {
                    throw ValidationException::withMessages([
                        'returned_control_number_id' => 'Verified PRC licence evidence changed while preparing the certificate PDF. Reload and retry.',
                    ]);
                }

                $recheckedInputs = CogsRenderedInputs::fromRecords(
                    member: $lockedMember,
                    fiscalYear: $lockedFiscalYear,
                    returnedControl: $lockedControl,
                    prcVerification: $recheckedPrc,
                    certificateDate: $resolvedCertificateDate,
                );

                if (! hash_equals($initialInputsDigest, $recheckedInputs->digest())) {
                    throw ValidationException::withMessages([
                        'returned_control_number_id' => 'Member profile, PRC verification, or control details changed while preparing the certificate PDF. Reload and retry issuance.',
                    ]);
                }

                $eligibilitySnapshot = CogsEligibilityBasisSnapshotBuilder::build(
                    $recheckedEvaluation,
                    $lockedControl,
                );

                $certificate = CogsCertificate::query()->create([
                    'member_id' => $lockedMember->id,
                    'fiscal_year_id' => $lockedFiscalYear->id,
                    'returned_control_number_id' => $lockedControl->id,
                    'control_number_literal' => $lockedControl->control_number_literal,
                    'control_number_normalized' => $lockedControl->control_number_normalized,
                    'prc_licence_verification_id' => $recheckedPrc->id,
                    'specimen_mode' => CogsSpecimenMode::SyntheticSpecimen,
                    'control_encoded_at' => $lockedControl->encoded_at,
                    'certificate_date' => $resolvedCertificateDate,
                    'expires_on' => $lockedFiscalYear->ends_on->toDateString(),
                    'issued_at' => $commitNowUtc,
                    'issued_by_user_id' => $actor->id,
                    'artifact_disk' => $stagedArtifact->disk,
                    'artifact_storage_key' => $committedStorageKey,
                    'artifact_filename' => $stagedArtifact->filename,
                    'artifact_mime_type' => $stagedArtifact->mimeType,
                    'artifact_size_bytes' => $stagedArtifact->sizeBytes,
                    'artifact_sha256' => $stagedArtifact->sha256,
                    'artifact_verified_at' => $stagedArtifact->verifiedAtUtc,
                    'rendered_inputs_snapshot' => $initialInputs->toSnapshotArray(),
                    'eligibility_basis_snapshot' => $eligibilitySnapshot,
                    'idempotency_key' => $normalizedIdempotencyKey,
                    'request_fingerprint' => $requestFingerprint,
                ]);

                if ($authorizeRelease) {
                    CogsCertificateRelease::query()->create([
                        'cogs_certificate_id' => $certificate->id,
                        'release_status' => CogsCertificateReleaseStatus::Released,
                        'released_by_user_id' => $actor->id,
                        'released_at' => $commitNowUtc,
                        'release_date_local' => $resolvedCertificateDate,
                        'released_with_issuance' => true,
                        'release_reason' => (string) $normalizedReleaseReason,
                        'release_authority_reference' => $normalizedReleaseAuthorityReference,
                        'prc_licence_verification_id' => $recheckedPrc->id,
                        'release_eligibility_snapshot' => $eligibilitySnapshot,
                        'idempotency_key' => $normalizedIdempotencyKey !== null
                            ? substr('issuance-release:'.$normalizedIdempotencyKey, 0, 128)
                            : null,
                    ]);
                }

                $this->artifactStorage->commitStaged($stagedArtifact, $committedStorageKey);

                return [
                    'certificate' => $certificate->load('release'),
                    'wasReplay' => false,
                ];
            });

            if ($outcome['wasReplay']) {
                $this->artifactStorage->deleteQuietly($stagedArtifact);
            }

            return new IssueCogsCertificateResult(
                certificate: $outcome['certificate'],
                wasReplay: $outcome['wasReplay'],
            );
        } catch (ValidationException $exception) {
            $this->cleanupUncommittedArtifacts($stagedArtifact, $committedStorageKey);

            throw $exception;
        } catch (CogsCertificateStorageException) {
            $this->cleanupUncommittedArtifacts($stagedArtifact, $committedStorageKey);

            throw ValidationException::withMessages([
                'returned_control_number_id' => 'Unable to prepare and verify the private certificate PDF in storage. No control number was assigned and no certificate was issued.',
            ]);
        } catch (UniqueConstraintViolationException) {
            $this->cleanupUncommittedArtifacts($stagedArtifact, $committedStorageKey);

            $existing = $this->resolveExistingReplayOrConflict($normalizedIdempotencyKey, $requestFingerprint);

            if ($existing !== null) {
                return new IssueCogsCertificateResult(
                    certificate: $existing->loadMissing('release'),
                    wasReplay: true,
                );
            }

            throw ValidationException::withMessages([
                'returned_control_number_id' => 'This returned control number or Member fiscal-year COGS has already been issued.',
            ]);
        } catch (Throwable $exception) {
            $this->cleanupUncommittedArtifacts($stagedArtifact, $committedStorageKey);

            throw $exception;
        } finally {
            if ($holdsLifecycleLock) {
                $this->artifactStorage->releaseSharedLifecycleLock();
            }
        }
    }

    private function resolveCertificateDate(
        ReturnedControlNumber $returnedControl,
        ?string $certificateDate,
    ): string {
        $trimmed = PmaStringNormalizer::optionalString($certificateDate);

        if ($trimmed === null) {
            return $returnedControl->encoded_at
                ->setTimezone(ManilaReportMonth::TIMEZONE)
                ->toDateString();
        }

        $parsed = CarbonImmutable::createFromFormat('!Y-m-d', $trimmed, ManilaReportMonth::TIMEZONE);

        if ($parsed === null || $parsed->toDateString() !== $trimmed) {
            throw ValidationException::withMessages([
                'certificate_date' => 'Provide a valid certificate date in YYYY-MM-DD format.',
            ]);
        }

        return $parsed->toDateString();
    }

    private function resolveExistingReplayOrConflict(
        ?string $idempotencyKey,
        string $requestFingerprint,
    ): ?CogsCertificate {
        if ($idempotencyKey === null) {
            return null;
        }

        $existing = CogsCertificate::query()
            ->with('release')
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($existing === null) {
            return null;
        }

        if (hash_equals($existing->request_fingerprint, $requestFingerprint)) {
            return $existing;
        }

        throw ValidationException::withMessages([
            'idempotency_key' => 'This issuance request key was already used for a different certificate or release instruction.',
        ]);
    }

    private function assertControlAssignable(ReturnedControlNumber $control): void
    {
        if (
            $control->staging_status !== ReturnedControlStagingStatus::StagedForReview
            || $control->hold_reasons !== []
        ) {
            throw ValidationException::withMessages([
                'returned_control_number_id' => 'Only staged returned control numbers with no active holds can be assigned and issued.',
            ]);
        }

        if (CogsCertificate::query()->where('returned_control_number_id', $control->id)->exists()) {
            throw ValidationException::withMessages([
                'returned_control_number_id' => 'This returned control number has already been assigned to an issued COGS certificate.',
            ]);
        }
    }

    private function assertNoDuplicateIssuance(
        ReturnedControlNumber $control,
        Member $member,
        FiscalYear $fiscalYear,
    ): void {
        if (CogsCertificate::query()->where('returned_control_number_id', $control->id)->exists()) {
            throw ValidationException::withMessages([
                'returned_control_number_id' => 'This returned control number has already been assigned to an issued COGS certificate.',
            ]);
        }

        if (CogsCertificate::query()->where('control_number_normalized', $control->control_number_normalized)->exists()) {
            throw ValidationException::withMessages([
                'returned_control_number_id' => 'This normalized control number has already been assigned to an issued COGS certificate.',
            ]);
        }

        if (
            CogsCertificate::query()
                ->where('member_id', $member->id)
                ->where('fiscal_year_id', $fiscalYear->id)
                ->exists()
        ) {
            throw ValidationException::withMessages([
                'returned_control_number_id' => sprintf(
                    'A COGS certificate has already been issued to %s for %s.',
                    $member->fullName(),
                    $fiscalYear->label,
                ),
            ]);
        }
    }

    private function assertFiscalYearExpiresMay31(FiscalYear $fiscalYear): void
    {
        if ($fiscalYear->ends_on->month !== 5 || $fiscalYear->ends_on->day !== 31) {
            throw ValidationException::withMessages([
                'returned_control_number_id' => 'Target fiscal year must end on May 31 to issue a COGS certificate.',
            ]);
        }
    }

    private function assertEligibleForIssuance(
        CogsEligibilityEvaluation $evaluation,
        ?string $prefixMessage = null,
    ): void {
        if ($evaluation->isEligible()) {
            return;
        }

        $blockingLabels = [];

        foreach ($evaluation->orderedFindings() as $finding) {
            if ($finding->state->value !== 'satisfied') {
                $blockingLabels[] = sprintf('%s (%s)', $finding->code->label(), $finding->state->label());
            }
        }

        $message = $prefixMessage ?? sprintf(
            'Member is not cleared for COGS issuance for %s. Blocking checks: %s.',
            $evaluation->fiscalYear->label,
            implode(', ', $blockingLabels),
        );

        throw ValidationException::withMessages([
            'returned_control_number_id' => $message,
        ]);
    }

    private function acquireIssuanceLocks(
        string $normalizedControlNumber,
        int $memberId,
        int $fiscalYearId,
    ): void {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [
            'cogs_certificate_control:'.$normalizedControlNumber,
        ]);

        DB::statement('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [
            sprintf('cogs_certificate_member_fy:%d:%d', $memberId, $fiscalYearId),
        ]);
    }

    private function buildArtifactFilename(
        ReturnedControlNumber $control,
        FiscalYear $fiscalYear,
    ): string {
        $safeControl = preg_replace('/[^A-Za-z0-9-]+/', '-', $control->control_number_literal);
        $safeFy = preg_replace('/[^A-Za-z0-9-]+/', '-', $fiscalYear->label);

        return strtolower(sprintf(
            'acms-cogs-specimen-%s-%s.pdf',
            trim(is_string($safeFy) ? $safeFy : 'fy', '-'),
            trim(is_string($safeControl) ? $safeControl : (string) $control->id, '-'),
        ));
    }

    private function cleanupUncommittedArtifacts(
        ?StoredCogsCertificateArtifact $stagedArtifact,
        ?string $committedStorageKey,
    ): void {
        if ($stagedArtifact === null) {
            return;
        }

        $this->artifactStorage->deleteQuietly($stagedArtifact);

        if ($committedStorageKey === null || $committedStorageKey === $stagedArtifact->storageKey) {
            return;
        }

        try {
            $isCommittedInDatabase = CogsCertificate::query()
                ->where('artifact_storage_key', $committedStorageKey)
                ->exists();
        } catch (Throwable) {
            Log::warning('Preserved promoted COGS certificate artifact after ambiguous database commit outcome.');

            return;
        }

        if ($isCommittedInDatabase) {
            return;
        }

        $this->artifactStorage->deleteKeyQuietly($stagedArtifact->disk, $committedStorageKey);
    }
}
