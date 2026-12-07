<?php

namespace Tests\Feature\Live;

use App\Enums\DisplayLayout;
use App\Enums\Role;
use App\Enums\UnitStatus;
use App\Events\DisplayUpdated;
use App\Models\Display;
use App\Models\User;
use Illuminate\Support\Facades\Event as Events;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * The Broadcast console (blueprint §10.3): add, change and remove screens.
 */
class DisplayConsoleTest extends LiveTestCase
{
    private User $announcer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->announcer = $this->userWith(Role::Announcer);
    }

    /**
     * @return array<string, mixed>
     */
    private function form(array $overrides = []): array
    {
        return [
            'name' => 'Main LED',
            'event_id' => null,
            'layout' => 'auto',
            'unit_id' => null,
            'width' => 1536,
            'height' => 768,
            'options' => ['night' => '0', 'transparent' => '0', 'show_clock' => '1', 'rows' => '6', 'rotate_seconds' => '8', 'message' => ''],
            ...$overrides,
        ];
    }

    public function test_only_broadcast_staff_reach_the_console(): void
    {
        $this->get(route('displays.index'))->assertRedirect(route('login'));
        $this->actingAs($this->userWith(Role::FieldJudge))->get(route('displays.index'))->assertForbidden();

        Display::factory()->create(['name' => 'Pavilion TV']);

        $this->actingAs($this->announcer)
            ->get(route('displays.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('displays/Index')
                ->has('displays', 1)
                ->where('displays.0.name', 'Pavilion TV')
                ->has('layouts', count(DisplayLayout::cases()))
                ->where('current_event.id', $this->event->id)
                ->has('units', 10));
    }

    public function test_adding_a_screen_gives_it_a_secret_link(): void
    {
        $this->actingAs($this->announcer)
            ->post(route('displays.store'), $this->form())
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $display = Display::query()->sole();
        $this->assertSame(40, strlen($display->token));
        $this->assertSame(DisplayLayout::Auto, $display->layout);
        $this->assertSame([1536, 768], [$display->width, $display->height]);
        $this->assertSame(6, $display->settings()['rows']);
        $this->assertSame(8, $display->settings()['rotate_seconds']);
        $this->assertFalse($display->settings()['night']);
        $this->assertArrayNotHasKey('token', $display->toArray());
    }

    public function test_the_form_is_checked(): void
    {
        Display::factory()->create(['name' => 'Main LED']);

        $this->actingAs($this->announcer)
            ->post(route('displays.store'), $this->form(['layout' => 'unit', 'width' => 100, 'options' => ['rows' => 12]]))
            ->assertSessionHasErrors(['name', 'unit_id', 'width', 'options.rows']);
    }

    public function test_editing_a_screen_pushes_the_change_to_it(): void
    {
        Events::fake([DisplayUpdated::class]);
        $display = Display::factory()->create();
        $unit = $this->unitAt(UnitStatus::InProgress);

        $this->actingAs($this->announcer)
            ->put(route('displays.update', $display), $this->form(['name' => 'Infield TV', 'layout' => 'unit', 'unit_id' => $unit->id, 'event_id' => $this->event->id]))
            ->assertSessionHasNoErrors();

        $display->refresh();
        $this->assertSame('Infield TV', $display->name);
        $this->assertSame($unit->id, $display->unit_id);
        $this->assertSame(2, $display->version);
        Events::assertDispatched(DisplayUpdated::class, fn (DisplayUpdated $event) => $event->token === $display->token
            && $event->broadcastOn()[0]->name === "display.{$display->token}"
            && $event->broadcastWith() === ['version' => 2]);
    }

    public function test_the_quick_switches(): void
    {
        $display = Display::factory()->create();
        $unit = $this->unitAt(UnitStatus::Official);

        $this->actingAs($this->announcer)->patch(route('displays.switch', $display), ['unit_id' => $unit->id])->assertSessionHasNoErrors();
        $this->assertSame(DisplayLayout::Unit, $display->fresh()->layout);
        $this->assertSame($unit->id, $display->fresh()->unit_id);

        $this->actingAs($this->announcer)->patch(route('displays.switch', $display), ['layout' => 'schedule', 'night' => true]);
        $display->refresh();
        $this->assertSame(DisplayLayout::Schedule, $display->layout);
        $this->assertTrue($display->settings()['night']);
        $this->assertFalse($display->settings()['transparent']);

        $this->actingAs($this->announcer)->patch(route('displays.switch', $display), ['layout' => 'message', 'message' => 'Lunch break']);
        $this->assertSame('Lunch break', $display->fresh()->settings()['message']);

        $this->actingAs($this->announcer)->patch(route('displays.switch', $display), ['layout' => 'nonsense'])->assertSessionHasErrors('layout');
    }

    public function test_a_new_link_retires_the_old_one(): void
    {
        $display = Display::factory()->create();
        $old = $display->token;

        $this->actingAs($this->announcer)->post(route('displays.token', $display))->assertRedirect();

        $this->assertNotSame($old, $display->fresh()->token);
        $this->getJson(route('screen.state', $old))->assertNotFound();
        $this->getJson(route('screen.state', $display->fresh()->token))->assertOk();
    }

    public function test_removing_a_screen(): void
    {
        $display = Display::factory()->create();

        $this->actingAs($this->announcer)->delete(route('displays.destroy', $display))->assertRedirect();

        $this->assertModelMissing($display);
        $this->getJson(route('screen.state', $display->token))->assertNotFound();
    }
}
