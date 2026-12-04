<?php

namespace Database\Factories;

use App\Enums\MeetLevel;
use App\Enums\MeetStatus;
use App\Models\Meet;
use App\Models\Venue;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Meet>
 */
class MeetFactory extends Factory
{
    public function definition(): array
    {
        $start = fake()->dateTimeBetween('+1 month', '+4 months');

        return [
            'venue_id' => Venue::factory(),
            'name' => 'NASH '.fake()->city().' Athletics 2027',
            'level' => MeetLevel::District,
            'status' => MeetStatus::Draft,
            'starts_on' => $start->format('Y-m-d'),
            'ends_on' => (clone $start)->modify('+1 day')->format('Y-m-d'),
        ];
    }
}
