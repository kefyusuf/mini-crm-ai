<?php

namespace Tests\Feature\Ai;

use App\Jobs\ProcessTicketAnalysis;
use App\Models\AiAnalysis;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class TicketAnalysisApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_anonymous_operator_cannot_start_or_read_an_analysis(): void
    {
        $ticket = Ticket::factory()->create();

        $this->postJson("/api/tickets/{$ticket->id}/analyses")->assertUnauthorized();
        $this->getJson("/api/tickets/{$ticket->id}/analyses/123")->assertUnauthorized();

        $this->assertDatabaseCount('ai_analyses', 0);
    }

    public function test_operator_starts_one_pending_analysis_and_enqueues_redis_job(): void
    {
        Queue::fake();
        $operator = User::factory()->create();
        $ticket = Ticket::factory()->create(['priority' => 'high']);
        $this->actingAs($operator, 'web');

        $response = $this->postJson("/api/tickets/{$ticket->id}/analyses")
            ->assertAccepted()
            ->assertJsonPath('data.status', 'pending');

        $id = (int) $response->json('data.id');

        $this->assertDatabaseHas('ai_analyses', [
            'id' => $id,
            'ticket_id' => $ticket->id,
            'requested_by' => $operator->id,
            'active_ticket_id' => $ticket->id,
            'status' => 'pending',
        ]);

        Queue::assertPushed(ProcessTicketAnalysis::class, function ($job) use ($id): bool {
            return $job->analysisId === $id
                && $job->connection === 'redis'
                && $job->afterCommit === true;
        });

        $ticket->refresh();
        $this->assertSame('high', $ticket->priority);
    }

    public function test_duplicate_request_reuses_active_analysis_without_another_job(): void
    {
        Queue::fake();
        $this->actingAs(User::factory()->create(), 'web');
        $ticket = Ticket::factory()->create();

        $first = $this->postJson("/api/tickets/{$ticket->id}/analyses")->assertAccepted()->json('data.id');
        $second = $this->postJson("/api/tickets/{$ticket->id}/analyses")->assertAccepted()->json('data.id');

        $this->assertSame($first, $second);
        $this->assertDatabaseCount('ai_analyses', 1);
        Queue::assertPushed(ProcessTicketAnalysis::class, 1);
    }

    public function test_latest_analysis_reads_only_the_selected_tickets_current_or_latest_result(): void
    {
        Queue::fake();
        $operator = User::factory()->create();
        $completedTicket = Ticket::factory()->create();
        $activeTicket = Ticket::factory()->create();
        $emptyTicket = Ticket::factory()->create();
        AiAnalysis::create([
            'ticket_id' => $completedTicket->id, 'requested_by' => $operator->id,
            'status' => 'completed', 'summary' => 'Older result',
        ]);
        $finished = AiAnalysis::create([
            'ticket_id' => $completedTicket->id, 'requested_by' => $operator->id,
            'status' => 'completed', 'summary' => 'Persisted summary',
        ]);
        $active = AiAnalysis::create([
            'ticket_id' => $activeTicket->id, 'requested_by' => $operator->id,
            'active_ticket_id' => $activeTicket->id, 'status' => 'processing',
        ]);

        $this->getJson("/api/tickets/{$completedTicket->id}/analyses/latest")->assertUnauthorized();
        $this->actingAs($operator, 'web');
        $this->getJson("/api/tickets/{$completedTicket->id}/analyses/latest")->assertOk()
            ->assertJsonPath('data.id', $finished->id)->assertJsonPath('data.summary', 'Persisted summary');
        $this->getJson("/api/tickets/{$activeTicket->id}/analyses/latest")->assertOk()
            ->assertJsonPath('data.id', $active->id)->assertJsonPath('data.status', 'processing');
        $this->getJson("/api/tickets/{$emptyTicket->id}/analyses/latest")->assertOk()->assertExactJson(['data' => null]);
        $this->getJson('/api/tickets/99999/analyses/latest')->assertNotFound();
        $this->assertDatabaseCount('ai_analyses', 3);
        Queue::assertNothingPushed();
    }

    public function test_unique_active_ticket_guard_rejects_a_second_pending_row(): void
    {
        $ticket = Ticket::factory()->create();
        $user = User::factory()->create();

        AiAnalysis::create([
            'ticket_id' => $ticket->id,
            'requested_by' => $user->id,
            'active_ticket_id' => $ticket->id,
            'status' => 'pending',
        ]);

        $this->expectException(QueryException::class);

        AiAnalysis::create([
            'ticket_id' => $ticket->id,
            'requested_by' => $user->id,
            'active_ticket_id' => $ticket->id,
            'status' => 'pending',
        ]);
    }

    public function test_operator_can_poll_only_an_analysis_belonging_to_the_url_ticket(): void
    {
        Queue::fake();
        $this->actingAs(User::factory()->create(), 'web');
        $ticket = Ticket::factory()->create([
            'subject' => 'Private customer complaint',
            'description' => 'Do not return this full text from the analysis endpoint.',
        ]);
        $other = Ticket::factory()->create();

        $id = $this->postJson("/api/tickets/{$ticket->id}/analyses")
            ->assertAccepted()->json('data.id');

        $this->getJson("/api/tickets/{$ticket->id}/analyses/{$id}")
            ->assertOk()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonMissingPath('data.ticket')
            ->assertJsonMissingPath('data.customer')
            ->assertJsonMissingPath('data.provider_response')
            ->assertJsonMissingPath('data.subject')
            ->assertJsonMissingPath('data.description');

        $this->getJson("/api/tickets/{$other->id}/analyses/{$id}")->assertNotFound();
        $this->getJson("/api/tickets/999999/analyses/{$id}")->assertNotFound();
        $this->postJson('/api/tickets/999999/analyses')->assertNotFound();
    }

    public function test_completed_polling_exposes_only_allowlisted_synthetic_fields(): void
    {
        Queue::fake();
        $this->actingAs(User::factory()->create(), 'web');
        $ticket = Ticket::factory()->create();

        $id = (int) $this->postJson("/api/tickets/{$ticket->id}/analyses")
            ->assertAccepted()->json('data.id');

        AiAnalysis::query()->whereKey($id)->update([
            'status' => 'completed',
            'active_ticket_id' => null,
            'summary' => 'Synthetic analysis only. Operator review required.',
            'suggested_category' => 'general',
            'suggested_priority' => 'normal',
            'completed_at' => now(),
        ]);

        $this->getJson("/api/tickets/{$ticket->id}/analyses/{$id}")
            ->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.suggested_category', 'general')
            ->assertJsonPath('data.suggested_priority', 'normal')
            ->assertJsonMissingPath('data.requested_by')
            ->assertJsonMissingPath('data.active_ticket_id')
            ->assertJsonMissingPath('data.customer_id')
            ->assertJsonMissingPath('data.ticket_id');
    }

    public function test_provenance_is_reported_only_for_results_and_defaults_to_synthetic_for_historical_rows(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user, 'web');
        $ticket = Ticket::factory()->create();

        foreach (['pending' => null, 'processing' => null, 'failed' => null, 'completed' => 'synthetic'] as $status => $kind) {
            $analysis = AiAnalysis::create(['ticket_id' => $ticket->id, 'requested_by' => $user->id, 'status' => $status]);
            $response = $this->getJson("/api/tickets/{$ticket->id}/analyses/{$analysis->id}")->assertOk();
            $kind === null
                ? $response->assertJsonPath('data.provenance', null)
                : $response->assertJsonPath('data.provenance.kind', $kind);
        }
    }

    public function test_completed_analysis_releases_active_slot_for_a_new_request(): void
    {
        Queue::fake();
        $this->actingAs(User::factory()->create(), 'web');
        $ticket = Ticket::factory()->create();

        $firstId = $this->postJson("/api/tickets/{$ticket->id}/analyses")
            ->assertAccepted()->json('data.id');

        AiAnalysis::query()->whereKey($firstId)->update([
            'status' => 'completed',
            'active_ticket_id' => null,
        ]);

        $secondId = $this->postJson("/api/tickets/{$ticket->id}/analyses")
            ->assertAccepted()->json('data.id');

        $this->assertNotEquals($firstId, $secondId);
        $this->assertDatabaseCount('ai_analyses', 2);
        Queue::assertPushed(ProcessTicketAnalysis::class, 2);
    }
}
