<?php

namespace Database\Factories;

use App\Enums\EventKind;
use App\Enums\EventStatus;
use App\Enums\MeetLevel;
use App\Models\Event;
use App\Models\Venue;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Event>
 */
class EventFactory extends Factory
{
    /**
     * An athletics meet by default; see the kind states below.
     */
    public function definition(): array
    {
        $start = fake()->dateTimeBetween('+1 month', '+4 months');

        return [
            'venue_id' => Venue::factory(),
            'kind' => EventKind::AthleticsMeet,
            'name' => 'NASH '.fake()->city().' Athletics 2027',
            'level' => MeetLevel::District,
            'status' => EventStatus::Draft,
            'starts_on' => $start->format('Y-m-d'),
            'ends_on' => (clone $start)->modify('+1 day')->format('Y-m-d'),
        ];
    }

    public function kind(EventKind $kind): static
    {
        return $this->state(fn () => [
            'kind' => $kind,
            'level' => $kind->isAthletics() ? MeetLevel::District : null,
            'name' => match ($kind) {
                EventKind::AthleticsMeet => 'NASH '.fake()->city().' Athletics 2027',
                EventKind::FootballTournament => fake()->city().' Schools Football Cup',
                EventKind::VenueHire => fake()->company().' Year-end Function',
                EventKind::TicketedShow => fake()->city().' Gospel Festival',
                EventKind::General => 'Heads of Schools Meeting',
            },
        ]);
    }

    public function oneDay(): static
    {
        return $this->state(fn (array $attributes) => ['ends_on' => $attributes['starts_on']]);
    }
}
