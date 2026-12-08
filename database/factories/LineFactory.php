<?php

namespace Database\Factories;

use App\Models\Line;
use App\Models\Plant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Line>
 */
class LineFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'plant_id' => Plant::factory(),
            'code' => strtoupper(fake()->unique()->bothify('LINE-###')),
            'name' => 'Line '.strtoupper(fake()->unique()->bothify('??-###')),
            'is_active' => true,
        ];
    }
}
