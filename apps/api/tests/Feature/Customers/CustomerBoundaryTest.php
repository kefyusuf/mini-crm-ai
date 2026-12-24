<?php

namespace Tests\Feature\Customers;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class CustomerBoundaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_list_customers(): void
    {
        $this->getJson('/api/customers')->assertUnauthorized();
    }

    public function test_guests_cannot_create_customers(): void
    {
        $this->postJson('/api/customers', [
            'name' => 'Example Company',
        ])->assertUnauthorized();
    }

    public function test_name_is_required_when_an_operator_creates_a_customer(): void
    {
        $this->actingAs(User::factory()->create(), 'web');

        $this->postJson('/api/customers', [
            'email' => 'customer@example.test',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['name']);
    }
}
