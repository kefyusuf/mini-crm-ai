<?php

namespace Tests\Feature\Ai;

use App\Contracts\TicketAnalysisProvider;
use App\Jobs\ProcessTicketAnalysis;
use App\Models\AiAnalysis;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ExpireTicketAnalysesTest extends TestCase
{
    use RefreshDatabase;

    public function test_analysis_expiration_is_scheduled_every_minute(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($event): bool => str_ends_with($event->command ?? '', 'crm:analysis-expire'));

        $this->assertNotNull($event);
        $this->assertSame('* * * * *', $event->expression);
    }

    public function test_expiration_releases_stranded_analyses_and_preserves_fresh_and_terminal_rows(): void
    {
        $pending = $this->analysis('pending', ageMinutes: 10);
        $processing = $this->analysis('processing', ageMinutes: 11);
        $fresh = $this->analysis('pending', ageMinutes: 9);
        $completed = $this->analysis('completed', ageMinutes: 11);

        $this->artisan('crm:analysis-expire')->assertSuccessful();
        $this->artisan('crm:analysis-expire')->assertSuccessful();

        foreach ([$pending, $processing] as $analysis) {
            $this->assertDatabaseHas('ai_analyses', [
                'id' => $analysis->id,
                'status' => 'failed',
                'active_ticket_id' => null,
                'error_code' => 'analysis_timed_out',
            ]);
            $this->assertNotNull($analysis->fresh()->completed_at);
            $this->assertSame('high', $analysis->ticket->priority);
            $this->assertSame('open', $analysis->ticket->status);
        }

        $this->assertSame('pending', $fresh->fresh()->status);
        $this->assertSame('completed', $completed->fresh()->status);
    }

    public function test_late_result_and_duplicate_delivery_cannot_overwrite_expiration(): void
    {
        $analysis = $this->analysis('pending', ageMinutes: 9);
        $job = new ProcessTicketAnalysis($analysis->id);
        $provider = $this->mock(TicketAnalysisProvider::class);
        $provider->shouldReceive('analyze')->once()->andReturnUsing(function (): array {
            $this->travel(2)->minutes();
            $this->artisan('crm:analysis-expire')->assertSuccessful();

            return ['summary' => 'Late result', 'suggested_category' => 'general', 'suggested_priority' => 'normal'];
        });

        $job->handle($provider);
        $job->handle($provider);
        $job->failed(null);

        $this->assertDatabaseHas('ai_analyses', [
            'id' => $analysis->id,
            'status' => 'failed',
            'active_ticket_id' => null,
            'summary' => null,
            'error_code' => 'analysis_timed_out',
        ]);
        $this->assertDatabaseCount('ai_analyses', 1);
    }

    private function analysis(string $status, int $ageMinutes): AiAnalysis
    {
        $operator = User::factory()->create();
        $ticket = Ticket::factory()->create(['priority' => 'high', 'status' => 'open']);
        $analysis = AiAnalysis::create([
            'ticket_id' => $ticket->id,
            'requested_by' => $operator->id,
            'active_ticket_id' => $status === 'completed' ? null : $ticket->id,
            'status' => $status,
        ]);
        $analysis->forceFill(['created_at' => now()->subMinutes($ageMinutes)])->save();

        return $analysis;
    }
}
