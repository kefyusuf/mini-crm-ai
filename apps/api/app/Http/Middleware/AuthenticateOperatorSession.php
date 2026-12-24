<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Laravel\Sanctum\Http\Middleware\AuthenticateSession;
use Symfony\Component\HttpFoundation\Response;

final class AuthenticateOperatorSession extends AuthenticateSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $guard = $this->auth->guard('web');
        if ($request->hasSession()
            && $request->session()->has($guard->getName())
            && ! $request->session()->has('password_hash_web')) {
            // Older sessions cannot prove which password authenticated them.
            $guard->logoutCurrentDevice();
            $request->session()->invalidate();

            throw new AuthenticationException('Unauthenticated.', ['web', 'sanctum']);
        }

        return parent::handle($request, $next);
    }
}
