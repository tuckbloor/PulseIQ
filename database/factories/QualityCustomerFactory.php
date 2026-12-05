<?php

namespace Database\Factories;

use App\Models\QualityCustomer;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<QualityCustomer> */
class QualityCustomerFactory extends Factory
{
    public function definition(): array
    {
        return [
            'code' => fake()->unique()->bothify('ACCT-####'),
            'name' => fake()->company(),
        ];
    }
}
