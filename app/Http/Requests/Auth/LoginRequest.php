<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'login' => ['required_without:email', 'string'],
            'email' => ['required_without:login', 'string'],
            'password' => ['required', 'string'],
        ];
    }

    public function attributes(): array
    {
        return [
            'login' => 'email atau username',
            'email' => 'email atau username',
        ];
    }

    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        $login = Str::lower(trim((string) ($this->input('login') ?? $this->input('email'))));
        $password = (string) $this->input('password');

        $candidate = $login === ''
            ? null
            : User::query()
                ->whereRaw('LOWER(email) = ?', [$login])
                ->orWhere(function ($query) use ($login) {
                    $query->whereNotNull('username')
                        ->whereRaw('LOWER(username) = ?', [$login]);
                })
                ->first();

        $authenticated = $candidate !== null
            && Auth::attempt(['id' => $candidate->id, 'password' => $password], $this->boolean('remember'));

        if (! $authenticated) {
            RateLimiter::hit($this->throttleKey());

            throw ValidationException::withMessages([
                $this->errorKey() => trans('auth.failed'),
            ]);
        }

        if (Auth::user()->isBlocked()) {
            Auth::guard('web')->logout();
            $this->session()->invalidate();
            $this->session()->regenerateToken();
            RateLimiter::clear($this->throttleKey());

            throw ValidationException::withMessages([
                $this->errorKey() => 'Akun Anda telah diblokir oleh Administrator.',
            ]);
        }

        RateLimiter::clear($this->throttleKey());
    }

    public function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            $this->errorKey() => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    public function throttleKey(): string
    {
        $login = trim((string) ($this->input('login') ?? $this->input('email')));

        return Str::transliterate(Str::lower($login) . '|' . $this->ip());
    }

    private function errorKey(): string
    {
        return $this->has('login') ? 'login' : 'email';
    }
}
