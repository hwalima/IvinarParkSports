<?php

namespace Tests\Feature\Events;

use App\Enums\EventKind;
use App\Enums\Role;
use App\Models\Event;
use App\Models\Space;
use App\Models\User;
use App\Models\Venue;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class EventKindsAndBookingsTest extends TestCase
{
    use RefreshDatabase;

    private User $director;

    private Venue $venue;

    private Space $pitch;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->director = tap(User::factory()->create(), fn (User $u) => $u->assignRole(Role::MeetDirector->value));
        $this->venue = Venue::factory()->create();
        $this->pitch = $this->space('Main pitch', 'pitch');
    }

    private function space(string $name, string $type, array $attributes = []): Space
    {
        return $this->venue->spaces()->create($attributes + ['name' => $name, 'type' => $type, 'is_bookable' => true, 'is_active' => true]);
    }

    private function event(EventKind $kind, string $day = '2027-05-08', array $attributes = []): Event
    {
        return Event::factory()->kind($kind)->create($attributes + [
            'venue_id' => $this->venue->id, 'starts_on' => $day, 'ends_on' => $day,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function booking(array $overrides = []): array
    {
        return $overrides + [
            'space_id' => $this->pitch->id,
            'starts_at' => '2027-05-08 09:00',
            'ends_at' => '2027-05-08 17:00',
            'setup_minutes' => 0,
            'teardown_minutes' => 0,
            'status' => 'confirmed',
        ];
    }

    public function test_a_venue_hire_needs_no_level_and_only_takes_its_own_statuses(): void
    {
        $base = [
            'kind' => 'venue_hire',
            'name' => 'Mining Co. year-end function',
            'organiser' => 'Mining Co.',
            'expected_attendance' => 400,
            'venue_id' => $this->venue->id,
            'starts_on' => '2027-11-27',
            'ends_on' => '2027-11-27',
            'entry_deadline' => '2027-11-01T12:00',
        ];

        $this->actingAs($this->director)
            ->post(route('events.store'), $base + ['status' => 'entries_open'])
            ->assertSessionHasErrors('status');

        $this->actingAs($this->director)
            ->post(route('events.store'), $base + ['status' => 'confirmed', 'level' => 'national'])
            ->assertSessionHasNoErrors();

        $event = Event::query()->sole();
        $this->assertSame(EventKind::VenueHire, $event->kind);
        $this->assertNull($event->level);
        $this->assertNull($event->entry_deadline);
        $this->assertSame(400, $event->expected_attendance);
    }

    public function test_an_athletics_meet_still_needs_a_level(): void
    {
        $this->actingAs($this->director)
            ->post(route('events.store'), [
                'kind' => 'athletics_meet', 'name' => 'No level', 'status' => 'draft',
                'venue_id' => $this->venue->id, 'starts_on' => '2027-03-13', 'ends_on' => '2027-03-13',
            ])
            ->assertSessionHasErrors('level');
    }

    public function test_age_groups_only_exist_for_competitions(): void
    {
        $hire = $this->event(EventKind::VenueHire);
        $football = $this->event(EventKind::FootballTournament, '2027-06-05');

        $this->actingAs($this->director)->post(route('events.age-groups.standard', $hire))->assertNotFound();
        $this->actingAs($this->director)->post(route('events.age-groups.standard', $football))->assertRedirect();

        $this->assertSame(0, $hire->ageGroups()->count());
        $this->assertGreaterThan(0, $football->ageGroups()->count());
    }

    public function test_confirmed_bookings_cannot_overlap_but_holds_only_warn(): void
    {
        $show = $this->event(EventKind::TicketedShow);
        $hire = $this->event(EventKind::VenueHire);

        $this->actingAs($this->director)
            ->post(route('events.bookings.store', $show), $this->booking())
            ->assertSessionHasNoErrors();

        // Confirmed against confirmed is blocked.
        $this->actingAs($this->director)
            ->post(route('events.bookings.store', $hire), $this->booking(['starts_at' => '2027-05-08 16:00', 'ends_at' => '2027-05-08 20:00']))
            ->assertSessionHasErrors('space_id');

        // A hold may overlap, with a warning.
        $this->actingAs($this->director)
            ->post(route('events.bookings.store', $hire), $this->booking(['starts_at' => '2027-05-08 16:00', 'ends_at' => '2027-05-08 20:00', 'status' => 'hold']))
            ->assertSessionHasNoErrors();

        $this->assertSame(1, $hire->bookings()->count());
    }

    public function test_setup_and_teardown_time_count_towards_clashes(): void
    {
        $show = $this->event(EventKind::TicketedShow);
        $hire = $this->event(EventKind::VenueHire);

        $this->actingAs($this->director)
            ->post(route('events.bookings.store', $show), $this->booking(['ends_at' => '2027-05-08 12:00', 'teardown_minutes' => 120]))
            ->assertSessionHasNoErrors();

        // 13:00 starts after the show ends but inside its two hours of teardown.
        $this->actingAs($this->director)
            ->post(route('events.bookings.store', $hire), $this->booking(['starts_at' => '2027-05-08 13:00']))
            ->assertSessionHasErrors('space_id');

        $this->actingAs($this->director)
            ->post(route('events.bookings.store', $hire), $this->booking(['starts_at' => '2027-05-08 14:00']))
            ->assertSessionHasNoErrors();
    }

    public function test_cancelled_bookings_free_the_space(): void
    {
        $show = $this->event(EventKind::TicketedShow);
        $hire = $this->event(EventKind::VenueHire);

        $this->actingAs($this->director)->post(route('events.bookings.store', $show), $this->booking(['status' => 'cancelled']));

        $this->actingAs($this->director)
            ->post(route('events.bookings.store', $hire), $this->booking())
            ->assertSessionHasNoErrors();
    }

    public function test_bookings_must_fall_on_event_days_and_bookable_spaces(): void
    {
        $show = $this->event(EventKind::TicketedShow);
        $gate = $this->space('Main gate', 'gate', ['is_bookable' => false]);
        $elsewhere = Venue::factory()->create()->spaces()->create(['name' => 'Other pitch', 'type' => 'pitch', 'is_bookable' => true, 'is_active' => true]);

        $this->actingAs($this->director)
            ->post(route('events.bookings.store', $show), $this->booking(['starts_at' => '2027-05-07 09:00']))
            ->assertSessionHasErrors('starts_at');

        $this->actingAs($this->director)
            ->post(route('events.bookings.store', $show), $this->booking(['space_id' => $gate->id]))
            ->assertSessionHasErrors('space_id');

        $this->actingAs($this->director)
            ->post(route('events.bookings.store', $show), $this->booking(['space_id' => $elsewhere->id]))
            ->assertSessionHasErrors('space_id');
    }

    public function test_bulk_booking_skips_spaces_that_clash(): void
    {
        $stand = $this->space('Main stand', 'stand');
        $parking = $this->space('Car park', 'parking');
        $other = $this->event(EventKind::VenueHire);
        $show = $this->event(EventKind::TicketedShow);

        $other->bookings()->create($this->booking(['space_id' => $parking->id]));

        $payload = $this->booking();
        unset($payload['space_id']);

        $this->actingAs($this->director)
            ->post(route('events.bookings.bulk', $show), $payload + ['space_ids' => [$this->pitch->id, $stand->id, $parking->id]])
            ->assertSessionHasNoErrors();

        $this->assertEqualsCanonicalizing([$this->pitch->id, $stand->id], $show->bookings()->pluck('space_id')->all());
    }

    public function test_bookings_can_be_moved_and_removed(): void
    {
        $show = $this->event(EventKind::TicketedShow);
        $booking = $show->bookings()->create($this->booking());

        $this->actingAs($this->director)
            ->put(route('events.bookings.update', [$show, $booking]), $this->booking(['starts_at' => '2027-05-08 10:00']))
            ->assertSessionHasNoErrors();

        $this->assertSame('10:00', $booking->fresh()->starts_at->format('H:i'));

        $this->actingAs($this->director)->delete(route('events.bookings.destroy', [$show, $booking]))->assertRedirect();
        $this->assertModelMissing($booking);
    }

    public function test_deleting_an_event_frees_its_spaces(): void
    {
        $show = $this->event(EventKind::TicketedShow);
        $hire = $this->event(EventKind::VenueHire);
        $show->bookings()->create($this->booking());

        $this->actingAs($this->director)->delete(route('events.destroy', $show))->assertRedirect();

        $this->actingAs($this->director)
            ->post(route('events.bookings.store', $hire), $this->booking())
            ->assertSessionHasNoErrors();
    }

    public function test_a_space_with_upcoming_bookings_cannot_be_deleted(): void
    {
        $this->travelTo('2027-05-01');
        $show = $this->event(EventKind::TicketedShow);
        $show->bookings()->create($this->booking());

        $this->actingAs($this->director)
            ->delete(route('setup.venue.spaces.destroy', [$this->venue, $this->pitch]))
            ->assertSessionHasErrors('space');

        $this->assertModelExists($this->pitch);
    }

    public function test_event_page_shows_bookings_with_their_clashes(): void
    {
        $show = $this->event(EventKind::TicketedShow);
        $hire = $this->event(EventKind::VenueHire);
        $show->bookings()->create($this->booking());
        $hire->bookings()->create($this->booking(['status' => 'hold']));

        $this->actingAs($this->director)
            ->get(route('events.show', $show))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('events/Show')
                ->has('bookings', 1)
                ->has('bookings.0.clashes', 1)
                ->has('options.spaces', 1));
    }

    public function test_old_links_redirect(): void
    {
        $this->actingAs($this->director)->get('/setup/meets')->assertRedirect('/events');
        $this->actingAs($this->director)->get('/setup/events')->assertRedirect('/setup/disciplines');
    }
}
