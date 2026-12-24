<?php

namespace Tests\Feature\Customers;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class CustomerLifecycleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(), 'web');
    }

    public function test_operator_creates_a_customer_and_normalizes_its_email(): void
    {
        $this->postJson('/api/customers', [
            'name' => 'Example Clinic',
            'email' => '  SUPPORT@EXAMPLE.TEST  ',
            'phone' => '+90 555 000 00 00',
        ])->assertCreated()
            ->assertJsonPath('data.name', 'Example Clinic')
            ->assertJsonPath('data.email', 'support@example.test');

        $this->assertDatabaseHas('customers', [
            'name' => 'Example Clinic',
            'email' => 'support@example.test',
        ]);
    }

    public function test_duplicate_normalized_email_is_rejected(): void
    {
        Customer::factory()->create(['email' => 'owner@example.test']);

        $this->postJson('/api/customers', [
            'name' => 'Second Company',
            'email' => '  OWNER@EXAMPLE.TEST ',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);

        $this->assertDatabaseCount('customers', 1);
    }

    public function test_operator_can_show_a_customer(): void
    {
        $customer = Customer::factory()->create(['name' => 'Existing Company']);

        $this->getJson("/api/customers/{$customer->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $customer->id)
            ->assertJsonPath('data.name', 'Existing Company');
    }

    public function test_unknown_customer_is_not_found(): void
    {
        $this->getJson('/api/customers/999999')->assertNotFound();
        $this->patchJson('/api/customers/999999', ['name' => 'Missing'])
            ->assertNotFound();
    }

    public function test_operator_can_patch_selected_fields_and_keep_existing_values(): void
    {
        $customer = Customer::factory()->create([
            'name' => 'Old Name',
            'email' => 'old@example.test',
            'phone' => '12345',
        ]);

        $this->patchJson("/api/customers/{$customer->id}", [
            'name' => 'New Name',
            'email' => '  NEW@EXAMPLE.TEST ',
        ])->assertOk()
            ->assertJsonPath('data.name', 'New Name')
            ->assertJsonPath('data.email', 'new@example.test')
            ->assertJsonPath('data.phone', '12345');

        $this->assertDatabaseHas('customers', [
            'id' => $customer->id,
            'name' => 'New Name',
            'email' => 'new@example.test',
            'phone' => '12345',
        ]);
    }

    public function test_update_rejects_another_customers_email_but_accepts_its_own(): void
    {
        $first = Customer::factory()->create(['email' => 'first@example.test']);
        $second = Customer::factory()->create(['email' => 'second@example.test']);

        $this->patchJson("/api/customers/{$first->id}", [
            'email' => 'SECOND@EXAMPLE.TEST',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);

        $this->patchJson("/api/customers/{$first->id}", [
            'email' => 'FIRST@EXAMPLE.TEST',
        ])->assertOk()
            ->assertJsonPath('data.email', 'first@example.test');
    }

    public function test_search_matches_name_or_email_without_case_sensitivity(): void
    {
        $nameHit = Customer::factory()->create([
            'name' => 'Alpha Support',
            'email' => 'contact@example.test',
        ]);
        $emailHit = Customer::factory()->create([
            'name' => 'Different Name',
            'email' => 'alpha@example.test',
        ]);
        Customer::factory()->create([
            'name' => 'Unrelated',
            'email' => 'unrelated@example.test',
        ]);

        $response = $this->getJson('/api/customers?search=ALPHA')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->assertSame(
            [$emailHit->id, $nameHit->id],
            collect($response->json('data'))->pluck('id')->all()
        );
    }

    public function test_results_are_paginated_in_stable_newest_first_order(): void
    {
        $customers = Customer::factory()->count(18)->create();
        $expected = $customers->sortByDesc('id')->values()->slice(5, 5)->pluck('id')->all();

        $response = $this->getJson('/api/customers?per_page=5&page=2')
            ->assertOk()
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('meta.per_page', 5)
            ->assertJsonPath('meta.total', 18);

        $this->assertSame(
            $expected,
            collect($response->json('data'))->pluck('id')->all()
        );
    }

    public function test_invalid_pagination_parameters_and_email_are_rejected(): void
    {
        $this->getJson('/api/customers?per_page=101')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['per_page']);

        $this->postJson('/api/customers', [
            'name' => 'Example Company',
            'email' => 'not-an-email',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);
    }
}
