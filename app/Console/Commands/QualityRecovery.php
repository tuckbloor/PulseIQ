<?php

namespace App\Console\Commands;

use App\Actions\QualityRecovery as Recovery;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use RuntimeException;

#[Signature('quality:recovery {--verify= : Verify an existing backup by ZIP filename} {--restore= : Restore an existing backup into a new private folder}')]
#[Description('Create and verify a private SQLite and controlled-document backup')]
class QualityRecovery extends Command
{
    public function handle(Recovery $recovery): int
    {
        $filename = $this->option('verify');
        $restore = $this->option('restore');

        try {
            if ($this->input->hasParameterOption('--verify') && ! is_string($filename)) {
                throw new RuntimeException('Provide the ZIP filename with --verify.');
            }

            if ($this->input->hasParameterOption('--restore') && (! is_string($restore) || $this->input->hasParameterOption('--verify'))) {
                throw new RuntimeException('Provide a ZIP filename with --restore and use it on its own.');
            }

            if (is_string($restore)) {
                $result = $recovery->restore($restore);
                $documents = $result['documents'];
                $this->info('Verified restore saved to '.$result['path']);
            } elseif (is_string($filename)) {
                $documents = $recovery->verify($filename);
            } else {
                $backup = $recovery->backup();
                $documents = $backup['documents'];
                $this->info('Backup saved to '.$backup['path']);
            }
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info("Isolated restore verified. SQLite integrity and foreign keys passed. {$documents} controlled file(s) verified.");

        return self::SUCCESS;
    }
}
