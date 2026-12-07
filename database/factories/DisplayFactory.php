<?php

namespace Database\Factories;

use App\Enums\DisplayLayout;
use App\Models\Display;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Display>
 */
class DisplayFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->randomElement(['Main LED', 'Pavilion TV', 'OBS overlay']).' '.fake()->numberBetween(1, 99),
            'layout' => DisplayLayout::Auto,
            'width' => 1920,
            'height' => 1080,
        ];
    }
}
