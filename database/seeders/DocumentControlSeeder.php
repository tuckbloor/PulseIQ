<?php

namespace Database\Seeders;

use App\Actions\DocumentWorkflow;
use App\Models\ControlledDocument;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;

class DocumentControlSeeder extends Seeder
{
    public function run(DocumentWorkflow $workflow): void
    {
        if (! app()->environment('local') || ControlledDocument::where('code', 'DEMO-SOP-001')->exists()) {
            return;
        }

        $owner = User::query()->whereIn('quality_role', ['author', 'manager'])->orderBy('id')->first();
        if (! $owner) {
            $this->command?->warn('Assign an author or manager in the local workspace before seeding a sample draft.');

            return;
        }

        $workflow->create(
            $owner,
            'DEMO-SOP-001',
            'Equipment inspection example',
            UploadedFile::fake()->createWithContent('equipment-inspection.txt', "Example procedure for workflow training.\n"),
            'Sample draft for practising independent review and controlled distribution.',
        );
    }
}
