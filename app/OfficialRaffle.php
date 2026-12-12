<?php

namespace App;

use App\Models\Participant;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

class OfficialRaffle
{
    public function state(bool $forUpdate = false): stdClass
    {
        $query = DB::table('official_raffle_state')->where('id', 1);

        return ($forUpdate ? $query->lockForUpdate() : $query)->firstOrFail();
    }

    public function assertUnlocked(): void
    {
        if ($this->state(true)->locked_at !== null) {
            throw ValidationException::withMessages(['raffle' => 'The raffle is locked; the roster and inventory cannot be changed.']);
        }
    }

    public function recordEvent(string $action, ?int $actorId, array $details): int
    {
        return DB::table('official_audit_events')->insertGetId([
            'actor_id' => $actorId, 'action' => $action,
            'details' => json_encode($details, JSON_THROW_ON_ERROR), 'created_at' => now(),
        ]);
    }

    public function quotas(int $a, int $b, int $c, int $p, int $r): array
    {
        return [
            'Appreciation' => ['general' => $a, 'newer' => $p - $a, 'senior' => 0],
            'Commitment' => ['general' => 0, 'newer' => $b - ($p - $a), 'senior' => $c - $r],
            'Loyalty' => ['general' => 0, 'newer' => 0, 'senior' => $r],
        ];
    }

    public function saveQuotas(User $admin, array $quotas): void
    {
        DB::transaction(function () use ($admin, $quotas): void {
            $state = $this->state(true);
            abort_unless(User::findOrFail($admin->id)->is_admin, 403);
            if ($quotas['Appreciation']['senior'] !== 0 || $quotas['Commitment']['general'] !== 0
                || $quotas['Loyalty']['general'] !== 0 || $quotas['Loyalty']['newer'] !== 0) {
                throw ValidationException::withMessages(['raffle' => 'Planned quotas must follow group eligibility.']);
            }
            $before = $this->plannedQuotas($state);
            $remaining = $quotas;
            if ($state->locked_at !== null) {
                $present = Participant::whereNotNull('source_employee_id')->where('is_registered', true)
                    ->get(['employee_type', 'is_senior_core']);
                $a = $present->where('employee_type', '1')->count();
                $b = $present->where('employee_type', '2')->where('is_senior_core', false)->count();
                $c = $present->where('employee_type', '2')->where('is_senior_core', true)->count();
                foreach (['general' => $a, 'newer' => $b, 'senior' => $c] as $group => $eligible) {
                    if (array_sum(array_column($quotas, $group)) > $eligible) {
                        throw ValidationException::withMessages(['raffle' => 'Planned winners cannot exceed eligible checked-in employees in any group.']);
                    }
                }
                $awarded = $this->awardedQuotas();
                foreach ($quotas as $tier => $groups) {
                    foreach ($groups as $group => $amount) {
                        if ($amount < $awarded[$tier][$group]) {
                            throw ValidationException::withMessages(['raffle' => 'Planned counts cannot be lower than recorded winners.']);
                        }
                        $remaining[$tier][$group] -= $awarded[$tier][$group];
                    }
                }
                $prizes = $this->prizes()->where('confirmed', true);
                $oldRemaining = json_decode($state->quotas, true, flags: JSON_THROW_ON_ERROR);
                foreach ($remaining as $tier => $groups) {
                    if (array_sum($groups) <= array_sum($oldRemaining[$tier])) {
                        continue;
                    }
                    $earlierAvailable = $prizes->first(fn ($prize) => $prize->tier === $tier && $prize->awarded < $prize->quantity);
                    if ($earlierAvailable && $prizes->contains(fn ($prize) => $prize->tier !== 'President' && $prize->awarded > 0
                        && ($prize->unit_price > $earlierAvailable->unit_price
                            || ($prize->unit_price == $earlierAvailable->unit_price && $prize->code > $earlierAvailable->code)))) {
                        throw ValidationException::withMessages(['raffle' => 'Cannot add winners for an earlier prize after a later prize has been awarded.']);
                    }
                }
            }

            DB::table('official_raffle_state')->where('id', 1)->update([
                'quotas' => json_encode($remaining, JSON_THROW_ON_ERROR),
            ]);
            $this->recordEvent('planned_quotas_saved', $admin->id, [
                'before' => $before, 'after' => $quotas, 'after_approval' => $state->locked_at !== null,
            ]);
        });
    }

    private function awardedQuotas(): array
    {
        $awarded = $this->quotas(0, 0, 0, 0, 0);
        $counts = DB::table('official_raffle_winners')
            ->join('prize_items', 'prize_items.id', '=', 'official_raffle_winners.prize_item_id')
            ->where('official_raffle_winners.round', 'general')
            ->select('prize_items.tier', 'official_raffle_winners.group_name')
            ->selectRaw('COUNT(*) as total')->groupBy('prize_items.tier', 'official_raffle_winners.group_name')->get();
        foreach ($counts as $row) {
            $awarded[$row->tier][$row->group_name] = (int) $row->total;
        }

        return $awarded;
    }

    public function plannedQuotas(stdClass $state): ?array
    {
        if ($state->quotas === null) {
            return null;
        }
        $quotas = json_decode($state->quotas, true, flags: JSON_THROW_ON_ERROR);
        if ($state->locked_at !== null) {
            foreach ($this->awardedQuotas() as $tier => $groups) {
                foreach ($groups as $group => $count) {
                    $quotas[$tier][$group] += $count;
                }
            }
        }

        return $quotas;
    }

    public function updateLockedPrizeQuantity(User $admin, int $id, int $quantity): void
    {
        DB::transaction(function () use ($admin, $id, $quantity): void {
            $state = $this->state(true);
            abort_unless(User::findOrFail($admin->id)->is_admin, 403);
            if ($state->locked_at === null) {
                throw ValidationException::withMessages(['raffle' => 'Use the inventory form before the raffle is locked.']);
            }
            $prize = DB::table('prize_items')->where('id', $id)->first();
            abort_if(! $prize, 404);
            if (! $prize->confirmed) {
                throw ValidationException::withMessages(['raffle' => 'Only confirmed prizes can be adjusted after the raffle is locked.']);
            }
            $awarded = DB::table('official_raffle_winners')->where('prize_item_id', $id)->count();
            if ($quantity < $awarded) {
                throw ValidationException::withMessages(['raffle' => 'Quantity cannot be lower than the number already awarded.']);
            }
            if ($quantity > $prize->quantity && $prize->tier !== 'President') {
                $laterPrizeAwarded = DB::table('official_raffle_winners')
                    ->join('prize_items', 'prize_items.id', '=', 'official_raffle_winners.prize_item_id')
                    ->where('official_raffle_winners.round', 'general')
                    ->where(function ($query) use ($prize): void {
                        $query->where('prize_items.unit_price', '>', $prize->unit_price)
                            ->orWhere(function ($query) use ($prize): void {
                                $query->where('prize_items.unit_price', $prize->unit_price)->where('prize_items.code', '>', $prize->code);
                            });
                    })->exists();
                if ($laterPrizeAwarded) {
                    throw ValidationException::withMessages(['raffle' => 'Cannot add an earlier prize after a later prize has already been awarded.']);
                }
            }
            DB::table('prize_items')->where('id', $id)->update(['quantity' => $quantity, 'updated_at' => now()]);
            $this->recordEvent('prize_quantity_adjusted', $admin->id, [
                'id' => $id, 'before' => $prize->quantity, 'after' => $quantity, 'awarded' => $awarded,
            ]);
        });
    }

    public function assertDrawReady(stdClass $state): void
    {
        $quotas = json_decode($state->quotas, true, flags: JSON_THROW_ON_ERROR);
        $prizes = $this->prizes()->where('confirmed', true);
        foreach ($quotas as $tier => $groups) {
            $remaining = (int) $prizes->where('tier', $tier)->sum(fn ($prize) => $prize->quantity - $prize->awarded);
            if ($remaining < array_sum($groups)) {
                throw ValidationException::withMessages(['raffle' => 'Confirmed prize quantities are below the planned winner counts. Update the plan or inventory before drawing.']);
            }
        }
    }

    public function lock(User $approver): void
    {
        DB::transaction(function () use ($approver): void {
            $this->assertUnlocked();
            $state = $this->state(true);
            $currentApprover = User::findOrFail($approver->id);
            abort_unless($currentApprover->is_admin, 403);
            $roster = Participant::whereNotNull('source_employee_id')->orderBy('id')->get([
                'id', 'source_employee_id', 'name', 'designation', 'reported_service',
                'employee_type', 'is_senior_core', 'president_status', 'is_registered', 'has_won',
            ]);
            $present = $roster->where('is_registered', true);
            if ($present->isEmpty() || $present->contains(fn ($p) => ! in_array($p->employee_type, ['1', '2'], true)
                || $p->is_senior_core === null || ($p->employee_type === '1' && $p->is_senior_core)
                || $p->has_won)) {
                throw ValidationException::withMessages(['raffle' => 'Check attendance, employee categories, core flags, and existing legacy winner status before drawing.']);
            }

            $a = $present->where('employee_type', '1')->count();
            $b = $present->where('employee_type', '2')->where('is_senior_core', false)->count();
            $c = $present->where('employee_type', '2')->where('is_senior_core', true)->count();
            $prizes = DB::table('prize_items')->where('confirmed', true)->orderBy('unit_price')->orderBy('code')->get();
            $lastCommitment = $prizes->filter(fn ($item) => $item->tier === 'Commitment')->last();
            $firstLoyalty = $prizes->first(fn ($item) => $item->tier === 'Loyalty');
            if ($lastCommitment && $firstLoyalty &&
                $prizes->search(fn ($item) => $item->id === $lastCommitment->id) >
                $prizes->search(fn ($item) => $item->id === $firstLoyalty->id)) {
                throw ValidationException::withMessages(['raffle' => 'Confirmed prize values must place all Commitment prizes before Loyalty prizes.']);
            }
            $p = (int) $prizes->where('tier', 'Appreciation')->sum('quantity');
            $q = (int) $prizes->where('tier', 'Commitment')->sum('quantity');
            $r = (int) $prizes->where('tier', 'Loyalty')->sum('quantity');
            if ($state->quotas === null) {
                if ($p + $q + $r !== $a + $b + $c || $p - $a < 0 || $p - $a > $b || $r > $c) {
                    throw ValidationException::withMessages(['raffle' => 'Save planned winner counts in Prize Configuration when inventory does not cover every attendee.']);
                }
                $quotas = $this->quotas($a, $b, $c, $p, $r);
            } else {
                $quotas = json_decode($state->quotas, true, flags: JSON_THROW_ON_ERROR);
                foreach (['general' => $a, 'newer' => $b, 'senior' => $c] as $group => $eligible) {
                    if (array_sum(array_column($quotas, $group)) > $eligible) {
                        throw ValidationException::withMessages(['raffle' => 'Planned winners cannot exceed eligible checked-in employees in any group.']);
                    }
                }
                foreach (['Appreciation' => $p, 'Commitment' => $q, 'Loyalty' => $r] as $tier => $available) {
                    if (array_sum($quotas[$tier]) > $available) {
                        throw ValidationException::withMessages(['raffle' => 'Confirmed prize quantities are below the planned winner counts. Update the plan or inventory before drawing.']);
                    }
                }
            }
            DB::table('official_raffle_state')->where('id', 1)->update([
                'locked_by' => $approver->id,
                'locked_at' => now(),
                'snapshot' => json_encode(['mode' => config('raffle.mode'), 'roster' => $roster, 'confirmed_prizes' => $prizes, 'planned_quotas' => $quotas], JSON_THROW_ON_ERROR),
                'quotas' => json_encode($quotas, JSON_THROW_ON_ERROR),
            ]);
            $this->recordEvent('inputs_locked', $approver->id, ['initial_quotas' => $quotas]);
        });
    }

    public function prizes(): Collection
    {
        return DB::table('prize_items')
            ->leftJoin('official_raffle_winners', 'prize_items.id', '=', 'official_raffle_winners.prize_item_id')
            ->select('prize_items.*')
            ->selectRaw('COUNT(official_raffle_winners.id) as awarded')
            ->groupBy('prize_items.id', 'prize_items.code', 'prize_items.name', 'prize_items.tier',
                'prize_items.quantity', 'prize_items.unit_price', 'prize_items.confirmed', 'prize_items.created_at', 'prize_items.updated_at')
            ->orderBy('prize_items.unit_price')->orderBy('prize_items.code')->get();
    }

    public function remainingPrizes(): Collection
    {
        $prizes = $this->prizes()->filter(fn ($prize) => $prize->confirmed && $prize->awarded < $prize->quantity);
        $state = $this->state();
        $quotas = $state->quotas === null ? null : json_decode($state->quotas, true, flags: JSON_THROW_ON_ERROR);
        $presidentEligible = $state->locked_at === null ? null : $this->eligibleParticipants('president')->count();
        $prizes = $prizes->map(function ($prize) use ($quotas, $presidentEligible) {
            $prize->draw_remaining = $prize->quantity - $prize->awarded;
            if ($quotas !== null && $prize->tier !== 'President') {
                $prize->draw_remaining = min($prize->draw_remaining, array_sum($quotas[$prize->tier]));
            } elseif ($presidentEligible !== null && $prize->tier === 'President') {
                $prize->draw_remaining = min($prize->draw_remaining, $presidentEligible);
            }

            return $prize;
        })->filter(fn ($prize) => $prize->draw_remaining > 0);
        [$president, $general] = $prizes->partition(fn ($prize) => $prize->tier === 'President');

        return $general->concat($president)->values();
    }

    public function availablePrize(int $prizeId, int $count = 1): stdClass
    {
        $prizes = $this->remainingPrizes();
        $prize = $prizes->firstWhere('id', $prizeId);
        if (! $prize || $count > $prize->draw_remaining) {
            throw ValidationException::withMessages(['raffle' => 'The selected prize has insufficient confirmed stock or planned winners.']);
        }
        $nextGeneral = $prizes->first(fn ($item) => $item->tier !== 'President' && $item->awarded < $item->quantity);
        if (($prize->tier !== 'President' && (! $nextGeneral || $nextGeneral->id !== $prize->id))
            || ($prize->tier === 'President' && $nextGeneral)) {
            throw ValidationException::withMessages(['raffle' => 'Draw general prizes in price and prize ID order before the President draw.']);
        }

        return $prize;
    }

    public function participantsWithoutRoundWin(string $round): Builder
    {
        return Participant::whereNotNull('source_employee_id')->where('is_registered', true)
            ->whereNotExists(function ($query) use ($round): void {
                $query->selectRaw('1')->from('official_raffle_winners')
                    ->whereColumn('official_raffle_winners.participant_id', 'participants.id')->where('round', $round);
            });
    }

    public function eligibleParticipants(string $round, bool $includeGeneralWinners = true): Builder
    {
        $query = $this->participantsWithoutRoundWin($round);

        if ($round === 'president') {
            $query->where('employee_type', '2');
            if (! $includeGeneralWinners) {
                $query->whereNotExists(function ($query): void {
                    $query->selectRaw('1')->from('official_raffle_winners')
                        ->whereColumn('official_raffle_winners.participant_id', 'participants.id')->where('round', 'general');
                });
            }
        }

        return $query;
    }

    public function resetWinners(User $admin): void
    {
        DB::transaction(function () use ($admin): void {
            $state = $this->state(true);
            abort_unless(User::findOrFail($admin->id)->is_admin, 403);
            $winners = DB::table('official_raffle_winners')->orderBy('id')->get();
            $batches = DB::table('official_draw_batches')->get();
            $plan = $this->plannedQuotas($state);
            $this->recordEvent('winners_reset', $admin->id, [
                'state' => $state, 'winners' => $winners, 'batches' => $batches,
            ]);
            foreach ($batches as $batch) {
                DB::table('reset_draw_requests')->insert(['id' => $batch->id]);
            }
            Participant::whereIn('id', $winners->where('round', 'general')->pluck('participant_id'))->update(['has_won' => false]);
            DB::table('official_raffle_winners')->delete();
            DB::table('official_draw_batches')->delete();
            DB::table('official_raffle_state')->where('id', 1)->update([
                'locked_at' => null, 'locked_by' => null, 'snapshot' => null,
                'quotas' => $plan === null ? null : json_encode($plan, JSON_THROW_ON_ERROR),
                'generation' => $state->generation + 1,
            ]);
        });
    }

    public function resetCheckins(User $admin): void
    {
        DB::transaction(function () use ($admin): void {
            $state = $this->state(true);
            abort_unless(User::findOrFail($admin->id)->is_admin, 403);
            if (DB::table('official_raffle_winners')->exists()) {
                throw ValidationException::withMessages(['raffle' => 'Reset official winners before resetting check-ins.']);
            }
            $checkedIn = Participant::whereNotNull('source_employee_id')->where('is_registered', true)
                ->get(['id', 'source_employee_id', 'name', 'registered_at']);
            $this->recordEvent('checkins_reset', $admin->id, ['state' => $state, 'checkins' => $checkedIn]);
            Participant::whereNotNull('source_employee_id')->where('is_registered', true)
                ->update(['is_registered' => false, 'registered_at' => null]);
            DB::table('official_raffle_state')->where('id', 1)->update([
                'locked_at' => null, 'locked_by' => null, 'snapshot' => null,
                'generation' => $state->generation + 1,
            ]);
        });
    }

    public function draw(User $operator, string $requestId, int $prizeId, int $count, bool $includeGeneralWinners = true, ?int $generation = null, ?int $shuffleId = null): Collection
    {
        return DB::transaction(function () use ($operator, $requestId, $prizeId, $count, $includeGeneralWinners, $generation, $shuffleId): Collection {
            $state = $this->state(true);
            if (($generation === null && $state->generation > 0) || ($generation !== null && $generation !== $state->generation)
                || DB::table('reset_draw_requests')->where('id', $requestId)->exists()) {
                throw ValidationException::withMessages(['raffle' => 'This draw request predates a reset. Refresh the draw screen and start again.']);
            }
            if ($state->locked_at === null) {
                throw ValidationException::withMessages(['raffle' => 'Start the shuffle to lock the raffle first.']);
            }
            $currentOperator = User::findOrFail($operator->id);
            abort_unless($currentOperator->is_admin, 403);
            $existing = DB::table('official_draw_batches')->where('id', $requestId)->first();
            if ($existing) {
                if ((int) $existing->operator_id !== $operator->id || (int) $existing->prize_item_id !== $prizeId || (int) $existing->requested !== $count) {
                    throw ValidationException::withMessages(['raffle' => 'This request identifier belongs to another draw.']);
                }

                if (DB::table('prize_items')->where('id', $prizeId)->value('tier') === 'President') {
                    $details = DB::table('official_audit_events')->where('action', 'president_pool_selected')
                        ->where('details->batch_id', $requestId)->value('details');
                    // Batches created before this option existed included general winners.
                    $savedChoice = $details === null ? true : json_decode($details, true, flags: JSON_THROW_ON_ERROR)['include_general_winners'];
                    if ($savedChoice !== $includeGeneralWinners) {
                        throw ValidationException::withMessages(['raffle' => 'This request identifier belongs to another draw.']);
                    }
                }

                return $this->batchWinners($requestId);
            }

            $eligibleIds = null;
            if ($shuffleId !== null) {
                $shuffle = DB::table('official_audit_events')->where('id', $shuffleId)
                    ->where('action', 'shuffle_started')->where('actor_id', $operator->id)->first();
                $details = $shuffle ? json_decode($shuffle->details, true, flags: JSON_THROW_ON_ERROR) : null;
                if (! $details || (int) $details['generation'] !== (int) $state->generation || $details['prize_id'] !== $prizeId
                    || $details['count'] !== $count || $details['include_general_winners'] !== $includeGeneralWinners
                    || DB::table('official_audit_events')->where('action', 'shuffle_used')->where('details->shuffle_id', $shuffleId)->exists()) {
                    throw ValidationException::withMessages(['raffle' => 'The shuffle is invalid or has already been used. Start a new shuffle.']);
                }
                $eligibleIds = $details['eligible_ids'];
            } elseif (DB::table('official_audit_events')->where('action', 'late_check_in')
                ->where('details->generation', $state->generation)->exists()) {
                throw ValidationException::withMessages(['raffle' => 'A late check-in occurred. Refresh the draw screen and start a new shuffle.']);
            }

            $this->assertDrawReady($state);
            $prize = $this->availablePrize($prizeId, $count);
            $round = $prize->tier === 'President' ? 'president' : 'general';
            $quotas = json_decode($state->quotas, true, flags: JSON_THROW_ON_ERROR);

            DB::table('official_draw_batches')->insert([
                'id' => $requestId, 'prize_item_id' => $prizeId, 'operator_id' => $operator->id,
                'requested' => $count, 'created_at' => now(),
            ]);
            if ($round === 'president') {
                $this->recordEvent('president_pool_selected', $operator->id, [
                    'batch_id' => $requestId, 'include_general_winners' => $includeGeneralWinners,
                ]);
            }
            for ($i = 0; $i < $count; $i++) {
                $eligible = $this->eligibleParticipants($round, $includeGeneralWinners)
                    ->when($eligibleIds !== null, fn ($query) => $query->whereIn('participants.id', $eligibleIds))
                    ->orderBy('id')->get(['id', 'employee_type', 'is_senior_core']);

                if ($round === 'president') {
                    $pool = $eligible->where('employee_type', '2')->values();
                    $group = 'president';
                } else {
                    $remaining = $quotas[$prize->tier];
                    $pools = [
                        'general' => $eligible->where('employee_type', '1')->values(),
                        'newer' => $eligible->where('employee_type', '2')->where('is_senior_core', false)->values(),
                        'senior' => $eligible->where('employee_type', '2')->where('is_senior_core', true)->values(),
                    ];
                    foreach ($remaining as $name => $amount) {
                        if ($amount > $pools[$name]->count()) {
                            throw ValidationException::withMessages(['raffle' => 'Remaining eligible employees do not satisfy the locked quotas.']);
                        }
                    }
                    $total = array_sum($remaining);
                    if ($total < 1) {
                        throw ValidationException::withMessages(['raffle' => 'No quota remains for this prize tier.']);
                    }
                    $ticket = random_int(1, $total);
                    foreach ($remaining as $name => $amount) {
                        $ticket -= $amount;
                        if ($ticket <= 0) {
                            $group = $name;
                            break;
                        }
                    }
                    $pool = $pools[$group];
                    $quotas[$prize->tier][$group]--;
                }
                if ($pool->isEmpty()) {
                    throw ValidationException::withMessages(['raffle' => 'Not enough eligible participants remain.']);
                }
                $winner = $pool[random_int(0, $pool->count() - 1)];
                DB::table('official_raffle_winners')->insert([
                    'participant_id' => $winner->id, 'prize_item_id' => $prizeId, 'batch_id' => $requestId,
                    'round' => $round, 'group_name' => $group,
                    'eligible_ids' => json_encode($round === 'president' ? $pool->pluck('id') : $eligible->filter(function ($p) use ($remaining): bool {
                        $group = $p->employee_type === '1' ? 'general' : ($p->is_senior_core ? 'senior' : 'newer');

                        return $remaining[$group] > 0;
                    })->pluck('id')->values(), JSON_THROW_ON_ERROR),
                    'quotas_before' => $round === 'general' ? json_encode($remaining, JSON_THROW_ON_ERROR) : null,
                    'created_at' => now(),
                ]);
                if ($round === 'general') {
                    Participant::whereKey($winner->id)->update(['has_won' => true]);
                }
            }
            DB::table('official_raffle_state')->where('id', 1)->update(['quotas' => json_encode($quotas, JSON_THROW_ON_ERROR)]);
            if ($shuffleId !== null) {
                $this->recordEvent('shuffle_used', $operator->id, ['shuffle_id' => $shuffleId, 'batch_id' => $requestId]);
            }

            return $this->batchWinners($requestId);
        });
    }

    private function batchWinners(string $requestId): Collection
    {
        return DB::table('official_raffle_winners')
            ->join('participants', 'participants.id', '=', 'official_raffle_winners.participant_id')
            ->where('batch_id', $requestId)->orderBy('official_raffle_winners.id')
            ->get(['participants.id', 'participants.name', 'participants.designation']);
    }
}
