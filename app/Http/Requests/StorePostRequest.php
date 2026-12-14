<?php

namespace App\Http\Requests;

use App\Models\Community;
use App\Services\VideoService;
use Illuminate\Foundation\Http\FormRequest;

class StorePostRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'community_id' => [
                'nullable',
                'integer',
                'exists:communities,id',
                function (string $attribute, mixed $value, \Closure $fail) {
                    $community = Community::find($value);

                    if ($community && $community->isClosed()) {
                        $fail('Komunitas ini telah ditutup oleh Administrator sehingga tidak menerima postingan baru.');
                        return;
                    }

                    $isMember = $this->user()
                        ->joinedCommunities()
                        ->where('communities.id', $value)
                        ->exists();

                    if (! $isMember) {
                        $fail('Kamu harus bergabung ke komunitas ini terlebih dahulu sebelum memposting di sana.');
                    }
                },
            ],

            'title' => ['required', 'string', 'max:255'],
            'content' => ['required', 'string', 'max:500'],

            'images' => ['nullable', 'array', 'max:5'],
            'images.*' => [
                'image',
                'mimes:jpeg,png,jpg,webp',
                'max:2048',
            ],
        ] + VideoService::validationRules();
    }

    public function attributes(): array
    {
        return [
            'community_id' => 'komunitas',
            'title' => 'judul',
            'content' => 'isi diskusi',
            'images' => 'gambar',
            'images.*' => 'gambar',
            'video_path' => 'video',
        ];
    }

    public function messages(): array
    {
        return [
            'images.array' => 'Format gambar tidak valid.',
            'images.max' => 'Maksimal 5 gambar dalam satu postingan.',
            'images.*.image' => 'Setiap file harus berupa gambar.',
            'images.*.mimes' => 'Format gambar harus PNG, JPG, atau WEBP.',
            'images.*.max' => 'Ukuran setiap gambar maksimal 2 MB.',
        ] + VideoService::validationMessages();
    }
}
