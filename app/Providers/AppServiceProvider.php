<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\ConfigurationUrlParser;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $mode = config('raffle.mode');
        if (! in_array($mode, ['official', 'test'], true)) {
            throw new RuntimeException('RAFFLE_MODE must be official or test.');
        }
        $connection = config('database.default');
        $testFile = storage_path('app'.DIRECTORY_SEPARATOR.'raffle-test.sqlite');
        $officialConnection = config('database.official_default');
        $officialConfig = (new ConfigurationUrlParser)->parseConfiguration(config("database.connections.{$officialConnection}", []));
        $normalSqlite = ($officialConfig['driver'] ?? null) === 'sqlite' ? ($officialConfig['database'] ?? null) : null;
        $sameFile = is_string($normalSqlite) && (
            strcasecmp(str_replace('/', '\\', $normalSqlite), str_replace('/', '\\', $testFile)) === 0 ||
            (realpath($normalSqlite) !== false && realpath($testFile) !== false && strcasecmp(realpath($normalSqlite), realpath($testFile)) === 0)
        );
        if (($mode === 'test' && $connection !== 'raffle_test') ||
            ($mode === 'official' && $connection === 'raffle_test') || $sameFile) {
            throw new RuntimeException('Test and official raffle databases must be separate.');
        }

        Gate::define('access-admin', fn (User $user): bool => (bool) $user->is_admin);
    }
}
