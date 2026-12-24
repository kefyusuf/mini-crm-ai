<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ValidateCrmIdentifiers
{
    private const MAX_ID = '9223372036854775807';

    public function handle(Request $request, Closure $next): Response
    {
        foreach (['customer', 'ticket', 'analysis'] as $parameter) {
            $value = $request->route($parameter);
            if ($value === null) {
                continue;
            }

            abort_unless(is_string($value) && ctype_digit($value), 404);
            $digits = ltrim($value, '0');
            $length = strlen($digits);
            abort_if($length === 0 || $length > 19 || ($length === 19 && strcmp($digits, self::MAX_ID) > 0), 404);
        }

        return $next($request);
    }
}
