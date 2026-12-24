<?php

namespace Tests\Feature\Tickets;

use App\Models\Customer;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class TicketBoundaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_list_tickets(): void
    {
        $this->getJson('/api/tickets')->assertUnauthorized();
    }

    public function test_guests_cannot_create_tickets(): void
    {
        $customer = Customer::factory()->create();

        $this->postJson('/api/tickets', [
            'customer_id' => $customer->id,
            'subject' => 'Unable to sign in',
            'description' => 'The operator cannot sign in.',
        ])->assertUnauthorized();
    }

    public function test_guests_cannot_read_or_update_an_existing_ticket(): void
    {
        $ticket = Ticket::factory()->create();

        $this->getJson("/api/tickets/{$ticket->id}")->assertUnauthorized();
        $this->patchJson("/api/tickets/{$ticket->id}", [
            'status' => 'resolved',
        ])->assertUnauthorized();
    }

    public function test_required_fields_are_validated_for_authenticated_operators(): void
    {
        $this->actingAs(User::factory()->create(), 'web');

        $this->postJson('/api/tickets', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['customer_id', 'subject', 'description']);
    }

    public function test_tickets_cannot_reference_nonexistent_customers(): void
    {
        $this->actingAs(User::factory()->create(), 'web');

        $this->postJson('/api/tickets', [
            'customer_id' => 999999,
            'subject' => 'Missing customer',
            'description' => 'A ticket must belong to a real customer.',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['customer_id']);
    }
}
