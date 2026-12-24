<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class SeedDemo extends Command
{
    protected $signature = 'crm:seed-demo';

    protected $description = 'Seed synthetic fixtures into an empty, explicitly enabled demo';

    public function handle(): int
    {
        $password = config('demo.password');
        if (! app()->environment(['local', 'testing']) || ! config('demo.enabled')
            || ! is_string($password) || mb_strlen($password) < 12 || strlen($password) > 72 || str_contains($password, "\0")) {
            $this->error('Demo requires local/testing, DEMO_ENABLED=true and DEMO_PASSWORD with at least 12 characters, at most 72 UTF-8 bytes and no null characters.');

            return self::FAILURE;
        }

        return DB::transaction(function () use ($password): int {
            if (User::where('email', 'operator@example.test')->exists()
                && Customer::whereIn('email', ['atlas@example.test', 'northwind@example.test', 'cedar@example.test'])->count() === 3) {
                $this->info('Demo already initialized; existing records and credentials were preserved.');

                return self::SUCCESS;
            }
            if (User::exists() || Customer::exists() || Ticket::exists()) {
                $this->error('Demo seeding requires an empty database; no existing data was changed.');

                return self::FAILURE;
            }
            User::create(['name' => 'Demo Operator', 'email' => 'operator@example.test', 'password' => $password]);
            foreach ([
                ['Atlas Studio', 'atlas@example.test', 'Cannot export the report', 'The synthetic report export stops after selecting a date range.', 'open', 'high'],
                ['Northwind Workshop', 'northwind@example.test', 'Invoice copy request', 'Please explain where to download a copy of the sample invoice.', 'in_progress', 'normal'],
                ['Cedar Labs', 'cedar@example.test', 'Update contact preferences', 'The sample team would like to change notification preferences.', 'resolved', 'low'],
            ] as [$name, $email, $subject, $description, $status, $priority]) {
                $customer = Customer::create(['name' => $name, 'email' => $email, 'notes' => 'Synthetic fixture.']);
                Ticket::create(['customer_id' => $customer->id, 'subject' => $subject, 'description' => $description,
                    'status' => $status, 'priority' => $priority]);
            }
            $this->info('Synthetic demo ready. Login: operator@example.test. Password comes from your demo environment.');

            return self::SUCCESS;
        });
    }
}
