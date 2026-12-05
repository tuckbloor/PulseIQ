<?php

namespace Database\Seeders;

use App\Models\QualityAudit;
use App\Models\QualityRisk;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class AuditAndRiskSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            return;
        }

        $manager = User::query()->where('quality_role', 'manager')->orderBy('id')->first();
        if ($manager === null) {
            return;
        }

        DB::transaction(function () use ($manager): void {
            $audit = QualityAudit::firstOrCreate(['title' => 'Example: work instruction audit'], [
                'scope' => 'Check controlled instructions and inspection sign-offs at one workstation.',
                'auditor_id' => $manager->id, 'auditor_name' => $manager->name,
                'scheduled_on' => today()->addWeek()->toDateString(),
            ]);
            if ($audit->wasRecentlyCreated) {
                $audit->checks()->createMany([
                    ['question' => 'Is the current work instruction available at the station?'],
                    ['question' => 'Do the inspection records include the required sign-off?'],
                ]);
            }

            QualityRisk::firstOrCreate(['title' => 'Example: outdated instructions at workstations'], [
                'description' => 'An outdated procedure may lead to inconsistent inspections.',
                'owner_id' => $manager->id, 'owner_name' => $manager->name,
                'likelihood' => 2, 'impact' => 4, 'review_due_on' => today()->addWeeks(2)->toDateString(),
            ]);
        }, 3);
    }
}
