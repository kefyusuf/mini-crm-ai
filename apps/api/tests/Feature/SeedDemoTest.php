<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

final class SeedDemoTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_seed_is_opt_in_and_never_changes_existing_records(): void
    {
        $this->artisan('crm:seed-demo')->assertFailed();
        $this->assertDatabaseCount('users', 0);
        config(['demo.enabled' => true, 'demo.password' => 'Local-demo-password-71']);
        $this->artisan('crm:seed-demo')->assertSuccessful();
        $this->assertDatabaseCount('customers', 3);
        $this->assertDatabaseCount('tickets', 3);
        $operator = User::where('email', 'operator@example.test')->firstOrFail();
        $this->assertTrue(Hash::check('Local-demo-password-71', $operator->password));
        Customer::first()->update(['notes' => 'Operator edit']);
        $snapshot = Ticket::all()->toArray();
        $this->artisan('crm:seed-demo')->assertSuccessful();
        $this->assertSame($snapshot, Ticket::all()->toArray());
        $this->assertDatabaseHas('customers', ['notes' => 'Operator edit']);
    }

    public function test_demo_seed_refuses_production_even_when_enabled(): void
    {
        app()->detectEnvironment(fn () => 'production');
        config(['demo.enabled' => true, 'demo.password' => 'Local-demo-password-71']);
        $this->artisan('crm:seed-demo')->assertFailed();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_readiness_checks_dependencies_without_disclosing_configuration(): void
    {
        config(['queue.default' => 'sync']);
        $this->getJson('/api/ready')->assertOk()->assertExactJson(['status' => 'ready']);
    }

    public function test_dependency_failure_returns_generic_unavailable_without_error_details(): void
    {
        DB::shouldReceive('select')->once()->with('SELECT 1')->andThrow(new RuntimeException('SECRET_CANARY'));
        $this->getJson('/api/ready')->assertStatus(503)->assertExactJson(['status' => 'unavailable']);
    }
}
