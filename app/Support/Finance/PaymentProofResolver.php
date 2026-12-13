<?php

namespace App\Support\Finance;

use App\Enums\LegacyMediaCategory;
use App\Enums\LegacyMediaDisposition;
use App\Models\LegacyMediaArtifact;
use App\Models\PaymentReviewAttempt;
use App\Models\PaymentSubmission;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

class PaymentProofResolver
{
    /**
     * @return array{
     *     proofUrl: string|null,
     *     proofDownloadUrl: string|null,
     *     proofMimeType: string|null,
     *     proofSizeBytes: int|null,
     *     proofSha256: string|null,
     *     proofFileMissing: bool,
     *     isRecoveredLegacyMedia: bool,
     *     recoveredLegacyMediaVersion: int|null,
     *     recoveredLegacyMediaFilename: string|null,
     *     recoveredLegacyMediaArtifactId: string|null,
     * }
     */
    public static function resolve(
        PaymentReviewAttempt $attempt,
        ?User $viewer = null,
        bool $allowNonCurrent = false,
    ): array {
        $canPresentAttempt = $allowNonCurrent || $attempt->is_current;

        if ($canPresentAttempt && ! $attempt->proof_file_missing && $attempt->proof_storage_key !== null) {
            return [
                'proofUrl' => route('payment-proofs.show', ['attempt' => $attempt->id]),
                'proofDownloadUrl' => route('payment-proofs.show', ['attempt' => $attempt->id]),
                'proofMimeType' => $attempt->proof_mime_type,
                'proofSizeBytes' => $attempt->proof_size_bytes,
                'proofSha256' => $attempt->proof_sha256,
                'proofFileMissing' => false,
                'isRecoveredLegacyMedia' => false,
                'recoveredLegacyMediaVersion' => null,
                'recoveredLegacyMediaFilename' => null,
                'recoveredLegacyMediaArtifactId' => null,
            ];
        }

        if ($canPresentAttempt) {
            $recoveredArtifact = self::findAuthorizedRecoveredArtifact($attempt, $viewer);

            if ($recoveredArtifact instanceof LegacyMediaArtifact) {
                return [
                    'proofUrl' => route('legacy-media.show', ['artifact' => $recoveredArtifact->id]),
                    'proofDownloadUrl' => route('legacy-media.show', ['artifact' => $recoveredArtifact->id, 'download' => 1]),
                    'proofMimeType' => $recoveredArtifact->detected_mime_type,
                    'proofSizeBytes' => $recoveredArtifact->size_bytes,
                    'proofSha256' => $recoveredArtifact->actual_sha256,
                    'proofFileMissing' => false,
                    'isRecoveredLegacyMedia' => true,
                    'recoveredLegacyMediaVersion' => $recoveredArtifact->content_version,
                    'recoveredLegacyMediaFilename' => $recoveredArtifact->original_basename,
                    'recoveredLegacyMediaArtifactId' => (string) $recoveredArtifact->id,
                ];
            }
        }

        return [
            'proofUrl' => null,
            'proofDownloadUrl' => null,
            'proofMimeType' => $attempt->proof_mime_type,
            'proofSizeBytes' => $attempt->proof_size_bytes,
            'proofSha256' => $attempt->proof_sha256,
            'proofFileMissing' => $attempt->proof_file_missing || $attempt->proof_storage_key === null,
            'isRecoveredLegacyMedia' => false,
            'recoveredLegacyMediaVersion' => null,
            'recoveredLegacyMediaFilename' => null,
            'recoveredLegacyMediaArtifactId' => null,
        ];
    }

    private static function findAuthorizedRecoveredArtifact(
        PaymentReviewAttempt $attempt,
        ?User $viewer,
    ): ?LegacyMediaArtifact {
        $artifacts = $attempt->relationLoaded('recoveredLegacyMediaArtifacts')
            ? $attempt->recoveredLegacyMediaArtifacts
            : $attempt->recoveredLegacyMediaArtifacts()->with('ownerMember:id,standing')->get();

        $submissionMemberId = $attempt->relationLoaded('paymentSubmission')
            ? $attempt->paymentSubmission?->member_id
            : PaymentSubmission::query()->whereKey($attempt->payment_submission_id)->value('member_id');

        foreach ($artifacts as $artifact) {
            if (
                $artifact->disposition !== LegacyMediaDisposition::Recovered
                || $artifact->media_category !== LegacyMediaCategory::Proof
                || $artifact->is_restricted
                || $artifact->owner_member_id === null
                || $artifact->storage_disk === null
                || $artifact->storage_key === null
            ) {
                continue;
            }

            if ($submissionMemberId !== null && $artifact->owner_member_id !== $submissionMemberId) {
                continue;
            }

            if ($viewer instanceof User && ! Gate::forUser($viewer)->allows('retrieve', $artifact)) {
                continue;
            }

            return $artifact;
        }

        return null;
    }
}
