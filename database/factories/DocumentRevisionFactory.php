<?php

namespace Database\Factories;

use App\Models\ControlledDocument;
use App\Models\DocumentRevision;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<DocumentRevision> */
class DocumentRevisionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'controlled_document_id' => ControlledDocument::factory(),
            'number' => 1,
            'status' => 'draft',
            'filename' => 'procedure.txt',
            'path' => 'controlled-documents/'.Str::uuid().'.txt',
            'summary' => fake()->sentence(),
            'author_id' => fn (array $attributes) => ControlledDocument::query()->whereKey($attributes['controlled_document_id'])->firstOrFail()->owner_id,
        ];
    }
}
