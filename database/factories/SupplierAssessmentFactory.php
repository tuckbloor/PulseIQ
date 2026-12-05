<?php

namespace Database\Factories;

use App\Models\QualitySupplier;
use App\Models\SupplierAssessment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SupplierAssessment> */
class SupplierAssessmentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'quality_supplier_id' => QualitySupplier::factory()->state(['status' => 'approved', 'next_review_on' => today()->addMonth()->toDateString()]),
            'assessor_id' => User::factory()->state(['quality_role' => 'manager']),
            'assessor_name' => fn (array $attributes) => User::query()->whereKey($attributes['assessor_id'])->firstOrFail()->name,
            'period_from' => today()->subMonth()->toDateString(),
            'period_to' => today()->toDateString(),
            'deliveries' => 20, 'on_time_deliveries' => 19, 'rejected_deliveries' => 1,
            'decision' => 'approved', 'next_review_on' => today()->addMonth()->toDateString(),
            'evidence' => 'Delivery and inspection records reviewed.',
        ];
    }
}
