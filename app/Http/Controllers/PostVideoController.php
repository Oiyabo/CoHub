<?php

namespace App\Http\Controllers;

use App\Models\Post;
use App\Services\VideoService;
use App\Support\SafeSchema;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class PostVideoController extends Controller
{
    public function presign(Request $request): JsonResponse
    {
        if (! SafeSchema::hasColumn('posts', 'video_path')) {
            return response()->json([
                'message' => 'Fitur video belum aktif di database. Jalankan php artisan migrate terlebih dahulu.',
            ], 503);
        }

        if (! VideoService::isConfigured()) {
            return response()->json([
                'message' => 'Storage Backblaze B2 belum dikonfigurasi di server.',
            ], 503);
        }

        $validated = $request->validate([
            'filename' => ['required', 'string', 'max:255'],
            'content_type' => ['nullable', 'string', 'max:100'],
            'size' => ['required', 'integer', 'min:1', 'max:'.VideoService::MAX_BYTES],
        ], [
            'filename.required' => 'Nama file video wajib diisi.',
            'size.required' => 'Ukuran video wajib diisi.',
            'size.min' => 'File video tidak boleh kosong.',
            'size.max' => 'Ukuran video maksimal 50 MB.',
        ]);

        try {
            $payload = VideoService::createPresignedUpload(
                userId: (int) $request->user()->id,
                filename: $validated['filename'],
                mimeType: $validated['content_type'] ?? null,
                size: (int) $validated['size'],
            );
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::warning('Failed to create Backblaze B2 presigned video upload URL.', [
                'user_id' => $request->user()?->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'message' => 'Gagal menyiapkan URL unggahan video ke Backblaze B2.',
            ], 500);
        }

        return response()->json($payload);
    }

    public function discard(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'video_path' => ['required', 'string', 'max:255'],
            'video_upload_token' => ['required', 'string', 'max:2048'],
        ]);

        $verified = VideoService::verifyUploadToken(
            $validated['video_upload_token'],
            (int) $request->user()->id,
            $validated['video_path'],
        );

        if (! $verified) {
            return response()->json([
                'message' => 'Token unggahan video tidak valid.',
            ], 422);
        }

        $isAttachedToPost = SafeSchema::hasColumn('posts', 'video_path')
            && Post::where('video_path', $verified['path'])->exists();

        if (! $isAttachedToPost) {
            VideoService::delete($verified['path']);
        }

        return response()->json([
            'deleted' => ! $isAttachedToPost,
        ]);
    }
}
