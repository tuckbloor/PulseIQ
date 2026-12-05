<?php

namespace Database\Factories;

use App\Models\QualityRisk;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<QualityRisk> */
class QualityRiskFactory extends Factory
{
    public function definition(): array
    {
        return [
            'title' => fake()->sentence(4),
            'description' => fake()->paragraph(),
            'owner_id' => User::factory()->state(['quality_role' => 'author']),
            'owner_name' => fn (array $attributes) => User::query()->whereKey($attributes['owner_id'])->firstOrFail()->name,
            'likelihood' => 3, 'impact' => 3,
            'review_due_on' => today()->addWeeks(2)->toDateString(),
        ];
    }
}
