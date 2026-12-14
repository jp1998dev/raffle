<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SpecialDrawTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_admin_can_save_and_revisit_a_ranked_special_draw_without_changing_the_official_raffle(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        DB::table('official_raffle_state')->where('id', 1)->update([
            'locked_at' => now(),
            'locked_by' => $admin->id,
        ]);
        $stateBefore = DB::table('official_raffle_state')->first();

        $response = $this->actingAs($admin)->post(route('admin.special-draws.store'), [
            'title' => 'Special Prize',
            'names' => " Alice \r\nBob\n\nCharlie",
        ]);

        $draw = DB::table('special_draws')->first();
        $response->assertRedirect(route('admin.special-draws.show', $draw->id));
        $this->assertSame($admin->id, $draw->operator_id);
        $names = json_decode($draw->ranked_names, true, flags: JSON_THROW_ON_ERROR);
        $this->assertCount(3, $names);
        $this->assertEqualsCanonicalizing(['Alice', 'Bob', 'Charlie'], $names);
        $this->assertDatabaseCount('official_raffle_winners', 0);
        $this->assertEquals($stateBefore, DB::table('official_raffle_state')->first());

        $this->get(route('admin.special-draws.show', $draw->id))->assertOk()
            ->assertSee('Special Prize')->assertSeeInOrder($names);
        $this->assertSame($draw->ranked_names, DB::table('special_draws')->where('id', $draw->id)->value('ranked_names'));
    }

    public function test_special_draw_rejects_missing_or_invalid_names_without_saving(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin);

        $this->post(route('admin.special-draws.store'), ['title' => 'Draw', 'names' => " \n "])
            ->assertSessionHasErrors('names');
        $this->post(route('admin.special-draws.store'), ['title' => 'Draw', 'names' => str_repeat('A', 256)])
            ->assertSessionHasErrors('names');
        $this->post(route('admin.special-draws.store'), ['title' => 'Draw', 'names' => implode("\n", array_fill(0, 101, 'Name'))])
            ->assertSessionHasErrors('names');
        $this->assertDatabaseCount('special_draws', 0);
    }

    public function test_special_draw_requires_an_admin(): void
    {
        $this->get(route('admin.special-draws.index'))->assertRedirect(route('login'));
        $this->post(route('admin.special-draws.store'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get(route('admin.special-draws.index'))->assertForbidden();
        $this->post(route('admin.special-draws.store'), ['title' => 'Draw', 'names' => 'Alice'])->assertForbidden();
        $this->assertDatabaseCount('special_draws', 0);
    }

    public function test_duplicate_names_remain_distinct_entries_in_the_ranking(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->post(route('admin.special-draws.store'), [
            'title' => 'Draw', 'names' => "Alex\nAlex",
        ])->assertRedirect();

        $draw = DB::table('special_draws')->first();
        $this->assertSame(['Alex', 'Alex'], json_decode($draw->ranked_names, true, flags: JSON_THROW_ON_ERROR));
        $this->get(route('admin.special-draws.show', $draw->id))->assertOk()
            ->assertSee('Rank 1:')->assertSee('Rank 2:');
    }

    public function test_special_draw_escapes_manually_entered_names(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin)->post(route('admin.special-draws.store'), [
            'title' => 'Draw', 'names' => '<script>alert(1)</script>',
        ])->assertRedirect();

        $draw = DB::table('special_draws')->first();
        $this->get(route('admin.special-draws.show', $draw->id))->assertOk()
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false);
    }
}
