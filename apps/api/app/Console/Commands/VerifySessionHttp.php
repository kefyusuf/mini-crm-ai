<?php

namespace App\Console\Commands;

use App\Models\User;
use GuzzleHttp\Client;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Psr\Http\Message\ResponseInterface;
use Throwable;

final class VerifySessionHttp extends Command
{
    protected $signature = 'crm:verify-session-http';

    protected $description = 'Verify a real local HTTP login/profile/logout session using a disposable operator';

    public function handle(): int
    {
        // This command intentionally creates and deletes a user in the DB.
        // Never run it on a remote, staging or production database.
        if (! app()->environment('local')
            || config('database.default') !== 'pgsql'
            || config('database.connections.pgsql.host') !== 'db') {
            $this->error('Refusing to run: requires the local Docker Compose PostgreSQL database.');

            return self::FAILURE;
        }

        $origin = rtrim((string) config('app.url'), '/');
        $host = parse_url($origin, PHP_URL_HOST);
        $port = parse_url($origin, PHP_URL_PORT);

        if (parse_url($origin, PHP_URL_SCHEME) !== 'http'
            || ! in_array($host, ['localhost', '127.0.0.1'], true)) {
            $this->error('Refusing to run: APP_URL must be a local http://localhost URL.');

            return self::FAILURE;
        }

        // The container reaches Nginx by its Compose service name.
        // Host and Origin reflect the browser-facing local address so Sanctum
        // recognizes the request as stateful.
        $headers = [
            'Accept' => 'application/json',
            'Origin' => $origin,
            'Host' => $host.($port ? ':'.$port : ''),
        ];

        $cookies = new CookieJar;
        $client = new Client([
            'base_uri' => 'http://nginx',
            'cookies' => $cookies,
            'http_errors' => false,
            'connect_timeout' => 5,
            'timeout' => 15,
            'headers' => $headers,
        ]);

        // Password is random and never printed, logged, or sent outside local
        // Nginx. The User model's hashed cast persists only a hash.
        $email = 'auth-smoke-'.Str::lower(Str::random(24)).'@example.test';
        $password = Str::random(48);
        $operator = null;

        try {
            $operator = User::create([
                'name' => 'Disposable Auth Smoke Operator',
                'email' => $email,
                'password' => $password,
            ]);

            $this->expectStatus(204, $client->get('/sanctum/csrf-cookie'), 'CSRF cookie endpoint');

            $login = $client->post('/login', [
                'headers' => [...$headers, 'X-XSRF-TOKEN' => $this->xsrfToken($cookies)],
                'json' => ['email' => $email, 'password' => $password],
            ]);
            $this->expectStatus(200, $login, 'Session login');

            $me = $client->get('/api/me');
            $this->expectStatus(200, $me, 'Authenticated /api/me');

            $payload = json_decode((string) $me->getBody(), true, 512, JSON_THROW_ON_ERROR);
            if (($payload['data']['id'] ?? null) !== $operator->id
                || ($payload['data']['email'] ?? null) !== $email
                || array_key_exists('password', $payload['data'] ?? [])) {
                throw new \RuntimeException('Unexpected authenticated profile content.');
            }

            $this->info('[PASS] Authenticated profile matches disposable operator and omits password');

            $logout = $client->post('/logout', [
                'headers' => [...$headers, 'X-XSRF-TOKEN' => $this->xsrfToken($cookies)],
                'json' => new \stdClass,
            ]);
            $this->expectStatus(204, $logout, 'Session logout');

            $this->expectStatus(401, $client->get('/api/me'), 'Guest /api/me after logout');

            $this->info('Local HTTP session lifecycle verified.');

            return self::SUCCESS;
        } catch (Throwable $exception) {
            // Do not print request bodies, cookies, or generated credentials.
            $this->error('[FAIL] '.$exception->getMessage());

            return self::FAILURE;
        } finally {
            // Cleanup also runs if a request or assertion fails.
            $operator?->delete();
        }
    }

    private function xsrfToken(CookieJar $cookies): string
    {
        $cookie = $cookies->getCookieByName('XSRF-TOKEN');

        if ($cookie === null) {
            throw new \RuntimeException('No XSRF-TOKEN cookie was issued.');
        }

        return urldecode((string) $cookie->getValue());
    }

    private function expectStatus(
        int $expected,
        ResponseInterface $response,
        string $step
    ): void {
        $actual = $response->getStatusCode();

        if ($actual !== $expected) {
            throw new \RuntimeException("{$step}: expected HTTP {$expected}; received {$actual}.");
        }

        $this->info("[PASS] {$step} -> HTTP {$actual}");
    }
}
