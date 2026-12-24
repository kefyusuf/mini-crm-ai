<?php

// Invoked only by the disposable PostgreSQL/Redis integration fixture.
use App\Contracts\TicketAnalysisProvider;
use App\Http\Controllers\TicketAnalysisController;
use App\Jobs\ProcessTicketAnalysis;
use App\Models\AiAnalysis;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! $app->environment('testing')
    || config('database.default') !== 'pgsql'
    || config('database.connections.pgsql.host') !== 'db'
    || config('database.connections.pgsql.database') !== 'recovery_fixture'
    || config('database.connections.pgsql.url')
    || config('database.redis.default.host') !== 'redis'
    || config('database.redis.default.url')) {
    throw new RuntimeException('The fixture requires its disposable services.');
}

function verify(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

function requestAnalysis(Ticket $ticket, User $user): int
{
    $request = Request::create('/fixture', 'POST');
    $request->setUserResolver(fn (): User => $user);
    $response = app(TicketAnalysisController::class)->store($request, $ticket);
    verify($response->getStatusCode() === 202, 'Expected analysis acceptance.');

    return $response->getData()->data->id;
}

switch ($argv[1]) {
    case 'dispatch':
        $user = User::factory()->create();
        $ticket = Ticket::factory()->create(['priority' => 'high', 'status' => 'open']);
        try {
            $id = requestAnalysis($ticket, $user);
            verify($argv[2] === 'redis-up', 'Expected a real Redis dispatch failure.');
        } catch (RedisException) {
            verify($argv[2] === 'redis-down', 'Unexpected Redis dispatch failure.');
            $row = AiAnalysis::query()->where('ticket_id', $ticket->id)->sole();
            verify($row->status === 'pending', 'Failed dispatch did not leave a pending committed row.');
            $id = $row->id;
        }
        echo $id, PHP_EOL;
        break;

    case 'worker-to-kill':
        $app->instance(TicketAnalysisProvider::class, new class implements TicketAnalysisProvider
        {
            public function analyze(string $subject, string $description): array
            {
                sleep(60);

                throw new RuntimeException('Fixture worker was not terminated.');
            }
        });
        exit(Artisan::call('queue:work', ['connection' => 'redis', '--once' => true]));

    case 'status':
        echo AiAnalysis::findOrFail((int) $argv[2])->status, PHP_EOL;
        break;

    case 'expire':
        $processing = AiAnalysis::findOrFail((int) $argv[3]);
        verify($processing->status === 'processing', 'Worker exit did not leave a claimed analysis.');
        Date::setTestNow(now()->addMinutes(11));
        verify(Artisan::call('crm:analysis-expire') === 0, 'Expiration command failed.');
        foreach (array_slice($argv, 2) as $id) {
            $analysis = AiAnalysis::findOrFail((int) $id);
            verify($analysis->status === 'failed' && $analysis->error_code === 'analysis_timed_out', 'Missing terminal timeout.');
            verify($analysis->active_ticket_id === null, 'Active analysis slot was retained.');
            ProcessTicketAnalysis::dispatch($analysis->id)->onConnection('redis')->onQueue('duplicates');
        }
        break;

    case 'verify':
        foreach (array_slice($argv, 2) as $id) {
            $analysis = AiAnalysis::findOrFail((int) $id);
            verify($analysis->status === 'failed' && $analysis->error_code === 'analysis_timed_out', 'Duplicate delivery changed terminal state.');
            verify($analysis->summary === null, 'Duplicate delivery wrote a summary.');
            verify($analysis->ticket->status === 'open' && $analysis->ticket->priority === 'high', 'Canonical ticket fields changed.');
            $newId = requestAnalysis($analysis->ticket, $analysis->requester);
            verify($newId !== $analysis->id, 'Could not explicitly request a new analysis after expiration.');
            verify(requestAnalysis($analysis->ticket, $analysis->requester) === $newId, 'A second active analysis was created.');
        }
        echo 'PASS: failed dispatch, terminated worker, duplicate delivery, active slot and ticket invariants', PHP_EOL;
        break;

    default:
        throw new RuntimeException('Unknown fixture phase.');
}
