<?php

namespace Tests\Feature\Auth;

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class OperatorActionThrottleTest extends TestCase
{
    use RefreshDatabase;

    public function test_password_quota_does_not_consume_analysis_or_another_operators_quota(): void
    {
        Queue::fake();
        $ticket = Ticket::factory()->create();
        $this->signInOperator();

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->patchJson('/api/me/password')->assertUnprocessable();
        }

        $this->patchJson('/api/me/password')->assertTooManyRequests();
        $this->postJson("/api/tickets/{$ticket->id}/analyses")->assertAccepted();

        $this->signInOperator();
        $this->patchJson('/api/me/password')->assertUnprocessable();
    }

    public function test_analysis_quota_does_not_consume_password_or_another_operators_quota(): void
    {
        Queue::fake();
        $ticket = Ticket::factory()->create();
        $path = "/api/tickets/{$ticket->id}/analyses";
        $this->signInOperator();

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson($path)->assertAccepted();
        }

        $this->postJson($path)->assertTooManyRequests();
        $this->patchJson('/api/me/password')->assertUnprocessable();

        $this->signInOperator();
        $this->postJson($path)->assertAccepted();
    }

    private function signInOperator(): void
    {
        $this->withHeader('Origin', (string) config('app.url'))
            ->actingAs(User::factory()->create(), 'web');
    }
}
