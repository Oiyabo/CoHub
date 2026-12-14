<?php

namespace App\Http\Requests;

use App\Services\VideoService;
use Illuminate\Foundation\Http\FormRequest;

class UpdatePostRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('post')) ?? false;
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'content' => ['required', 'string', 'max:500'],

            'images' => ['nullable', 'array', 'max:5'],
            'images.*' => [
                'image',
                'mimes:jpeg,png,jpg,webp',
                'max:2048',
            ],

            'remove_image' => ['nullable', 'boolean'],

            'remove_images' => ['nullable', 'array'],
            'remove_images.*' => ['integer', 'distinct'],

            'remove_video' => ['nullable', 'boolean'],

            'action' => ['nullable', 'in:publish'],
        ] + VideoService::validationRules();
    }

    public function attributes(): array
    {
        return [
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
            'images.max' => 'Maksimal 5 gambar dalam satu kali unggah.',
            'images.*.image' => 'Setiap file harus berupa gambar.',
            'images.*.mimes' => 'Format gambar harus PNG, JPG, atau WEBP.',
            'images.*.max' => 'Ukuran setiap gambar maksimal 2 MB.',
            'remove_image.boolean' => 'Pilihan hapus gambar tidak valid.',
            'remove_images.*.distinct' => 'Gambar yang dipilih tidak valid.',
            'remove_video.boolean' => 'Pilihan hapus video tidak valid.',
        ] + VideoService::validationMessages();
    }
}
