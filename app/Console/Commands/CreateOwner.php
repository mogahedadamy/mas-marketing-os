<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

final class CreateOwner extends Command
{
    protected $signature = 'mas:owner-create {email} {--name=Owner}';

    protected $description = 'Provision an owner locally; password is entered interactively.';

    public function handle(): int
    {
        $email = strtolower(trim((string) $this->argument('email')));
        $name = trim((string) $this->option('name'));

        $validator = Validator::make(['email' => $email, 'name' => $name], [
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'name' => ['required', 'string', 'max:255'],
        ]);

        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return self::FAILURE;
        }

        $password = $this->secret('Password (12–72 bytes)');
        $confirm = $this->secret('Confirm password');

        if (! is_string($password) || strlen($password) < 12 || strlen($password) > 72
            || $password !== $confirm) {
            $this->error('Passwords must match and be 12–72 bytes.');

            return self::FAILURE;
        }

        User::query()->create(['name' => $name, 'email' => $email, 'password' => $password]);
        $this->info('Owner created. Sign in through /login.');

        return self::SUCCESS;
    }
}
