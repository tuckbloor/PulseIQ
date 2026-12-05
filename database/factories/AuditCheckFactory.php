<?php

namespace Database\Factories;

use App\Models\AuditCheck;
use App\Models\QualityAudit;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<AuditCheck> */
class AuditCheckFactory extends Factory
{
    public function definition(): array
    {
        return ['quality_audit_id' => QualityAudit::factory(), 'question' => fake()->sentence()];
    }
}
