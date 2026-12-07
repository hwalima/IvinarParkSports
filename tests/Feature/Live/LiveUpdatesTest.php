<?php

namespace Tests\Feature\Live;

use App\Enums\Role;
use App\Enums\UnitStatus;
use App\Events\UnitUpdated;
use App\Live\PublicUnit;
use App\Results\UnitLifecycle;
use Illuminate\Broadcasting\Channel;
use Illuminate\Support\Facades\Event as Events;

/**
 * Every change to a heat pings the screens (blueprint 07 §1, 07 §5).
 */
class LiveUpdatesTest extends LiveTestCase
{
    public function test_signing_a_heat_pings_its_channels(): void
    {
        Events::fake([UnitUpdated::class]);
        $unit = $this->unitAt(UnitStatus::Provisional);
        $referee = $this->userWith(Role::TrackReferee);
        if (UnitLifecycle::kind($unit) !== 'track') {
            $referee = $this->userWith(Role::FieldReferee);
        }

        $this->actingAs($referee)
            ->post(route('results.transition', $unit), ['action' => 'sign'])
            ->assertSessionHasNoErrors();

        Events::assertDispatched(UnitUpdated::class, function (UnitUpdated $event) use ($unit) {
            $channels = array_map(fn (Channel $channel) => $channel->name, $event->broadcastOn());

            return $event->unitId === $unit->id
                && $event->status === UnitStatus::Official->value
                && $channels === ["unit.{$unit->id}", "meet.{$this->event->id}.public"]
                && $event->broadcastAs() === 'unit.updated'
                && $event->broadcastWith() === ['unit' => $unit->id, 'event' => $this->event->id, 'seq' => $unit->fresh()->seq, 'status' => 'official'];
        });
    }

    public function test_a_saved_result_pings_but_untouched_saves_do_not(): void
    {
        Events::fake([UnitUpdated::class]);
        $unit = $this->unitAt(UnitStatus::Scheduled);

        $unit->seq++;
        $unit->save();
        Events::assertDispatchedTimes(UnitUpdated::class, 1);

        $unit->scheduled_at = now()->addHour();
        $unit->save();
        Events::assertDispatchedTimes(UnitUpdated::class, 1);
    }

    public function test_changing_the_timing_rules_pings_every_heat(): void
    {
        Events::fake([UnitUpdated::class]);
        $unit = $this->unit('female', '100m');
        $item = $unit->round->programmeItem;
        $director = $this->userWith(Role::MeetDirector);

        $this->actingAs($director)
            ->put(route('events.programme.track-rules', [$this->event, $item]), ['watches' => 2])
            ->assertSessionHasNoErrors();

        Events::assertDispatched(UnitUpdated::class, fn (UnitUpdated $event) => $event->unitId === $unit->id);
    }

    public function test_a_broadcast_that_fails_never_stops_the_result_saving(): void
    {
        // Reverb configured but not running: the connection is refused.
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => '1',
            'broadcasting.connections.reverb.options.host' => '127.0.0.1',
            'broadcasting.connections.reverb.options.port' => 1,
            'broadcasting.connections.reverb.options.scheme' => 'http',
            'broadcasting.connections.reverb.options.useTLS' => false,
        ]);
        $unit = $this->unitAt(UnitStatus::Official);
        $referee = $this->userWith(Role::TrackReferee);

        $this->actingAs($referee)
            ->post(route('results.transition', $unit), ['action' => 'finalise'])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertSame(UnitStatus::Final, $unit->fresh()->status);
    }

    public function test_the_public_view_leaves_out_what_only_officials_see(): void
    {
        $unit = $this->unitAt(UnitStatus::Official);
        $public = app(PublicUnit::class)->present($unit);
        $json = json_encode($public);

        $this->assertSame('official', $public['unit']['stage']);
        $this->assertCount(8, $public['rows']);
        foreach (['watches', 'hand_times', 'client_id', 'entered_by', 'dq_rule', 'note'] as $private) {
            $this->assertStringNotContainsString("\"{$private}\"", (string) $json);
        }

        // Placed athletes first, the DNS last; hand times show tenths.
        $this->assertSame(1, $public['rows'][0]['place']);
        $this->assertMatchesRegularExpression('/^\d+\.\d$/', $public['rows'][0]['mark']);
        $this->assertSame('DNS', end($public['rows'])['mark']);
    }

    public function test_hand_times_and_marks_are_formatted_for_the_public(): void
    {
        $this->assertSame('12.4', PublicUnit::tenths(12_400));
        $this->assertSame('12.4', PublicUnit::tenths(12_490));
        $this->assertSame('2:05.1', PublicUnit::tenths(125_100));
        $this->assertNull(PublicUnit::tenths(null));
        $this->assertSame('6.05', PublicUnit::metres(6_050));
    }
}
