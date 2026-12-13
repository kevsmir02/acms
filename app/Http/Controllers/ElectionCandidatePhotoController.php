<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesElection;
use App\Models\Member;
use App\Support\Elections\ElectionCandidatePhotoStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ElectionCandidatePhotoController
{
    use ResolvesElection;

    public function show(
        Request $request,
        string $election,
        string $candidate,
        ElectionCandidatePhotoStorage $photoStorage,
    ): StreamedResponse {
        $user = $request->user();

        if ($user === null || ! $user->isActivated()) {
            abort(403);
        }

        $electionModel = $this->findElectionOrFail($election);
        $canViewAsStaff = Gate::forUser($user)->allows('view', $electionModel);
        $member = $user->member;
        $canViewAsMember = $member instanceof Member
            && $electionModel->isPrepared()
            && Gate::forUser($user)->allows('accessBallotPortal', $member);

        if (! $canViewAsStaff && ! $canViewAsMember) {
            abort(403);
        }

        $candidateModel = $this->findCandidateForElectionOrFail($electionModel, $candidate);

        if (! $candidateModel->hasPhoto()) {
            abort(404);
        }

        return $photoStorage->streamResponse($candidateModel);
    }
}
