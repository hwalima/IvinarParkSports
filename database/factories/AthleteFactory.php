<?php

namespace Database\Factories;

use App\Enums\Gender;
use App\Models\Athlete;
use App\Models\Organisation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Athlete>
 */
class AthleteFactory extends Factory
{
    public function definition(): array
    {
        $gender = fake()->randomElement(Gender::cases());

        return [
            'first_name' => fake()->firstName($gender === Gender::Female ? 'female' : 'male'),
            'last_name' => fake()->lastName(),
            'gender' => $gender,
            'dob' => fake()->dateTimeBetween('-19 years', '-11 years')->format('Y-m-d'),
            'organisation_id' => Organisation::factory(),
        ];
    }
}
