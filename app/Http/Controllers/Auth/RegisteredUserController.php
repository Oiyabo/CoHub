<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;

class RegisteredUserController extends Controller
{
    /**
     * Display the registration view.
     */
    public function create(): RedirectResponse
    {
        return redirect('/?auth=register');
    }

    /**
     * Check or generate unique username via API.
     */
    public function checkUsername(Request $request): JsonResponse
    {
        if ($request->has('name')) {
            return response()->json([
                'username' => $this->generateUniqueUsername((string) $request->query('name', '')),
                'available' => true,
                'message' => 'Username tersedia',
            ]);
        }

        $username = strtolower(trim((string) $request->query('username', '')));
        $formatError = $this->validateUsernameFormat($username);

        if ($formatError !== null) {
            return response()->json([
                'available' => false,
                'message' => $formatError,
            ]);
        }

        $exists = User::where('username', $username)->exists();

        return response()->json([
            'available' => !$exists,
            'message' => $exists ? 'Username sudah digunakan, pilih yang lain.' : 'Username tersedia',
        ]);
    }

    /**
     * Handle an incoming registration request.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        if ($request->filled('username')) {
            $request->merge([
                'username' => strtolower(trim((string) $request->input('username'))),
            ]);
        } elseif ($request->filled('name')) {
            $request->merge([
                'username' => $this->generateUniqueUsername((string) $request->input('name')),
            ]);
        }

        $validated = $request->validate([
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
        ], [
            'username.required' => 'Username wajib diisi.',
            'username.min' => 'Username minimal 3 karakter.',
            'username.max' => 'Username maksimal 40 karakter.',
            'username.regex' => 'Username hanya boleh huruf, angka, titik (.), dan garis bawah (_).',
            'username.unique' => 'Username tersebut sudah terpakai, pilih username lain.',
        ]);

        $user = User::create([
            'name' => $validated['name'],
            'username' => strtolower($validated['username']),
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
        ]);

        event(new Registered($user));

        Auth::login($user, remember: true);

        $request->session()->regenerate();

        return redirect(route('dashboard', absolute: false));
    }

    /**
     * Generate a unique lowercase username from a display name.
     */
    private function generateUniqueUsername(string $name): string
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

    /**
     * Validate manual username format and return an error message if invalid.
     */
    private function validateUsernameFormat(string $username): ?string
    {
        return match (true) {
            strlen($username) < 3 => 'Minimal 3 karakter.',
            strlen($username) > 40 => 'Maksimal 40 karakter.',
            !preg_match('/^[a-z0-9_.]+$/', $username) => 'Hanya huruf, angka, titik (.), dan (_).',
            default => null,
        };
    }
}
