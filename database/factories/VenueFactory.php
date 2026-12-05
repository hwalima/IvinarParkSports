<?php

namespace Database\Factories;

use App\Models\Venue;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Venue>
 */
class VenueFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->company().' Stadium',
            'short_name' => 'STAD',
            'lane_count' => 8,
            'timezone' => 'Africa/Harare',
        ];
    }
}
