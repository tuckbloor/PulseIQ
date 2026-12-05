<?php

namespace App\Console\Commands;

use App\Actions\DocumentMigrationRehearsal;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use RuntimeException;

#[Signature('quality:migration-rehearse {register : Path to the normalized CSV register} {originals : Folder containing the original files}')]
#[Description('Rehearse a normalized document import in a separate SQLite database')]
class QualityMigrationRehearse extends Command
{
    public function handle(DocumentMigrationRehearsal $rehearsal): int
    {
        try {
            $result = $rehearsal->run((string) $this->argument('register'), (string) $this->argument('originals'));
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info('Isolated rehearsal saved to '.$result['path']);
        $this->info("Documents: {$result['documents']}. Revisions: {$result['revisions']}. Published revisions indexed: {$result['indexed']} of {$result['published']}.");

        return $result['indexed'] === $result['published'] ? self::SUCCESS : self::FAILURE;
    }
}
