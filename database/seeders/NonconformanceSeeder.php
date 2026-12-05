<?php

namespace Database\Seeders;

use App\Actions\NonconformanceWorkflow;
use App\Models\Nonconformance;
use App\Models\User;
use Illuminate\Database\Seeder;

class NonconformanceSeeder extends Seeder
{
    public function run(NonconformanceWorkflow $workflow): void
    {
        $title = 'Example: inspection checklist missing a sign-off';
        if (! app()->environment('local') || Nonconformance::where('title', $title)->exists()) {
            return;
        }

        $reporter = User::query()->where('quality_role', 'manager')->orderBy('id')->first();
        if ($reporter === null) {
            $this->command?->warn('The sample NCR needs an administrator in the local workspace.');

            return;
        }

        $workflow->report($reporter, [
            'title' => $title,
            'description' => 'During a sample process review, a completed inspection checklist was found without its required sign-off.',
            'severity' => 'minor',
            'occurred_on' => today()->toDateString(),
        ]);
    }
}
