<?php

namespace Database\Factories;

use App\Models\Nonconformance;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Nonconformance> */
class NonconformanceFactory extends Factory
{
    public function definition(): array
    {
        return [
            'title' => fake()->sentence(4),
            'description' => fake()->paragraph(),
            'severity' => 'minor',
            'occurred_on' => today()->toDateString(),
            'status' => 'reported',
            'cycle' => 1,
            'reporter_id' => User::factory()->state(['quality_role' => 'reader']),
            'reporter_name' => fn (array $attributes) => User::query()->whereKey($attributes['reporter_id'])->firstOrFail()->name,
        ];
    }
}
