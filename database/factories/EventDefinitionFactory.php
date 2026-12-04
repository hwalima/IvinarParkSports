<?php

namespace Database\Factories;

use App\Enums\EventType;
use App\Models\EventDefinition;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EventDefinition>
 */
class EventDefinitionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->bothify('E##??')),
            'name' => fake()->words(2, true),
            'type' => EventType::Track,
            'wind_required' => false,
            'sort' => 0,
            'is_active' => true,
        ];
    }
}
