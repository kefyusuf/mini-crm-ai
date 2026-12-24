<?php

namespace Tests\Feature\Ai;

use App\Contracts\TicketAnalysisProvider;
use App\Jobs\ProcessTicketAnalysis;
use App\Models\AiAnalysis;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class FailStaleTicketAnalysisTest extends TestCase
{
    use RefreshDatabase;

    private function analysis(string $status, int $minutesOld): AiAnalysis
    {
        $ticket = Ticket::factory()->create(['status' => 'open', 'priority' => 'high']);
        $user = User::factory()->create();

        $analysis = AiAnalysis::create([
            'ticket_id' => $ticket->id,
            'requested_by' => $user->id,
            'active_ticket_id' => $ticket->id,
            'status' => $status,
        ]);

        DB::table('ai_analyses')->where('id', $analysis->id)->update([
            'updated_at' => now()->subMinutes($minutesOld),
        ]);

        return $analysis->fresh();
    }

    public function test_default_is_preview_only_even_for_a_stale_row(): void
    {
        $analysis = $this->analysis('pending', 15);

        $this->artisan('crm:analysis-fail-stale', [
            'analysisId' => $analysis->id,
        ])->assertExitCode(0);

        $this->assertDatabaseHas('ai_analyses', [
            'id' => $analysis->id,
            'status' => 'pending',
            'active_ticket_id' => $analysis->ticket_id,
        ]);
    }

    public function test_apply_requires_explicit_worker_paused_acknowledgement(): void
    {
        $analysis = $this->analysis('pending', 15);

        $this->artisan('crm:analysis-fail-stale', [
            'analysisId' => $analysis->id,
            '--apply' => true,
        ])->assertExitCode(1);

        $this->assertDatabaseHas('ai_analyses', [
            'id' => $analysis->id,
            'status' => 'pending',
        ]);
    }

    public function test_recent_or_terminal_rows_cannot_be_marked_failed(): void
    {
        $recent = $this->analysis('processing', 1);
        $terminal = $this->analysis('completed', 20);

        foreach ([$recent, $terminal] as $analysis) {
            $this->artisan('crm:analysis-fail-stale', [
                'analysisId' => $analysis->id,
                '--apply' => true,
                '--confirm-worker-paused' => true,
            ])->assertExitCode(1);
        }

        $this->assertDatabaseHas('ai_analyses', [
            'id' => $recent->id,
            'status' => 'processing',
        ]);
        $this->assertDatabaseHas('ai_analyses', [
            'id' => $terminal->id,
            'status' => 'completed',
        ]);
    }

    public function test_only_one_aged_analysis_is_failed_and_a_late_job_cannot_overwrite_it(): void
    {
        $abandoned = $this->analysis('processing', 20);
        $untouched = $this->analysis('pending', 20);

        $this->artisan('crm:analysis-fail-stale', [
            'analysisId' => $abandoned->id,
            '--apply' => true,
            '--confirm-worker-paused' => true,
        ])->assertExitCode(0);

        $this->assertDatabaseHas('ai_analyses', [
            'id' => $abandoned->id,
            'status' => 'failed',
            'error_code' => 'analysis_abandoned',
            'active_ticket_id' => null,
        ]);
        $this->assertDatabaseHas('ai_analyses', [
            'id' => $untouched->id,
            'status' => 'pending',
            'active_ticket_id' => $untouched->ticket_id,
        ]);
        $this->assertSame('high', $abandoned->ticket->fresh()->priority);
        $this->assertSame('open', $abandoned->ticket->fresh()->status);

        $provider = $this->mock(TicketAnalysisProvider::class);
        $provider->shouldNotReceive('analyze');

        // A delayed Redis delivery after manual recovery must do nothing.
        (new ProcessTicketAnalysis($abandoned->id))->handle($provider);

        $this->assertDatabaseHas('ai_analyses', [
            'id' => $abandoned->id,
            'status' => 'failed',
            'error_code' => 'analysis_abandoned',
        ]);

        // A second operator request can now start a new analysis, but nothing
        // is automatically re-enqueued by this recovery command.
        Queue::fake();
        $this->actingAs(User::factory()->create(), 'web');
        $this->postJson("/api/tickets/{$abandoned->ticket_id}/analyses")
            ->assertAccepted()
            ->assertJsonPath('data.status', 'pending');
        Queue::assertPushed(ProcessTicketAnalysis::class, 1);
    }

    public function test_invalid_id_and_repeat_recovery_never_write_other_rows(): void
    {
        $analysis = $this->analysis('pending', 20);

        $this->artisan('crm:analysis-fail-stale', [
            'analysisId' => '1 OR 1=1',
            '--apply' => true,
            '--confirm-worker-paused' => true,
        ])->assertExitCode(1);

        $this->artisan('crm:analysis-fail-stale', [
            'analysisId' => $analysis->id,
            '--apply' => true,
            '--confirm-worker-paused' => true,
        ])->assertExitCode(0);

        $this->artisan('crm:analysis-fail-stale', [
            'analysisId' => $analysis->id,
            '--apply' => true,
            '--confirm-worker-paused' => true,
        ])->assertExitCode(1);

        $this->assertDatabaseCount('ai_analyses', 1);
    }
}
