<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\ViewErrorBag;

class AuthModalState
{
    private const ALLOWED_MODALS = ['login', 'register', 'forgot', 'reset'];

    /**
     * Determine active auth modal and per-modal error ownership for the current request.
     *
     * @return array{
     *     initialModal: ?string,
     *     isLogin: bool,
     *     isRegister: bool,
     *     isForgot: bool,
     *     isReset: bool,
     * }
     */
    public static function resolve(Request $request, ViewErrorBag $errors): array
    {
        if ($request->user() !== null) {
            return [
                'initialModal' => null,
                'isLogin' => false,
                'isRegister' => false,
                'isForgot' => false,
                'isReset' => false,
            ];
        }

        $authForm = $request->old('_auth_form');
        $sessionModal = $request->session()->get('auth_modal');

        $isRegister = $authForm === 'register'
            || $errors->has('name')
            || $errors->has('username')
            || $errors->has('password_confirmation')
            || $request->old('password_confirmation') !== null;

        $isReset = $authForm === 'reset'
            || $request->routeIs('password.reset');

        $isForgot = $authForm === 'forgot'
            || $sessionModal === 'forgot'
            || $request->session()->has('forgot_status')
            || ($request->routeIs('password.*') && ! $isReset);

        $isLogin = $authForm === 'login'
            || $sessionModal === 'login'
            || (! $isRegister && ! $isForgot && ! $isReset && $errors->any());

        $requestedAuth = $request->query('auth');
        $hasValidQueryAuth = is_string($requestedAuth) && in_array($requestedAuth, self::ALLOWED_MODALS, true);

        $initialModal = match (true) {
            $isReset => 'reset',
            $isRegister => 'register',
            $isForgot => 'forgot',
            $isLogin => 'login',
            $hasValidQueryAuth => $requestedAuth,
            default => null,
        };

        return [
            'initialModal' => $initialModal,
            'isLogin' => $isLogin,
            'isRegister' => $isRegister,
            'isForgot' => $isForgot,
            'isReset' => $isReset,
        ];
    }
}
