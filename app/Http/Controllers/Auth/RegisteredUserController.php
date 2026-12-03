<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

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
            return $this->suggestUsernameResponse((string) $request->query('name', ''));
        }

        return $this->checkUsernameAvailabilityResponse((string) $request->query('username', ''));
    }

    /**
     * Handle an incoming registration request.
     */
    public function store(RegisterRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $user = User::create([
            'name' => $validated['name'],
            'username' => strtolower($validated['username']),
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
        ]);

        event(new Registered($user));

        Auth::login($user, remember: true);

        $request->session()->regenerate();

        return redirect()->intended(route('dashboard', absolute: false));
    }

    private function suggestUsernameResponse(string $name): JsonResponse
    {
        return response()->json([
            'username' => RegisterRequest::generateUniqueUsername($name),
            'available' => true,
            'message' => 'Username tersedia',
        ]);
    }

    private function checkUsernameAvailabilityResponse(string $rawUsername): JsonResponse
    {
        $username = strtolower(trim($rawUsername));
        $formatError = $this->validateUsernameFormat($username);

        if ($formatError !== null) {
            return response()->json([
                'available' => false,
                'message' => $formatError,
            ]);
        }

        $exists = User::where('username', $username)->exists();

        return response()->json([
            'available' => ! $exists,
            'message' => $exists ? 'Username sudah digunakan, pilih yang lain.' : 'Username tersedia',
        ]);
    }

    /**
     * Validate manual username format and return an error message if invalid.
     */
    private function validateUsernameFormat(string $username): ?string
    {
        return match (true) {
            strlen($username) < 3 => 'Minimal 3 karakter.',
            strlen($username) > 40 => 'Maksimal 40 karakter.',
            ! preg_match('/^[a-z0-9_.]+$/', $username) => 'Hanya huruf, angka, titik (.), dan (_).',
            default => null,
        };
    }
}
