<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

final class PasswordSessionRevocationTest extends TestCase
{
    use RefreshDatabase;

    public function test_password_change_keeps_only_the_calling_cookie_session(): void
    {
        $this->app->instance('env', 'local');
        $operator = User::factory()->create(['password' => 'original-password-123']);
        $credentials = ['email' => $operator->email, 'password' => 'original-password-123'];
        $browser = [];
        $other = [];
        $legacy = [];
        foreach ([&$browser, &$other, &$legacy] as &$cookies) {
            $this->browserRequest($cookies, 'GET', '/sanctum/csrf-cookie')->assertNoContent();
            $this->browserRequest($cookies, 'POST', '/login', $credentials)->assertOk();
        }
        unset($cookies);

        // Persist an old session that predates the framework's login stamp.
        $session = $this->app['session.store'];
        $session->forget('password_hash_web');
        $session->save();

        $change = [
            'current_password' => 'original-password-123',
            'password' => 'updated-password-456',
            'password_confirmation' => 'updated-password-456',
        ];
        $withoutCsrf = $browser;
        unset($withoutCsrf['XSRF-TOKEN']);
        $this->browserRequest($withoutCsrf, 'PATCH', '/api/me/password', $change)->assertStatus(419);
        $this->browserRequest($browser, 'PATCH', '/api/me/password', $change)->assertNoContent();
        $this->browserRequest($browser, 'GET', '/api/me')->assertOk()->assertJsonPath('data.id', $operator->id);
        $this->browserRequest($other, 'GET', '/api/me')->assertUnauthorized();
        $this->browserRequest($legacy, 'GET', '/api/me')->assertUnauthorized();
        $this->browserRequest($browser, 'POST', '/logout')->assertNoContent();
    }

    private function browserRequest(array &$cookies, string $method, string $path, array $body = []): TestResponse
    {
        // PHP-FPM resolves these anew on each request. Keep only the backing
        // session handler and each browser's original encrypted cookies.
        Auth::forgetGuards();
        Auth::shouldUse('web');
        $this->app['session.store']->flush();

        $headers = [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_ORIGIN' => config('app.url'),
        ];
        if (isset($cookies['XSRF-TOKEN'])) {
            $headers['HTTP_X_XSRF_TOKEN'] = $cookies['XSRF-TOKEN'];
        }
        $response = $this->call($method, $path, [], $cookies, [], $headers, json_encode($body));
        foreach ($response->headers->getCookies() as $cookie) {
            $cookies[$cookie->getName()] = $cookie->getValue();
        }

        return $response;
    }
}
