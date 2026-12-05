<?php

namespace Database\Factories;

use App\Models\ControlledDocument;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ControlledDocument> */
class ControlledDocumentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'code' => fake()->unique()->bothify('SOP-####'),
            'title' => fake()->sentence(4),
            'owner_id' => User::factory()->state(['quality_role' => 'author']),
        ];
    }
}
