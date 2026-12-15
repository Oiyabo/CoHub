<?php

namespace App\Http\Requests;

use App\Http\Controllers\PollController;
use App\Services\VideoService;
use Illuminate\Foundation\Http\FormRequest;

class UpdatePostRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('post')) ?? false;
    }

    protected function prepareForValidation(): void
    {
        if ($this->boolean('poll_enabled') && ! $this->boolean('remove_poll')) {
            $question = trim((string) $this->input('poll_question', ''));
            if ($question === '') {
                $question = trim((string) $this->input('title', ''));
            }

            $this->merge([
                'poll_question' => $question,
                'poll_options' => PollController::cleanOptions($this->input('poll_options', [])),
            ]);
        }
    }

    public function rules(): array
    {
        $post = $this->route('post');
        $pollEnabled = $this->boolean('poll_enabled') && ! $this->boolean('remove_poll');

        return array_merge([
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
        ], VideoService::validationRules(), PollController::validationRules($pollEnabled, $post));
    }

    public function attributes(): array
    {
        return [
            'title' => 'judul',
            'content' => 'isi diskusi',
            'images' => 'gambar',
            'images.*' => 'gambar',
            'video_path' => 'video',
            'poll_question' => 'pertanyaan polling',
            'poll_options' => 'opsi polling',
            'poll_options.*' => 'opsi polling',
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
            'poll_question.required' => 'Pertanyaan polling wajib diisi.',
            'poll_options.required' => 'Polling membutuhkan minimal 2 opsi pilihan.',
            'poll_options.min' => 'Polling membutuhkan minimal 2 opsi pilihan.',
            'poll_options.max' => 'Maksimal 8 opsi dalam satu polling.',
            'poll_options.*.distinct' => 'Setiap opsi polling harus berbeda.',
        ] + VideoService::validationMessages();
    }
}
