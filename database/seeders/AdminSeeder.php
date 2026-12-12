<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class AdminSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $email = config('auth.seed_admin_email');
        $password = config('auth.seed_admin_password');

        if (! is_string($email) || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Set ADMIN_SEED_EMAIL to a valid email address before seeding the admin.');
        }

        $existing = User::where('email', $email)->first();
        if ($existing) {
            if (! $existing->is_admin) {
                throw new RuntimeException('The specified email belongs to a non-admin account; no changes were made.');
            }

            return;
        }

        if (! is_string($password) || $password === '') {
            throw new RuntimeException('Set ADMIN_SEED_PASSWORD before seeding the admin.');
        }

        $user = new User(['name' => 'Admin', 'email' => $email, 'password' => $password]);
        $user->is_admin = true;
        $user->save();
    }
}
