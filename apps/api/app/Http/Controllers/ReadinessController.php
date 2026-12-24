<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Throwable;

final class ReadinessController
{
    public function __invoke(): JsonResponse
    {
        try {
            DB::select('SELECT 1');
            if (config('queue.default') === 'redis') {
                Redis::connection()->ping();
            }

            return response()->json(['status' => 'ready'])->header('Cache-Control', 'no-store');
        } catch (Throwable) {
            return response()->json(['status' => 'unavailable'], 503)->header('Cache-Control', 'no-store');
        }
    }
}
