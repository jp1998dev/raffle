<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\AdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_routes_require_authentication(): void
    {
        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
        $this->get(route('admin.employee-template'))->assertRedirect(route('login'));
        $this->post(route('admin.upload-csv'))->assertRedirect(route('login'));
        $this->get(route('admin.raffle.settings'))->assertRedirect(route('login'));
        $this->post(route('admin.raffle.draw'))->assertRedirect(route('login'));
    }

    public function test_login_shortcut_redirects_to_admin_login(): void
    {
        $this->get('/login')->assertRedirect('/admin/login');
    }

    public function test_non_admin_cannot_access_admin_routes(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('admin.dashboard'))
            ->assertForbidden();
    }

    public function test_admin_can_log_in_and_log_out(): void
    {
        $user = User::factory()->create(['password' => 'example-test-password']);
        $user->forceFill(['is_admin' => true])->save();

        $this->post(route('admin.login.store'), [
            'email' => $user->email,
            'password' => 'example-test-password',
        ])->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($user);
        $this->get(route('admin.dashboard'))->assertOk();
        $this->post(route('admin.logout'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_invalid_password_and_non_admin_login_are_rejected(): void
    {
        $user = User::factory()->create(['password' => 'example-test-password']);

        $this->from(route('login'))->post(route('admin.login.store'), [
            'email' => $user->email,
            'password' => 'example-test-password',
        ])->assertRedirect(route('login'))->assertSessionHasErrors('email');
        $this->assertGuest();

        $user->forceFill(['is_admin' => true])->save();
        $this->from(route('login'))->post(route('admin.login.store'), [
            'email' => $user->email,
            'password' => 'incorrect',
        ])->assertRedirect(route('login'))->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_seeder_creates_admin_without_resetting_existing_password(): void
    {
        config(['auth.seed_admin_email' => 'admin@example.test', 'auth.seed_admin_password' => 'example-test-password']);
        $this->seed(AdminSeeder::class);
        $user = User::where('email', 'admin@example.test')->firstOrFail();
        $this->assertTrue($user->is_admin);
        $this->assertTrue(Hash::check('example-test-password', $user->password));

        config(['auth.seed_admin_password' => 'different-test-password']);
        $this->seed(AdminSeeder::class);
        $this->assertTrue(Hash::check('example-test-password', $user->fresh()->password));
    }

    public function test_seeder_does_not_promote_an_existing_non_admin(): void
    {
        $user = User::factory()->create();
        config(['auth.seed_admin_email' => $user->email, 'auth.seed_admin_password' => 'example-test-password']);

        try {
            $this->seed(AdminSeeder::class);
            $this->fail('Seeding an existing non-admin account must fail.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('non-admin account', $exception->getMessage());
        }

        $this->assertFalse($user->fresh()->is_admin);
    }

    public function test_interactive_seeder_creates_an_admin_with_a_hashed_password(): void
    {
        $this->artisan('db:seed', ['--class' => 'InteractiveAdminSeeder', '--force' => true])
            ->expectsQuestion('Admin email', 'admin@example.test')
            ->expectsQuestion('Admin password', 'example-test-password')
            ->expectsOutput('Admin account created.')
            ->assertSuccessful();

        $user = User::where('email', 'admin@example.test')->firstOrFail();
        $this->assertTrue($user->is_admin);
        $this->assertTrue(Hash::check('example-test-password', $user->password));
    }

    public function test_interactive_seeder_does_not_change_an_existing_account(): void
    {
        $user = User::factory()->create(['password' => 'original-test-password']);

        try {
            $this->artisan('db:seed', ['--class' => 'InteractiveAdminSeeder', '--force' => true])
                ->expectsQuestion('Admin email', $user->email)
                ->run();
            $this->fail('Seeding an existing account must fail.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('already exists', $exception->getMessage());
        }

        $this->assertFalse($user->fresh()->is_admin);
        $this->assertTrue(Hash::check('original-test-password', $user->fresh()->password));
    }

    public function test_interactive_seeder_rejects_an_invalid_email(): void
    {
        try {
            $this->artisan('db:seed', ['--class' => 'InteractiveAdminSeeder', '--force' => true])
                ->expectsQuestion('Admin email', 'not-an-email')
                ->run();
            $this->fail('Seeding an invalid email must fail.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('valid admin email', $exception->getMessage());
        }

        $this->assertDatabaseCount('users', 0);
    }

    public function test_interactive_seeder_rejects_an_empty_password(): void
    {
        try {
            $this->artisan('db:seed', ['--class' => 'InteractiveAdminSeeder', '--force' => true])
                ->expectsQuestion('Admin email', 'admin@example.test')
                ->expectsQuestion('Admin password', '')
                ->run();
            $this->fail('Seeding an empty password must fail.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('password cannot be empty', $exception->getMessage());
        }

        $this->assertDatabaseCount('users', 0);
    }
}
