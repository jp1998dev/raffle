<?php

namespace App\Console\Commands;

use App\Models\User;
use App\OfficialRaffle;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SetRaffleRole extends Command
{
    protected $signature = 'raffle:set-role {email} {role : approver or operator}';

    protected $description = 'Assign an existing admin account a raffle role';

    public function handle(): int
    {
        $role = $this->argument('role');
        if (! in_array($role, ['approver', 'operator'], true)) {
            $this->error('Role must be approver or operator.');

            return self::FAILURE;
        }
        $user = User::where('email', $this->argument('email'))->where('is_admin', true)->first();
        if (! $user) {
            $this->error('No designated admin account exists for that email.');

            return self::FAILURE;
        }
        DB::transaction(function () use ($user, $role): void {
            $raffle = app(OfficialRaffle::class);
            $raffle->state(true);
            $before = ['approver' => $user->raffle_approver, 'operator' => $user->raffle_operator];
            $user->forceFill([
                'raffle_approver' => $role === 'approver',
                'raffle_operator' => $role === 'operator',
            ])->save();
            $raffle->recordEvent('role_assigned_by_console', null, ['user_id' => $user->id, 'before' => $before, 'after' => $role]);
        });
        $this->info('Raffle role updated.');

        return self::SUCCESS;
    }
}
