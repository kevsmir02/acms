<?php

namespace App\Support\Elections;

use App\Models\ElectionCandidate;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ElectionCandidatePhotoStorage
{
    public const string DISK = 'election_candidate_photos';

    public const int MAX_SIZE_BYTES = 5 * 1024 * 1024;

    /** @var array<string, string> */
    private const array ALLOWED_MIME_TO_EXT = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    /**
     * @return array{
     *     disk: string,
     *     storage_key: string,
     *     original_filename: string,
     *     mime_type: string,
     *     size_bytes: int,
     *     sha256: string,
     * }
     */
    public function storeUploadedPhoto(UploadedFile $file, int $electionId): array
    {
        if (! $file->isValid()) {
            throw ValidationException::withMessages([
                'photo' => 'The uploaded candidate photograph could not be read.',
            ]);
        }

        $realPath = $file->getRealPath();

        if ($realPath === false || ! is_file($realPath)) {
            throw ValidationException::withMessages([
                'photo' => 'The uploaded candidate photograph is unavailable.',
            ]);
        }

        $bytes = file_get_contents($realPath);

        if ($bytes === false || $bytes === '') {
            throw ValidationException::withMessages([
                'photo' => 'The uploaded candidate photograph is empty.',
            ]);
        }

        $sizeBytes = strlen($bytes);

        if ($sizeBytes > self::MAX_SIZE_BYTES) {
            throw ValidationException::withMessages([
                'photo' => 'Candidate photograph must not exceed 5 MB.',
            ]);
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $detectedMime = $finfo->buffer($bytes);

        if (! is_string($detectedMime) || ! isset(self::ALLOWED_MIME_TO_EXT[$detectedMime])) {
            throw ValidationException::withMessages([
                'photo' => 'Candidate photograph must be a valid JPEG, PNG, or WebP image.',
            ]);
        }

        $imageInfo = @getimagesizefromstring($bytes);

        if ($imageInfo === false) {
            throw ValidationException::withMessages([
                'photo' => 'Candidate photograph image content could not be verified.',
            ]);
        }

        $extension = self::ALLOWED_MIME_TO_EXT[$detectedMime];
        $storageKey = sprintf('election-%d/%s.%s', $electionId, Str::uuid()->toString(), $extension);
        $sha256 = hash('sha256', $bytes);
        $originalName = mb_substr(basename($file->getClientOriginalName() ?: ('candidate.'.$extension)), 0, 255);

        Storage::disk(self::DISK)->put($storageKey, $bytes);

        return [
            'disk' => self::DISK,
            'storage_key' => $storageKey,
            'original_filename' => $originalName,
            'mime_type' => $detectedMime,
            'size_bytes' => $sizeBytes,
            'sha256' => $sha256,
        ];
    }

    public function deleteQuietly(?string $disk, ?string $storageKey): void
    {
        if ($disk === null || $storageKey === null) {
            return;
        }

        Storage::disk($disk)->delete($storageKey);
    }

    public function streamResponse(ElectionCandidate $candidate): StreamedResponse
    {
        if (
            $candidate->photo_disk === null
            || $candidate->photo_storage_key === null
            || $candidate->photo_mime_type === null
            || ! Storage::disk($candidate->photo_disk)->exists($candidate->photo_storage_key)
        ) {
            abort(404);
        }

        $disk = Storage::disk($candidate->photo_disk);
        $stream = $disk->readStream($candidate->photo_storage_key);

        if (! is_resource($stream)) {
            abort(404);
        }

        return response()->stream(
            static function () use ($stream): void {
                fpassthru($stream);
                fclose($stream);
            },
            200,
            [
                'Content-Type' => $candidate->photo_mime_type,
                'Content-Disposition' => 'inline',
                'Cache-Control' => 'private, no-store, max-age=0',
                'X-Content-Type-Options' => 'nosniff',
            ],
        );
    }
}
