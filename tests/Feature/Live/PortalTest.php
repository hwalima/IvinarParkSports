<?php

namespace Tests\Feature\Live;

use App\Enums\EventStatus;
use App\Enums\UnitStatus;
use App\Live\PublicUnit;
use App\Models\Event;
use App\Models\Unit;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * The public results portal (blueprint 07 §5): no sign-in.
 */
class PortalTest extends LiveTestCase
{
    public function test_the_portal_lists_meets_but_not_drafts(): void
    {
        $draft = Event::factory()->create(['status' => EventStatus::Draft, 'name' => 'Secret draft meet']);

        $this->get(route('live.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('live/Index')
                ->has('events', 1)
                ->where('events.0.id', $this->event->id)
                ->where('events.0.live', true));

        $this->get(route('live.event', $draft))->assertNotFound();
    }

    public function test_a_meet_shows_its_programme_live(): void
    {
        $this->get(route('live.event', $this->event))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('live/Event')
                ->has('event.programme', 10)
                ->where('event.programme.0.units.0.label', 'Final'));

        $stamp = $this->getJson(route('live.event.data', $this->event))->assertOk()->json('stamp');
        $this->getJson(route('live.event.data', ['event' => $this->event, 'stamp' => $stamp]))->assertExactJson(['unchanged' => true]);
    }

    public function test_a_heat_page_and_its_live_data(): void
    {
        $unit = $this->unitAt(UnitStatus::Official);

        $this->get(route('live.unit', $unit))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('live/Unit')
                ->where('unit.unit.id', $unit->id)
                ->where('unit.unit.stage', 'official')
                ->has('unit.rows', 8));

        $this->getJson(route('live.unit.data', ['unit' => $unit, 'seq' => $unit->seq]))->assertExactJson(['unchanged' => true]);
        $this->getJson(route('live.unit.data', ['unit' => $unit, 'seq' => $unit->seq - 1]))->assertJsonPath('unit.id', $unit->id);
    }

    public function test_the_race_clock_runs_only_just_after_the_gun(): void
    {
        $unit = Unit::query()->where('status', UnitStatus::InProgress)->whereHas('startSignals')->firstOrFail();
        $signal = $unit->startSignals()->firstOrFail();

        $signal->update(['server_time_ms' => now()->subMinutes(5)->getTimestampMs()]);
        $this->getJson(route('live.unit.data', $unit))->assertJsonPath('start.at', $signal->server_time_ms);

        $signal->update(['server_time_ms' => now()->subMinutes(PublicUnit::CLOCK_MINUTES + 1)->getTimestampMs()]);
        $this->getJson(route('live.unit.data', $unit))->assertJsonPath('start', null);
    }

    public function test_heats_of_a_cancelled_meet_are_hidden(): void
    {
        $unit = $this->unitAt(UnitStatus::Official);
        $this->event->update(['status' => EventStatus::Cancelled]);

        $this->get(route('live.unit', $unit))->assertNotFound();
        $this->getJson(route('live.unit.data', $unit))->assertNotFound();
    }

    public function test_the_public_clock(): void
    {
        $this->getJson(route('live.time'))->assertOk()->assertJsonStructure(['now']);
    }
}
