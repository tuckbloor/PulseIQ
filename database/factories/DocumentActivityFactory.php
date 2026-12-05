<?php

namespace Database\Factories;

use App\Models\DocumentActivity;
use App\Models\DocumentRevision;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<DocumentActivity> */
class DocumentActivityFactory extends Factory
{
    public function definition(): array
    {
        return [
            'document_revision_id' => DocumentRevision::factory(),
            'actor_id' => fn (array $attributes) => DocumentRevision::query()->whereKey($attributes['document_revision_id'])->firstOrFail()->author_id,
            'actor_name' => fn (array $attributes) => DocumentRevision::query()->whereKey($attributes['document_revision_id'])->firstOrFail()->document->owner->name ?? 'Former user',
            'action' => 'Draft uploaded',
        ];
    }
}
