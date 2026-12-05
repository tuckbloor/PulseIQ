<?php

namespace Database\Seeders;

use App\Models\QualityCustomer;
use App\Models\QualitySupplier;
use Illuminate\Database\Seeder;

class SupplierAndCustomerSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            return;
        }

        QualitySupplier::firstOrCreate(['code' => 'DEMO-SUP-01'], [
            'name' => 'Example components supplier',
            'scope' => 'Sample hardware and inspection records.',
            'status' => 'pending',
        ]);

        QualityCustomer::firstOrCreate(['code' => 'DEMO-CUST-01'], [
            'name' => 'Example customer',
        ]);
    }
}
