<?php

namespace Database\Factories;

use App\Models\QualityAsset;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<QualityAsset> */
class QualityAssetFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tag' => fake()->unique()->bothify('EQ-#####'),
            'name' => fake()->words(2, true),
            'location' => 'Inspection area',
            'serial_number' => fake()->bothify('SN-####'),
        ];
    }
}
