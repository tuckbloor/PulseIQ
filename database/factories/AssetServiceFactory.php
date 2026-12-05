<?php

namespace Database\Factories;

use App\Models\AssetService;
use App\Models\QualityAsset;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<AssetService> */
class AssetServiceFactory extends Factory
{
    public function definition(): array
    {
        return [
            'quality_asset_id' => QualityAsset::factory(),
            'type' => 'calibration',
            'instructions' => fake()->paragraph(),
            'assignee_id' => User::factory()->state(['quality_role' => 'author']),
            'assignee_name' => fn (array $attributes) => User::query()->whereKey($attributes['assignee_id'])->firstOrFail()->name,
            'due_on' => today()->addWeek()->toDateString(),
        ];
    }
}
