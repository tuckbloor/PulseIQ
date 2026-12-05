<?php

namespace Database\Factories;

use App\Models\Nonconformance;
use App\Models\QualitySupplier;
use App\Models\SupplierIncident;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SupplierIncident> */
class SupplierIncidentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'quality_supplier_id' => QualitySupplier::factory(),
            'nonconformance_id' => Nonconformance::factory(),
            'order_reference' => fake()->bothify('PO-####'),
        ];
    }
}
