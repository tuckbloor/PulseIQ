<?php

namespace Database\Seeders;

use App\Models\QualityAsset;
use App\Models\TrainingRecord;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class TrainingAndAssetSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            return;
        }

        DB::transaction(function (): void {
            $asset = QualityAsset::firstOrCreate(['tag' => 'DEMO-EQ-001'], [
                'name' => 'Example inspection gauge',
                'location' => 'Training area',
            ]);
            $manager = User::query()->where('quality_role', 'manager')->orderBy('id')->first();
            if ($manager === null) {
                return;
            }

            $asset->services()->firstOrCreate(['type' => 'calibration'], [
                'instructions' => 'Review a sample calibration record and record the result.',
                'assignee_id' => $manager->id, 'assignee_name' => $manager->name,
                'due_on' => today()->addWeek()->toDateString(), 'repeat_every_days' => 90,
            ]);

            $learner = User::query()->whereIn('quality_role', ['author', 'reviewer', 'reader'])->orderBy('id')->first();
            if ($learner !== null) {
                TrainingRecord::firstOrCreate(['title' => 'Example: gauge handling competency', 'learner_id' => $learner->id], [
                    'learner_name' => $learner->name, 'type' => 'qualification', 'assigned_by' => $manager->id,
                    'requirements' => 'Demonstrate safe handling and inspection record entry.',
                    'status' => 'assigned', 'due_on' => today()->addWeek()->toDateString(),
                ]);
            }
        }, 3);
    }
}
