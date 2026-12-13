<?php

namespace App\Actions\Certificates;

use App\Enums\CogsCertificateReleaseStatus;
use App\Enums\Permission;
use App\Models\CogsCertificate;
use App\Models\CogsCertificateDisposition;
use App\Models\CogsCertificateRelease;
use App\Models\FiscalYear;
use App\Models\Member;
use App\Models\PrcLicenceVerification;
use App\Models\User;
use App\Queries\Certificates\EvaluateCogsEligibility;
use App\Support\Certificates\CogsCertificateArtifactStorage;
use App\Support\Certificates\CogsEligibilityBasisSnapshotBuilder;
use App\Support\Finance\ManilaReportMonth;
use App\Support\Pma\PmaStringNormalizer;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReleaseCogsCertificate
{
    public function __construct(
        private readonly EvaluateCogsEligibility $evaluator,
        private readonly CogsCertificateArtifactStorage $artifactStorage,
    ) {}

    public function execute(
        User $actor,
        CogsCertificate $certificate,
        string $releaseReason,
        ?string $releaseAuthorityReference = null,
        ?string $idempotencyKey = null,
    ): ReleaseCogsCertificateResult {
        if (! $actor->hasPermission(Permission::ReleaseCogsCertificates)) {
            throw new AuthorizationException('You are not authorized to release COGS certificates.');
        }

        $normalizedReason = PmaStringNormalizer::optionalString($releaseReason);

        if ($normalizedReason === null) {
            throw ValidationException::withMessages([
                'release_reason' => 'Provide an explicit release authorization reason.',
            ]);
        }

        $normalizedAuthorityReference = PmaStringNormalizer::optionalString($releaseAuthorityReference);
        $normalizedIdempotencyKey = PmaStringNormalizer::optionalString($idempotencyKey);

        return DB::transaction(function () use (
            $actor,
            $certificate,
            $normalizedReason,
            $normalizedAuthorityReference,
            $normalizedIdempotencyKey,
        ): ReleaseCogsCertificateResult {
            if (DB::getDriverName() === 'pgsql') {
                DB::statement('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [
                    sprintf('cogs_certificate_member_fy:%d:%d', $certificate->member_id, $certificate->fiscal_year_id),
                ]);
            }

            $lockedFiscalYear = FiscalYear::query()
                ->whereKey($certificate->fiscal_year_id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedMember = Member::query()
                ->with('classification:id,name')
                ->whereKey($certificate->member_id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedCertificate = CogsCertificate::query()
                ->whereKey($certificate->id)
                ->lockForUpdate()
                ->firstOrFail();

            PrcLicenceVerification::query()
                ->where('member_id', $lockedMember->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($normalizedIdempotencyKey !== null) {
                $existingByKey = CogsCertificateRelease::query()
                    ->where('idempotency_key', $normalizedIdempotencyKey)
                    ->first();

                if ($existingByKey !== null) {
                    if ($existingByKey->cogs_certificate_id === $lockedCertificate->id) {
                        return new ReleaseCogsCertificateResult(
                            certificate: $lockedCertificate->load('release'),
                            release: $existingByKey,
                            wasReplay: true,
                        );
                    }

                    throw ValidationException::withMessages([
                        'idempotency_key' => 'This release request key was already used for a different certificate.',
                    ]);
                }
            }

            $existingRelease = CogsCertificateRelease::query()
                ->where('cogs_certificate_id', $lockedCertificate->id)
                ->first();

            if ($existingRelease !== null) {
                throw ValidationException::withMessages([
                    'release_reason' => 'This COGS certificate has already been released.',
                ]);
            }

            $existingDisposition = CogsCertificateDisposition::query()
                ->where('cogs_certificate_id', $lockedCertificate->id)
                ->first();

            if ($existingDisposition !== null) {
                throw ValidationException::withMessages([
                    'release_reason' => sprintf(
                        'Cannot authorize release for a COGS certificate that has been %s.',
                        strtolower($existingDisposition->disposition_type->label()),
                    ),
                ]);
            }

            if (! $this->artifactStorage->existsForCertificate($lockedCertificate)) {
                throw ValidationException::withMessages([
                    'release_reason' => 'Cannot release certificate because the preserved private PDF artifact failed integrity verification or is missing.',
                ]);
            }

            $nowUtc = CarbonImmutable::now('UTC');
            $evaluation = $this->evaluator->evaluate($lockedMember, $lockedFiscalYear, $nowUtc);
            $latestPrc = $evaluation->latestPrcVerification;

            if (! $evaluation->isEligible() || ! $latestPrc instanceof PrcLicenceVerification) {
                $blockingLabels = [];

                foreach ($evaluation->orderedFindings() as $finding) {
                    if ($finding->state->value !== 'satisfied') {
                        $blockingLabels[] = sprintf('%s (%s)', $finding->code->label(), $finding->state->label());
                    }
                }

                throw ValidationException::withMessages([
                    'release_reason' => sprintf(
                        'Release denied: live COGS release preconditions are not currently satisfied (%s).',
                        implode(', ', $blockingLabels),
                    ),
                ]);
            }

            $release = CogsCertificateRelease::query()->create([
                'cogs_certificate_id' => $lockedCertificate->id,
                'release_status' => CogsCertificateReleaseStatus::Released,
                'released_by_user_id' => $actor->id,
                'released_at' => $nowUtc,
                'release_date_local' => $nowUtc->setTimezone(ManilaReportMonth::TIMEZONE)->toDateString(),
                'released_with_issuance' => false,
                'release_reason' => $normalizedReason,
                'release_authority_reference' => $normalizedAuthorityReference,
                'prc_licence_verification_id' => $latestPrc->id,
                'release_eligibility_snapshot' => CogsEligibilityBasisSnapshotBuilder::build($evaluation),
                'idempotency_key' => $normalizedIdempotencyKey,
            ]);

            return new ReleaseCogsCertificateResult(
                certificate: $lockedCertificate->load('release'),
                release: $release,
                wasReplay: false,
            );
        });
    }
}
