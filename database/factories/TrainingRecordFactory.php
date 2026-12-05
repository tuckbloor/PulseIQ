<?php

namespace Database\Factories;

use App\Models\TrainingRecord;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TrainingRecord> */
class TrainingRecordFactory extends Factory
{
    public function definition(): array
    {
        return [
            'learner_id' => User::factory()->state(['quality_role' => 'reader']),
            'learner_name' => fn (array $attributes) => User::query()->whereKey($attributes['learner_id'])->firstOrFail()->name,
            'type' => 'training',
            'title' => fake()->sentence(4),
            'requirements' => fake()->paragraph(),
            'due_on' => today()->addWeek()->toDateString(),
            'status' => 'assigned',
        ];
    }
}
