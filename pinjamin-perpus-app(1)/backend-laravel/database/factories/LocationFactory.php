<?php

namespace Database\Factories;

use App\Models\Location;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Location>
 */
class LocationFactory extends Factory
{
    protected $model = Location::class;

    public function definition(): array
    {
        return [
            'code' => strtoupper($this->faker->unique()->bothify('??-##-##')),
            'name' => 'Rak '.$this->faker->word(),
            'floor' => (string) $this->faker->numberBetween(1, 3),
            'zone' => strtoupper($this->faker->randomLetter()),
            'shelf' => str_pad((string) $this->faker->numberBetween(1, 20), 2, '0', STR_PAD_LEFT),
            'description' => $this->faker->optional()->sentence(),
            'is_active' => true,
        ];
    }
}
