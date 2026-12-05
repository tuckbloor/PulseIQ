<?php

namespace Database\Factories;

use App\Models\Nonconformance;
use App\Models\NonconformanceActivity;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<NonconformanceActivity> */
class NonconformanceActivityFactory extends Factory
{
    public function definition(): array
    {
        return [
            'nonconformance_id' => Nonconformance::factory(),
            'actor_id' => fn (array $attributes) => Nonconformance::query()->whereKey($attributes['nonconformance_id'])->firstOrFail()->reporter_id,
            'actor_name' => fn (array $attributes) => Nonconformance::query()->whereKey($attributes['nonconformance_id'])->firstOrFail()->reporter_name,
            'event' => 'Non-conformance reported',
        ];
    }
}
