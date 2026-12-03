<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('username')) {
            $this->merge([
                'username' => strtolower(trim((string) $this->input('username'))),
            ]);

            return;
        }

        if ($this->filled('name')) {
            $this->merge([
                'username' => self::generateUniqueUsername((string) $this->input('name')),
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'username' => [
                'required',
                'string',
                'min:3',
                'max:40',
                'regex:/^[a-zA-Z0-9_.]+$/',
                'unique:' . User::class . ',username',
            ],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:' . User::class],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ];
    }

    public function messages(): array
    {
        return [
            'username.required' => 'Username wajib diisi.',
            'username.min' => 'Username minimal 3 karakter.',
            'username.max' => 'Username maksimal 40 karakter.',
            'username.regex' => 'Username hanya boleh huruf, angka, titik (.), dan garis bawah (_).',
            'username.unique' => 'Username tersebut sudah terpakai, pilih username lain.',
        ];
    }

    /**
     * Generate a unique lowercase username from a display name.
     */
    public static function generateUniqueUsername(string $name): string
    {
        $base = Str::slug(trim($name), '');
        if ($base === '' || strlen($base) < 3) {
            $base = 'user' . random_int(100, 999);
        }

        $base = strtolower(substr($base, 0, 30));
        $username = $base;
        $counter = 1;

        while (User::where('username', $username)->exists()) {
            $username = $base . $counter;
            $counter++;
        }

        return $username;
    }
}
