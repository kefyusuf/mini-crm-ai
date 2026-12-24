<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

final class SessionAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Simulate a same-origin browser request for Sanctum's stateful API mode.
        $this->withHeader('Origin', (string) config('app.url'));
    }

    public function test_anonymous_operator_cannot_read_the_current_session(): void
    {
        $this->getJson('/api/me')->assertUnauthorized();
    }

    public function test_anonymous_api_request_without_json_accept_header_still_returns_json_401(): void
    {
        // Browser navigation and CLI clients may omit Accept: application/json.
        // Laravel must not resolve an undefined named login route and return 500.
        $this->withHeader('Accept', '*/*')
            ->get('/api/me')
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Unauthenticated.');

        $this->get('/api/customers')
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Unauthenticated.');
    }

    public function test_operator_can_sign_in_and_read_only_public_profile_fields(): void
    {
        $operator = User::factory()->create(['password' => 'correct-password']);

        $this->postJson('/login', [
            'email' => $operator->email,
            'password' => 'correct-password',
        ])->assertOk()
            ->assertJsonPath('data.id', $operator->id)
            ->assertJsonPath('data.email', $operator->email)
            ->assertJsonMissingPath('data.password');

        $this->assertAuthenticatedAs($operator);

        $this->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('data.email', $operator->email)
            ->assertJsonMissingPath('data.password');
    }

    public function test_invalid_credentials_do_not_create_a_session(): void
    {
        $operator = User::factory()->create(['password' => 'correct-password']);

        $this->postJson('/login', [
            'email' => $operator->email,
            'password' => 'wrong-password',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);

        $this->assertGuest();
        $this->getJson('/api/me')->assertUnauthorized();
    }

    public function test_missing_credentials_are_rejected_with_validation_errors(): void
    {
        $this->postJson('/login', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'password']);
    }

    public function test_sign_out_invalidates_authenticated_access(): void
    {
        $operator = User::factory()->create(['password' => 'correct-password']);

        $this->postJson('/login', [
            'email' => $operator->email,
            'password' => 'correct-password',
        ])->assertOk();

        $this->postJson('/logout')->assertNoContent();

        $this->assertGuest();
        $this->getJson('/api/me')->assertUnauthorized();
    }

    public function test_logout_after_sanctum_profile_check_uses_web_guard(): void
    {
        $operator = User::factory()->create(['password' => 'correct-password']);

        $this->postJson('/login', [
            'email' => $operator->email,
            'password' => 'correct-password',
        ])->assertOk();

        // The Sanctum auth middleware can select its RequestGuard as default.
        // Logout must still invoke the stateful web guard, not RequestGuard::logout.
        $this->getJson('/api/me')->assertOk()
            ->assertJsonPath('data.id', $operator->id);

        $this->postJson('/logout')->assertNoContent();

        // Prove that the actual cookie-backed session guard is logged out.
        $this->assertGuest('web');

        // A real PHP-FPM request uses a fresh auth manager/guard instance.
        // PHPUnit reuses one Laravel application for multiple requests within
        // this test, so Sanctum's RequestGuard can retain the previous user.
        // Forget resolved guards before simulating the next browser request.
        Auth::forgetGuards();

        $this->getJson('/api/me')->assertUnauthorized();

        $this->postJson('/login', [
            'email' => $operator->email,
            'password' => 'correct-password',
        ])->assertOk()->assertJsonPath('data.id', $operator->id);
    }

    public function test_login_attempts_are_rate_limited(): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/login', [
                'email' => 'nobody@example.test',
                'password' => 'invalid',
            ])->assertUnprocessable();
        }

        $this->postJson('/login', [
            'email' => 'nobody@example.test',
            'password' => 'invalid',
        ])->assertTooManyRequests();
    }

    public function test_account_limit_spans_ip_addresses_and_email_case_and_recovers_after_cooldown(): void
    {
        $operator = User::factory()->create(['email' => 'operator@example.test', 'password' => 'correct-password']);

        for ($ip = 1; $ip <= 5; $ip++) {
            foreach ([$operator->email, 'unknown@example.test'] as $email) {
                $this->withServerVariables(['REMOTE_ADDR' => "198.51.100.{$ip}"])
                    ->postJson('/login', ['email' => $email, 'password' => 'wrong-password'])
                    ->assertUnprocessable()
                    ->assertJsonPath('errors.email.0', 'The provided credentials are incorrect.');
            }
        }

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.6']);
        foreach (['OPERATOR@example.test', 'UNKNOWN@example.test'] as $email) {
            $this->postJson('/login', ['email' => $email, 'password' => 'wrong-password'])
                ->assertTooManyRequests()
                ->assertHeader('Retry-After')
                ->assertJsonPath('message', 'Too many login attempts.');
        }
        $this->postJson('/login', ['email' => 'different@example.test', 'password' => 'wrong-password'])
            ->assertUnprocessable();

        $this->travel(61)->seconds();
        $this->postJson('/login', ['email' => $operator->email, 'password' => 'correct-password'])
            ->assertOk()->assertJsonPath('data.id', $operator->id);
    }

    public function test_successful_login_clears_account_failures_but_not_network_quota(): void
    {
        $operator = User::factory()->create(['password' => 'correct-password']);
        $fail = ['email' => $operator->email, 'password' => 'wrong-password'];
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.10']);
        for ($attempt = 0; $attempt < 4; $attempt++) {
            $this->postJson('/login', $fail)->assertUnprocessable();
        }
        $this->postJson('/login', [...$fail, 'password' => 'correct-password'])->assertOk();
        $this->postJson('/logout')->assertNoContent();

        $this->postJson('/login', ['email' => 'different@example.test', 'password' => 'wrong-password'])
            ->assertTooManyRequests();

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.11']);
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/login', $fail)->assertUnprocessable();
        }
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.12'])
            ->postJson('/login', $fail)->assertTooManyRequests();
    }

    public function test_login_requires_a_csrf_token_for_an_ordinary_browser_post(): void
    {
        $this->app->instance('env', 'local');
        $this->postJson('/login', ['email' => 'operator@example.test', 'password' => 'test-password'])
            ->assertStatus(419);
        $this->assertGuest('web');
    }

    public function test_public_registration_is_not_available(): void
    {
        $this->postJson('/register', [
            'name' => 'New Operator',
            'email' => 'new@example.test',
            'password' => 'password',
        ])->assertNotFound();
    }
}
