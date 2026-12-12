<?php

namespace App\Actions\Elections;

use App\Enums\ElectionCertificationHoldStatus;
use App\Enums\ElectionVoterRollVersionStatus;
use App\Models\CertifiedElectionResult;
use App\Models\Election;
use App\Models\ElectionCertificationHold;
use App\Models\ElectionVoterRollVersion;
use App\Models\User;
use App\Support\Elections\CertificationActionResult;
use App\Support\Elections\ElectionCertificationSnapshotBuilder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CertifyElectionResult
{
    public function __construct(
        private readonly ElectionCertificationSnapshotBuilder $snapshotBuilder,
    ) {}

    public function execute(
        User $actor,
        Election $election,
        string $authorityReference,
        ?string $certificationNotes = null,
        ?string $idempotencyKey = null,
        ?CarbonImmutable $asOfUtc = null,
    ): CertificationActionResult {
        $normalizedAuthorityReference = trim($authorityReference);
        $normalizedNotes = $certificationNotes !== null && trim($certificationNotes) !== ''
            ? trim($certificationNotes)
            : null;
        $normalizedKey = $idempotencyKey !== null && trim($idempotencyKey) !== ''
            ? trim($idempotencyKey)
            : null;

        if ($normalizedAuthorityReference === '') {
            throw ValidationException::withMessages([
                'authority_reference' => 'Record the COMELEC certification authority reference.',
            ]);
        }

        return DB::transaction(function () use (
            $actor,
            $election,
            $normalizedAuthorityReference,
            $normalizedNotes,
            $normalizedKey,
            $asOfUtc,
        ): CertificationActionResult {
            /** @var Election $lockedElection */
            $lockedElection = Election::query()
                ->whereKey($election->id)
                ->lockForUpdate()
                ->firstOrFail();

            $existingResults = CertifiedElectionResult::query()
                ->where('election_id', $lockedElection->id)
                ->orderByDesc('version_number')
                ->lockForUpdate()
                ->get();

            if ($normalizedKey !== null) {
                $replayed = $existingResults->first(
                    static fn (CertifiedElectionResult $item): bool => $item->idempotency_key === $normalizedKey,
                );

                if ($replayed instanceof CertifiedElectionResult) {
                    if ($replayed->supersedes_result_id !== null) {
                        throw ValidationException::withMessages([
                            'idempotency_key' => 'This confirmation key was already used for a superseding certification.',
                        ]);
                    }

                    return new CertificationActionResult(
                        result: $replayed,
                        wasReplay: true,
                    );
                }
            }

            if ($existingResults->isNotEmpty()) {
                /** @var CertifiedElectionResult $latest */
                $latest = $existingResults->first();

                throw ValidationException::withMessages([
                    'certification' => sprintf(
                        'Official results are already certified (v%d). Use authorized supersession with a supersession authority reference and reason to record a corrected version.',
                        $latest->version_number,
                    ),
                ]);
            }

            if (! $lockedElection->isPrepared()) {
                throw ValidationException::withMessages([
                    'certification' => 'Election preparation must be marked complete before official results can be certified.',
                ]);
            }

            $nowUtc = ($asOfUtc ?? CarbonImmutable::now('UTC'))->utc();

            if (! $nowUtc->greaterThan($lockedElection->voting_closes_at->utc())) {
                throw ValidationException::withMessages([
                    'certification' => 'Premature certification denied: voting window has not closed yet.',
                ]);
            }

            /** @var ElectionVoterRollVersion|null $currentRollVersion */
            $currentRollVersion = ElectionVoterRollVersion::query()
                ->where('election_id', $lockedElection->id)
                ->where('status', ElectionVoterRollVersionStatus::Frozen->value)
                ->where('is_current', true)
                ->lockForUpdate()
                ->first();

            if (! $currentRollVersion instanceof ElectionVoterRollVersion) {
                throw ValidationException::withMessages([
                    'certification' => 'An authoritative frozen Eligible voter roll version is required before certifying results.',
                ]);
            }

            $holds = ElectionCertificationHold::query()
                ->where('election_id', $lockedElection->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $openHoldsCount = $holds
                ->filter(static fn (ElectionCertificationHold $hold): bool => $hold->status === ElectionCertificationHoldStatus::Open)
                ->count();

            if ($openHoldsCount > 0) {
                throw ValidationException::withMessages([
                    'certification' => sprintf(
                        'Certification is blocked by %d open certification hold(s) pending COMELEC adjudication (GATE-01).',
                        $openHoldsCount,
                    ),
                ]);
            }

            $built = $this->snapshotBuilder->build($lockedElection, $currentRollVersion, $holds);

            $unresolvedTies = array_values(array_filter(
                $built['detected_ties'],
                static fn (array $tie): bool => ! $tie['is_adjudicated'],
            ));

            if ($unresolvedTies !== []) {
                $firstTie = $unresolvedTies[0];

                throw ValidationException::withMessages([
                    'certification' => sprintf(
                        'Certification is blocked by an unresolved seat-boundary tie in %s (%d vote(s) tied among %s for %d seat(s)). Open and record external COMELEC adjudication (GATE-01) before certifying.',
                        $firstTie['position_title'],
                        $firstTie['tied_cutoff_vote_count'],
                        implode(', ', $firstTie['tied_candidate_names']),
                        $firstTie['seat_count'],
                    ),
                ]);
            }

            $certificationDateLocal = $nowUtc->setTimezone('Asia/Manila')->toDateString();

            $snapshotSha256 = $this->snapshotBuilder->computeHash(
                electionId: (int) $lockedElection->id,
                versionNumber: 1,
                supersedesResultId: null,
                authoritativeRollVersionId: (int) $currentRollVersion->id,
                authorityReference: $normalizedAuthorityReference,
                certificationNotes: $normalizedNotes,
                supersessionAuthorityReference: null,
                supersessionReason: null,
                certificationDateLocal: $certificationDateLocal,
                turnoutBasisSnapshot: $built['turnout_basis_snapshot'],
                frozenTotalsSnapshot: $built['frozen_totals_snapshot'],
                adjudicationSnapshot: $built['adjudication_snapshot'],
            );

            $certified = CertifiedElectionResult::query()->create([
                'election_id' => $lockedElection->id,
                'version_number' => 1,
                'is_current' => true,
                'supersedes_result_id' => null,
                'superseded_by_result_id' => null,
                'superseded_at' => null,
                'authoritative_roll_version_id' => $currentRollVersion->id,
                'turnout_basis_snapshot' => $built['turnout_basis_snapshot'],
                'frozen_totals_snapshot' => $built['frozen_totals_snapshot'],
                'adjudication_snapshot' => $built['adjudication_snapshot'],
                'snapshot_sha256' => $snapshotSha256,
                'authority_reference' => $normalizedAuthorityReference,
                'certification_notes' => $normalizedNotes,
                'supersession_authority_reference' => null,
                'supersession_reason' => null,
                'certified_by_user_id' => $actor->id,
                'certified_at' => $nowUtc,
                'certification_date_local' => $certificationDateLocal,
                'idempotency_key' => $normalizedKey,
                'created_at' => $nowUtc,
            ]);

            return new CertificationActionResult(
                result: $certified,
                wasReplay: false,
            );
        });
    }
}
