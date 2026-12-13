<?php

namespace App\Actions\Elections;

use App\Contracts\Elections\ElectionBallotStore;
use App\Enums\ElectionCandidateStatus;
use App\Enums\ElectionPreparationStatus;
use App\Enums\MemberStanding;
use App\Models\Election;
use App\Models\ElectionCandidate;
use App\Models\ElectionPosition;
use App\Models\ElectionVoterParticipation;
use App\Models\ElectionVoterRollEntry;
use App\Models\ElectionVoterRollVersion;
use App\Models\Member;
use App\Models\User;
use App\Support\Elections\BallotConfirmationResult;
use App\Support\Elections\ElectionSyntheticBallotRehearsalGuard;
use App\Support\Elections\ElectionVoterRollEligibilityLookup;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ConfirmPrivateBallot
{
    public function __construct(
        private readonly ElectionSyntheticBallotRehearsalGuard $rehearsalGuard,
        private readonly ElectionVoterRollEligibilityLookup $eligibilityLookup,
        private readonly ElectionBallotStore $ballotStore,
    ) {}

    /**
     * @param  list<int>  $candidateIds
     */
    public function execute(
        User $actor,
        Election $election,
        array $candidateIds,
        string $idempotencyKey,
        ?string $expectedWindowOpensAt = null,
        ?string $expectedWindowClosesAt = null,
    ): BallotConfirmationResult {
        $normalizedIdempotencyKey = trim($idempotencyKey);

        if ($normalizedIdempotencyKey === '') {
            throw ValidationException::withMessages([
                'idempotency_key' => 'A valid confirmation token is required.',
            ]);
        }

        if (! $actor->isActivated() || $actor->member_id === null) {
            throw new AuthorizationException('An activated sign-in account linked to a Member profile is required.');
        }

        return DB::transaction(function () use (
            $actor,
            $election,
            $candidateIds,
            $normalizedIdempotencyKey,
            $expectedWindowOpensAt,
            $expectedWindowClosesAt,
        ): BallotConfirmationResult {
            /** @var Election $lockedElection */
            $lockedElection = Election::query()
                ->whereKey($election->id)
                ->sharedLock()
                ->firstOrFail();

            $this->rehearsalGuard->assertCanConfirmSyntheticBallot($lockedElection);

            $lockedMember = Member::query()
                ->whereKey($actor->member_id)
                ->lockForUpdate()
                ->first();

            if (! $lockedMember instanceof Member || $lockedMember->standing->isClosed()) {
                throw new AuthorizationException('This Member record is closed and cannot access ballot confirmation.');
            }

            $existingParticipation = ElectionVoterParticipation::query()
                ->where('election_id', $lockedElection->id)
                ->where('member_id', $lockedMember->id)
                ->first();

            if ($existingParticipation instanceof ElectionVoterParticipation) {
                if (hash_equals($existingParticipation->idempotency_key, $normalizedIdempotencyKey)) {
                    return new BallotConfirmationResult(
                        participation: $existingParticipation,
                        wasReplay: true,
                    );
                }

                throw ValidationException::withMessages([
                    'ballot' => 'Your ballot for this election has already been confirmed. Each eligible voter may confirm one ballot only.',
                ]);
            }

            if ($lockedMember->standing !== MemberStanding::Active) {
                throw new AuthorizationException('Only active Member records may confirm a private ballot.');
            }

            $rollMatch = $this->eligibilityLookup->findLockedCurrentAdmittedEntry($lockedElection, $lockedMember);
            $currentVersion = $rollMatch['version'];
            $admittedEntry = $rollMatch['entry'];

            if (! $currentVersion instanceof ElectionVoterRollVersion) {
                throw ValidationException::withMessages([
                    'ballot' => 'No frozen current Eligible voter roll exists for this election.',
                ]);
            }

            if (! $admittedEntry instanceof ElectionVoterRollEntry) {
                throw new AuthorizationException(
                    'You are not admitted on the current frozen Eligible voter roll for this election.',
                );
            }

            if ($lockedElection->preparation_status !== ElectionPreparationStatus::Prepared) {
                throw ValidationException::withMessages([
                    'ballot' => 'This election is not currently prepared for ballot confirmation.',
                ]);
            }

            $confirmedAt = CarbonImmutable::now('UTC');

            if ($confirmedAt->lessThan($lockedElection->voting_opens_at)) {
                throw ValidationException::withMessages([
                    'window' => 'The voting window for this election is not open yet.',
                ]);
            }

            if ($confirmedAt->greaterThan($lockedElection->voting_closes_at)) {
                throw ValidationException::withMessages([
                    'window' => 'The voting window for this election has closed. Late submissions are not accepted under GATE-01.',
                ]);
            }

            $currentOpensIso = $lockedElection->voting_opens_at->utc()->toIso8601String();
            $currentClosesIso = $lockedElection->voting_closes_at->utc()->toIso8601String();

            if (
                ($expectedWindowOpensAt !== null && trim($expectedWindowOpensAt) !== '' && trim($expectedWindowOpensAt) !== $currentOpensIso)
                || ($expectedWindowClosesAt !== null && trim($expectedWindowClosesAt) !== '' && trim($expectedWindowClosesAt) !== $currentClosesIso)
            ) {
                throw ValidationException::withMessages([
                    'window' => 'The election voting window changed while your ballot was open. Reload the ballot page to review the current schedule before confirming.',
                ]);
            }

            if (count($candidateIds) !== count(array_unique($candidateIds))) {
                throw ValidationException::withMessages([
                    'candidate_ids' => 'Duplicate candidate selections are not allowed. Each candidate may be selected at most once.',
                ]);
            }

            $selectionCount = count($candidateIds);

            if ($selectionCount < $lockedElection->ballot_min_selections) {
                throw ValidationException::withMessages([
                    'candidate_ids' => sprintf(
                        'Select at least %d %s before confirming your ballot.',
                        $lockedElection->ballot_min_selections,
                        $lockedElection->ballot_min_selections === 1 ? 'candidate' : 'candidates',
                    ),
                ]);
            }

            if ($selectionCount > $lockedElection->ballot_max_selections) {
                throw ValidationException::withMessages([
                    'candidate_ids' => sprintf(
                        'You may select at most %d candidates across this ballot.',
                        $lockedElection->ballot_max_selections,
                    ),
                ]);
            }

            $activePositions = ElectionPosition::query()
                ->where('election_id', $lockedElection->id)
                ->where('is_active', true)
                ->get()
                ->keyBy('id');

            $resolvedCandidates = $candidateIds === []
                ? collect()
                : ElectionCandidate::query()
                    ->where('election_id', $lockedElection->id)
                    ->whereIn('id', $candidateIds)
                    ->get()
                    ->keyBy('id');

            $countsByPosition = [];

            foreach ($candidateIds as $candidateId) {
                $candidate = $resolvedCandidates->get($candidateId);

                if (! $candidate instanceof ElectionCandidate || $candidate->status !== ElectionCandidateStatus::Active) {
                    throw ValidationException::withMessages([
                        'candidate_ids' => 'One or more selected candidates are not active approved candidates for this election.',
                    ]);
                }

                $position = $activePositions->get($candidate->election_position_id);

                if (! $position instanceof ElectionPosition) {
                    throw ValidationException::withMessages([
                        'candidate_ids' => 'One or more selected candidates belong to an inactive position for this election.',
                    ]);
                }

                $countsByPosition[$position->id] = ($countsByPosition[$position->id] ?? 0) + 1;

                if ($countsByPosition[$position->id] > $position->seat_count) {
                    throw ValidationException::withMessages([
                        'candidate_ids' => sprintf(
                            'You may select at most %d %s for %s.',
                            $position->seat_count,
                            $position->seat_count === 1 ? 'candidate' : 'candidates',
                            $position->title,
                        ),
                    ]);
                }
            }

            $participation = ElectionVoterParticipation::query()->create([
                'election_id' => $lockedElection->id,
                'member_id' => $lockedMember->id,
                'voter_roll_version_id' => $currentVersion->id,
                'voter_roll_entry_id' => $admittedEntry->id,
                'submitted_by_user_id' => $actor->id,
                'confirmed_at' => $confirmedAt,
                'receipt_reference' => $this->generateReceiptReference(),
                'idempotency_key' => $normalizedIdempotencyKey,
                'created_at' => $confirmedAt,
            ]);

            $this->ballotStore->persistAnonymousBallot(
                election: $lockedElection,
                candidates: $resolvedCandidates->values(),
                submittedAt: $confirmedAt->utc()->startOfHour(),
            );

            $acceptedSelections = $activePositions
                ->sortBy([
                    ['sort_order', 'asc'],
                    ['id', 'asc'],
                ])
                ->map(static function (ElectionPosition $position) use ($resolvedCandidates): array {
                    $chosenForPosition = $resolvedCandidates
                        ->filter(static fn (ElectionCandidate $candidate): bool => $candidate->election_position_id === $position->id)
                        ->sortBy([
                            ['sort_order', 'asc'],
                            ['id', 'asc'],
                        ])
                        ->map(static fn (ElectionCandidate $candidate): array => [
                            'displayName' => $candidate->display_name,
                            'candidateCode' => $candidate->candidate_code,
                        ])
                        ->values()
                        ->all();

                    return [
                        'positionId' => (string) $position->id,
                        'positionTitle' => $position->title,
                        'sortOrder' => $position->sort_order,
                        'candidates' => $chosenForPosition,
                    ];
                })
                ->values()
                ->all();

            return new BallotConfirmationResult(
                participation: $participation,
                wasReplay: false,
                acceptedSelections: $acceptedSelections,
            );
        });
    }

    private function generateReceiptReference(): string
    {
        $hex = strtoupper(bin2hex(random_bytes(8)));

        return sprintf(
            'SYN-RCPT-%s-%s-%s-%s',
            substr($hex, 0, 4),
            substr($hex, 4, 4),
            substr($hex, 8, 4),
            substr($hex, 12, 4),
        );
    }
}
