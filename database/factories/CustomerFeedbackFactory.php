<?php

namespace Database\Factories;

use App\Models\CustomerFeedback;
use App\Models\QualityCustomer;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CustomerFeedback> */
class CustomerFeedbackFactory extends Factory
{
    public function definition(): array
    {
        return [
            'quality_customer_id' => QualityCustomer::factory(),
            'reported_by' => User::factory()->state(['quality_role' => 'manager']),
            'type' => 'complaint',
            'title' => fake()->sentence(4),
            'description' => fake()->paragraph(),
            'received_on' => today()->toDateString(),
            'due_on' => today()->addWeek()->toDateString(),
        ];
    }
}
