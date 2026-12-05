<?php

namespace Database\Factories;

use App\Models\QualityRisk;
use App\Models\RiskMitigation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<RiskMitigation> */
class RiskMitigationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'quality_risk_id' => QualityRisk::factory(),
            'title' => fake()->sentence(4),
            'instructions' => fake()->paragraph(),
            'assignee_id' => User::factory()->state(['quality_role' => 'author']),
            'assignee_name' => fn (array $attributes) => User::query()->whereKey($attributes['assignee_id'])->firstOrFail()->name,
            'due_on' => today()->addWeek()->toDateString(),
        ];
    }
}
