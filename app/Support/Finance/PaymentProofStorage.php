<?php

namespace App\Support\Finance;

use App\Models\PaymentReviewAttempt;
use finfo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class PaymentProofStorage
{
    /** @var array<string, list<string>> */
    public const array ALLOWED_MIME_EXTENSIONS = [
        'image/jpeg' => ['jpg', 'jpeg'],
        'image/png' => ['png'],
        'image/webp' => ['webp'],
        'application/pdf' => ['pdf'],
    ];

    /** @var array<string, string> */
    public const array CANONICAL_EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
    ];

    public function diskName(): string
    {
        $disk = config('acms.payment_proofs.disk', 'payment_proofs');

        return is_string($disk) && $disk !== '' ? $disk : 'payment_proofs';
    }

    public function maxSizeBytes(): int
    {
        $configured = (int) config('acms.payment_proofs.max_size_bytes', 10 * 1024 * 1024);

        return $configured > 0 ? $configured : 10 * 1024 * 1024;
    }

    public function validate(UploadedFile $file): ValidatedPaymentProof
    {
        if (! $file->isValid()) {
            throw ValidationException::withMessages([
                'proof_file' => 'The payment proof file failed to upload cleanly.',
            ]);
        }

        $realPath = $file->getRealPath();

        if (! is_string($realPath) || $realPath === '' || ! is_readable($realPath)) {
            throw ValidationException::withMessages([
                'proof_file' => 'The uploaded payment proof file could not be inspected.',
            ]);
        }

        $sizeBytes = filesize($realPath);

        if ($sizeBytes === false || $sizeBytes <= 0) {
            throw ValidationException::withMessages([
                'proof_file' => 'The uploaded payment proof file cannot be empty.',
            ]);
        }

        $maxSizeBytes = $this->maxSizeBytes();

        if ($sizeBytes > $maxSizeBytes) {
            throw ValidationException::withMessages([
                'proof_file' => sprintf(
                    'The payment proof file must not exceed %s.',
                    $this->formatByteLimit($maxSizeBytes),
                ),
            ]);
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $detectedMime = $finfo->file($realPath);

        if (! is_string($detectedMime) || ! isset(self::CANONICAL_EXTENSIONS[$detectedMime])) {
            throw ValidationException::withMessages([
                'proof_file' => 'Upload a valid JPEG, PNG, WebP, or PDF payment proof file.',
            ]);
        }

        if (! $this->verifyTrueContent($realPath, $detectedMime)) {
            throw ValidationException::withMessages([
                'proof_file' => 'The uploaded file content does not match a valid JPEG, PNG, WebP, or PDF file.',
            ]);
        }

        $clientExtension = strtolower(trim($file->getClientOriginalExtension()));
        $allowedExtensions = self::ALLOWED_MIME_EXTENSIONS[$detectedMime];

        if ($clientExtension !== '' && ! in_array($clientExtension, $allowedExtensions, true)) {
            throw ValidationException::withMessages([
                'proof_file' => 'The uploaded file extension does not match its detected file type.',
            ]);
        }

        $sha256 = hash_file('sha256', $realPath);

        if (! is_string($sha256) || strlen($sha256) !== 64) {
            throw new RuntimeException('Unable to compute SHA-256 digest for payment proof.');
        }

        return new ValidatedPaymentProof(
            sourcePath: $realPath,
            mimeType: $detectedMime,
            canonicalExtension: self::CANONICAL_EXTENSIONS[$detectedMime],
            sizeBytes: $sizeBytes,
            sha256: $sha256,
        );
    }

    public function store(ValidatedPaymentProof $proof): StoredPaymentProof
    {
        $disk = $this->diskName();
        $storageKey = sprintf('%s.%s', Str::uuid()->toString(), $proof->canonicalExtension);

        $stream = fopen($proof->sourcePath, 'rb');

        if ($stream === false) {
            throw new RuntimeException('Unable to read validated payment proof file.');
        }

        try {
            $written = Storage::disk($disk)->put($storageKey, $stream, [
                'visibility' => 'private',
            ]);
        } finally {
            fclose($stream);
        }

        if ($written === false) {
            throw new RuntimeException('Unable to write payment proof file to private storage.');
        }

        return new StoredPaymentProof(
            disk: $disk,
            storageKey: $storageKey,
            mimeType: $proof->mimeType,
            sizeBytes: $proof->sizeBytes,
            sha256: $proof->sha256,
        );
    }

    public function deleteQuietly(StoredPaymentProof $stored): void
    {
        try {
            Storage::disk($stored->disk)->delete($stored->storageKey);
        } catch (Throwable) {
            Log::error('Failed to clean up private payment proof artifact after transaction failure.');
        }
    }

    public function streamResponse(PaymentReviewAttempt $attempt): StreamedResponse
    {
        if (
            $attempt->proof_file_missing
            || $attempt->proof_disk === null
            || $attempt->proof_storage_key === null
            || $attempt->proof_mime_type === null
        ) {
            abort(404);
        }

        $disk = Storage::disk($attempt->proof_disk);

        if (! $disk->exists($attempt->proof_storage_key)) {
            abort(404);
        }

        $stream = $disk->readStream($attempt->proof_storage_key);

        if ($stream === null) {
            abort(404);
        }

        $extension = self::CANONICAL_EXTENSIONS[$attempt->proof_mime_type] ?? 'bin';
        $headers = [
            'Content-Type' => $attempt->proof_mime_type,
            'Content-Disposition' => sprintf(
                'inline; filename="payment-proof-sub-%d-attempt-%d.%s"',
                $attempt->payment_submission_id,
                $attempt->attempt_number,
                $extension,
            ),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ];

        if ($attempt->proof_size_bytes !== null && $attempt->proof_size_bytes > 0) {
            $headers['Content-Length'] = (string) $attempt->proof_size_bytes;
        }

        return response()->stream(static function () use ($stream): void {
            try {
                fpassthru($stream);
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }
        }, 200, $headers);
    }

    private function verifyTrueContent(string $realPath, string $detectedMime): bool
    {
        $handle = fopen($realPath, 'rb');

        if ($handle === false) {
            return false;
        }

        try {
            $header = fread($handle, 16);
        } finally {
            fclose($handle);
        }

        if (! is_string($header) || $header === '') {
            return false;
        }

        if ($detectedMime === 'application/pdf') {
            return str_starts_with($header, '%PDF-');
        }

        $imageInfo = @getimagesize($realPath);

        if ($imageInfo === false) {
            return false;
        }

        return match ($detectedMime) {
            'image/jpeg' => str_starts_with($header, "\xFF\xD8\xFF") && $imageInfo[2] === IMAGETYPE_JPEG,
            'image/png' => str_starts_with($header, "\x89PNG\r\n\x1A\n") && $imageInfo[2] === IMAGETYPE_PNG,
            'image/webp' => str_starts_with($header, 'RIFF')
                && strlen($header) >= 12
                && substr($header, 8, 4) === 'WEBP'
                && $imageInfo[2] === IMAGETYPE_WEBP,
            default => false,
        };
    }

    private function formatByteLimit(int $bytes): string
    {
        if ($bytes >= 1024 * 1024 && $bytes % (1024 * 1024) === 0) {
            return sprintf('%d MB', intdiv($bytes, 1024 * 1024));
        }

        if ($bytes >= 1024) {
            return sprintf('%d KB', intdiv($bytes, 1024));
        }

        return sprintf('%d bytes', $bytes);
    }
}
