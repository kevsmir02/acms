<?php

namespace App\Actions\Elections;

use App\Enums\ElectionCandidateStatus;
use App\Enums\ElectionSetupEventType;
use App\Models\Election;
use App\Models\ElectionCandidate;
use App\Models\ElectionPosition;
use App\Models\Member;
use App\Models\User;
use App\Support\Elections\ElectionAuditRecorder;
use App\Support\Elections\ElectionCandidatePhotoStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class AddElectionCandidate
{
    public function __construct(
        private readonly ElectionAuditRecorder $auditRecorder,
        private readonly ElectionCandidatePhotoStorage $photoStorage,
    ) {}

    public function execute(
        User $actor,
        Election $election,
        int $positionId,
        ?int $memberId,
        ?string $displayName,
        ?string $candidateCode,
        int $sortOrder,
        string $approvalSource,
        string $approvalReference,
        ?string $biography = null,
        ?UploadedFile $photo = null,
    ): ElectionCandidate {
        $normalizedSource = trim($approvalSource);
        $normalizedRef = trim($approvalReference);
        $normalizedCode = $candidateCode !== null && trim($candidateCode) !== '' ? trim($candidateCode) : null;
        $normalizedBiography = $biography !== null && trim($biography) !== '' ? trim($biography) : null;
        $storedPhoto = $photo instanceof UploadedFile
            ? $this->photoStorage->storeUploadedPhoto($photo, $election->id)
            : null;

        try {
            return DB::transaction(function () use (
                $actor,
                $election,
                $positionId,
                $memberId,
                $displayName,
                $normalizedCode,
                $normalizedBiography,
                $storedPhoto,
                $sortOrder,
                $normalizedSource,
                $normalizedRef,
            ): ElectionCandidate {
                /** @var Election $lockedElection */
                $lockedElection = Election::query()
                    ->whereKey($election->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if (! $lockedElection->isDraft()) {
                    throw ValidationException::withMessages([
                        'election' => 'Return this election to draft with an authority reference before adding candidates.',
                    ]);
                }

                /** @var ElectionPosition|null $position */
                $position = ElectionPosition::query()
                    ->where('election_id', $lockedElection->id)
                    ->whereKey($positionId)
                    ->lockForUpdate()
                    ->first();

                if ($position === null) {
                    throw ValidationException::withMessages([
                        'election_position_id' => 'Selected position does not belong to this election.',
                    ]);
                }

                if (! $position->is_active) {
                    throw ValidationException::withMessages([
                        'election_position_id' => 'Cannot add candidates to a deactivated position.',
                    ]);
                }

                $resolvedMember = null;

                if ($memberId !== null) {
                    $resolvedMember = Member::query()->find($memberId);

                    if ($resolvedMember === null) {
                        throw ValidationException::withMessages([
                            'member_id' => 'Selected member record could not be found.',
                        ]);
                    }
                }

                $resolvedName = $displayName !== null && trim($displayName) !== ''
                    ? trim($displayName)
                    : ($resolvedMember !== null ? trim($resolvedMember->fullName()) : '');

                if ($resolvedName === '') {
                    throw ValidationException::withMessages([
                        'display_name' => 'Enter the approved candidate display name or link a member record.',
                    ]);
                }

                if ($resolvedMember !== null) {
                    $duplicateMember = ElectionCandidate::query()
                        ->where('election_id', $lockedElection->id)
                        ->where('election_position_id', $position->id)
                        ->where('member_id', $resolvedMember->id)
                        ->where('status', ElectionCandidateStatus::Active->value)
                        ->exists();

                    if ($duplicateMember) {
                        throw ValidationException::withMessages([
                            'member_id' => 'This member is already an active candidate for the selected position.',
                        ]);
                    }
                }

                $duplicateName = ElectionCandidate::query()
                    ->where('election_id', $lockedElection->id)
                    ->where('election_position_id', $position->id)
                    ->where('status', ElectionCandidateStatus::Active->value)
                    ->whereRaw('LOWER(BTRIM(display_name)) = ?', [mb_strtolower($resolvedName)])
                    ->exists();

                if ($duplicateName) {
                    throw ValidationException::withMessages([
                        'display_name' => 'An active candidate with this display name already exists for the selected position.',
                    ]);
                }

                $candidate = ElectionCandidate::query()->create([
                    'election_id' => $lockedElection->id,
                    'election_position_id' => $position->id,
                    'member_id' => $resolvedMember?->id,
                    'display_name' => $resolvedName,
                    'candidate_code' => $normalizedCode,
                    'biography' => $normalizedBiography,
                    'photo_disk' => $storedPhoto['disk'] ?? null,
                    'photo_storage_key' => $storedPhoto['storage_key'] ?? null,
                    'photo_original_filename' => $storedPhoto['original_filename'] ?? null,
                    'photo_mime_type' => $storedPhoto['mime_type'] ?? null,
                    'photo_size_bytes' => $storedPhoto['size_bytes'] ?? null,
                    'photo_sha256' => $storedPhoto['sha256'] ?? null,
                    'status' => ElectionCandidateStatus::Active,
                    'replaced_by_candidate_id' => null,
                    'sort_order' => $sortOrder,
                    'approval_source' => $normalizedSource,
                    'approval_reference' => $normalizedRef,
                    'status_changed_at' => null,
                    'status_change_reason' => null,
                    'status_change_authority_reference' => null,
                    'created_by_user_id' => $actor->id,
                    'updated_by_user_id' => $actor->id,
                ]);

                $this->auditRecorder->record(
                    election: $lockedElection,
                    actor: $actor,
                    eventType: ElectionSetupEventType::CandidateAdded,
                    subjectType: 'candidate',
                    subjectId: $candidate->id,
                    authorityReference: $normalizedRef,
                    changeReason: null,
                    beforeSnapshot: null,
                    afterSnapshot: $this->auditRecorder->candidateSnapshot($candidate),
                );

                return $candidate;
            });
        } catch (Throwable $exception) {
            if ($storedPhoto !== null) {
                $this->photoStorage->deleteQuietly($storedPhoto['disk'], $storedPhoto['storage_key']);
            }

            throw $exception;
        }
    }
}
