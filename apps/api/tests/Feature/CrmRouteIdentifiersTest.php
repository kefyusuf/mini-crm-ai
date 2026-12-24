<?php

namespace Tests\Feature;

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class CrmRouteIdentifiersTest extends TestCase
{
    use RefreshDatabase;

    public function test_invalid_identifiers_do_not_reach_implicit_binding(): void
    {
        $ticket = Ticket::factory()->create();
        $this->withHeader('Origin', (string) config('app.url'));
        $this->getJson('/api/customers/invalid')->assertUnauthorized();
        $this->actingAs(User::factory()->create(), 'web');

        $queries = [];
        DB::listen(function (QueryExecuted $event) use (&$queries): void {
            $queries[] = $event->sql;
        });
        foreach (['invalid', '1e2', '0', '-1', '9223372036854775808', '123456789012345678901'] as $id) {
            $this->getJson("/api/customers/{$id}")->assertNotFound();
            $this->getJson("/api/tickets/{$id}")->assertNotFound();
            $this->getJson("/api/tickets/{$ticket->id}/analyses/{$id}")->assertNotFound();
        }
        $this->assertSame([], $queries);

        $this->getJson("/api/tickets/{$ticket->id}")->assertOk();
        $this->getJson('/api/tickets/9223372036854775807')->assertNotFound();
        $this->assertNotEmpty($queries);
    }
}
