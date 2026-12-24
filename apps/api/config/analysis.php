<?php

return [
    'provider' => env('ANALYSIS_PROVIDER', 'fake'),
    'external_enabled' => (bool) env('ANALYSIS_EXTERNAL_ENABLED', false),
    'synthetic_inputs_confirmed' => (bool) env('ANALYSIS_SYNTHETIC_INPUTS_CONFIRMED', false),
    'api_key' => env('OPENAI_API_KEY'),
    'model' => env('ANALYSIS_MODEL'),
    'daily_limit' => (int) env('ANALYSIS_DAILY_LIMIT', 10),
];
