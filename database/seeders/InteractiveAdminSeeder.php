<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class InteractiveAdminSeeder extends Seeder
{
    public function run(): void
    {
        if ($this->command === null) {
            throw new RuntimeException('Run this seeder from an interactive Artisan terminal.');
        }

        $email = $this->command->ask('Admin email');
        if (! is_string($email) || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Enter a valid admin email address.');
        }

        if (User::where('email', $email)->exists()) {
            throw new RuntimeException('An account with this email already exists; no changes were made.');
        }

        $password = $this->command->secret('Admin password', false);
        if (! is_string($password) || $password === '') {
            throw new RuntimeException('Admin password cannot be empty.');
        }

        $user = new User(['name' => 'Admin', 'email' => $email, 'password' => $password]);
        $user->is_admin = true;
        $user->save();

        $this->command->info('Admin account created.');
    }
}
