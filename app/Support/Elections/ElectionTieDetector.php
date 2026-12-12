<?php

namespace App\Support\Elections;

use App\Enums\ElectionCandidateStatus;

class ElectionTieDetector
{
    /**
     * @param  list<array{
     *     position_id: int,
     *     title: string,
     *     seat_count: int,
     *     is_active: bool,
     *     candidates: list<array{
     *         candidate_id: int,
     *         display_name: string,
     *         candidate_code: string|null,
     *         status: string,
     *         vote_count: int,
     *     }>,
     * }>  $positions
     * @return list<array{
     *     position_id: int,
     *     position_title: string,
     *     seat_count: int,
     *     tied_cutoff_vote_count: int,
     *     tied_candidate_ids: list<int>,
     *     tied_candidate_names: list<string>,
     * }>
     */
    public function detectSeatBoundaryTies(array $positions): array
    {
        $ties = [];

        foreach ($positions as $position) {
            if (! $position['is_active']) {
                continue;
            }

            $seatCount = $position['seat_count'];

            if ($seatCount < 1) {
                continue;
            }

            $activeCandidates = array_values(array_filter(
                $position['candidates'],
                static fn (array $candidate): bool => $candidate['status'] === ElectionCandidateStatus::Active->value,
            ));

            if (count($activeCandidates) <= $seatCount) {
                continue;
            }

            usort($activeCandidates, static function (array $left, array $right): int {
                $voteCompare = $right['vote_count'] <=> $left['vote_count'];

                if ($voteCompare !== 0) {
                    return $voteCompare;
                }

                return $left['candidate_id'] <=> $right['candidate_id'];
            });

            $cutoffVoteCount = $activeCandidates[$seatCount - 1]['vote_count'];
            $nextVoteCount = $activeCandidates[$seatCount]['vote_count'];

            if ($cutoffVoteCount <= 0 || $cutoffVoteCount !== $nextVoteCount) {
                continue;
            }

            $tiedCandidates = array_values(array_filter(
                $activeCandidates,
                static fn (array $candidate): bool => $candidate['vote_count'] === $cutoffVoteCount,
            ));

            $ties[] = [
                'position_id' => $position['position_id'],
                'position_title' => $position['title'],
                'seat_count' => $seatCount,
                'tied_cutoff_vote_count' => $cutoffVoteCount,
                'tied_candidate_ids' => array_map(
                    static fn (array $candidate): int => $candidate['candidate_id'],
                    $tiedCandidates,
                ),
                'tied_candidate_names' => array_map(
                    static fn (array $candidate): string => $candidate['display_name'],
                    $tiedCandidates,
                ),
            ];
        }

        return $ties;
    }
}
