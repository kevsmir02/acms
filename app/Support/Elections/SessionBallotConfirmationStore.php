<?php

namespace App\Support\Elections;

use App\Models\Election;
use App\Models\ElectionVoterParticipation;
use App\Models\Member;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use JsonException;

class SessionBallotConfirmationStore
{
    private const SESSION_KEY_PREFIX = 'member_election_ballot_confirmation.';

    public function store(
        Request $request,
        User $user,
        Election $election,
        BallotConfirmationResult $result,
    ): void {
        if ($result->wasReplay || $user->member_id === null) {
            return;
        }

        $totalSelections = 0;

        foreach ($result->acceptedSelections as $position) {
            $totalSelections += count($position['candidates']);
        }

        $payload = [
            'user_id' => $user->id,
            'member_id' => $user->member_id,
            'election_id' => $election->id,
            'receipt_reference' => $result->participation->receipt_reference,
            'confirmed_at' => $result->participation->confirmed_at->utc()->toIso8601String(),
            'total_selections' => $totalSelections,
            'positions' => $result->acceptedSelections,
        ];

        $encrypted = Crypt::encryptString(json_encode($payload, JSON_THROW_ON_ERROR));

        $request->session()->put($this->sessionKey($election), $encrypted);
    }

    /**
     * @return array{
     *     scope: string,
     *     receiptReference: string,
     *     confirmedAt: string,
     *     totalSelections: int,
     *     positions: list<array{
     *         positionId: string,
     *         positionTitle: string,
     *         sortOrder: int,
     *         candidates: list<array{displayName: string, candidateCode: string|null}>
     *     }>,
     *     retentionNotice: string
     * }|null
     */
    public function retrieveForParticipation(
        Request $request,
        User $user,
        Member $member,
        Election $election,
        ?ElectionVoterParticipation $participation,
    ): ?array {
        $sessionKey = $this->sessionKey($election);

        if (! $participation instanceof ElectionVoterParticipation) {
            return null;
        }

        $encrypted = $request->session()->get($sessionKey);

        if (! is_string($encrypted) || $encrypted === '') {
            return null;
        }

        try {
            $decoded = json_decode(Crypt::decryptString($encrypted), true, 512, JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            $request->session()->forget($sessionKey);

            return null;
        }

        if (! is_array($decoded)) {
            $request->session()->forget($sessionKey);

            return null;
        }

        if (
            ($decoded['user_id'] ?? null) !== $user->id
            || ($decoded['member_id'] ?? null) !== $member->id
            || ($decoded['election_id'] ?? null) !== $election->id
            || ! is_string($decoded['receipt_reference'] ?? null)
            || ! hash_equals($participation->receipt_reference, $decoded['receipt_reference'])
        ) {
            return null;
        }

        $rawPositions = $decoded['positions'] ?? null;

        if (! is_array($rawPositions)) {
            return null;
        }

        $positions = [];

        foreach ($rawPositions as $position) {
            if (! is_array($position)) {
                continue;
            }

            $rawCandidates = $position['candidates'] ?? [];
            $candidates = [];

            if (is_array($rawCandidates)) {
                foreach ($rawCandidates as $candidate) {
                    if (! is_array($candidate) || ! is_string($candidate['displayName'] ?? null)) {
                        continue;
                    }

                    $candidates[] = [
                        'displayName' => $candidate['displayName'],
                        'candidateCode' => is_string($candidate['candidateCode'] ?? null) ? $candidate['candidateCode'] : null,
                    ];
                }
            }

            $positions[] = [
                'positionId' => (string) ($position['positionId'] ?? ''),
                'positionTitle' => (string) ($position['positionTitle'] ?? ''),
                'sortOrder' => (int) ($position['sortOrder'] ?? 0),
                'candidates' => $candidates,
            ];
        }

        return [
            'scope' => 'confirming_session_only',
            'receiptReference' => $participation->receipt_reference,
            'confirmedAt' => is_string($decoded['confirmed_at'] ?? null)
                ? $decoded['confirmed_at']
                : $participation->confirmed_at->utc()->toIso8601String(),
            'totalSelections' => is_int($decoded['total_selections'] ?? null)
                ? $decoded['total_selections']
                : array_sum(array_map(static fn (array $item): int => count($item['candidates']), $positions)),
            'positions' => $positions,
            'retentionNotice' => 'Shown only to you in this confirming session without storing an identity-to-ballot link in the database. Signing out clears this summary; longer revisit retention remains authority-gated under GATE-01 (CONF-10).',
        ];
    }

    private function sessionKey(Election $election): string
    {
        return self::SESSION_KEY_PREFIX.$election->id;
    }
}
