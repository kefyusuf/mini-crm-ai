<?php

namespace Tests\Feature\Tickets;

use App\Models\Customer;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class TicketLifecycleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(), 'web');
    }

    public function test_ticket_customer_relationship_returns_correct_eloquent_relation_types(): void
    {
        $ticket = new Ticket;
        $customer = new Customer;

        $this->assertInstanceOf(BelongsTo::class, $ticket->customer());
        $this->assertInstanceOf(HasMany::class, $customer->tickets());
    }

    public function test_operator_creates_a_ticket_with_default_status_and_priority(): void
    {
        $customer = Customer::factory()->create(['name' => 'Example Client']);

        $this->postJson('/api/tickets', [
            'customer_id' => $customer->id,
            'subject' => 'Invoice question',
            'description' => 'Please check invoice number 12.',
        ])->assertCreated()
            ->assertJsonPath('data.customer.id', $customer->id)
            ->assertJsonPath('data.customer.name', 'Example Client')
            ->assertJsonPath('data.status', 'open')
            ->assertJsonPath('data.priority', 'normal');

        $this->assertDatabaseHas('tickets', [
            'customer_id' => $customer->id,
            'subject' => 'Invoice question',
            'status' => 'open',
            'priority' => 'normal',
        ]);
    }

    public function test_operator_can_choose_a_valid_priority_when_creating(): void
    {
        $customer = Customer::factory()->create();

        $this->postJson('/api/tickets', [
            'customer_id' => $customer->id,
            'subject' => 'Urgent problem',
            'description' => 'A supported, high priority request.',
            'priority' => 'high',
        ])->assertCreated()
            ->assertJsonPath('data.priority', 'high')
            ->assertJsonPath('data.status', 'open');
    }

    public function test_show_returns_the_customer_summary(): void
    {
        $customer = Customer::factory()->create(['name' => 'Support Co']);
        $ticket = Ticket::factory()->for($customer)->create();

        $this->getJson("/api/tickets/{$ticket->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $ticket->id)
            ->assertJsonPath('data.customer.id', $customer->id)
            ->assertJsonPath('data.customer.name', 'Support Co')
            ->assertJsonMissingPath('data.customer.notes');
    }

    public function test_unknown_tickets_return_not_found(): void
    {
        $this->getJson('/api/tickets/999999')->assertNotFound();
        $this->patchJson('/api/tickets/999999', [
            'status' => 'resolved',
        ])->assertNotFound();
    }

    public function test_operator_can_update_status_and_priority_without_changing_the_description(): void
    {
        $ticket = Ticket::factory()->create([
            'subject' => 'Keep this subject',
            'description' => 'Keep this description.',
            'status' => 'open',
            'priority' => 'normal',
        ]);

        $this->patchJson("/api/tickets/{$ticket->id}", [
            'status' => 'in_progress',
            'priority' => 'high',
            'version' => 1,
        ])->assertOk()
            ->assertJsonPath('data.status', 'in_progress')
            ->assertJsonPath('data.priority', 'high')
            ->assertJsonPath('data.subject', 'Keep this subject')
            ->assertJsonPath('data.description', 'Keep this description.');

        $this->assertDatabaseHas('tickets', [
            'id' => $ticket->id,
            'status' => 'in_progress',
            'priority' => 'high',
            'subject' => 'Keep this subject',
        ]);
    }

    public function test_invalid_status_priority_and_immutable_ticket_fields_are_rejected(): void
    {
        $ticket = Ticket::factory()->create();

        $this->patchJson("/api/tickets/{$ticket->id}", [
            'status' => 'deleted',
            'priority' => 'emergency',
            'version' => 1,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['status', 'priority']);

        $this->patchJson("/api/tickets/{$ticket->id}", [
            'customer_id' => 999999,
            'subject' => 'Mutating protected content',
            'version' => 1,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['customer_id', 'subject']);
    }

    public function test_a_stale_ticket_edit_cannot_overwrite_an_accepted_update(): void
    {
        $ticket = Ticket::factory()->create(['status' => 'open', 'priority' => 'normal']);
        $path = "/api/tickets/{$ticket->id}";
        $this->patchJson($path, ['version' => 1, 'status' => 'resolved'])->assertOk();
        $this->patchJson($path, ['version' => 1, 'status' => 'in_progress', 'priority' => 'high'])
            ->assertConflict();
        $this->getJson($path)->assertOk()->assertJsonPath('data.version', 2)
            ->assertJsonPath('data.status', 'resolved')->assertJsonPath('data.priority', 'normal');
        $this->patchJson($path, ['priority' => 'high'])->assertUnprocessable()->assertJsonValidationErrors('version');
        $this->patchJson($path, ['version' => 2, 'priority' => 'high'])->assertOk()
            ->assertJsonPath('data.version', 3)->assertJsonPath('data.priority', 'high');
    }

    public function test_present_immutable_fields_are_rejected_even_when_empty(): void
    {
        $ticket = Ticket::factory()->create(['status' => 'open', 'priority' => 'normal']);
        $original = $ticket->fresh()->getAttributes();

        foreach (['customer_id', 'subject', 'description'] as $field) {
            foreach ([null, '', []] as $value) {
                $this->patchJson("/api/tickets/{$ticket->id}", ['version' => 1, 'status' => 'resolved', $field => $value])
                    ->assertUnprocessable()
                    ->assertJsonValidationErrors($field);
            }
        }

        $this->assertSame($original, $ticket->refresh()->getAttributes());
        $this->patchJson("/api/tickets/{$ticket->id}", ['version' => 1, 'priority' => 'high'])
            ->assertOk()->assertJsonPath('data.priority', 'high')->assertJsonPath('data.status', 'open');
    }

    public function test_filter_by_customer_and_status_returns_newest_first(): void
    {
        $customer = Customer::factory()->create();
        $other = Customer::factory()->create();
        $old = Ticket::factory()->for($customer)->create(['status' => 'open']);
        Ticket::factory()->for($customer)->create(['status' => 'resolved']);
        Ticket::factory()->for($other)->create(['status' => 'open']);
        $new = Ticket::factory()->for($customer)->create(['status' => 'open']);

        $response = $this->getJson("/api/tickets?customer_id={$customer->id}&status=open")
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->assertSame(
            [$new->id, $old->id],
            collect($response->json('data'))->pluck('id')->all()
        );
    }

    public function test_ticket_list_is_paginated_with_a_stable_id_order(): void
    {
        $tickets = Ticket::factory()->count(18)->create();
        $expected = $tickets->sortByDesc('id')->values()->slice(5, 5)->pluck('id')->all();

        $response = $this->getJson('/api/tickets?per_page=5&page=2')
            ->assertOk()
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('meta.per_page', 5)
            ->assertJsonPath('meta.total', 18);

        $this->assertSame(
            $expected,
            collect($response->json('data'))->pluck('id')->all()
        );
    }

    public function test_invalid_filter_and_pagination_inputs_return_validation_errors(): void
    {
        $this->getJson('/api/tickets?per_page=101&status=unknown')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['per_page', 'status']);

        $this->getJson('/api/tickets?customer_id=abc&page=0')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['customer_id', 'page']);
    }

    public function test_database_foreign_key_rejects_an_unknown_customer_id(): void
    {
        $this->expectException(QueryException::class);

        DB::table('tickets')->insert([
            'customer_id' => 999999,
            'subject' => 'Orphan ticket',
            'description' => 'Should fail the foreign key check.',
            'status' => 'open',
            'priority' => 'normal',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_database_restricts_deleting_a_customer_with_tickets(): void
    {
        $ticket = Ticket::factory()->create();

        $this->expectException(QueryException::class);

        DB::table('customers')->where('id', $ticket->customer_id)->delete();
    }
}
