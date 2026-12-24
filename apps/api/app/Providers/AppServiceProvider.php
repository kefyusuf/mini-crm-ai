<?php

namespace App\Providers;

use App\Contracts\TicketAnalysisProvider;
use App\Http\Middleware\AuthenticateOperatorSession;
use App\Services\FakeTicketAnalysisProvider;
use App\Services\OpenAiTicketAnalysisProvider;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(TicketAnalysisProvider::class, function () {
            return match (config('analysis.provider', 'fake')) {
                'fake' => new FakeTicketAnalysisProvider,
                'openai' => new OpenAiTicketAnalysisProvider,
                default => throw new RuntimeException('Unknown analysis provider.'),
            };
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        config(['sanctum.middleware.authenticate_session' => AuthenticateOperatorSession::class]);
    }
}
