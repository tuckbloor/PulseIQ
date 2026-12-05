<?php

namespace App\Actions;

use App\Models\ControlledDocument;
use App\Models\DocumentRevision;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class DocumentMigrationRehearsal
{
    public function __construct(private DocumentMigrationPreview $preview, private DocumentSearch $search) {}

    /** @return array{path: string, documents: int, revisions: int, published: int, indexed: int} */
    public function run(string $register, string $originals): array
    {
        if (! is_file($register) || ! is_dir($originals) || filesize($register) > 262_144) {
            throw new RuntimeException('Supply a CSV register up to 256 KB and a folder containing its original files.');
        }

        $files = collect(new \FilesystemIterator($originals, \FilesystemIterator::SKIP_DOTS))
            ->filter(fn (\SplFileInfo $file): bool => $file->isFile() && ! $file->isLink()
                && in_array(strtolower($file->getExtension()), ['pdf', 'docx', 'xlsx', 'pptx', 'csv', 'txt'], true))
            ->mapWithKeys(fn (\SplFileInfo $file): array => [$file->getFilename() => new UploadedFile($file->getPathname(), $file->getFilename(), test: true)]);
        if ($files->count() > 250 || $files->contains(fn (UploadedFile $file): bool => $file->getSize() > 2_097_152)) {
            throw new RuntimeException('Use at most 250 files, with a 2 MB limit per file.');
        }

        $report = $this->preview->inspect(new UploadedFile($register, 'register.csv', test: true), array_values($files->all()), checkExisting: false);
        if ($report['blocked'] > 0) {
            $first = collect($report['rows'])->first(fn (array $row): bool => $row['issues'] !== []);
            throw new RuntimeException("Register has {$report['blocked']} blocked revision(s). Record {$first['record']}: ".implode(' ', $first['issues']));
        }

        $selection = DB::table('quality_ai_settings')->where('id', 1)->first(['chat_model', 'embedding_model']);
        $published = array_values(array_filter($report['rows'], fn (array $row): bool => $row['status'] === 'published'));
        if ($published !== [] && $selection === null) {
            throw new RuntimeException('Select an embedding model in AI settings before rehearsing published documents.');
        }

        $staging = Storage::disk('local')->path('migration-rehearsals/'.now()->format('Ymd-His').'-'.Str::uuid());
        $private = $staging.'/private';
        if (! mkdir($private.'/controlled-documents', 0700, true) || ! touch($staging.'/database.sqlite')) {
            throw new RuntimeException('Could not create the isolated rehearsal folder.');
        }

        $sourceConnection = DB::getDefaultConnection();
        $sourceDisk = config('filesystems.disks.local.root');
        $sourceCache = config('cache.default');
        $connection = 'migration_rehearsal';
        config([
            "database.connections.{$connection}" => [...config('database.connections.sqlite'), 'url' => null, 'database' => $staging.'/database.sqlite', 'foreign_key_constraints' => true],
            'filesystems.disks.local.root' => $private,
            'cache.default' => 'array',
        ]);
        Storage::forgetDisk('local');

        try {
            if (Artisan::call('migrate', ['--database' => $connection, '--force' => true, '--no-interaction' => true]) !== 0) {
                throw new RuntimeException('Could not migrate the isolated rehearsal database.');
            }

            DB::setDefaultConnection($connection);
            if ($selection !== null) {
                DB::table('quality_ai_settings')->insert(['id' => 1, ...(array) $selection]);
            }

            $originalFiles = $files->keyBy(fn (UploadedFile $file): string => mb_strtolower($file->getClientOriginalName()));
            $revisions = DB::transaction(function () use ($report, $originalFiles): array {
                $indexed = [];
                foreach (collect($report['rows'])->groupBy('code') as $code => $rows) {
                    $latest = $rows->sortByDesc(fn (array $row): int => (int) $row['revision'])->first();
                    $document = ControlledDocument::create(['code' => $code, 'title' => $latest['title']]);
                    foreach ($rows as $row) {
                        $original = $originalFiles->get(mb_strtolower($row['filename']));
                        $path = 'controlled-documents/'.Str::uuid().'.'.strtolower($original->getClientOriginalExtension());
                        if (! copy($original->getPathname(), Storage::disk('local')->path($path))) {
                            throw new RuntimeException("Could not copy the original for CSV record {$row['record']}.");
                        }
                        $revision = $document->revisions()->create([
                            'number' => (int) $row['revision'], 'status' => $row['status'],
                            'filename' => $row['filename'], 'path' => $path,
                            'summary' => 'Imported into an isolated migration rehearsal. Source approvals and dates were not supplied.',
                        ]);
                        if ($revision->status === 'published') {
                            $indexed[] = $revision->id;
                        }
                    }
                }

                return $indexed;
            });

            foreach ($revisions as $revisionId) {
                $this->search->index($revisionId);
            }
            $indexed = DB::table('document_search_indexes')->where('status', 'ready')->count();
            $result = [
                'documents' => ControlledDocument::count(),
                'revisions' => DocumentRevision::count(),
                'published' => count($revisions),
                'indexed' => $indexed,
            ];
            $report['reconciliation'] = $result;
            $report['index_failures'] = DB::table('document_search_indexes')->where('status', 'failed')->get(['revision_id', 'message']);
            $report['scope'] = 'Isolated rehearsal only. Source approvals, dates, user permissions and linked QMS records were not imported.';
            $reportPath = $staging.'/reconciliation.json';
            if (file_put_contents($reportPath.'.partial', json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)) === false
                || ! rename($reportPath.'.partial', $reportPath)) {
                throw new RuntimeException('Could not save the rehearsal reconciliation report.');
            }
        } finally {
            DB::setDefaultConnection($sourceConnection);
            DB::purge($connection);
            config([
                "database.connections.{$connection}" => null,
                'filesystems.disks.local.root' => $sourceDisk,
                'cache.default' => $sourceCache,
            ]);
            Storage::forgetDisk('local');
        }

        return ['path' => $staging, ...$result];
    }
}
