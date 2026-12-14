<?php

namespace App\Services;

use App\Support\SafeSchema;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class VideoService
{
    public const DISK = 'b2';

    public const MAX_BYTES = 52_428_800; // 50 MB

    public const UPLOAD_URL_TTL_MINUTES = 15;

    public const UPLOAD_TOKEN_TTL_MINUTES = 60;

    public const ALLOWED_MIME_TYPES = [
        'video/mp4',
        'video/webm',
        'video/quicktime',
    ];

    public const ALLOWED_EXTENSIONS = [
        'mp4',
        'webm',
        'mov',
    ];

    private const MIME_BY_EXTENSION = [
        'mp4' => 'video/mp4',
        'webm' => 'video/webm',
        'mov' => 'video/quicktime',
    ];

    private const EXTENSION_BY_MIME = [
        'video/mp4' => 'mp4',
        'video/webm' => 'webm',
        'video/quicktime' => 'mov',
    ];

    public static function disk(): string
    {
        return self::DISK;
    }

    public static function isConfigured(): bool
    {
        $config = config('filesystems.disks.'.self::DISK);

        if (! is_array($config)) {
            return false;
        }

        if (($config['driver'] ?? null) !== 's3') {
            return true;
        }

        if (
            filled($config['key'] ?? null)
            && filled($config['secret'] ?? null)
            && filled($config['bucket'] ?? null)
            && filled($config['endpoint'] ?? null)
        ) {
            return true;
        }

        try {
            return ! (Storage::disk(self::DISK) instanceof AwsS3V3Adapter);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Validate and normalize video MIME type and file extension.
     *
     * @return array{mime_type: string, extension: string}|null
     */
    public static function normalizeMimeAndExtension(string $filename, ?string $mimeType): ?array
    {
        $extension = strtolower((string) pathinfo($filename, PATHINFO_EXTENSION));
        $mime = strtolower(trim((string) strtok((string) $mimeType, ';')));

        if ($extension !== '' && ! in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
            return null;
        }

        if ($mime !== '' && $mime !== 'application/octet-stream' && ! in_array($mime, self::ALLOWED_MIME_TYPES, true)) {
            return null;
        }

        if ($extension === '' && $mime !== '' && isset(self::EXTENSION_BY_MIME[$mime])) {
            $extension = self::EXTENSION_BY_MIME[$mime];
        }

        if ($extension === '') {
            return null;
        }

        if ($mime === '' || $mime === 'application/octet-stream') {
            $mime = self::MIME_BY_EXTENSION[$extension];
        }

        return [
            'mime_type' => $mime,
            'extension' => $extension,
        ];
    }

    public static function isValidUserVideoPath(string $path, int $userId): bool
    {
        $pattern = '/^post-videos\/'.$userId.'\/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\.(mp4|webm|mov)$/i';

        return (bool) preg_match($pattern, $path);
    }

    /**
     * Generate a presigned Backblaze B2 PUT URL and an encrypted upload verification token.
     *
     * @return array{
     *     upload_url: string,
     *     headers: array<string, string>,
     *     path: string,
     *     mime_type: string,
     *     size: int,
     *     upload_token: string,
     *     max_bytes: int
     * }
     */
    public static function createPresignedUpload(int $userId, string $filename, ?string $mimeType, int $size): array
    {
        $normalized = self::normalizeMimeAndExtension($filename, $mimeType);
        if (! $normalized) {
            throw ValidationException::withMessages([
                'filename' => 'Format video harus MP4, WebM, atau MOV.',
            ]);
        }

        if ($size <= 0 || $size > self::MAX_BYTES) {
            throw ValidationException::withMessages([
                'size' => 'Ukuran video maksimal 50 MB.',
            ]);
        }

        $path = 'post-videos/'.$userId.'/'.Str::uuid().'.'.$normalized['extension'];

        $presigned = Storage::disk(self::DISK)->temporaryUploadUrl(
            $path,
            now()->addMinutes(self::UPLOAD_URL_TTL_MINUTES),
            [
                'ContentType' => $normalized['mime_type'],
            ]
        );

        $headers = [];
        foreach (($presigned['headers'] ?? []) as $headerName => $headerValue) {
            if (strtolower((string) $headerName) === 'host') {
                continue;
            }

            $headers[(string) $headerName] = is_array($headerValue)
                ? (string) ($headerValue[0] ?? '')
                : (string) $headerValue;
        }
        $headers['Content-Type'] = $normalized['mime_type'];

        $token = Crypt::encryptString(json_encode([
            'user_id' => $userId,
            'path' => $path,
            'mime_type' => $normalized['mime_type'],
            'size' => $size,
            'expires_at' => now()->addMinutes(self::UPLOAD_TOKEN_TTL_MINUTES)->timestamp,
        ], JSON_THROW_ON_ERROR));

        return [
            'upload_url' => (string) $presigned['url'],
            'headers' => $headers,
            'path' => $path,
            'mime_type' => $normalized['mime_type'],
            'size' => $size,
            'upload_token' => $token,
            'max_bytes' => self::MAX_BYTES,
        ];
    }

    /**
     * Verify the encrypted upload token matches the user and object path.
     *
     * @return array{path: string, mime_type: string, size: int}|null
     */
    public static function verifyUploadToken(?string $token, int $userId, string $path): ?array
    {
        if (! $token || ! self::isValidUserVideoPath($path, $userId)) {
            return null;
        }

        try {
            $payload = json_decode(Crypt::decryptString($token), true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return null;
        }

        if (! is_array($payload)) {
            return null;
        }

        if (
            (int) ($payload['user_id'] ?? 0) !== $userId
            || ($payload['path'] ?? null) !== $path
            || (int) ($payload['expires_at'] ?? 0) < now()->timestamp
        ) {
            return null;
        }

        $mimeType = (string) ($payload['mime_type'] ?? '');
        $size = (int) ($payload['size'] ?? 0);

        if (! in_array($mimeType, self::ALLOWED_MIME_TYPES, true) || $size <= 0 || $size > self::MAX_BYTES) {
            return null;
        }

        return [
            'path' => $path,
            'mime_type' => $mimeType,
            'size' => $size,
        ];
    }

    /**
     * Validate and verify an uploaded video referenced by a post form submission.
     *
     * @return array{video_path: string, video_mime_type: string, video_size: int}|null
     *
     * @throws ValidationException
     */
    public static function resolveValidatedVideo(Request $request, string $errorKey = 'video_path'): ?array
    {
        $videoPath = trim((string) $request->input('video_path', ''));
        if ($videoPath === '') {
            return null;
        }

        if (! SafeSchema::hasColumn('posts', 'video_path')) {
            throw ValidationException::withMessages([
                $errorKey => 'Fitur video belum aktif di database. Jalankan php artisan migrate terlebih dahulu.',
            ]);
        }

        if (! self::isConfigured()) {
            throw ValidationException::withMessages([
                $errorKey => 'Storage Backblaze B2 belum dikonfigurasi.',
            ]);
        }

        $userId = (int) $request->user()?->id;
        $tokenData = self::verifyUploadToken($request->input('video_upload_token'), $userId, $videoPath);

        if (! $tokenData) {
            throw ValidationException::withMessages([
                $errorKey => 'Token unggahan video tidak valid atau kedaluwarsa. Silakan unggah ulang video.',
            ]);
        }

        try {
            $disk = Storage::disk(self::DISK);

            if (! $disk->exists($videoPath)) {
                throw ValidationException::withMessages([
                    $errorKey => 'Video belum selesai diunggah ke Backblaze B2. Silakan unggah ulang.',
                ]);
            }

            $actualSize = (int) $disk->size($videoPath);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable) {
            throw ValidationException::withMessages([
                $errorKey => 'Gagal memverifikasi file video di Backblaze B2.',
            ]);
        }

        if ($actualSize <= 0 || $actualSize > self::MAX_BYTES) {
            self::delete($videoPath);

            throw ValidationException::withMessages([
                $errorKey => 'Ukuran video tidak valid atau melebihi batas maksimal 50 MB.',
            ]);
        }

        return [
            'video_path' => $videoPath,
            'video_mime_type' => $tokenData['mime_type'],
            'video_size' => $actualSize,
        ];
    }

    public static function validationRules(): array
    {
        return [
            'video_path' => ['nullable', 'string', 'max:255'],
            'video_mime_type' => ['nullable', 'string', 'max:100'],
            'video_size' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_BYTES],
            'video_upload_token' => ['nullable', 'string', 'max:2048', 'required_with:video_path'],
        ];
    }

    public static function validationMessages(): array
    {
        return [
            'video_upload_token.required_with' => 'Token unggahan video wajib disertakan.',
            'video_size.max' => 'Ukuran video maksimal 50 MB.',
        ];
    }

    /**
     * Generate a short-lived signed URL for private Backblaze B2 video playback.
     */
    public static function url(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        if (! self::isConfigured()) {
            return null;
        }

        try {
            $disk = Storage::disk(self::DISK);
            if (! $disk->providesTemporaryUrls()) {
                return null;
            }

            $ttl = max(5, (int) config('filesystems.disks.'.self::DISK.'.signed_url_ttl', 60));

            return $disk->temporaryUrl($path, now()->addMinutes($ttl));
        } catch (\Throwable) {
            return null;
        }
    }

    public static function delete(?string $path): void
    {
        if (! $path || ! self::isConfigured()) {
            return;
        }

        try {
            $disk = Storage::disk(self::DISK);
            if ($disk->exists($path)) {
                $disk->delete($path);
            }
        } catch (\Throwable) {
        }
    }

    public static function formatBytes(?int $bytes): ?string
    {
        if ($bytes === null || $bytes <= 0) {
            return null;
        }

        if ($bytes >= 1_048_576) {
            return number_format($bytes / 1_048_576, 1).' MB';
        }

        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 0).' KB';
        }

        return $bytes.' B';
    }
}
