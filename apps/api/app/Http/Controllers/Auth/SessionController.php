<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

// Session endpoints must always use the stateful web guard, even after an
// auth:sanctum request changes the Auth manager's default guard in tests.
final class SessionController extends Controller
{
    private const ACCOUNT_ATTEMPTS = 5;

    private const ACCOUNT_WINDOW_SECONDS = 60;

    public function store(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $accountKey = 'login-account:'.hash_hmac(
            'sha256',
            mb_strtolower($credentials['email']),
            (string) config('app.key'),
        );
        // Reserve an attempt before checking the password so concurrent
        // requests can't all pass the quota check with the same counter value.
        if (RateLimiter::hit($accountKey, self::ACCOUNT_WINDOW_SECONDS) > self::ACCOUNT_ATTEMPTS) {
            return response()->json(['message' => 'Too many login attempts.'], 429, [
                'Retry-After' => (string) max(1, RateLimiter::availableIn($accountKey)),
            ]);
        }

        if (! Auth::guard('web')->attempt($credentials)) {
            throw ValidationException::withMessages([
                'email' => ['The provided credentials are incorrect.'],
            ]);
        }

        RateLimiter::clear($accountKey);
        $request->session()->regenerate();

        return response()->json([
            'data' => Auth::guard('web')->user()->only(['id', 'name', 'email']),
        ]);
    }

    public function destroy(Request $request): Response
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }
}
