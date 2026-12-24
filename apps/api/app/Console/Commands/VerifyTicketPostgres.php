<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Models\Ticket;
use Closure;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

final class VerifyTicketPostgres extends Command
{
    protected $signature = 'crm:verify-ticket-postgres';

    protected $description = 'Check ticket defaults, relations, filters, and FK restrictions on disposable local PostgreSQL rows';

    public function handle(): int
    {
        if (! app()->environment('local')
            || config('database.default') !== 'pgsql'
            || config('database.connections.pgsql.host') !== 'db') {
            $this->error('Refusing to run outside the local Docker PostgreSQL environment.');

            return self::FAILURE;
        }

        $db = DB::connection();

        if ($db->getDriverName() !== 'pgsql'
            || ! Schema::hasTable('customers')
            || ! Schema::hasTable('tickets')) {
            $this->error('Expected PostgreSQL with migrated customers and tickets tables.');

            return self::FAILURE;
        }

        // Never interfere with an already active transaction.
        $baseline = $db->transactionLevel();

        if ($baseline !== 0) {
            $this->error('Refusing to run inside an existing database transaction.');

            return self::FAILURE;
        }

        $marker = Str::lower(Str::random(18));
        $customerIds = [];
        $ticketIds = [];
        $failure = null;

        try {
            $db->beginTransaction();

            $customer = Customer::create(['name' => 'Ticket PG Smoke '.$marker]);
            $other = Customer::create(['name' => 'Other PG Smoke '.$marker]);
            $customerIds = [$customer->id, $other->id];

            $first = Ticket::create([
                'customer_id' => $customer->id,
                'subject' => 'First PG Smoke '.$marker,
                'description' => 'Disposable ticket for database verification.',
            ]);
            $ticketIds[] = $first->id;

            $first->refresh();
            $this->assertCondition(
                $first->status === 'open' && $first->priority === 'normal',
                'PostgreSQL defaults must be open / normal.'
            );
            $this->info('[PASS] PostgreSQL default ticket status open and priority normal');

            $resolved = Ticket::create([
                'customer_id' => $customer->id,
                'subject' => 'Resolved PG Smoke '.$marker,
                'description' => 'Disposable ticket with a different status.',
                'status' => 'resolved',
                'priority' => 'high',
            ]);
            $ticketIds[] = $resolved->id;

            $otherCustomerTicket = Ticket::create([
                'customer_id' => $other->id,
                'subject' => 'Other customer PG Smoke '.$marker,
                'description' => 'Disposable ticket belonging to another customer.',
            ]);
            $ticketIds[] = $otherCustomerTicket->id;

            $newest = Ticket::create([
                'customer_id' => $customer->id,
                'subject' => 'Newest PG Smoke '.$marker,
                'description' => 'Another open ticket for filter and order checks.',
            ]);
            $ticketIds[] = $newest->id;

            $related = Ticket::query()->with('customer')->findOrFail($first->id);
            $this->assertCondition(
                $related->relationLoaded('customer')
                    && $related->customer->id === $customer->id
                    && $customer->tickets()->count() === 3,
                'Customer belongsTo / hasMany relationships did not match.'
            );
            $this->info('[PASS] PostgreSQL customer-ticket relationships');

            $matchingIds = Ticket::query()
                ->where('customer_id', $customer->id)
                ->where('status', 'open')
                ->orderByDesc('id')
                ->pluck('id')
                ->map(fn ($id): int => (int) $id)
                ->all();

            $this->assertCondition(
                $matchingIds === [$newest->id, $first->id],
                'PostgreSQL customer/status filter or newest-first order differs.'
            );
            $this->info('[PASS] PostgreSQL combined customer/status filters and ID-desc order');

            // A PostgreSQL FK violation aborts the active transaction.
            // Laravel's nested transaction uses a savepoint, so the expected
            // violation can be rolled back without losing the outer test data.
            $this->assertCondition(
                ! Customer::query()->whereKey(-1)->exists(),
                'Cannot use negative customer ID as the missing-FK fixture.'
            );

            $this->expectFkViolation($db, function () use ($db): void {
                $db->table('tickets')->insert([
                    'customer_id' => -1,
                    'subject' => 'Orphan PG Smoke',
                    'description' => 'A ticket must not reference a missing customer.',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }, 'Missing-customer FK');

            $this->expectFkViolation($db, function () use ($db, $customer): void {
                $db->table('customers')
                    ->where('id', $customer->id)
                    ->delete();
            }, 'Customer deletion RESTRICT');

            $this->assertCondition(
                Customer::query()->whereKey($customer->id)->exists()
                    && Ticket::query()->whereKey($first->id)->exists(),
                'Expected FK failures should preserve existing customer and ticket rows.'
            );
            $this->info('[PASS] FK savepoint recovery preserved customer and ticket');
        } catch (Throwable $exception) {
            // Do not expose SQL statements, connection credentials or row values.
            $failure = $exception instanceof RuntimeException
                ? $exception->getMessage()
                : get_class($exception).' (SQLSTATE '.(string) $exception->getCode().')';
        } finally {
            try {
                while ($db->transactionLevel() > $baseline) {
                    $db->rollBack();
                }
            } catch (Throwable $exception) {
                $failure = 'Test transaction rollback failed: '.get_class($exception);
            }
        }

        if ($failure !== null) {
            $this->error('[FAIL] '.$failure);

            return self::FAILURE;
        }

        foreach ($ticketIds as $ticketId) {
            if (Ticket::query()->whereKey($ticketId)->exists()) {
                $this->error('[FAIL] Disposable ticket remained after rollback.');

                return self::FAILURE;
            }
        }

        foreach ($customerIds as $customerId) {
            if (Customer::query()->whereKey($customerId)->exists()) {
                $this->error('[FAIL] Disposable customer remained after rollback.');

                return self::FAILURE;
            }
        }

        $this->info('[PASS] All temporary tickets and customers rolled back');
        $this->info('PostgreSQL Ticket integration checks passed. No test rows retained.');

        return self::SUCCESS;
    }

    private function expectFkViolation(Connection $db, Closure $operation, string $label): void
    {
        $rejected = false;

        try {
            $db->transaction($operation);
        } catch (QueryException $exception) {
            $state = (string) ($exception->errorInfo[0] ?? $exception->getCode());

            if ($state !== '23503') {
                throw new RuntimeException($label.': unexpected SQLSTATE '.$state);
            }

            $rejected = true;
        }

        $this->assertCondition($rejected, $label.' was not enforced by PostgreSQL.');
        $this->info('[PASS] PostgreSQL '.$label.' (SQLSTATE 23503, savepoint rollback)');
    }

    private function assertCondition(bool $condition, string $message): void
    {
        if (! $condition) {
            throw new RuntimeException($message);
        }
    }
}
