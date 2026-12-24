<?php

use App\Models\Customer;
use App\Models\User;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

if (! $app->environment('local') || config('database.default') !== 'pgsql'
    || config('database.connections.pgsql.host') !== 'db'
    || config('database.connections.pgsql.database') !== 'http_fixture'
    || config('database.connections.pgsql.url')) {
    throw new RuntimeException('The fixture requires disposable PostgreSQL.');
}

function verify(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

function writeCustomer(Kernel $kernel, string $method, string $path, array $body): array
{
    $request = Request::create($path, $method, server: [
        'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
    ], content: json_encode($body, JSON_THROW_ON_ERROR));
    app()->instance('request', $request);
    Auth::forgetGuards();
    Auth::shouldUse('web');
    Auth::guard('web')->setUser(User::where('email', 'operator@example.test')->sole());
    $response = $kernel->handle($request);

    return [$response->getStatusCode(), json_decode($response->getContent(), true, flags: JSON_THROW_ON_ERROR)];
}

// Release the other write at the persistence boundary, after validation passed.
// The PostgreSQL unique index decides which of the competing writes succeeds.
$unrelatedName = 'Unique "customers_email_unique" name race';
Customer::creating(function (Customer $customer) use ($unrelatedName): void {
    if ($customer->email === 'create-race@example.test') {
        DB::table('customers')->insert(['name' => 'Create winner', 'email' => $customer->email]);
    }
    if ($customer->name === $unrelatedName) {
        DB::table('customers')->insert(['name' => $customer->name]);
    }
});
$updateWinner = Customer::create(['name' => 'Update winner', 'email' => 'winner-before@example.test']);
$updateLoser = Customer::create(['name' => 'Update loser', 'email' => 'loser-before@example.test']);
Customer::updating(function (Customer $customer) use ($updateWinner): void {
    if ($customer->email === 'update-race@example.test') {
        DB::table('customers')->where('id', $updateWinner->id)->update(['email' => $customer->email]);
    }
});

[$status, $body] = writeCustomer($kernel, 'POST', '/api/customers', [
    'name' => 'Create loser', 'email' => 'Create-Race@EXAMPLE.TEST',
]);
verify($status === 422 && isset($body['errors']['email']), "Create conflict returned HTTP {$status}.");
verify(Customer::where('email', 'create-race@example.test')->sole()->name === 'Create winner', 'Wrong create winner.');
verify(Customer::where('name', 'Create loser')->doesntExist(), 'The competing create also persisted.');

[$status, $body] = writeCustomer($kernel, 'PATCH', "/api/customers/{$updateLoser->id}", [
    'name' => 'Should remain unchanged', 'email' => 'Update-Race@EXAMPLE.TEST',
]);
verify($status === 422 && isset($body['errors']['email']), "Update conflict returned HTTP {$status}.");
verify($updateWinner->fresh()->email === 'update-race@example.test', 'Winning update was lost.');
verify($updateLoser->fresh()->email === 'loser-before@example.test' && $updateLoser->fresh()->name === 'Update loser',
    'A field of the conflicting update persisted.');

DB::statement('CREATE UNIQUE INDEX fixture_customers_name_unique ON customers (name)');
[$status, $body] = writeCustomer($kernel, 'POST', '/api/customers', ['name' => $unrelatedName]);
verify($status === 500 && ! isset($body['errors']['email']), 'An unrelated constraint was mapped to an email error.');

echo 'PASS: both email conflicts returned 422, losing records stayed unchanged and unrelated constraint remained 500', PHP_EOL;
