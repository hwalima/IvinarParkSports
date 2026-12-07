<?php

namespace Tests\Feature\Live;

use App\Enums\DisplayLayout;
use App\Enums\UnitStatus;
use App\Models\Display;
use App\Models\Unit;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Display devices open /screen/{token} with no sign-in (blueprint 07 §1).
 */
class ScreenTest extends LiveTestCase
{
    public function test_a_screen_opens_by_its_token_without_signing_in(): void
    {
        $display = Display::factory()->create(['layout' => DisplayLayout::Idle]);

        $this->get(route('screen.show', $display->token))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('screen/Show')
                ->where('token', $display->token)
                ->where('state.view.type', 'idle')
                ->where('state.event.id', $this->event->id)
                ->where('state.display.settings.rows', 8));

        $this->assertNotNull($display->fresh()->last_seen_at);
    }

    public function test_an_unknown_or_malformed_token_is_not_found(): void
    {
        $this->get('/screen/'.str_repeat('a', 40))->assertNotFound();
        $this->get('/screen/short')->assertNotFound();
        $this->getJson('/screen/'.str_repeat('b', 40).'/state')->assertNotFound();
    }

    public function test_the_console_preview_does_not_count_as_the_screen_being_on(): void
    {
        $display = Display::factory()->create();

        $this->get(route('screen.show', ['token' => $display->token, 'preview' => 1]))->assertOk();

        $this->assertNull($display->fresh()->last_seen_at);
    }

    public function test_auto_follows_the_heat_that_is_running(): void
    {
        $display = Display::factory()->create(['layout' => DisplayLayout::Auto]);
        $running = Unit::query()->whereIn('status', [UnitStatus::InProgress])->orderByDesc('state_changed_at')->orderByDesc('id')->first();

        $this->getJson(route('screen.state', $display->token))
            ->assertOk()
            ->assertJsonPath('view.type', 'unit')
            ->assertJsonPath('view.unit.unit.id', $running->id)
            ->assertJsonPath('view.unit.unit.stage', 'live');
    }

    public function test_auto_shows_what_comes_next_when_nothing_is_running(): void
    {
        Unit::query()->update(['status' => UnitStatus::Scheduled, 'state_changed_at' => now()->subDay()]);
        $display = Display::factory()->create(['layout' => DisplayLayout::Auto]);

        $this->getJson(route('screen.state', $display->token))
            ->assertOk()
            ->assertJsonPath('view.type', 'schedule')
            ->assertJsonCount(8, 'view.items');
    }

    public function test_a_pinned_heat_a_message_and_the_latest_results(): void
    {
        $unit = $this->unitAt(UnitStatus::Published);
        $display = Display::factory()->create(['layout' => DisplayLayout::Unit, 'unit_id' => $unit->id]);

        $this->getJson(route('screen.state', $display->token))
            ->assertJsonPath('view.type', 'unit')
            ->assertJsonPath('view.unit.unit.id', $unit->id)
            ->assertJsonPath('view.unit.unit.stage', 'final');

        $display->update(['layout' => DisplayLayout::Message, 'options' => ['message' => 'Prize giving at 4 pm']]);
        $this->getJson(route('screen.state', $display->token))
            ->assertJsonPath('view.type', 'message')
            ->assertJsonPath('view.text', 'Prize giving at 4 pm');

        $display->update(['layout' => DisplayLayout::Results]);
        $response = $this->getJson(route('screen.state', $display->token))->assertJsonPath('view.type', 'results');
        $stages = collect($response->json('view.units'))->pluck('unit.stage')->unique()->values()->all();
        $this->assertEqualsCanonicalizing(['official', 'final'], $stages);
    }

    public function test_polling_with_the_same_stamp_gets_a_tiny_answer(): void
    {
        $display = Display::factory()->create();
        $stamp = $this->getJson(route('screen.state', $display->token))->json('stamp');

        $this->getJson(route('screen.state', ['token' => $display->token, 'stamp' => $stamp]))
            ->assertJsonPath('unchanged', true)
            ->assertJsonMissingPath('view');

        // A result entered anywhere in the meet changes the stamp.
        $unit = $this->unitAt(UnitStatus::InProgress);
        $unit->seq++;
        $unit->save();

        $this->getJson(route('screen.state', ['token' => $display->token, 'stamp' => $stamp]))
            ->assertJsonMissingPath('unchanged')
            ->assertJsonPath('view.type', 'unit');
    }
}
