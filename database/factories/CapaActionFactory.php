<?php

namespace Database\Factories;

use App\Models\CapaAction;
use App\Models\Nonconformance;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CapaAction> */
class CapaActionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'nonconformance_id' => Nonconformance::factory()->state([
                'status' => 'action_plan', 'containment' => 'The affected process was paused.', 'root_cause' => 'The checklist missed a required step.',
            ]),
            'cycle' => 1,
            'type' => 'corrective',
            'title' => fake()->sentence(4),
            'instructions' => fake()->paragraph(),
            'assignee_id' => User::factory()->state(['quality_role' => 'author']),
            'assignee_name' => fn (array $attributes) => User::query()->whereKey($attributes['assignee_id'])->firstOrFail()->name,
            'due_on' => today()->addWeek()->toDateString(),
        ];
    }
}
