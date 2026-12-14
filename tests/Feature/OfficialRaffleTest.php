<?php

namespace Tests\Feature;

use App\Models\Participant;
use App\Models\User;
use App\OfficialRaffle;
use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class OfficialRaffleTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function admin(bool $approver, bool $operator): User
    {
        $user = User::factory()->create();
        $user->forceFill(['is_admin' => true, 'raffle_approver' => $approver, 'raffle_operator' => $operator])->save();

        return $user;
    }

    private function participant(string $id, string $category, bool $senior, bool $registered = true): Participant
    {
        return Participant::create([
            'source_employee_id' => $id,
            'name' => 'Employee '.$id,
            'designation' => 'Staff',
            'employee_type' => $category,
            'is_senior_core' => $senior,
            'is_registered' => $registered,
        ]);
    }

    private function prize(string $code, string $tier, int $quantity, int $price): int
    {
        return DB::table('prize_items')->insertGetId([
            'code' => $code, 'name' => $code, 'tier' => $tier,
            'quantity' => $quantity, 'unit_price' => $price, 'confirmed' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_prize_selection_is_in_the_controller_dashboard_not_the_draw_screen(): void
    {
        $admin = $this->admin(false, false);
        $prize = $this->prize('A', 'Appreciation', 2, 10);

        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('id="controller-prize"', false)
            ->assertSee('name="prize_id"', false)
            ->assertSee('A - A (2 remaining)');

        $this->get(route('admin.raffle.screen', ['prize_id' => $prize]))
            ->assertOk()
            ->assertDontSee('Prize category and item')
            ->assertDontSee('A - A (2 remaining)')
            ->assertSee('id="prize" value="'.$prize.'" data-remaining="2"', false);
    }

    public function test_draw_screen_starts_with_an_empty_jar_but_retains_recorded_winners(): void
    {
        $admin = $this->admin(false, false);
        $prize = $this->prize('A', 'Appreciation', 32, 10);
        $batchId = (string) Str::uuid();
        $participants = [];

        DB::table('official_draw_batches')->insert([
            'id' => $batchId,
            'prize_item_id' => $prize,
            'operator_id' => $admin->id,
            'requested' => 31,
            'created_at' => now(),
        ]);

        for ($index = 1; $index <= 31; $index++) {
            $participants[] = $this->participant((string) $index, '1', false);
        }

        foreach ($participants as $participant) {
            DB::table('official_raffle_winners')->insert([
                'participant_id' => $participant->id,
                'prize_item_id' => $prize,
                'batch_id' => $batchId,
                'round' => 'general',
                'group_name' => 'general',
                'eligible_ids' => '[]',
                'quotas_before' => null,
                'created_at' => now(),
            ]);
        }

        $response = $this->actingAs($admin)->get(route('admin.raffle.screen'))->assertOk();

        $response->assertSee('Winners from this draw will appear here.')
            ->assertDontSee('Employee 1')
            ->assertDontSee('Employee 31');
        $this->assertDatabaseCount('official_raffle_winners', 31);
        $this->get(route('admin.raffle.settings'))->assertOk()
            ->assertSee('Employee 1')->assertSee('Employee 31');
    }

    public function test_shuffle_allows_legacy_winner_flags_and_excludes_invalid_employee_groups(): void
    {
        $admin = $this->admin(false, false);
        $eligible = $this->participant('1', '1', false);
        $eligible->update(['has_won' => true]);
        $this->participant('2', '3', false);
        $this->participant('3', '1', true);
        $missingCore = $this->participant('4', '2', false);
        $missingCore->update(['is_senior_core' => null]);
        $prize = $this->prize('A', 'Appreciation', 1, 10);

        $this->actingAs($admin)->get(route('admin.raffle.settings'))->assertOk()
            ->assertViewHas('preview', fn ($preview) => $preview['invalid'] === 3
                && $preview['groups'] === ['general' => 1, 'newer' => 0, 'senior' => 0]);

        $shuffle = $this->actingAs($admin)->postJson(route('admin.raffle.start'), [
            'prize_id' => $prize, 'count' => 1,
        ])->assertOk()->assertJsonCount(1, 'candidates')
            ->assertJsonPath('candidates.0.id', $eligible->id)
            ->json('shuffle_id');

        $this->postJson(route('admin.raffle.draw'), [
            'request_id' => (string) Str::uuid(), 'prize_id' => $prize, 'count' => 1, 'shuffle_id' => $shuffle,
        ])->assertOk()->assertJsonPath('winners.0.id', $eligible->id);
        $this->assertDatabaseCount('official_raffle_winners', 1);
    }

    public function test_legacy_winner_can_check_in_after_the_raffle_is_locked(): void
    {
        $admin = $this->admin(false, false);
        $this->participant('1', '1', false);
        $late = $this->participant('2', '1', false, false);
        $late->update(['has_won' => true]);
        $prize = $this->prize('A', 'Appreciation', 1, 10);
        $this->actingAs($admin)->postJson(route('admin.raffle.start'), ['prize_id' => $prize, 'count' => 1])->assertOk();

        $this->postJson(route('participant.register'), ['id' => $late->id])
            ->assertOk()->assertJsonPath('success', true);
        $this->assertTrue($late->fresh()->is_registered);
    }

    public function test_preflight_rejects_inventory_mismatch_and_non_admin_approval(): void
    {
        $approver = $this->admin(true, false);
        $this->participant('1', '1', false);
        $this->actingAs(User::factory()->create())->post(route('admin.raffle.lock'), ['confirmed_review' => '1'])->assertForbidden();
        $this->actingAs($approver)->from(route('admin.raffle.settings'))->post(route('admin.raffle.lock'), ['confirmed_review' => '1'])
            ->assertSessionHasErrors('raffle');
        $this->assertNull(DB::table('official_raffle_state')->value('locked_at'));
    }

    public function test_locked_draw_is_audited_idempotent_and_president_is_last(): void
    {
        $approver = $this->admin(true, true);
        $operator = $this->admin(false, true);
        $this->participant('1', '1', false);
        $this->participant('2', '2', false);
        $this->participant('3', '2', true);
        $appreciation = $this->prize('A', 'Appreciation', 1, 10);
        $commitment = $this->prize('B', 'Commitment', 1, 20);
        $loyalty = $this->prize('C', 'Loyalty', 1, 30);
        $president = $this->prize('P', 'President', 1, 5);

        $this->actingAs($approver)->post(route('admin.raffle.lock'), ['confirmed_review' => '1'])->assertSessionHasNoErrors();
        $this->assertNotNull(DB::table('official_raffle_state')->value('snapshot'));
        $this->actingAs($operator)->postJson(route('admin.raffle.draw'), [
            'request_id' => (string) Str::uuid(), 'prize_id' => $president, 'count' => 1,
        ])->assertUnprocessable();
        $this->getJson(route('admin.raffle.candidates', ['prize_id' => $president]))->assertUnprocessable();

        $request = ['request_id' => (string) Str::uuid(), 'prize_id' => $appreciation, 'count' => 1];
        $first = $this->postJson(route('admin.raffle.draw'), $request)->assertOk()->json('winners');
        $winnerId = DB::table('official_raffle_winners')->where('batch_id', $request['request_id'])->value('id');
        $this->postJson(route('admin.raffle.draw'), $request)->assertOk()
            ->assertJsonPath('winners.0.id', $first[0]['id'])
            ->assertJsonPath('winners.0.winner_id', $winnerId);
        $this->postJson(route('admin.raffle.draw'), [...$request, 'prize_id' => $commitment])->assertUnprocessable();
        $this->assertDatabaseCount('official_raffle_winners', 1);
        foreach ([$commitment, $loyalty, $president] as $prize) {
            $this->postJson(route('admin.raffle.draw'), [
                'request_id' => (string) Str::uuid(), 'prize_id' => $prize, 'count' => 1,
            ])->assertOk()->assertJsonCount(1, 'winners');
        }
        $this->assertDatabaseCount('official_raffle_winners', 4);
        $this->assertSame(3, DB::table('official_raffle_winners')->where('round', 'general')->distinct()->count('participant_id'));
        $this->assertSame(1, DB::table('official_raffle_winners')->where('round', 'president')->count());
        $this->assertNotNull(DB::table('official_raffle_winners')->first()->eligible_ids);
    }

    public function test_lock_allows_checkins_but_prevents_roster_changes(): void
    {
        $approver = $this->admin(true, false);
        $present = $this->participant('1', '1', false);
        $notPresent = $this->participant('2', '1', false, false);
        $this->prize('A', 'Appreciation', 1, 10);
        $this->actingAs($approver)->post(route('admin.raffle.lock'), ['confirmed_review' => '1'])->assertSessionHasNoErrors();
        $this->postJson(route('participant.register'), ['id' => $notPresent->id])->assertOk()->assertJsonPath('success', true);
        $csv = "ID,Employee name,Designation,Reported service,Category,3+ years core,President status\n1,Changed,Staff,1 year,1,No,Ineligible\n";
        $this->post(route('admin.upload-csv'), ['csv_file' => UploadedFile::fake()->createWithContent('roster.csv', $csv)])
            ->assertSessionHasErrors('raffle');
        $this->assertSame('Employee 1', $present->fresh()->name);
        $this->assertTrue($notPresent->fresh()->is_registered);
    }

    public function test_admin_can_add_and_edit_prizes_after_shuffle_starts(): void
    {
        $admin = $this->admin(false, false);
        $this->participant('1', '1', false);
        $this->participant('2', '1', false);
        $existing = $this->prize('A', 'Appreciation', 2, 10);
        $this->actingAs($admin)->postJson(route('admin.raffle.start'), ['prize_id' => $existing, 'count' => 1])->assertOk();
        $data = ['code' => 'NEW', 'name' => 'New', 'tier' => 'Appreciation', 'quantity' => 1, 'unit_price' => 1];

        $this->actingAs(User::factory()->create())->post(route('admin.raffle.prizes.store'), $data)->assertForbidden();
        $this->actingAs($admin)->post(route('admin.raffle.prizes.store'), $data)->assertSessionHasNoErrors();
        $id = DB::table('prize_items')->where('code', 'NEW')->value('id');
        $this->assertDatabaseHas('prize_items', ['id' => $id, 'confirmed' => false]);
        $this->put(route('admin.raffle.prizes.update', $id), [...$data, 'name' => 'Updated', 'confirmed' => true])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('prize_items', ['id' => $id, 'name' => 'Updated', 'confirmed' => true]);
        $this->get(route('admin.raffle.settings'))->assertOk()
            ->assertSee(route('admin.raffle.prizes.store'))->assertSee(route('admin.raffle.prizes.update', $id));
        $shuffle = $this->postJson(route('admin.raffle.start'), ['prize_id' => $id, 'count' => 1])->assertOk()->json('shuffle_id');
        $this->postJson(route('admin.raffle.draw'), [
            'request_id' => (string) Str::uuid(), 'prize_id' => $id, 'count' => 1, 'shuffle_id' => $shuffle,
        ])->assertOk()->assertJsonCount(1, 'winners');
        $this->assertDatabaseHas('official_audit_events', ['action' => 'prize_saved', 'actor_id' => $admin->id]);
    }

    public function test_awarded_prize_identity_and_stock_are_protected_during_edits(): void
    {
        $admin = $this->admin(false, false);
        $this->participant('1', '1', false);
        $prize = $this->prize('A', 'Appreciation', 1, 10);
        $this->actingAs($admin)->postJson(route('admin.raffle.start'), ['prize_id' => $prize, 'count' => 1])->assertOk();
        $this->postJson(route('admin.raffle.draw'), [
            'request_id' => (string) Str::uuid(), 'prize_id' => $prize, 'count' => 1,
        ])->assertOk();
        $data = ['code' => 'A', 'name' => 'A', 'tier' => 'Appreciation', 'quantity' => 1, 'unit_price' => 10, 'confirmed' => true];

        foreach (['code' => 'B', 'name' => 'Changed', 'tier' => 'Commitment', 'quantity' => 0] as $field => $value) {
            $this->put(route('admin.raffle.prizes.update', $prize), [...$data, $field => $value])->assertSessionHasErrors('raffle');
        }
        $this->put(route('admin.raffle.prizes.update', $prize), [...$data, 'quantity' => 2, 'unit_price' => 20, 'confirmed' => false])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('prize_items', ['id' => $prize, 'code' => 'A', 'name' => 'A', 'tier' => 'Appreciation', 'quantity' => 2, 'confirmed' => false]);
        $this->assertDatabaseCount('official_raffle_winners', 1);
        $document = new \DOMDocument;
        $this->assertTrue($document->loadHTML($this->get(route('admin.raffle.settings'))->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING));
        $xpath = new \DOMXPath($document);
        $form = $xpath->query('//form[@action="'.route('admin.raffle.prizes.update', $prize).'"]')->item(0);
        $this->assertNotNull($form);
        $this->assertTrue($xpath->query('.//input[@name="code"]', $form)->item(0)->hasAttribute('readonly'));
        $this->assertTrue($xpath->query('.//input[@name="name"]', $form)->item(0)->hasAttribute('readonly'));
        $this->assertSame('Appreciation', $xpath->query('.//input[@type="hidden"][@name="tier"]', $form)->item(0)->getAttribute('value'));
    }

    public function test_editing_selected_prize_requires_a_new_shuffle(): void
    {
        $admin = $this->admin(false, false);
        $this->participant('1', '1', false);
        $prize = $this->prize('A', 'Appreciation', 1, 10);
        $shuffle = $this->actingAs($admin)->postJson(route('admin.raffle.start'), ['prize_id' => $prize, 'count' => 1])
            ->assertOk()->json('shuffle_id');
        $this->put(route('admin.raffle.prizes.update', $prize), [
            'code' => 'A', 'name' => 'Updated', 'tier' => 'Appreciation', 'quantity' => 1, 'unit_price' => 10, 'confirmed' => true,
        ])->assertSessionHasNoErrors();

        $request = ['request_id' => (string) Str::uuid(), 'prize_id' => $prize, 'count' => 1, 'shuffle_id' => $shuffle];
        $this->postJson(route('admin.raffle.draw'), $request)->assertUnprocessable()->assertJsonPath('draw_not_recorded', true);
        $this->assertDatabaseCount('official_raffle_winners', 0);
        $newShuffle = $this->postJson(route('admin.raffle.start'), ['prize_id' => $prize, 'count' => 1])->assertOk()->json('shuffle_id');
        $this->put(route('admin.raffle.prizes.quantity', $prize), ['quantity' => 1])->assertSessionHasNoErrors();
        $this->postJson(route('admin.raffle.draw'), [...$request, 'shuffle_id' => $newShuffle])->assertUnprocessable();
        $finalShuffle = $this->postJson(route('admin.raffle.start'), ['prize_id' => $prize, 'count' => 1])->assertOk()->json('shuffle_id');
        $completed = [...$request, 'shuffle_id' => $finalShuffle];
        $winner = $this->postJson(route('admin.raffle.draw'), $completed)->assertOk()->json('winners.0.id');
        $this->put(route('admin.raffle.prizes.quantity', $prize), ['quantity' => 2])->assertSessionHasNoErrors();
        $this->postJson(route('admin.raffle.draw'), $completed)->assertOk()->assertJsonPath('winners.0.id', $winner);
        $this->assertDatabaseCount('official_raffle_winners', 1);
    }

    public function test_late_checkin_joins_the_next_shuffle_not_the_active_draw(): void
    {
        $admin = $this->admin(false, false);
        $present = $this->participant('1', '1', false);
        $late = $this->participant('2', '1', false, false);
        $prize = $this->prize('A', 'Appreciation', 2, 10);
        $plan = [
            'Appreciation' => ['general' => 1, 'newer' => 0, 'senior' => 0],
            'Commitment' => ['general' => 0, 'newer' => 0, 'senior' => 0],
            'Loyalty' => ['general' => 0, 'newer' => 0, 'senior' => 0],
        ];
        $this->actingAs($admin)->post(route('admin.raffle.quotas'), ['quotas' => $plan])->assertSessionHasNoErrors();
        $shuffle = $this->postJson(route('admin.raffle.start'), ['prize_id' => $prize, 'count' => 1])
            ->assertOk()->json('shuffle_id');

        $this->postJson(route('participant.register'), ['id' => $late->id])->assertOk()->assertJsonPath('success', true);
        $this->assertTrue($late->fresh()->is_registered);
        $request = ['request_id' => (string) Str::uuid(), 'prize_id' => $prize, 'count' => 1];
        $this->postJson(route('admin.raffle.draw'), $request)->assertUnprocessable();
        $this->postJson(route('admin.raffle.draw'), [...$request, 'shuffle_id' => $shuffle])
            ->assertOk()->assertJsonPath('winners.0.id', $present->id);
        $this->assertDatabaseHas('official_audit_events', ['action' => 'late_check_in']);

        $plan['Appreciation']['general'] = 2;
        $this->post(route('admin.raffle.quotas'), ['quotas' => $plan])->assertSessionHasNoErrors();
        $next = $this->postJson(route('admin.raffle.start'), ['prize_id' => $prize, 'count' => 1])
            ->assertOk()->assertJsonPath('candidates.0.id', $late->id);
        $this->postJson(route('admin.raffle.draw'), [
            'request_id' => (string) Str::uuid(), 'prize_id' => $prize, 'count' => 1, 'shuffle_id' => $next->json('shuffle_id'),
        ])->assertOk()->assertJsonPath('winners.0.id', $late->id);
    }

    public function test_roster_plan_allows_partial_attendance_and_late_checkins(): void
    {
        $admin = $this->admin(false, false);
        $this->participant('1', '1', false);
        $this->participant('2', '1', false);
        $late = $this->participant('3', '2', false, false);
        $prize = $this->prize('A', 'Appreciation', 2, 10);
        $plan = [
            'Appreciation' => ['general' => 1, 'newer' => 1, 'senior' => 0],
            'Commitment' => ['general' => 0, 'newer' => 0, 'senior' => 0],
            'Loyalty' => ['general' => 0, 'newer' => 0, 'senior' => 0],
        ];
        $this->actingAs($admin)->post(route('admin.raffle.quotas'), ['quotas' => $plan])->assertSessionHasNoErrors();
        $this->postJson(route('admin.raffle.start'), ['prize_id' => $prize, 'count' => 2])->assertUnprocessable();
        $this->assertNull(DB::table('official_raffle_state')->value('locked_at'));

        $shuffle = $this->postJson(route('admin.raffle.start'), ['prize_id' => $prize, 'count' => 1])
            ->assertOk()->assertJsonPath('draw_capacity', 1)->json('shuffle_id');
        $this->postJson(route('admin.raffle.draw'), [
            'request_id' => (string) Str::uuid(), 'prize_id' => $prize, 'count' => 1, 'shuffle_id' => $shuffle,
        ])->assertOk();
        $this->postJson(route('admin.raffle.start'), ['prize_id' => $prize, 'count' => 1])->assertUnprocessable();
        $this->postJson(route('participant.register'), ['id' => $late->id])->assertOk()->assertJsonPath('success', true);
        $next = $this->postJson(route('admin.raffle.start'), ['prize_id' => $prize, 'count' => 1])
            ->assertOk()->assertJsonPath('candidates.0.id', $late->id)->json('shuffle_id');
        $this->postJson(route('admin.raffle.draw'), [
            'request_id' => (string) Str::uuid(), 'prize_id' => $prize, 'count' => 1, 'shuffle_id' => $next,
        ])->assertOk()->assertJsonPath('winners.0.id', $late->id);
    }

    public function test_live_plan_and_stock_can_increase_for_an_earlier_prize(): void
    {
        $admin = $this->admin(false, false);
        foreach (range(1, 3) as $id) {
            $this->participant((string) $id, '2', true, $id !== 3);
        }
        $loyalty = $this->prize('L', 'Loyalty', 1, 1);
        $commitment = $this->prize('C', 'Commitment', 1, 10);
        $plan = [
            'Appreciation' => ['general' => 0, 'newer' => 0, 'senior' => 0],
            'Commitment' => ['general' => 0, 'newer' => 0, 'senior' => 1],
            'Loyalty' => ['general' => 0, 'newer' => 0, 'senior' => 1],
        ];
        $this->actingAs($admin)->post(route('admin.raffle.quotas'), ['quotas' => $plan])->assertSessionHasNoErrors();
        $this->postJson(route('admin.raffle.start'), ['prize_id' => $commitment, 'count' => 1])->assertOk();
        $this->postJson(route('admin.raffle.draw'), [
            'request_id' => (string) Str::uuid(), 'prize_id' => $commitment, 'count' => 1,
        ])->assertOk();

        $this->put(route('admin.raffle.prizes.quantity', $loyalty), ['quantity' => 2])->assertSessionHasNoErrors();
        $plan['Loyalty']['senior'] = 2;
        $this->post(route('admin.raffle.quotas'), ['quotas' => $plan])->assertSessionHasNoErrors();
        $this->get(route('admin.raffle.settings'))->assertViewHas('plannedQuotas', $plan);
        $remaining = json_decode(DB::table('official_raffle_state')->value('quotas'), true);
        $this->assertSame(0, $remaining['Commitment']['senior']);
        $this->assertSame(2, $remaining['Loyalty']['senior']);
        $shuffle = $this->postJson(route('admin.raffle.start'), ['prize_id' => $loyalty, 'count' => 1])
            ->assertOk()->json('shuffle_id');
        $this->postJson(route('admin.raffle.draw'), [
            'request_id' => (string) Str::uuid(), 'prize_id' => $loyalty, 'count' => 1, 'shuffle_id' => $shuffle,
        ])->assertOk();
        $remaining = json_decode(DB::table('official_raffle_state')->value('quotas'), true);
        $this->assertSame(1, $remaining['Loyalty']['senior']);
        $invalid = $plan;
        $invalid['Commitment']['senior'] = 0;
        $this->post(route('admin.raffle.quotas'), ['quotas' => $invalid])->assertSessionHasErrors('raffle');
        $invalid = $plan;
        $invalid['Loyalty']['senior'] = 3;
        $this->post(route('admin.raffle.quotas'), ['quotas' => $invalid])->assertSessionHasErrors('raffle');
        $this->assertSame(2, DB::table('official_raffle_winners')->count());
    }

    public function test_shuffle_is_bound_to_operator_and_can_be_used_only_once(): void
    {
        $admin = $this->admin(false, false);
        $otherAdmin = $this->admin(false, false);
        $this->participant('1', '1', false);
        $this->participant('2', '1', false);
        $prize = $this->prize('A', 'Appreciation', 2, 10);
        $shuffle = $this->actingAs($admin)->postJson(route('admin.raffle.start'), [
            'prize_id' => $prize, 'count' => 1,
        ])->assertOk()->json('shuffle_id');
        $request = ['request_id' => (string) Str::uuid(), 'prize_id' => $prize, 'count' => 1, 'shuffle_id' => $shuffle];

        $this->actingAs($otherAdmin)->postJson(route('admin.raffle.draw'), $request)->assertUnprocessable();
        $this->actingAs($admin)->postJson(route('admin.raffle.draw'), [...$request, 'count' => 2])->assertUnprocessable();
        $winner = $this->actingAs($admin)->postJson(route('admin.raffle.draw'), $request)->assertOk()->json('winners.0.id');
        $this->postJson(route('admin.raffle.draw'), $request)->assertOk()->assertJsonPath('winners.0.id', $winner);
        $this->postJson(route('admin.raffle.draw'), [...$request, 'request_id' => (string) Str::uuid()])->assertUnprocessable();
        $this->assertDatabaseCount('official_raffle_winners', 1);
    }

    public function test_late_checkin_rejects_an_invalid_employee_group(): void
    {
        $admin = $this->admin(false, false);
        $this->participant('1', '1', false);
        $invalid = $this->participant('2', '1', true, false);
        $prize = $this->prize('A', 'Appreciation', 1, 10);
        $this->actingAs($admin)->postJson(route('admin.raffle.start'), ['prize_id' => $prize, 'count' => 1])->assertOk();

        $this->postJson(route('participant.register'), ['id' => $invalid->id])
            ->assertUnprocessable()->assertJsonValidationErrors('raffle');
        $this->assertFalse($invalid->fresh()->is_registered);
    }

    public function test_multiple_winners_follow_quotas_and_exhaust_stock(): void
    {
        $approver = $this->admin(true, false);
        $operator = $this->admin(false, true);
        foreach (range(1, 2) as $id) {
            $this->participant((string) $id, '1', false);
            $this->participant((string) ($id + 2), '2', false);
            $this->participant((string) ($id + 4), '2', true);
        }
        $appreciation = $this->prize('A', 'Appreciation', 3, 10);
        $commitment = $this->prize('B', 'Commitment', 2, 20);
        $loyalty = $this->prize('C', 'Loyalty', 1, 30);
        $this->actingAs($approver)->post(route('admin.raffle.lock'), ['confirmed_review' => '1'])->assertSessionHasNoErrors();
        foreach ([[$appreciation, 3], [$commitment, 2], [$loyalty, 1]] as [$prize, $count]) {
            $this->actingAs($operator)->postJson(route('admin.raffle.draw'), [
                'request_id' => (string) Str::uuid(), 'prize_id' => $prize, 'count' => $count,
            ])->assertOk()->assertJsonCount($count, 'winners');
        }
        $this->assertSame(2, DB::table('official_raffle_winners')->where('prize_item_id', $appreciation)->where('group_name', 'general')->count());
        $this->assertSame(1, DB::table('official_raffle_winners')->where('prize_item_id', $appreciation)->where('group_name', 'newer')->count());
        $this->assertSame(1, DB::table('official_raffle_winners')->where('prize_item_id', $commitment)->where('group_name', 'newer')->count());
        $this->assertSame(1, DB::table('official_raffle_winners')->where('prize_item_id', $commitment)->where('group_name', 'senior')->count());
        $this->assertSame(1, DB::table('official_raffle_winners')->where('prize_item_id', $loyalty)->where('group_name', 'senior')->count());
        $this->postJson(route('admin.raffle.draw'), [
            'request_id' => (string) Str::uuid(), 'prize_id' => $loyalty, 'count' => 1,
        ])->assertUnprocessable();
        $this->assertDatabaseCount('official_raffle_winners', 6);
    }

    public function test_loyalty_can_be_drawn_before_higher_value_commitment(): void
    {
        $approver = $this->admin(true, false);
        $this->participant('1', '2', true);
        $this->participant('2', '2', true);
        $loyalty = $this->prize('L', 'Loyalty', 1, 1);
        $commitment = $this->prize('C', 'Commitment', 1, 10);
        $this->actingAs($approver)->post(route('admin.raffle.lock'), ['confirmed_review' => '1'])
            ->assertSessionHasNoErrors();
        $this->getJson(route('admin.raffle.candidates', ['prize_id' => $loyalty]))
            ->assertOk()->assertJsonCount(2, 'candidates');
        foreach ([$loyalty, $commitment] as $prize) {
            $shuffle = $this->postJson(route('admin.raffle.start'), ['prize_id' => $prize, 'count' => 1])
                ->assertOk()->json('shuffle_id');
            $this->postJson(route('admin.raffle.draw'), [
                'request_id' => (string) Str::uuid(), 'prize_id' => $prize, 'count' => 1, 'shuffle_id' => $shuffle,
            ])->assertOk()->assertJsonCount(1, 'winners');
        }
    }

    public function test_prize_configuration_and_screen_require_admin(): void
    {
        $this->get(route('admin.raffle.settings'))->assertRedirect(route('login'));
        $approver = $this->admin(true, false);
        $this->actingAs($approver)->get(route('admin.raffle.settings'))->assertOk()->assertSee('Prize Configuration');
        $this->get(route('admin.raffle.screen'))->assertOk()->assertSee('Shuffle')
            ->assertDontSee('Return general-prize winners for the President / Grand Prize draw');
        $this->post(route('admin.raffle.prizes.store'), [
            'code' => 'G001', 'name' => 'Gift', 'tier' => 'Appreciation', 'quantity' => 3,
            'unit_price' => '89.00', 'confirmed' => '1',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('prize_items', ['code' => 'G001', 'quantity' => 3, 'confirmed' => true]);
        $this->assertDatabaseHas('official_audit_events', ['action' => 'prize_saved', 'actor_id' => $approver->id]);
        $this->actingAs($this->admin(false, true))->get(route('admin.raffle.screen'))->assertOk()->assertSee('Shuffle');
        $this->actingAs(User::factory()->create())->get(route('admin.raffle.screen'))->assertForbidden();
        $this->getJson(route('admin.raffle.candidates', ['prize_id' => 1]))->assertForbidden();
        $this->postJson(route('admin.raffle.draw'), [])->assertForbidden();
    }

    public function test_first_shuffle_locks_saved_partial_plan_and_advances_past_unused_stock(): void
    {
        $admin = $this->admin(false, false);
        $this->participant('1', '1', false);
        $this->participant('2', '1', false);
        $this->participant('3', '2', false);
        $appreciation = $this->prize('A', 'Appreciation', 3, 10);
        $commitment = $this->prize('B', 'Commitment', 1, 20);
        $plan = [
            'Appreciation' => ['general' => 1, 'newer' => 0, 'senior' => 0],
            'Commitment' => ['general' => 0, 'newer' => 1, 'senior' => 0],
            'Loyalty' => ['general' => 0, 'newer' => 0, 'senior' => 0],
        ];
        $this->actingAs($admin)->post(route('admin.raffle.quotas'), ['quotas' => $plan])->assertSessionHasNoErrors();

        $this->postJson(route('admin.raffle.start'), ['prize_id' => $appreciation, 'count' => 1])
            ->assertOk()->assertJsonCount(2, 'candidates')->assertJsonPath('generation', 0);
        $this->assertDatabaseHas('official_raffle_state', ['locked_by' => $admin->id]);
        $this->assertDatabaseHas('official_audit_events', ['action' => 'inputs_locked', 'actor_id' => $admin->id]);
        $this->postJson(route('admin.raffle.draw'), [
            'request_id' => (string) Str::uuid(), 'prize_id' => $appreciation, 'count' => 1, 'generation' => 0,
        ])->assertOk()->assertJsonPath('prizes.0.id', $commitment);
        $this->assertDatabaseCount('official_raffle_winners', 1);
    }

    public function test_failed_first_shuffle_does_not_lock_invalid_plan(): void
    {
        $admin = $this->admin(false, false);
        $this->participant('1', '1', false);
        $prize = $this->prize('A', 'Appreciation', 1, 10);
        $plan = [
            'Appreciation' => ['general' => 2, 'newer' => 0, 'senior' => 0],
            'Commitment' => ['general' => 0, 'newer' => 0, 'senior' => 0],
            'Loyalty' => ['general' => 0, 'newer' => 0, 'senior' => 0],
        ];
        $this->actingAs($admin)->post(route('admin.raffle.quotas'), ['quotas' => $plan])->assertSessionHasNoErrors();
        $this->postJson(route('admin.raffle.start'), ['prize_id' => $prize, 'count' => 1])
            ->assertUnprocessable()->assertJsonValidationErrors('raffle');
        $this->assertNull(DB::table('official_raffle_state')->value('locked_at'));
        $this->assertDatabaseMissing('official_audit_events', ['action' => 'inputs_locked']);
    }

    public function test_shuffle_displays_all_checked_in_nonwinners_but_draws_only_eligible_group(): void
    {
        $admin = $this->admin(false, false);
        $first = $this->participant('1', '1', false);
        $second = $this->participant('2', '1', false);
        $newer = $this->participant('3', '2', false);
        $senior = $this->participant('4', '2', true);
        $absent = $this->participant('5', '1', false, false);
        $appreciation = $this->prize('A', 'Appreciation', 2, 10);
        $this->prize('B', 'Commitment', 1, 20);
        $this->prize('C', 'Loyalty', 1, 30);

        $initial = $this->actingAs($admin)->postJson(route('admin.raffle.start'), ['prize_id' => $appreciation, 'count' => 1])
            ->assertOk()->assertJsonCount(2, 'candidates')->assertJsonCount(4, 'display_candidates');
        $this->assertSame([$first->name, $second->name, $newer->name, $senior->name], array_column($initial->json('display_candidates'), 'name'));
        $this->assertNotContains($absent->name, array_column($initial->json('display_candidates'), 'name'));
        $winner = $this->postJson(route('admin.raffle.draw'), [
            'request_id' => (string) Str::uuid(), 'prize_id' => $appreciation, 'count' => 1,
        ])->assertOk()->json('winners.0.id');
        $this->assertContains($winner, [$first->id, $second->id]);
        $again = $this->postJson(route('admin.raffle.start'), ['prize_id' => $appreciation, 'count' => 1])
            ->assertOk()->assertJsonCount(1, 'candidates')->assertJsonCount(3, 'display_candidates');
        $this->assertNotContains('Employee '.($winner === $first->id ? '1' : '2'), array_column($again->json('display_candidates'), 'name'));
        $this->assertContains($senior->name, array_column($again->json('display_candidates'), 'name'));
    }

    public function test_president_shuffle_displays_all_round_nonwinners_without_changing_pool_option(): void
    {
        $admin = $this->admin(false, false);
        $categoryOne = $this->participant('1', '1', false);
        $this->participant('2', '2', false);
        $this->participant('3', '2', false);
        $appreciation = $this->prize('A', 'Appreciation', 1, 10);
        $commitment = $this->prize('B', 'Commitment', 1, 20);
        $president = $this->prize('P', 'President', 2, 30);
        $plan = [
            'Appreciation' => ['general' => 1, 'newer' => 0, 'senior' => 0],
            'Commitment' => ['general' => 0, 'newer' => 1, 'senior' => 0],
            'Loyalty' => ['general' => 0, 'newer' => 0, 'senior' => 0],
        ];
        $this->actingAs($admin)->post(route('admin.raffle.quotas'), ['quotas' => $plan])->assertSessionHasNoErrors();
        $this->postJson(route('admin.raffle.start'), ['prize_id' => $appreciation, 'count' => 1])->assertOk();
        foreach ([$appreciation, $commitment] as $prize) {
            $this->postJson(route('admin.raffle.draw'), [
                'request_id' => (string) Str::uuid(), 'prize_id' => $prize, 'count' => 1,
            ])->assertOk();
        }

        $presidentStart = $this->postJson(route('admin.raffle.start'), [
            'prize_id' => $president, 'count' => 1, 'include_general_winners' => false,
        ])->assertOk()->assertJsonCount(1, 'candidates')->assertJsonCount(3, 'display_candidates');
        $this->assertContains($categoryOne->name, array_column($presidentStart->json('display_candidates'), 'name'));
        $winner = $this->postJson(route('admin.raffle.draw'), [
            'request_id' => (string) Str::uuid(), 'prize_id' => $president, 'count' => 1, 'include_general_winners' => false,
        ])->assertOk()->json('winners.0.name');
        $again = $this->postJson(route('admin.raffle.start'), ['prize_id' => $president, 'count' => 1])
            ->assertOk()->assertJsonCount(1, 'candidates')->assertJsonCount(2, 'display_candidates');
        $this->assertNotContains($winner, array_column($again->json('display_candidates'), 'name'));
        $this->assertContains($categoryOne->name, array_column($again->json('display_candidates'), 'name'));
    }

    public function test_draws_use_available_stock_when_plan_exceeds_inventory_and_allow_late_checkins(): void
    {
        $admin = $this->admin(false, false);
        $present = $this->participant('1', '1', false);
        $late = $this->participant('2', '1', false, false);
        $prize = $this->prize('A', 'Appreciation', 1, 10);
        $plan = [
            'Appreciation' => ['general' => 2, 'newer' => 0, 'senior' => 0],
            'Commitment' => ['general' => 0, 'newer' => 0, 'senior' => 0],
            'Loyalty' => ['general' => 0, 'newer' => 0, 'senior' => 0],
        ];
        $this->actingAs($admin)->post(route('admin.raffle.quotas'), ['quotas' => $plan])->assertSessionHasNoErrors();

        $this->postJson(route('admin.raffle.start'), ['prize_id' => $prize, 'count' => 2])
            ->assertUnprocessable();
        $this->assertNull(DB::table('official_raffle_state')->value('locked_at'));
        $shuffle = $this->postJson(route('admin.raffle.start'), ['prize_id' => $prize, 'count' => 1])
            ->assertOk()->assertJsonPath('draw_capacity', 1)->json('shuffle_id');
        $this->postJson(route('admin.raffle.draw'), [
            'request_id' => (string) Str::uuid(), 'prize_id' => $prize, 'count' => 1, 'shuffle_id' => $shuffle,
        ])->assertOk()->assertJsonPath('winners.0.id', $present->id);
        $this->assertDatabaseCount('official_raffle_winners', 1);
        $this->postJson(route('participant.register'), ['id' => $late->id])->assertOk()->assertJsonPath('success', true);
        $this->postJson(route('admin.raffle.start'), ['prize_id' => $prize, 'count' => 1])->assertUnprocessable();

        $this->put(route('admin.raffle.prizes.quantity', $prize), ['quantity' => 2])->assertSessionHasNoErrors();
        $next = $this->postJson(route('admin.raffle.start'), ['prize_id' => $prize, 'count' => 1])
            ->assertOk()->assertJsonPath('candidates.0.id', $late->id)->json('shuffle_id');
        $this->postJson(route('admin.raffle.draw'), [
            'request_id' => (string) Str::uuid(), 'prize_id' => $prize, 'count' => 1, 'shuffle_id' => $next,
        ])->assertOk()->assertJsonPath('winners.0.id', $late->id);
        $this->get(route('admin.raffle.settings'))->assertViewHas('plannedQuotas', $plan);
        $this->assertDatabaseCount('official_raffle_winners', 2);
    }

    public function test_shortage_in_another_category_does_not_block_a_draw(): void
    {
        $admin = $this->admin(false, false);
        $this->participant('1', '1', false);
        $this->participant('2', '2', true);
        $appreciation = $this->prize('A', 'Appreciation', 1, 10);
        $plan = [
            'Appreciation' => ['general' => 1, 'newer' => 0, 'senior' => 0],
            'Commitment' => ['general' => 0, 'newer' => 0, 'senior' => 0],
            'Loyalty' => ['general' => 0, 'newer' => 0, 'senior' => 1],
        ];
        $this->actingAs($admin)->post(route('admin.raffle.quotas'), ['quotas' => $plan])->assertSessionHasNoErrors();

        $shuffle = $this->postJson(route('admin.raffle.start'), ['prize_id' => $appreciation, 'count' => 1])
            ->assertOk()->json('shuffle_id');
        $this->postJson(route('admin.raffle.draw'), [
            'request_id' => (string) Str::uuid(), 'prize_id' => $appreciation, 'count' => 1, 'shuffle_id' => $shuffle,
        ])->assertOk()->assertJsonCount(1, 'winners');
        $this->get(route('admin.raffle.settings'))->assertViewHas('plannedQuotas', $plan);
        $this->assertDatabaseCount('official_raffle_winners', 1);
    }

    public function test_separate_resets_archive_records_and_reject_stale_draws(): void
    {
        $admin = $this->admin(false, false);
        $person = $this->participant('1', '1', false);
        $prize = $this->prize('A', 'Appreciation', 1, 10);
        $request = ['request_id' => (string) Str::uuid(), 'prize_id' => $prize, 'count' => 1, 'generation' => 0];
        $this->actingAs($admin)->postJson(route('admin.raffle.start'), ['prize_id' => $prize, 'count' => 1])->assertOk();
        $this->postJson(route('admin.raffle.draw'), $request)->assertOk();
        $this->post(route('admin.raffle.reset-checkins'), ['confirmation' => 'RESET CHECKINS'])->assertSessionHasErrors('raffle');
        $this->post(route('admin.raffle.reset-winners'), ['confirmation' => 'wrong'])->assertSessionHasErrors('confirmation');
        $this->actingAs(User::factory()->create())->post(route('admin.raffle.reset-winners'), ['confirmation' => 'RESET WINNERS'])->assertForbidden();

        $this->actingAs($admin)->post(route('admin.raffle.reset-winners'), ['confirmation' => 'RESET WINNERS'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('official_raffle_winners', 0);
        $this->assertTrue($person->fresh()->is_registered);
        $this->assertFalse($person->fresh()->has_won);
        $this->assertDatabaseHas('official_audit_events', ['action' => 'winners_reset', 'actor_id' => $admin->id]);
        $this->getJson(route('admin.raffle.audit'))->assertOk()->assertJsonFragment(['action' => 'winners_reset']);
        $this->postJson(route('admin.raffle.start'), ['prize_id' => $prize, 'count' => 1, 'generation' => 0])->assertUnprocessable();
        $this->postJson(route('admin.raffle.start'), ['prize_id' => $prize, 'count' => 1, 'generation' => 1])->assertOk()->assertJsonPath('generation', 1);
        $this->postJson(route('admin.raffle.draw'), $request)->assertUnprocessable();
        $this->postJson(route('admin.raffle.draw'), [...$request, 'generation' => 1])->assertUnprocessable();
        $this->assertDatabaseCount('official_raffle_winners', 0);
        $this->post(route('admin.raffle.reset-checkins'), ['confirmation' => 'RESET CHECKINS'])->assertSessionHasNoErrors();
        $this->assertFalse($person->fresh()->is_registered);
        $this->assertDatabaseHas('official_audit_events', ['action' => 'checkins_reset', 'actor_id' => $admin->id]);
    }

    public function test_admin_can_approve_and_draw_with_automatic_prize_progression(): void
    {
        $admin = $this->admin(false, false);
        $this->participant('1', '1', false);
        $this->participant('2', '1', false);
        $this->participant('3', '2', false);
        $first = $this->prize('A', 'Appreciation', 2, 10);
        $second = $this->prize('B', 'Commitment', 1, 20);
        $president = $this->prize('P', 'President', 1, 1);

        $this->actingAs($admin)->post(route('admin.raffle.lock'), ['confirmed_review' => '1'])->assertSessionHasNoErrors();
        $this->get(route('admin.raffle.screen'))->assertOk()->assertSee('Expected winners for this draw');
        $this->getJson(route('admin.raffle.candidates', ['prize_id' => $first]))->assertOk()->assertJsonCount(2, 'candidates');
        $request = ['request_id' => (string) Str::uuid(), 'prize_id' => $first, 'count' => 1];
        $this->postJson(route('admin.raffle.draw'), $request)->assertOk()
            ->assertJsonPath('prizes.0.id', $first)->assertJsonPath('prizes.0.awarded', 1);
        $this->postJson(route('admin.raffle.draw'), $request)->assertOk()->assertJsonPath('prizes.0.id', $first);
        $this->assertDatabaseCount('official_raffle_winners', 1);
        $this->postJson(route('admin.raffle.draw'), ['request_id' => (string) Str::uuid(), 'prize_id' => $first, 'count' => 1])
            ->assertOk()->assertJsonPath('prizes.0.id', $second)->assertJsonPath('prizes.1.id', $president);
        $this->postJson(route('admin.raffle.draw'), ['request_id' => (string) Str::uuid(), 'prize_id' => $second, 'count' => 1])
            ->assertOk()->assertJsonPath('prizes.0.id', $president);
        $this->postJson(route('admin.raffle.draw'), ['request_id' => (string) Str::uuid(), 'prize_id' => $president, 'count' => 1])
            ->assertOk()->assertJsonCount(0, 'prizes');
        $this->assertDatabaseCount('official_raffle_winners', 4);
        $this->assertDatabaseHas('official_raffle_state', ['locked_by' => $admin->id]);
        $this->assertDatabaseHas('official_draw_batches', ['operator_id' => $admin->id]);
    }

    public function test_saved_planned_quotas_are_locked_with_the_raffle(): void
    {
        $admin = $this->admin(false, false);
        $this->participant('1', '1', false);
        $this->participant('2', '2', false);
        $this->participant('3', '2', true);
        $appreciation = $this->prize('A', 'Appreciation', 1, 10);
        $this->prize('B', 'Commitment', 1, 20);
        $loyalty = $this->prize('C', 'Loyalty', 1, 30);
        $quotas = [
            'Appreciation' => ['general' => 1, 'newer' => 1, 'senior' => 0],
            'Commitment' => ['general' => 0, 'newer' => 0, 'senior' => 1],
            'Loyalty' => ['general' => 0, 'newer' => 0, 'senior' => 0],
        ];

        $this->actingAs($admin)->post(route('admin.raffle.quotas'), ['quotas' => $quotas])->assertSessionHasNoErrors();
        $this->get(route('admin.raffle.settings'))->assertOk()
            ->assertViewHas('plannedQuotas', $quotas)->assertViewHas('planMatchesInventory', false);
        $this->put(route('admin.raffle.prizes.update', $appreciation), [
            'code' => 'A', 'name' => 'A', 'tier' => 'Appreciation', 'quantity' => 2,
            'unit_price' => 10, 'confirmed' => true,
        ])->assertSessionHasNoErrors();
        $this->delete(route('admin.raffle.prizes.delete', $loyalty))->assertSessionHasNoErrors();
        $this->post(route('admin.raffle.lock'), ['confirmed_review' => '1'])->assertSessionHasNoErrors();
        $snapshot = json_decode(DB::table('official_raffle_state')->value('snapshot'), true);
        $this->assertSame($quotas, $snapshot['planned_quotas']);
        $this->assertDatabaseHas('official_audit_events', ['action' => 'planned_quotas_saved', 'actor_id' => $admin->id]);
        $this->post(route('admin.raffle.quotas'), ['quotas' => $quotas])->assertSessionHasNoErrors();
        $this->postJson(route('admin.raffle.draw'), [
            'request_id' => (string) Str::uuid(), 'prize_id' => $appreciation, 'count' => 1,
        ])->assertOk();
        $this->get(route('admin.raffle.settings'))->assertOk()->assertViewHas('plannedQuotas', $quotas);
    }

    public function test_planned_quotas_reject_invalid_groups_and_non_admins(): void
    {
        $admin = $this->admin(false, false);
        $this->participant('1', '1', false);
        $this->participant('2', '2', false);
        $quotas = [
            'Appreciation' => ['general' => 1, 'newer' => 0, 'senior' => 0],
            'Commitment' => ['general' => 0, 'newer' => 1, 'senior' => 0],
            'Loyalty' => ['general' => 0, 'newer' => 0, 'senior' => 0],
        ];
        $this->actingAs(User::factory()->create())->post(route('admin.raffle.quotas'), ['quotas' => $quotas])->assertForbidden();
        $invalid = $quotas;
        $invalid['Loyalty']['newer'] = 1;
        $invalid['Commitment']['newer'] = 0;
        $this->actingAs($admin)->post(route('admin.raffle.quotas'), ['quotas' => $invalid])->assertSessionHasErrors('raffle');
        $this->assertNull(DB::table('official_raffle_state')->value('quotas'));
    }

    public function test_planning_is_independent_of_checkins_and_can_be_revised(): void
    {
        $admin = $this->admin(false, false);
        $quotas = [
            'Appreciation' => ['general' => 3, 'newer' => 3, 'senior' => 0],
            'Commitment' => ['general' => 0, 'newer' => 2, 'senior' => 2],
            'Loyalty' => ['general' => 0, 'newer' => 0, 'senior' => 0],
        ];
        $this->actingAs($admin)->post(route('admin.raffle.quotas'), ['quotas' => $quotas])->assertSessionHasNoErrors();
        $quotas['Appreciation']['general'] = 7;
        $this->post(route('admin.raffle.quotas'), ['quotas' => $quotas])->assertSessionHasNoErrors();
        $this->get(route('admin.raffle.settings'))->assertOk()->assertViewHas('plannedQuotas', $quotas);
        $this->post(route('admin.raffle.lock'), ['confirmed_review' => '1'])->assertSessionHasErrors('raffle');
    }

    public function test_planning_table_edits_are_reflected_in_actual_allocation_after_a_draw(): void
    {
        $admin = $this->admin(false, false);
        $this->participant('1', '1', false);
        $this->participant('2', '1', false);
        $prize = $this->prize('A', 'Appreciation', 2, 10);
        $plan = [
            'Appreciation' => ['general' => 2, 'newer' => 0, 'senior' => 0],
            'Commitment' => ['general' => 0, 'newer' => 0, 'senior' => 0],
            'Loyalty' => ['general' => 0, 'newer' => 0, 'senior' => 0],
        ];
        $this->actingAs($admin)->post(route('admin.raffle.quotas'), ['quotas' => $plan])->assertSessionHasNoErrors();
        $this->postJson(route('admin.raffle.start'), ['prize_id' => $prize, 'count' => 1])->assertOk();
        $this->postJson(route('admin.raffle.draw'), [
            'request_id' => (string) Str::uuid(), 'prize_id' => $prize, 'count' => 1,
        ])->assertOk();
        $plan['Appreciation']['general'] = 1;
        $this->post(route('admin.raffle.quotas'), ['quotas' => $plan])->assertSessionHasNoErrors();

        $response = $this->get(route('admin.raffle.settings'))->assertOk();
        $document = new \DOMDocument;
        $this->assertTrue($document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING));
        $xpath = new \DOMXPath($document);
        $inputs = $xpath->query('//*[@id="roster-planning"]//input[@name="quotas[Appreciation][general]"]');
        $this->assertCount(1, $inputs);
        $this->assertSame('1', $inputs->item(0)->getAttribute('value'));
        $cells = $xpath->query('//*[@id="actual-allocation"]//tbody/tr[1]/td[2]');
        $this->assertCount(1, $cells);
        $this->assertSame('1 / 1', trim($cells->item(0)->textContent));
        $this->assertSame(0, $xpath->query('//*[@id="actual-allocation"]//input')->length);
        $this->assertDatabaseCount('official_raffle_winners', 1);
    }

    public function test_saved_roster_plan_appears_in_actual_allocation_before_checkin(): void
    {
        $admin = $this->admin(false, false);
        $this->participant('1', '1', false, false);
        $plan = [
            'Appreciation' => ['general' => 3, 'newer' => 0, 'senior' => 0],
            'Commitment' => ['general' => 0, 'newer' => 0, 'senior' => 0],
            'Loyalty' => ['general' => 0, 'newer' => 0, 'senior' => 0],
        ];
        $this->actingAs($admin)->post(route('admin.raffle.quotas'), ['quotas' => $plan])->assertSessionHasNoErrors();

        $response = $this->get(route('admin.raffle.settings'))->assertOk();
        $document = new \DOMDocument;
        $this->assertTrue($document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING));
        $xpath = new \DOMXPath($document);
        $this->assertSame('3', $xpath->query('//*[@id="roster-planning"]//input[@name="quotas[Appreciation][general]"]')->item(0)->getAttribute('value'));
        $this->assertSame('0 / 3', trim($xpath->query('//*[@id="actual-allocation"]//tbody/tr[1]/td[2]')->item(0)->textContent));
    }

    public function test_live_plan_and_quantities_can_be_changed_without_losing_winners(): void
    {
        $admin = $this->admin(false, false);
        $this->participant('1', '1', false);
        $this->participant('2', '2', false);
        $this->participant('3', '2', true);
        $appreciation = $this->prize('A', 'Appreciation', 1, 10);
        $commitment = $this->prize('B', 'Commitment', 1, 20);
        $loyalty = $this->prize('C', 'Loyalty', 1, 30);
        $this->actingAs($admin)->post(route('admin.raffle.lock'), ['confirmed_review' => '1'])->assertSessionHasNoErrors();
        $draw = ['request_id' => (string) Str::uuid(), 'prize_id' => $appreciation, 'count' => 1];
        $winner = $this->postJson(route('admin.raffle.draw'), $draw)->assertOk()->json('winners.0.id');
        $this->put(route('admin.raffle.prizes.quantity', $appreciation), ['quantity' => 0])->assertSessionHasErrors('raffle');
        $this->put(route('admin.raffle.prizes.quantity', $commitment), ['quantity' => 2])->assertSessionHasNoErrors();
        $this->put(route('admin.raffle.prizes.quantity', $loyalty), ['quantity' => 0])->assertSessionHasNoErrors();
        $this->getJson(route('admin.raffle.candidates', ['prize_id' => $commitment]))->assertOk()->assertJsonPath('draw_capacity', 1);
        $this->postJson(route('admin.raffle.draw'), ['request_id' => (string) Str::uuid(), 'prize_id' => $commitment, 'count' => 2])
            ->assertUnprocessable()->assertJsonPath('draw_not_recorded', true);
        $this->postJson(route('admin.raffle.draw'), $draw)->assertOk()->assertJsonPath('winners.0.id', $winner);

        $plan = [
            'Appreciation' => ['general' => 1, 'newer' => 0, 'senior' => 0],
            'Commitment' => ['general' => 0, 'newer' => 1, 'senior' => 1],
            'Loyalty' => ['general' => 0, 'newer' => 0, 'senior' => 0],
        ];
        $this->post(route('admin.raffle.quotas'), ['quotas' => $plan])->assertSessionHasNoErrors();
        $this->get(route('admin.raffle.settings'))->assertOk()->assertViewHas('plannedQuotas', $plan)->assertViewHas('planMatchesInventory', true);
        $this->postJson(route('admin.raffle.draw'), [
            'request_id' => (string) Str::uuid(), 'prize_id' => $commitment, 'count' => 2,
        ])->assertOk()->assertJsonCount(2, 'winners');
        $this->assertDatabaseCount('official_raffle_winners', 3);
        $this->assertDatabaseHas('official_audit_events', ['action' => 'prize_quantity_adjusted', 'actor_id' => $admin->id]);
        $this->assertDatabaseHas('official_audit_events', ['action' => 'planned_quotas_saved', 'actor_id' => $admin->id]);
        $this->put(route('admin.raffle.prizes.quantity', $appreciation), ['quantity' => 2])->assertSessionHasNoErrors();
    }

    public function test_live_plan_cannot_reduce_counts_below_recorded_winners(): void
    {
        $admin = $this->admin(false, false);
        $this->participant('1', '1', false);
        $this->participant('2', '2', false);
        $this->participant('3', '2', true);
        $appreciation = $this->prize('A', 'Appreciation', 2, 10);
        $this->prize('B', 'Commitment', 1, 20);
        $this->actingAs($admin)->post(route('admin.raffle.lock'), ['confirmed_review' => '1'])->assertSessionHasNoErrors();
        $this->postJson(route('admin.raffle.draw'), [
            'request_id' => (string) Str::uuid(), 'prize_id' => $appreciation, 'count' => 2,
        ])->assertOk();
        $plan = [
            'Appreciation' => ['general' => 1, 'newer' => 0, 'senior' => 0],
            'Commitment' => ['general' => 0, 'newer' => 1, 'senior' => 1],
            'Loyalty' => ['general' => 0, 'newer' => 0, 'senior' => 0],
        ];
        $this->post(route('admin.raffle.quotas'), ['quotas' => $plan])->assertSessionHasErrors('raffle');
        $this->assertDatabaseCount('official_raffle_winners', 2);
    }

    public function test_live_quantity_changes_require_admin_and_limit_president_winners_to_eligible_people(): void
    {
        $admin = $this->admin(false, false);
        $this->participant('1', '2', false);
        $this->prize('A', 'Appreciation', 1, 10);
        $president = $this->prize('P', 'President', 1, 20);
        $this->actingAs($admin)->post(route('admin.raffle.lock'), ['confirmed_review' => '1'])->assertSessionHasNoErrors();
        $this->actingAs(User::factory()->create())
            ->put(route('admin.raffle.prizes.quantity', $president), ['quantity' => 0])->assertForbidden();
        $this->actingAs($admin)
            ->put(route('admin.raffle.prizes.quantity', $president), ['quantity' => 2])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('prize_items', ['id' => $president, 'quantity' => 2]);
        $appreciation = DB::table('prize_items')->where('code', 'A')->value('id');
        $this->postJson(route('admin.raffle.draw'), [
            'request_id' => (string) Str::uuid(), 'prize_id' => $appreciation, 'count' => 1,
        ])->assertOk()->assertJsonPath('prizes.0.draw_remaining', 1);
        $this->postJson(route('admin.raffle.start'), ['prize_id' => $president, 'count' => 2])->assertUnprocessable();
        $this->postJson(route('admin.raffle.draw'), [
            'request_id' => (string) Str::uuid(), 'prize_id' => $president, 'count' => 1,
        ])->assertOk()->assertJsonCount(0, 'prizes');
    }

    public function test_president_pool_option_matches_draw_and_preserves_retry_choice(): void
    {
        $admin = $this->admin(false, false);
        $categoryOne = $this->participant('1', '1', false);
        $first = $this->participant('2', '2', false);
        $second = $this->participant('3', '2', false);
        $appreciation = $this->prize('A', 'Appreciation', 1, 10);
        $commitment = $this->prize('B', 'Commitment', 2, 20);
        $president = $this->prize('P', 'President', 2, 30);

        $this->actingAs($admin)->post(route('admin.raffle.lock'), ['confirmed_review' => '1'])->assertSessionHasNoErrors();
        $this->postJson(route('admin.raffle.draw'), [
            'request_id' => (string) Str::uuid(), 'prize_id' => $appreciation, 'count' => 1,
        ])->assertOk()->assertJsonPath('winners.0.id', $categoryOne->id);
        $generalWinner = $this->postJson(route('admin.raffle.draw'), [
            'request_id' => (string) Str::uuid(), 'prize_id' => $commitment, 'count' => 1,
        ])->assertOk()->json('winners.0.id');
        $this->getJson(route('admin.raffle.candidates', ['prize_id' => $commitment]))
            ->assertOk()->assertJsonCount(1, 'candidates')->assertJsonMissing(['id' => $generalWinner]);
        $presidentPool = app(OfficialRaffle::class)->eligibleParticipants('president', false)->pluck('id')->all();
        $this->assertCount(1, $presidentPool);
        $this->assertNotContains($generalWinner, $presidentPool);
        $this->assertNotContains($categoryOne->id, $presidentPool);
        $this->postJson(route('admin.raffle.draw'), [
            'request_id' => (string) Str::uuid(), 'prize_id' => $commitment, 'count' => 1,
        ])->assertOk();

        $this->getJson(route('admin.raffle.candidates', ['prize_id' => $president, 'include_general_winners' => 0]))
            ->assertOk()->assertJsonCount(0, 'candidates');
        $this->postJson(route('admin.raffle.draw'), [
            'request_id' => (string) Str::uuid(), 'prize_id' => $president, 'count' => 1, 'include_general_winners' => false,
        ])->assertUnprocessable()->assertJsonPath('draw_not_recorded', true);
        $this->getJson(route('admin.raffle.candidates', ['prize_id' => $president, 'include_general_winners' => 1]))
            ->assertOk()->assertJsonCount(2, 'candidates')
            ->assertJsonFragment(['id' => $first->id])->assertJsonFragment(['id' => $second->id])
            ->assertJsonMissing(['id' => $categoryOne->id]);

        $request = ['request_id' => (string) Str::uuid(), 'prize_id' => $president, 'count' => 1, 'include_general_winners' => true];
        $winner = $this->postJson(route('admin.raffle.draw'), $request)->assertOk()->json('winners.0.id');
        $this->postJson(route('admin.raffle.draw'), $request)->assertOk()->assertJsonPath('winners.0.id', $winner);
        $this->postJson(route('admin.raffle.draw'), [...$request, 'include_general_winners' => false])->assertUnprocessable();
        $this->getJson(route('admin.raffle.candidates', ['prize_id' => $president]))
            ->assertOk()->assertJsonCount(1, 'candidates')->assertJsonMissing(['id' => $winner]);
        $this->assertDatabaseCount('official_raffle_winners', 4);
        $details = DB::table('official_audit_events')->where('action', 'president_pool_selected')->value('details');
        $this->assertSame(['batch_id' => $request['request_id'], 'include_general_winners' => true], json_decode($details, true));
    }

    public function test_operator_role_is_assigned_only_to_an_existing_admin(): void
    {
        $user = $this->admin(true, false);
        $this->artisan('raffle:set-role', ['email' => $user->email, 'role' => 'operator'])->assertSuccessful();
        $this->assertTrue($user->fresh()->raffle_operator);
        $this->assertFalse($user->fresh()->raffle_approver);
        $this->assertDatabaseHas('official_audit_events', ['action' => 'role_assigned_by_console']);
        $ordinary = User::factory()->create();
        $this->artisan('raffle:set-role', ['email' => $ordinary->email, 'role' => 'operator'])->assertFailed();
    }

    public function test_settings_show_attendance_quotas_and_recorded_winners_by_category(): void
    {
        $approver = $this->admin(true, false);
        $operator = $this->admin(false, true);
        $this->participant('1', '1', false);
        $this->participant('2', '2', false);
        $this->participant('3', '2', true);
        $this->participant('4', '2', true, false);
        $appreciation = $this->prize('A', 'Appreciation', 1, 10);
        $commitment = $this->prize('B', 'Commitment', 1, 20);
        $loyalty = $this->prize('C', 'Loyalty', 1, 30);
        $president = $this->prize('P', 'President', 1, 5);

        $this->actingAs($approver)->post(route('admin.raffle.lock'), ['confirmed_review' => '1'])->assertSessionHasNoErrors();
        foreach ([$appreciation, $commitment, $loyalty, $president] as $prize) {
            $this->actingAs($operator)->postJson(route('admin.raffle.draw'), [
                'request_id' => (string) Str::uuid(), 'prize_id' => $prize, 'count' => 1,
            ])->assertOk();
        }

        $this->actingAs($approver)->get(route('admin.raffle.settings'))->assertOk()
            ->assertSee('Prize allocation and winners by category')
            ->assertSee('Employee 1')->assertSee('Employee 2')->assertSee('Employee 3')
            ->assertDontSee('Employee 4')
            ->assertViewHas('preview', fn ($preview) => $preview['groups'] === ['general' => 1, 'newer' => 1, 'senior' => 1]
                && $preview['quotas']['Appreciation']['general'] === 1
                && $preview['quotas']['Commitment']['newer'] === 1
                && $preview['quotas']['Loyalty']['senior'] === 1)
            ->assertViewHas('winners', fn ($winners) => $winners->where('tier', 'Appreciation')->where('employee_group', 'general')->count() === 1
                && $winners->where('tier', 'Commitment')->where('employee_group', 'newer')->count() === 1
                && $winners->where('tier', 'Loyalty')->where('employee_group', 'senior')->count() === 1
                && $winners->where('tier', 'President')->whereIn('employee_group', ['newer', 'senior'])->count() === 1);
    }

    public function test_full_roster_forecast_matches_the_reference_allocation_without_checkins(): void
    {
        foreach (range(1, 101) as $id) {
            $this->participant((string) $id, $id <= 31 ? '1' : '2', $id > 63, false);
        }
        $this->prize('A', 'Appreciation', 43, 10);
        $this->prize('C', 'Commitment', 53, 20);
        $this->prize('L', 'Loyalty', 5, 30);

        $this->actingAs($this->admin(true, false))->get(route('admin.raffle.settings'))->assertOk()
            ->assertSee('Full roster planning')->assertSee('Planning headcount')
            ->assertViewHas('rosterPreview', fn ($forecast) => $forecast['feasible']
                && $forecast['groups'] === ['general' => 31, 'newer' => 32, 'senior' => 38]
                && $forecast['quotas'] === [
                    'Appreciation' => ['general' => 31, 'newer' => 12, 'senior' => 0],
                    'Commitment' => ['general' => 0, 'newer' => 20, 'senior' => 33],
                    'Loyalty' => ['general' => 0, 'newer' => 0, 'senior' => 5],
                ])
            ->assertViewHas('preview', fn ($preview) => ! $preview['feasible'] && $preview['total'] === 0);
    }

    public function test_dashboard_lists_current_employees_and_filters_registered_attendees(): void
    {
        $admin = $this->admin(true, false);
        $this->participant('1', '1', false);
        $this->participant('2', '2', false, false);
        Participant::create(['name' => 'Historical Person', 'employee_type' => '1']);

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()
            ->assertSee('Employee 1')->assertSee('Employee 2')->assertDontSee('Historical Person')
            ->assertSee(route('admin.raffle.screen'));
        $this->get(route('admin.dashboard', ['attendance' => 'registered']))->assertOk()
            ->assertSee('Employee 1')->assertDontSee('Employee 2');
        $this->get(route('admin.dashboard', ['search' => 'Employee 2']))->assertOk()
            ->assertViewHas('employees', fn ($employees) => $employees->pluck('name')->all() === ['Employee 2']);
        $this->get(route('admin.raffle.settings'))->assertOk()->assertSee('Raffle setup guide');
    }

    public function test_admin_can_edit_employee_details_without_changing_attendance_or_identity(): void
    {
        $admin = $this->admin(true, false);
        $employee = $this->participant('10', '1', false);
        $data = [
            'name' => 'Updated Employee', 'designation' => 'Supervisor', 'reported_service' => '4 years',
            'employee_type' => '2', 'is_senior_core' => '1', 'president_status' => 'Eligible',
            'source_employee_id' => '999', 'is_registered' => false, 'has_won' => true,
        ];

        $this->actingAs($admin)->get(route('admin.employees.edit', $employee->id))->assertOk()->assertSee('Edit Employee');
        $this->put(route('admin.employees.update', $employee->id), $data)->assertSessionHasNoErrors();

        $this->assertDatabaseHas('participants', [
            'id' => $employee->id, 'source_employee_id' => '10', 'name' => 'Updated Employee',
            'employee_type' => '2', 'is_senior_core' => true, 'is_registered' => true, 'has_won' => false,
        ]);
        $this->assertDatabaseHas('official_audit_events', ['action' => 'employee_updated', 'actor_id' => $admin->id]);
        $audit = json_decode(DB::table('official_audit_events')->where('action', 'employee_updated')->value('details'), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('Employee 10', $audit['before']['name']);
        $this->assertSame('Updated Employee', $audit['after']['name']);
    }

    public function test_employee_edits_reject_invalid_eligibility_and_locked_roster(): void
    {
        $admin = $this->admin(true, false);
        $employee = $this->participant('1', '1', false);
        $data = [
            'name' => 'Updated Employee', 'designation' => 'Staff', 'reported_service' => '',
            'employee_type' => 1, 'is_senior_core' => '1', 'president_status' => 'Pending',
        ];

        $this->actingAs($admin)->from(route('admin.employees.edit', $employee->id))
            ->put(route('admin.employees.update', $employee->id), $data)->assertSessionHasErrors('is_senior_core');
        $this->assertSame('Employee 1', $employee->fresh()->name);

        $this->prize('A', 'Appreciation', 1, 10);
        $this->post(route('admin.raffle.lock'), ['confirmed_review' => '1'])->assertSessionHasNoErrors();
        $data['is_senior_core'] = '0';
        $this->put(route('admin.employees.update', $employee->id), $data)->assertSessionHasErrors('raffle');
        $this->assertSame('Employee 1', $employee->fresh()->name);
        $this->assertDatabaseMissing('official_audit_events', ['action' => 'employee_updated']);
    }

    public function test_employee_edit_requires_admin_and_excludes_historical_records(): void
    {
        $employee = $this->participant('1', '1', false);
        $historical = Participant::create(['name' => 'Historical Person', 'employee_type' => '1']);
        $data = [
            'name' => 'Updated Employee', 'designation' => 'Staff', 'reported_service' => '',
            'employee_type' => '1', 'is_senior_core' => '0', 'president_status' => 'Pending',
        ];

        $this->get(route('admin.employees.edit', $employee->id))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())
            ->put(route('admin.employees.update', $employee->id), $data)->assertForbidden();
        $this->actingAs($this->admin(true, false))
            ->get(route('admin.employees.edit', $historical->id))->assertNotFound();
        $this->put(route('admin.employees.update', $historical->id), $data)->assertNotFound();
    }

    public function test_test_mode_rejects_an_official_database_url_pointing_to_the_test_database(): void
    {
        config([
            'raffle.mode' => 'test',
            'database.default' => 'raffle_test',
            'database.official_default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => 'sqlite:///'.str_replace('\\', '/', storage_path('app'.DIRECTORY_SEPARATOR.'raffle-test.sqlite')),
        ]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Test and official raffle databases must be separate.');
        (new AppServiceProvider($this->app))->boot();
    }
}
