<?php

namespace App\Http\Requests;

use App\Http\Controllers\PollController;
use App\Models\Community;
use App\Services\VideoService;
use Illuminate\Foundation\Http\FormRequest;

class StorePostRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        if ($this->boolean('poll_enabled')) {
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
        return array_merge([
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
        ], VideoService::validationRules(), PollController::validationRules($this->boolean('poll_enabled')));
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
            'poll_question' => 'pertanyaan polling',
            'poll_options' => 'opsi polling',
            'poll_options.*' => 'opsi polling',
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
            'poll_question.required' => 'Pertanyaan polling wajib diisi.',
            'poll_options.required' => 'Polling membutuhkan minimal 2 opsi pilihan.',
            'poll_options.min' => 'Polling membutuhkan minimal 2 opsi pilihan.',
            'poll_options.max' => 'Maksimal 8 opsi dalam satu polling.',
            'poll_options.*.distinct' => 'Setiap opsi polling harus berbeda.',
        ] + VideoService::validationMessages();
    }
}
