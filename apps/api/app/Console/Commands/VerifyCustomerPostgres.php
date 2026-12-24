<?php

namespace App\Console\Commands;

use App\Models\Customer;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

final class VerifyCustomerPostgres extends Command
{
    protected $signature = 'crm:verify-customer-postgres';

    protected $description = 'Verify Customer PostgreSQL uniqueness and search with rollback-only test data';

    public function handle(): int
    {
        if (! app()->environment('local')
            || config('database.default') !== 'pgsql'
            || config('database.connections.pgsql.host') !== 'db') {
            $this->error('Refusing to run outside the local Docker PostgreSQL environment.');

            return self::FAILURE;
        }

        $connection = DB::connection();

        if ($connection->getDriverName() !== 'pgsql' || ! Schema::hasTable('customers')) {
            $this->error('Expected PostgreSQL and an already migrated customers table.');

            return self::FAILURE;
        }

        $token = Str::lower(Str::random(18));
        $email = "crm-{$token}@example.test";
        $failure = null;

        // All writes occur inside a transaction that is ALWAYS rolled back.
        // A nested Laravel transaction provides a PostgreSQL SAVEPOINT for
        // the expected unique-index violation; otherwise the outer transaction
        // would become aborted and subsequent assertions could not run.
        try {
            $connection->beginTransaction();

            $byName = Customer::create([
                'name' => "Probe {$token} Customer",
                'email' => "name-{$token}@example.test",
            ]);
            $byEmail = Customer::create([
                'name' => 'Different Company',
                'email' => "email-{$token}@example.test",
            ]);

            $this->assertCondition(
                Customer::query()->whereKey($byName->id)->exists()
                    && Customer::query()->whereKey($byEmail->id)->exists(),
                'Customer inserts were not persisted within the PostgreSQL transaction.'
            );
            $this->info('[PASS] PostgreSQL customer inserts and read-back');

            Customer::create(['name' => 'No Email First', 'email' => null]);
            Customer::create(['name' => 'No Email Second', 'email' => null]);
            $this->info('[PASS] PostgreSQL permits multiple NULL values under UNIQUE email');

            $actualIds = Customer::query()
                ->where(function ($query) use ($token): void {
                    $pattern = '%'.$token.'%';

                    $query->whereRaw('LOWER(name) LIKE ?', [$pattern])
                        ->orWhereRaw('LOWER(email) LIKE ?', [$pattern]);
                })
                ->orderByDesc('id')
                ->pluck('id')
                ->map(fn ($id): int => (int) $id)
                ->all();

            $this->assertCondition(
                $actualIds === [$byEmail->id, $byName->id],
                'PostgreSQL lower-case name/email search or newest-first ordering differs.'
            );
            $this->info('[PASS] PostgreSQL case-insensitive name/email search and ID-desc order');

            $duplicateRejected = false;

            try {
                $connection->transaction(function () use ($email): void {
                    Customer::create(['name' => 'Unique Original', 'email' => $email]);
                    Customer::create(['name' => 'Unique Duplicate', 'email' => $email]);
                });
            } catch (QueryException $exception) {
                if ((string) ($exception->errorInfo[0] ?? $exception->getCode()) !== '23505') {
                    throw $exception;
                }

                $duplicateRejected = true;
            }

            $this->assertCondition($duplicateRejected, 'PostgreSQL did not reject duplicate email.');
            $this->assertCondition(
                Customer::query()->where('email', $email)->count() === 0,
                'Failed duplicate-email savepoint unexpectedly retained records.'
            );
            $this->info('[PASS] PostgreSQL UNIQUE email index rejects duplicates (SQLSTATE 23505)');
            $this->info('[PASS] Rejected duplicate rolled back to savepoint');
        } catch (Throwable $exception) {
            // Never print SQL statements, connection secrets or synthetic email values.
            $failure = $exception instanceof RuntimeException
                ? $exception->getMessage()
                : get_class($exception).' (code '.(string) $exception->getCode().')';
        } finally {
            try {
                if ($connection->transactionLevel() > 0) {
                    $connection->rollBack();
                }
            } catch (Throwable $exception) {
                $failure = 'PostgreSQL test-data rollback failed: '.get_class($exception);
            }
        }

        if ($failure !== null) {
            $this->error('[FAIL] '.$failure);

            return self::FAILURE;
        }

        $this->info('[PASS] All temporary customer data rolled back');
        $this->info('PostgreSQL customer integration checks passed. No test rows retained.');

        return self::SUCCESS;
    }

    private function assertCondition(bool $condition, string $message): void
    {
        if (! $condition) {
            throw new RuntimeException($message);
        }
    }
}
