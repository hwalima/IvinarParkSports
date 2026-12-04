<?php

namespace Tests\Feature\Events;

use App\Enums\EventKind;
use App\Enums\Role;
use App\Models\Discipline;
use App\Models\Event;
use App\Models\User;
use App\Models\Venue;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class EventSetupTest extends TestCase
{
    use RefreshDatabase;

    private User $director;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->director = tap(User::factory()->create(), fn (User $u) => $u->assignRole(Role::MeetDirector->value));
    }

    private function meet(array $attributes = []): Event
    {
        return Event::factory()->create($attributes + ['starts_on' => '2027-03-13', 'ends_on' => '2027-03-14']);
    }

    public function test_guests_and_officials_without_permission_are_kept_out(): void
    {
        $this->get(route('events.index'))->assertRedirect(route('login'));

        $timekeeper = tap(User::factory()->create(), fn (User $u) => $u->assignRole(Role::Timekeeper->value));

        $this->actingAs($timekeeper)->get(route('events.index'))->assertForbidden();
        $this->actingAs($timekeeper)->get(route('setup.venue.show'))->assertForbidden();
        $this->actingAs($timekeeper)->get(route('setup.disciplines.index'))->assertForbidden();
    }

    public function test_director_sees_events_filtered_by_kind(): void
    {
        $this->meet(['name' => 'District Meet']);
        Event::factory()->kind(EventKind::TicketedShow)->create(['name' => 'Gospel Festival', 'starts_on' => '2027-04-10', 'ends_on' => '2027-04-10']);

        $this->actingAs($this->director)
            ->get(route('events.index', ['kind' => 'ticketed_show']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('events/Index')
                ->has('events', 1)
                ->where('events.0.name', 'Gospel Festival')
                ->where('counts.ticketed_show', 1)
                ->where('counts.athletics_meet', 1));
    }

    public function test_director_creates_updates_and_deletes_a_meet(): void
    {
        $venue = Venue::factory()->create();

        $response = $this->actingAs($this->director)->post(route('events.store'), [
            'kind' => 'athletics_meet',
            'name' => 'NASH District 2027',
            'venue_id' => $venue->id,
            'level' => 'district',
            'status' => 'draft',
            'starts_on' => '2027-03-13',
            'ends_on' => '2027-03-14',
            'entry_deadline' => '2027-03-01T17:00',
        ]);

        $meet = Event::query()->sole();
        $response->assertRedirect(route('events.show', $meet));
        $this->assertSame(2027, $meet->competitionYear());

        $this->actingAs($this->director)
            ->put(route('events.update', $meet), [
                'kind' => 'athletics_meet',
                'name' => 'NASH Insiza District 2027',
                'venue_id' => $venue->id,
                'level' => 'district',
                'status' => 'entries_open',
                'starts_on' => '2027-03-13',
                'ends_on' => '2027-03-14',
            ])
            ->assertRedirect();

        $this->assertSame('NASH Insiza District 2027', $meet->fresh()->name);

        $this->actingAs($this->director)->delete(route('events.destroy', $meet))
            ->assertRedirect(route('events.index'));

        $this->assertSoftDeleted($meet);
    }

    public function test_meet_dates_must_make_sense(): void
    {
        $venue = Venue::factory()->create();

        $this->actingAs($this->director)->post(route('events.store'), [
            'kind' => 'athletics_meet',
            'name' => 'Backwards',
            'venue_id' => $venue->id,
            'level' => 'district',
            'status' => 'draft',
            'starts_on' => '2027-03-14',
            'ends_on' => '2027-03-13',
            'entry_deadline' => '2027-03-20T17:00',
        ])->assertSessionHasErrors(['ends_on', 'entry_deadline']);
    }

    public function test_sessions_must_fall_within_the_meet_days(): void
    {
        $meet = $this->meet();

        $this->actingAs($this->director)
            ->post(route('events.sessions.store', $meet), [
                'name' => 'Day 1 Morning',
                'starts_at' => '2027-03-13T08:00',
                'ends_at' => '2027-03-13T12:30',
            ])
            ->assertSessionHasNoErrors();

        $this->actingAs($this->director)
            ->post(route('events.sessions.store', $meet), [
                'name' => 'Too late',
                'starts_at' => '2027-03-16T08:00',
                'ends_at' => '2027-03-16T12:00',
            ])
            ->assertSessionHasErrors('starts_at');

        $session = $meet->sessions()->sole();

        $this->actingAs($this->director)
            ->delete(route('events.sessions.destroy', [$meet, $session]))
            ->assertRedirect();

        $this->assertModelMissing($session);
    }

    public function test_standard_age_groups_are_created_once(): void
    {
        $meet = $this->meet();

        $this->actingAs($this->director)->post(route('events.age-groups.standard', $meet))->assertRedirect();
        $this->actingAs($this->director)->post(route('events.age-groups.standard', $meet))->assertRedirect();

        $this->assertSame(6, $meet->ageGroups()->count());

        $u17 = $meet->ageGroups()->where('code', 'U17')->where('gender', 'female')->sole();
        $this->assertSame('2011-01-01', $u17->dob_from->toDateString());
        $this->assertSame('2013-12-31', $u17->dob_to->toDateString());
    }

    public function test_age_groups_of_one_gender_cannot_overlap(): void
    {
        $meet = $this->meet();
        $meet->ageGroups()->create([
            'code' => 'U17', 'gender' => 'male',
            'dob_from' => '2011-01-01', 'dob_to' => '2013-12-31', 'sort' => 0,
        ]);

        $this->actingAs($this->director)
            ->post(route('events.age-groups.store', $meet), [
                'code' => 'U16', 'gender' => 'male', 'dob_from' => '2012-01-01', 'dob_to' => '2014-12-31',
            ])
            ->assertSessionHasErrors('dob_from');

        // The same dates for girls are fine.
        $this->actingAs($this->director)
            ->post(route('events.age-groups.store', $meet), [
                'code' => 'U17', 'gender' => 'female', 'dob_from' => '2011-01-01', 'dob_to' => '2013-12-31',
            ])
            ->assertSessionHasNoErrors();
    }

    public function test_venue_details_and_spaces_can_be_managed(): void
    {
        $venue = Venue::factory()->create();

        $this->actingAs($this->director)->get(route('setup.venue.show'))
            ->assertInertia(fn (Assert $page) => $page->component('setup/Venue')->where('venue.id', $venue->id));

        $this->actingAs($this->director)
            ->put(route('setup.venue.update', $venue), [
                'name' => 'Ivinar Park Sports Arena', 'lane_count' => 8, 'timezone' => 'Africa/Harare',
            ])
            ->assertSessionHasNoErrors();

        $this->actingAs($this->director)
            ->post(route('setup.venue.spaces.store', $venue), ['name' => 'Long jump pit A', 'type' => 'lj_tj', 'is_bookable' => 1, 'is_active' => 1])
            ->assertSessionHasNoErrors();

        $this->actingAs($this->director)
            ->post(route('setup.venue.spaces.store', $venue), ['name' => 'Long jump pit A', 'type' => 'lj_tj', 'is_bookable' => 1, 'is_active' => 1])
            ->assertSessionHasErrors('name');

        $area = $venue->spaces()->sole();

        $this->actingAs($this->director)
            ->put(route('setup.venue.spaces.update', [$venue, $area]), ['name' => 'LJ pit A', 'type' => 'lj_tj', 'is_bookable' => 1, 'is_active' => 0])
            ->assertSessionHasNoErrors();

        $this->assertFalse($area->fresh()->is_active);

        $this->actingAs($this->director)->delete(route('setup.venue.spaces.destroy', [$venue, $area]))->assertRedirect();
        $this->assertModelMissing($area);
    }

    public function test_discipline_catalogue_crud_and_relay_rules(): void
    {
        $this->actingAs($this->director)
            ->post(route('setup.disciplines.store'), [
                'code' => '4x100m', 'name' => '4 x 100 metres relay', 'type' => 'relay', 'wind_required' => 0, 'is_active' => 1,
            ])
            ->assertSessionHasErrors('relay_legs');

        $this->actingAs($this->director)
            ->post(route('setup.disciplines.store'), [
                'code' => '4x100m', 'name' => '4 x 100 metres relay', 'type' => 'relay', 'relay_legs' => 4,
                'space_type' => 'track', 'wind_required' => 0, 'is_active' => 1,
            ])
            ->assertSessionHasNoErrors();

        $event = Discipline::query()->sole();

        $this->actingAs($this->director)
            ->put(route('setup.disciplines.update', $event), [
                'code' => '4x100m', 'name' => 'Sprint relay', 'type' => 'track', 'relay_legs' => 4,
                'wind_required' => 1, 'is_active' => 1,
            ])
            ->assertSessionHasNoErrors();

        $event->refresh();
        $this->assertNull($event->relay_legs, 'Non-relay events drop their leg count.');
        $this->assertTrue($event->wind_required);

        $this->actingAs($this->director)
            ->post(route('setup.disciplines.store'), [
                'code' => 'bad code!', 'name' => 'x', 'type' => 'track', 'wind_required' => 0, 'is_active' => 1,
            ])
            ->assertSessionHasErrors('code');

        $this->actingAs($this->director)->delete(route('setup.disciplines.destroy', $event))->assertRedirect();
        $this->assertModelMissing($event);
    }
}
