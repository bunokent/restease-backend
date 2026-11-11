<?php

namespace Database\Factories;

use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Vehicle>
 */
class VehicleFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->bothify('Vehicle ??'),
            'type' => fake()->randomElement(['Van', 'Hearse', 'Service vehicle']),
            'plate_number' => fake()->unique()->bothify('???-####'),
            'model' => fake()->randomElement([
                'Toyota HiAce',
                'Mitsubishi L300',
                'Ford Transit',
                'Hyundai Starex',
                'Toyota Innova',
            ]),
            'color' => fake()->randomElement(['White', 'Black', 'Silver', 'Gray', 'Maroon']),
            'status' => fake()->randomElement([
                Vehicle::STATUS_AVAILABLE,
                Vehicle::STATUS_IN_USE,
                Vehicle::STATUS_MAINTENANCE,
                Vehicle::STATUS_INACTIVE,
            ]),
        ];
    }

    /**
     * Indicate that the vehicle is available for assignment.
     */
    public function available(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => Vehicle::STATUS_AVAILABLE,
        ]);
    }

    /**
     * Indicate that the vehicle is currently in use.
     */
    public function inUse(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => Vehicle::STATUS_IN_USE,
        ]);
    }

    /**
     * Indicate that the vehicle is under maintenance.
     */
    public function maintenance(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => Vehicle::STATUS_MAINTENANCE,
        ]);
    }
}
