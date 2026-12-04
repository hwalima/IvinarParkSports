<?php

namespace Database\Factories;

use App\Enums\OrganisationType;
use App\Models\Organisation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Organisation>
 */
class OrganisationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'type' => OrganisationType::School,
            'name' => fake()->unique()->lastName().' High School',
            'code' => strtoupper(fake()->unique()->bothify('S###')),
            'primary_colour' => fake()->hexColor(),
        ];
    }

    public function province(): static
    {
        return $this->state(['type' => OrganisationType::Province, 'name' => fake()->unique()->word().' Province', 'code' => null]);
    }

    public function district(): static
    {
        return $this->state(['type' => OrganisationType::District, 'name' => fake()->unique()->city(), 'code' => null]);
    }
}
