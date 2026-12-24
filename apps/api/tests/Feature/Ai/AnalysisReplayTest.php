<?php

namespace Tests\Feature\Ai;

use App\Jobs\ProcessTicketAnalysis;
use App\Models\AiAnalysis;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class AnalysisReplayTest extends TestCase
{
    use RefreshDatabase;

    public function test_different_intent_while_active_is_a_conflict_and_invalid_keys_are_rejected(): void
    {
        Queue::fake();
        $this->actingAs(User::factory()->create(), 'web');
        $ticket = Ticket::factory()->create();
        $path = "/api/tickets/{$ticket->id}/analyses";
        $this->postJson($path, ['request_key' => 'bad-key'])->assertUnprocessable();
        $this->postJson($path, ['request_key' => 'c0d01240-3aa1-44cb-a67f-9ba941927377'])->assertAccepted();
        $this->postJson($path, ['request_key' => '34f92054-4592-42bb-99c7-433419f52efa'])->assertConflict();
        $this->assertDatabaseCount('ai_analyses', 1);
        Queue::assertPushed(ProcessTicketAnalysis::class, 1);
    }

    public function test_same_request_identity_replays_after_completion_but_new_intent_creates_work(): void
    {
        Queue::fake();
        $this->actingAs(User::factory()->create(), 'web');
        $ticket = Ticket::factory()->create();
        $path = "/api/tickets/{$ticket->id}/analyses";
        $key = 'c0d01240-3aa1-44cb-a67f-9ba941927377';
        $id = $this->postJson($path, ['request_key' => $key])->assertAccepted()->json('data.id');
        AiAnalysis::findOrFail($id)->update(['status' => 'completed', 'active_ticket_id' => null]);
        $this->postJson($path, ['request_key' => strtoupper($key)])->assertAccepted()->assertJsonPath('data.id', $id);
        Queue::assertPushed(ProcessTicketAnalysis::class, 1);
        $next = $this->postJson($path, ['request_key' => '34f92054-4592-42bb-99c7-433419f52efa'])
            ->assertAccepted()->json('data.id');
        $this->assertNotSame($id, $next);
        Queue::assertPushed(ProcessTicketAnalysis::class, 2);
    }
}
