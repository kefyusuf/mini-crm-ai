<?php

namespace App\Http\Controllers\Auth;

use App\Auth\OperatorPassword;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ChangePasswordController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string', 'current_password:web'],
            'password' => [...OperatorPassword::rules(), 'different:current_password'],
        ]);

        // User's password attribute has the Laravel "hashed" cast.
        // No credentials are returned or written to application logs.
        $request->user()->forceFill([
            'password' => $validated['password'],
        ])->save();

        // Regenerate this browser session after a sensitive account update.
        $request->session()->regenerate(true);

        return response()->noContent();
    }
}
