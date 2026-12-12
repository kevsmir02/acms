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

class SupersedeCertifiedElectionResult
{
    public function __construct(
        private readonly ElectionCertificationSnapshotBuilder $snapshotBuilder,
    ) {}

    public function execute(
        User $actor,
        Election $election,
        CertifiedElectionResult $targetResult,
        string $authorityReference,
        string $supersessionAuthorityReference,
        string $supersessionReason,
        ?string $certificationNotes = null,
        ?string $idempotencyKey = null,
        ?CarbonImmutable $asOfUtc = null,
    ): CertificationActionResult {
        $normalizedAuthorityReference = trim($authorityReference);
        $normalizedSupersessionAuthorityReference = trim($supersessionAuthorityReference);
        $normalizedSupersessionReason = trim($supersessionReason);
        $normalizedNotes = $certificationNotes !== null && trim($certificationNotes) !== ''
            ? trim($certificationNotes)
            : null;
        $normalizedKey = $idempotencyKey !== null && trim($idempotencyKey) !== ''
            ? trim($idempotencyKey)
            : null;

        $errors = [];

        if ($normalizedAuthorityReference === '') {
            $errors['authority_reference'] = 'Record the COMELEC certification authority reference for the new version.';
        }

        if ($normalizedSupersessionAuthorityReference === '') {
            $errors['supersession_authority_reference'] = 'Record the authorizing COMELEC supersession reference.';
        }

        if ($normalizedSupersessionReason === '') {
            $errors['supersession_reason'] = 'Explain the authorized reason for superseding the prior certified result.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return DB::transaction(function () use (
            $actor,
            $election,
            $targetResult,
            $normalizedAuthorityReference,
            $normalizedSupersessionAuthorityReference,
            $normalizedSupersessionReason,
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
                    if ($replayed->supersedes_result_id !== $targetResult->id) {
                        throw ValidationException::withMessages([
                            'idempotency_key' => 'This confirmation key was already used for a different certification version.',
                        ]);
                    }

                    return new CertificationActionResult(
                        result: $replayed,
                        wasReplay: true,
                    );
                }
            }

            /** @var CertifiedElectionResult|null $lockedTarget */
            $lockedTarget = $existingResults->first(
                static fn (CertifiedElectionResult $item): bool => $item->id === $targetResult->id,
            );

            if (! $lockedTarget instanceof CertifiedElectionResult) {
                throw ValidationException::withMessages([
                    'supersession' => 'Target certified result was not found for this election.',
                ]);
            }

            if (! $lockedTarget->is_current) {
                $current = $existingResults->first(
                    static fn (CertifiedElectionResult $item): bool => $item->is_current,
                );

                throw ValidationException::withMessages([
                    'supersession' => $current instanceof CertifiedElectionResult
                        ? sprintf(
                            'Certified result v%d has already been superseded. Only the current certified result (v%d) can be superseded.',
                            $lockedTarget->version_number,
                            $current->version_number,
                        )
                        : sprintf('Certified result v%d is no longer current and cannot be superseded.', $lockedTarget->version_number),
                ]);
            }

            if (! $lockedElection->isPrepared()) {
                throw ValidationException::withMessages([
                    'supersession' => 'Election preparation must remain complete before issuing a superseding certification.',
                ]);
            }

            $nowUtc = ($asOfUtc ?? CarbonImmutable::now('UTC'))->utc();

            if (! $nowUtc->greaterThan($lockedElection->voting_closes_at->utc())) {
                throw ValidationException::withMessages([
                    'supersession' => 'Superseding certification cannot be issued while the voting window is not closed.',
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
                    'supersession' => 'An authoritative frozen Eligible voter roll version is required before issuing a superseding certification.',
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
                    'supersession' => sprintf(
                        'Superseding certification is blocked by %d open certification hold(s) pending COMELEC adjudication (GATE-01).',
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
                    'supersession' => sprintf(
                        'Superseding certification is blocked by an unresolved seat-boundary tie in %s (%d vote(s) tied among %s for %d seat(s)). Record external COMELEC adjudication (GATE-01) first.',
                        $firstTie['position_title'],
                        $firstTie['tied_cutoff_vote_count'],
                        implode(', ', $firstTie['tied_candidate_names']),
                        $firstTie['seat_count'],
                    ),
                ]);
            }

            $nextVersionNumber = $lockedTarget->version_number + 1;
            $certificationDateLocal = $nowUtc->setTimezone('Asia/Manila')->toDateString();

            $snapshotSha256 = $this->snapshotBuilder->computeHash(
                electionId: (int) $lockedElection->id,
                versionNumber: $nextVersionNumber,
                supersedesResultId: (int) $lockedTarget->id,
                authoritativeRollVersionId: (int) $currentRollVersion->id,
                authorityReference: $normalizedAuthorityReference,
                certificationNotes: $normalizedNotes,
                supersessionAuthorityReference: $normalizedSupersessionAuthorityReference,
                supersessionReason: $normalizedSupersessionReason,
                certificationDateLocal: $certificationDateLocal,
                turnoutBasisSnapshot: $built['turnout_basis_snapshot'],
                frozenTotalsSnapshot: $built['frozen_totals_snapshot'],
                adjudicationSnapshot: $built['adjudication_snapshot'],
            );

            $nextIdRow = DB::selectOne("SELECT nextval(pg_get_serial_sequence('election_certified_results', 'id')) AS id");
            $nextId = (int) $nextIdRow->id;

            DB::table('election_certified_results')
                ->where('id', $lockedTarget->id)
                ->update([
                    'is_current' => false,
                    'superseded_by_result_id' => $nextId,
                    'superseded_at' => $nowUtc,
                ]);

            $newResult = CertifiedElectionResult::query()->create([
                'id' => $nextId,
                'election_id' => $lockedElection->id,
                'version_number' => $nextVersionNumber,
                'is_current' => true,
                'supersedes_result_id' => $lockedTarget->id,
                'superseded_by_result_id' => null,
                'superseded_at' => null,
                'authoritative_roll_version_id' => $currentRollVersion->id,
                'turnout_basis_snapshot' => $built['turnout_basis_snapshot'],
                'frozen_totals_snapshot' => $built['frozen_totals_snapshot'],
                'adjudication_snapshot' => $built['adjudication_snapshot'],
                'snapshot_sha256' => $snapshotSha256,
                'authority_reference' => $normalizedAuthorityReference,
                'certification_notes' => $normalizedNotes,
                'supersession_authority_reference' => $normalizedSupersessionAuthorityReference,
                'supersession_reason' => $normalizedSupersessionReason,
                'certified_by_user_id' => $actor->id,
                'certified_at' => $nowUtc,
                'certification_date_local' => $certificationDateLocal,
                'idempotency_key' => $normalizedKey,
                'created_at' => $nowUtc,
            ]);

            return new CertificationActionResult(
                result: $newResult,
                wasReplay: false,
            );
        });
    }
}
