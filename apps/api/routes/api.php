<?php

use App\Http\Controllers\Auth\ChangePasswordController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\ReadinessController;
use App\Http\Controllers\TicketAnalysisController;
use App\Http\Controllers\TicketController;
use App\Http\Middleware\ValidateCrmIdentifiers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/ready', ReadinessController::class);

// Use Sanctum's first-party SPA cookie/session guard; no browser bearer token.
Route::middleware('auth:sanctum')->get('/me', function (Request $request) {
    return response()->json([
        'data' => $request->user()->only(['id', 'name', 'email']),
    ]);
});

Route::middleware(['auth:sanctum', ValidateCrmIdentifiers::class])->group(function (): void {
    // Password changes require a real first-party web session, not a bearer API token.
    Route::patch('/me/password', ChangePasswordController::class)
        ->middleware(['auth:web', 'throttle:5,1,password-change:']);

    Route::apiResource('customers', CustomerController::class)
        ->only(['index', 'store', 'show', 'update']);

    Route::apiResource('tickets', TicketController::class)
        ->only(['index', 'store', 'show', 'update']);

    // Deliberate operator request only, not automatic ticket mutation.
    // Require the same first-party web session and CSRF boundary as the CRM routes.
    Route::post('/tickets/{ticket}/analyses', [TicketAnalysisController::class, 'store'])
        ->middleware(['auth:web', 'throttle:5,1,ticket-analysis:']);
    Route::get('/tickets/{ticket}/analyses/latest', [TicketAnalysisController::class, 'latest'])
        ->middleware('auth:web');
    Route::get('/tickets/{ticket}/analyses/{analysis}', [TicketAnalysisController::class, 'show'])
        ->middleware('auth:web');
});
