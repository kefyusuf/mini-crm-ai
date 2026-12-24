<?php

use App\Http\Controllers\Auth\SessionController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => response()->json([
    'service' => 'mini-crm-ai-ops',
    'status' => 'ok',
]));

// Web middleware supplies sessions, CSRF protection and session cookies.
Route::post('/login', [SessionController::class, 'store'])
    ->middleware(['guest:web', 'throttle:5,1']);

Route::post('/logout', [SessionController::class, 'destroy'])
    ->middleware('auth:web');
