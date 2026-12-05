<?php

namespace Database\Factories;

use App\Models\QualityAudit;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<QualityAudit> */
class QualityAuditFactory extends Factory
{
    public function definition(): array
    {
        return [
            'title' => fake()->sentence(4),
            'scope' => fake()->paragraph(),
            'scheduled_on' => today()->addWeek()->toDateString(),
            'auditor_id' => User::factory()->state(['quality_role' => 'reviewer']),
            'auditor_name' => fn (array $attributes) => User::query()->whereKey($attributes['auditor_id'])->firstOrFail()->name,
        ];
    }
}
