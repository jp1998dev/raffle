<?php

namespace App\Http\Controllers;

use App\Models\Participant;
use App\OfficialRaffle;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class OfficialRaffleController extends Controller
{
    public function settings(OfficialRaffle $raffle): View
    {
        $prizes = $raffle->prizes();
        $roster = Participant::whereNotNull('source_employee_id')->get(['employee_type', 'is_senior_core', 'is_registered']);
        $confirmed = $prizes->where('confirmed', true);
        $p = (int) $confirmed->where('tier', 'Appreciation')->sum('quantity');
        $q = (int) $confirmed->where('tier', 'Commitment')->sum('quantity');
        $r = (int) $confirmed->where('tier', 'Loyalty')->sum('quantity');
        $makePreview = function (Collection $people) use ($raffle, $p, $q, $r): array {
            $a = $people->where('employee_type', '1')->where('is_senior_core', false)->count();
            $b = $people->where('employee_type', '2')->where('is_senior_core', false)->count();
            $c = $people->where('employee_type', '2')->where('is_senior_core', true)->count();

            return [
                'groups' => ['general' => $a, 'newer' => $b, 'senior' => $c],
                'total' => $people->count(),
                'invalid' => $people->count() - $a - $b - $c,
                'feasible' => $a + $b + $c > 0 && $a + $b + $c === $people->count()
                    && $p + $q + $r === $people->count() && $p - $a >= 0 && $p - $a <= $b && $r <= $c,
                'quotas' => $raffle->quotas($a, $b, $c, $p, $r),
            ];
        };
        $preview = $makePreview($roster->where('is_registered', true));
        $rosterPreview = $makePreview($roster);
        $state = $raffle->state();
        $savedQuotas = $raffle->plannedQuotas($state);
        $plannedQuotas = $savedQuotas ?? $raffle->quotas(0, 0, 0, 0, 0);
        $inventory = ['Appreciation' => $p, 'Commitment' => $q, 'Loyalty' => $r];
        $planFits = $preview['total'] > 0 && $preview['invalid'] === 0;
        foreach ($plannedQuotas as $tier => $groups) {
            $planFits = $planFits && array_sum($groups) <= $inventory[$tier];
        }
        foreach ($rosterPreview['groups'] as $group => $eligible) {
            $planFits = $planFits && array_sum(array_column($plannedQuotas, $group)) <= $eligible;
        }
        $winners = DB::table('official_raffle_winners')
            ->join('participants', 'participants.id', '=', 'official_raffle_winners.participant_id')
            ->join('prize_items', 'prize_items.id', '=', 'official_raffle_winners.prize_item_id')
            ->orderBy('official_raffle_winners.id')
            ->get([
                'participants.name', 'participants.designation', 'participants.is_senior_core',
                'official_raffle_winners.group_name', 'prize_items.tier', 'prize_items.name as prize_name',
            ])->map(function ($winner) {
                $winner->employee_group = $winner->group_name === 'president'
                    ? ($winner->is_senior_core ? 'senior' : 'newer')
                    : $winner->group_name;

                return $winner;
            });

        return view('admin.raffle-settings', [
            'state' => $state, 'prizes' => $prizes, 'preview' => $preview,
            'rosterPreview' => $rosterPreview, 'inventory' => $inventory, 'winners' => $winners,
            'plannedQuotas' => $plannedQuotas, 'hasSavedQuotas' => $savedQuotas !== null,
            'planMatchesInventory' => $savedQuotas === null ? $preview['feasible'] : $planFits,
        ]);
    }

    public function saveQuotas(Request $request, OfficialRaffle $raffle): RedirectResponse
    {
        $rules = [];
        foreach (['Appreciation', 'Commitment', 'Loyalty'] as $tier) {
            foreach (['general', 'newer', 'senior'] as $group) {
                $rules["quotas.$tier.$group"] = ['required', 'integer', 'min:0', 'max:10000'];
            }
        }
        $data = $request->validate($rules);
        $quotas = [];
        foreach (['Appreciation', 'Commitment', 'Loyalty'] as $tier) {
            foreach (['general', 'newer', 'senior'] as $group) {
                $quotas[$tier][$group] = (int) $data['quotas'][$tier][$group];
            }
        }
        $raffle->saveQuotas($request->user(), $quotas);

        return back()->with('success', 'Planned quotas saved. Draws are limited by confirmed prize stock and eligible checked-in employees.');
    }

    public function updatePrizeQuantity(Request $request, OfficialRaffle $raffle, int $id): RedirectResponse
    {
        $data = $request->validate(['quantity' => ['required', 'integer', 'min:0', 'max:10000']]);
        $raffle->updateLockedPrizeQuantity($request->user(), $id, (int) $data['quantity']);

        return back()->with('success', 'Prize quantity updated. Draws are limited by confirmed prize stock.');
    }

    public function savePrize(Request $request, OfficialRaffle $raffle, ?int $id = null): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', Rule::unique('prize_items', 'code')->ignore($id)],
            'name' => ['required', 'string', 'max:255'],
            'tier' => ['required', Rule::in(['Appreciation', 'Commitment', 'Loyalty', 'President'])],
            'quantity' => ['required', 'integer', $id === null ? 'min:1' : 'min:0', 'max:10000'],
            'unit_price' => ['required', 'numeric', 'min:0', 'max:9999999999', 'decimal:0,2'],
            'confirmed' => ['nullable', 'boolean'],
        ]);
        $data['confirmed'] = $request->boolean('confirmed');
        DB::transaction(function () use ($raffle, $data, $id, $request): void {
            $raffle->state(true);
            if ($id === null) {
                $id = DB::table('prize_items')->insertGetId([...$data, 'created_at' => now(), 'updated_at' => now()]);
                $before = null;
            } else {
                $before = DB::table('prize_items')->where('id', $id)->first();
                abort_if(! $before, 404);
                $awarded = DB::table('official_raffle_winners')->where('prize_item_id', $id)->count();
                if ($data['quantity'] < $awarded) {
                    throw ValidationException::withMessages(['raffle' => 'Quantity cannot be lower than the number already awarded.']);
                }
                if ($awarded > 0 && ($data['code'] !== $before->code || $data['name'] !== $before->name || $data['tier'] !== $before->tier)) {
                    throw ValidationException::withMessages(['raffle' => 'The ID, name and category cannot be changed after this prize has been awarded.']);
                }
                DB::table('prize_items')->where('id', $id)->update([...$data, 'updated_at' => now()]);
            }
            $raffle->recordEvent('prize_saved', $request->user()->id, ['id' => $id, 'before' => $before, 'after' => $data]);
        });

        return back()->with('success', 'Prize inventory saved.');
    }

    public function deletePrize(Request $request, OfficialRaffle $raffle, int $id): RedirectResponse
    {
        DB::transaction(function () use ($raffle, $id, $request): void {
            $raffle->assertUnlocked();
            $before = DB::table('prize_items')->where('id', $id)->first();
            abort_if(! $before, 404);
            DB::table('prize_items')->where('id', $id)->delete();
            $raffle->recordEvent('prize_removed', $request->user()->id, ['before' => $before]);
        });

        return back()->with('success', 'Prize removed.');
    }

    public function lock(Request $request, OfficialRaffle $raffle): RedirectResponse
    {
        abort_unless($request->user()->is_admin, 403);
        $request->validate(['confirmed_review' => ['accepted']]);
        $raffle->lock($request->user());

        return back()->with('success', 'Raffle inputs approved and locked.');
    }

    public function screen(Request $request, OfficialRaffle $raffle): View
    {
        $recent = DB::table('official_raffle_winners')
            ->join('participants', 'participants.id', '=', 'official_raffle_winners.participant_id')
            ->join('prize_items', 'prize_items.id', '=', 'official_raffle_winners.prize_item_id')
            ->orderByDesc('official_raffle_winners.id')->limit(30)
            ->get(['participants.name', 'participants.designation', 'prize_items.name as prize_name', 'prize_items.tier']);
        $prizes = $raffle->remainingPrizes();
        $requestedPrizeId = $request->query('prize_id');
        $selectedPrize = is_string($requestedPrizeId) && ctype_digit($requestedPrizeId)
            ? $prizes->firstWhere('id', (int) $requestedPrizeId)
            : null;

        return view('admin.raffle-draw', [
            'state' => $raffle->state(),
            'selectedPrize' => $selectedPrize,
            'prizes' => $prizes,
            'recent' => $recent,
        ]);
    }

    public function candidates(Request $request, OfficialRaffle $raffle): JsonResponse
    {
        abort_unless($request->user()->is_admin, 403);
        $validated = $request->validate([
            'prize_id' => ['required', 'integer', 'exists:prize_items,id'],
            'include_general_winners' => ['sometimes', 'boolean'],
        ]);
        $state = $raffle->state();
        abort_if($state->locked_at === null, 422, 'Start the shuffle to lock the raffle.');
        $prize = $raffle->availablePrize((int) $validated['prize_id']);
        $round = $prize->tier === 'President' ? 'president' : 'general';
        $participants = $raffle->eligibleParticipants($round, $request->boolean('include_general_winners', true))
            ->orderBy('name')->get(['id', 'name', 'designation', 'employee_type', 'is_senior_core']);
        $quotas = json_decode($state->quotas, true, flags: JSON_THROW_ON_ERROR);
        $participants = $participants->filter(function ($participant) use ($round, $prize, $quotas): bool {
            if ($round === 'president') {
                return $participant->employee_type === '2';
            }
            $group = $participant->employee_type === '1' ? 'general' : ($participant->is_senior_core ? 'senior' : 'newer');

            return $quotas[$prize->tier][$group] > 0;
        });
        $capacity = $round === 'president'
            ? $participants->count()
            : $participants->groupBy(fn ($participant) => $participant->employee_type === '1' ? 'general' : ($participant->is_senior_core ? 'senior' : 'newer'))
                ->map(fn ($group, $name) => min($group->count(), $quotas[$prize->tier][$name]))->sum();
        $participants = $participants->map(fn ($participant) => [
            'id' => $participant->id, 'name' => $participant->name, 'designation' => $participant->designation,
        ])->values();

        return response()->json(['candidates' => $participants, 'draw_capacity' => $capacity]);
    }

    public function start(Request $request, OfficialRaffle $raffle): JsonResponse
    {
        abort_unless($request->user()->is_admin, 403);
        $validated = $request->validate([
            'prize_id' => ['required', 'integer', 'exists:prize_items,id'],
            'count' => ['required', 'integer', 'min:1', 'max:10000'],
            'include_general_winners' => ['sometimes', 'boolean'],
            'generation' => ['sometimes', 'integer', 'min:0'],
        ]);

        return DB::transaction(function () use ($request, $raffle, $validated): JsonResponse {
            $state = $raffle->state(true);
            if ((! isset($validated['generation']) && $state->generation > 0)
                || (isset($validated['generation']) && (int) $validated['generation'] !== $state->generation)) {
                throw ValidationException::withMessages(['raffle' => 'The raffle was reset. Refresh the draw screen before shuffling.']);
            }
            if ($state->locked_at === null) {
                $raffle->lock($request->user());
            }
            $prize = $raffle->availablePrize((int) $validated['prize_id'], (int) $validated['count']);
            $response = $this->candidates($request, $raffle);
            if ($response->getData(true)['draw_capacity'] < (int) $validated['count']) {
                throw ValidationException::withMessages(['raffle' => 'Not enough eligible participants. Check the winner count and checked-in participants.']);
            }

            $round = $prize->tier === 'President' ? 'president' : 'general';
            $displayCandidates = $raffle->participantsWithoutRoundWin($round)
                ->orderBy('name')->get(['name', 'designation']);
            $shuffleId = $raffle->recordEvent('shuffle_started', $request->user()->id, [
                'generation' => $raffle->state()->generation,
                'prize_id' => (int) $validated['prize_id'],
                'count' => (int) $validated['count'],
                'include_general_winners' => $request->boolean('include_general_winners', true),
                'eligible_ids' => array_column($response->getData(true)['candidates'], 'id'),
            ]);

            return response()->json([
                ...$response->getData(true),
                'display_candidates' => $displayCandidates,
                'generation' => $raffle->state()->generation,
                'shuffle_id' => $shuffleId,
            ]);
        });
    }

    public function resetWinners(Request $request, OfficialRaffle $raffle): RedirectResponse
    {
        $request->validate(['confirmation' => ['required', Rule::in(['RESET WINNERS'])]]);
        $raffle->resetWinners($request->user());

        return back()->with('success', 'Official winners reset; previous draw records remain in the audit. Check-ins were not changed.');
    }

    public function resetCheckins(Request $request, OfficialRaffle $raffle): RedirectResponse
    {
        $request->validate(['confirmation' => ['required', Rule::in(['RESET CHECKINS'])]]);
        $raffle->resetCheckins($request->user());

        return back()->with('success', 'Imported employees’ check-ins reset; previous check-ins remain in the audit.');
    }

    public function draw(Request $request, OfficialRaffle $raffle): JsonResponse
    {
        abort_unless($request->user()->is_admin, 403);
        $data = $request->validate([
            'request_id' => ['required', 'uuid'],
            'prize_id' => ['required', 'integer', 'exists:prize_items,id'],
            'count' => ['required', 'integer', 'min:1', 'max:10000'],
            'include_general_winners' => ['sometimes', 'boolean'],
            'generation' => ['sometimes', 'integer', 'min:0'],
            'shuffle_id' => ['sometimes', 'integer', 'min:1'],
        ]);
        try {
            $winners = $raffle->draw($request->user(), $data['request_id'], (int) $data['prize_id'], (int) $data['count'], $request->boolean('include_general_winners', true), isset($data['generation']) ? (int) $data['generation'] : null, isset($data['shuffle_id']) ? (int) $data['shuffle_id'] : null);
        } catch (ValidationException $exception) {
            if (DB::table('official_draw_batches')->where('id', $data['request_id'])->exists()) {
                throw $exception;
            }

            return response()->json(['message' => $exception->getMessage(), 'draw_not_recorded' => true], 422);
        }

        return response()->json([
            'winners' => $winners,
            'prizes' => $raffle->remainingPrizes(),
            'next_request_id' => (string) Str::uuid(),
        ]);
    }

    public function audit(OfficialRaffle $raffle): JsonResponse
    {
        $state = $raffle->state();
        $winners = DB::table('official_raffle_winners')
            ->join('official_draw_batches', 'official_draw_batches.id', '=', 'official_raffle_winners.batch_id')
            ->orderBy('official_raffle_winners.id')
            ->get(['official_raffle_winners.*', 'official_draw_batches.operator_id']);

        return response()->json([
            'locked_by' => $state->locked_by,
            'locked_at' => $state->locked_at,
            'snapshot' => $state->snapshot === null ? null : json_decode($state->snapshot, true, flags: JSON_THROW_ON_ERROR),
            'remaining_quotas' => $state->quotas === null ? null : json_decode($state->quotas, true, flags: JSON_THROW_ON_ERROR),
            'events' => DB::table('official_audit_events')->orderBy('id')->get(),
            'draws' => $winners,
        ], 200, ['Content-Disposition' => 'attachment; filename="raffle-audit.json"']);
    }
}
