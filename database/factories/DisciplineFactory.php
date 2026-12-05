<?php

namespace Database\Factories;

use App\Enums\DisciplineType;
use App\Models\Discipline;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Discipline>
 */
class DisciplineFactory extends Factory
{
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->bothify('E##??')),
            'name' => fake()->words(2, true),
            'type' => DisciplineType::Track,
            'wind_required' => false,
            'sort' => 0,
            'is_active' => true,
        ];
    }
}
