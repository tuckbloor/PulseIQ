<?php

namespace Database\Factories;

use App\Models\QualitySupplier;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<QualitySupplier> */
class QualitySupplierFactory extends Factory
{
    public function definition(): array
    {
        return [
            'code' => fake()->unique()->bothify('SUP-####'),
            'name' => fake()->company(),
            'scope' => fake()->sentence(),
            'status' => 'pending',
        ];
    }
}
