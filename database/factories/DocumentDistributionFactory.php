<?php

namespace Database\Factories;

use App\Models\DocumentDistribution;
use App\Models\DocumentRevision;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<DocumentDistribution> */
class DocumentDistributionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'document_revision_id' => DocumentRevision::factory()->state(['status' => 'published', 'published_at' => now()]),
            'recipient_id' => User::factory()->state(['quality_role' => 'reader']),
            'recipient_name' => fn (array $attributes) => User::query()->whereKey($attributes['recipient_id'])->firstOrFail()->name,
            'due_on' => today()->addWeek()->toDateString(),
        ];
    }
}
