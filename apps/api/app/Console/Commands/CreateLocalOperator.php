<?php

namespace App\Console\Commands;

use App\Auth\OperatorPassword;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

final class CreateLocalOperator extends Command
{
    protected $signature = 'crm:create-local-operator';

    protected $description = 'Interactively create a local development operator without fixed credentials';

    public function handle(): int
    {
        if (! app()->environment('local')
            || config('database.default') !== 'pgsql'
            || config('database.connections.pgsql.host') !== 'db') {
            $this->error('Refusing to create an operator outside local Docker PostgreSQL.');

            return self::FAILURE;
        }

        if (! $this->input->isInteractive()) {
            $this->error('Interactive input is required; credentials cannot be supplied as CLI arguments.');

            return self::FAILURE;
        }

        $name = trim((string) $this->ask('Display name'));
        $email = mb_strtolower(trim((string) $this->ask('Local operator email')));
        $password = (string) $this->secret('Choose a local-only password (at least 12 characters)');
        $confirmation = (string) $this->secret('Confirm password');

        if ($name === '' || mb_strlen($name) > 255
            || ! filter_var($email, FILTER_VALIDATE_EMAIL)
            || mb_strlen($email) > 255) {
            $this->error('A display name and valid email address are required.');

            return self::FAILURE;
        }

        $credentials = Validator::make([
            'password' => $password,
            'password_confirmation' => $confirmation,
        ], ['password' => OperatorPassword::rules()]);
        if ($credentials->fails()) {
            $this->error($credentials->errors()->first('password'));

            return self::FAILURE;
        }

        if (User::query()->where('email', $email)->exists()) {
            $this->error('A local operator with this email already exists.');

            return self::FAILURE;
        }

        // The User model hashes passwords on assignment via its "hashed" cast.
        $operator = User::create([
            'name' => $name,
            'email' => $email,
            'password' => $password,
        ]);

        $this->info("Local operator created (ID {$operator->id}).");
        $this->line('Credentials were not printed. Do not reuse the password elsewhere.');

        return self::SUCCESS;
    }
}
