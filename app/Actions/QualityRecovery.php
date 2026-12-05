<?php

namespace App\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PDO;
use RuntimeException;
use ZipArchive;

class QualityRecovery
{
    /** @return array{path: string, documents: int} */
    public function backup(): array
    {
        $this->requireZipSupport();
        $connection = DB::connection();
        if ($connection->getDriverName() !== 'sqlite') {
            throw new RuntimeException('Recovery bundles require the SQLite database driver.');
        }

        $storage = Storage::disk('local');
        $directory = $storage->path('quality-backups');
        if (! is_dir($directory) && ! mkdir($directory, 0700, true) && ! is_dir($directory)) {
            throw new RuntimeException('Could not create the private backup directory.');
        }

        $filename = now()->format('Ymd-His').'-'.Str::uuid();
        $snapshot = $directory.DIRECTORY_SEPARATOR.$filename.'.sqlite.tmp';
        $partial = $directory.DIRECTORY_SEPARATOR.$filename.'.zip.tmp';
        $destination = $directory.DIRECTORY_SEPARATOR.$filename.'.zip';

        try {
            $connection->statement('VACUUM INTO ?', [$snapshot]);
            $paths = $this->documentPaths($snapshot);
            $zip = $this->openZip($partial, ZipArchive::CREATE | ZipArchive::EXCL);

            try {
                $hashes = ['database.sqlite' => $this->addFile($zip, $snapshot, 'database.sqlite')];
                foreach ($paths as $path) {
                    $hashes[$path] = $this->addFile($zip, $storage->path($path), $path);
                }

                if (! $zip->addFromString('manifest.json', json_encode([
                    'format' => 1,
                    'created_at' => now()->toIso8601String(),
                    'sha256' => $hashes,
                ], JSON_THROW_ON_ERROR))) {
                    throw new RuntimeException('Could not add the backup manifest.');
                }
            } finally {
                if (! $zip->close()) {
                    throw new RuntimeException('Could not write the backup archive.');
                }
            }

            $documents = $this->verifyArchive($partial);
            if (! rename($partial, $destination)) {
                throw new RuntimeException('Could not publish the verified backup.');
            }

            return ['path' => $destination, 'documents' => $documents];
        } finally {
            foreach ([$snapshot, $partial] as $temporary) {
                if (is_file($temporary)) {
                    unlink($temporary);
                }
            }
        }
    }

    public function verify(string $filename): int
    {
        return $this->verifyArchive($this->backupPath($filename));
    }

    /** @return array{path: string, documents: int} */
    public function restore(string $filename): array
    {
        $archive = $this->backupPath($filename);
        $destination = Storage::disk('local')->path('quality-restores/'.now()->format('Ymd-His').'-'.Str::uuid());
        $staging = $destination.'.partial';
        if (! mkdir($staging, 0700, true)) {
            throw new RuntimeException('Could not create an isolated restore folder.');
        }

        $documents = $this->verifyArchive($archive, $staging);
        if (! rename($staging, $destination)) {
            throw new RuntimeException('Could not rename the verified restore folder.');
        }

        return ['path' => $destination, 'documents' => $documents];
    }

    private function backupPath(string $filename): string
    {
        $this->requireZipSupport();
        if (! preg_match('/\A\d{8}-\d{6}-[a-f0-9-]{36}\.zip\z/', $filename)) {
            throw new RuntimeException('Use the ZIP filename from the private backup directory.');
        }

        return Storage::disk('local')->path('quality-backups/'.$filename);
    }

    private function verifyArchive(string $path, ?string $restoreDirectory = null): int
    {
        $staging = $restoreDirectory === null ? dirname($path).DIRECTORY_SEPARATOR.Str::uuid().'.restore.tmp' : $restoreDirectory.DIRECTORY_SEPARATOR.'database.sqlite';
        $restored = [$staging];
        $complete = false;

        try {
            $zip = $this->openZip($path, ZipArchive::RDONLY | ZipArchive::CHECKCONS);
            $manifest = $zip->getFromName('manifest.json', 0, ZipArchive::FL_UNCHANGED);
            $data = is_string($manifest) ? json_decode($manifest, true) : null;
            if (($data['format'] ?? null) !== 1 || ! is_array($data['sha256'] ?? null)) {
                throw new RuntimeException('The backup manifest is invalid.');
            }

            $this->restoreEntry($zip, 'database.sqlite', $staging, $data['sha256']['database.sqlite'] ?? null);
            $paths = $this->documentPaths($staging);

            if (count($data['sha256']) !== count($paths) + 1 || $zip->numFiles !== count($paths) + 2) {
                throw new RuntimeException('The backup database and archive contain different files.');
            }

            $documentsDirectory = $restoreDirectory === null ? null : $restoreDirectory.DIRECTORY_SEPARATOR.'controlled-documents';
            if ($documentsDirectory !== null && ! mkdir($documentsDirectory, 0700)) {
                throw new RuntimeException('Could not create the controlled documents restore folder.');
            }

            $temporaryDocument = $staging.'.document';
            try {
                foreach ($paths as $entry) {
                    $document = $documentsDirectory === null ? $temporaryDocument : $documentsDirectory.DIRECTORY_SEPARATOR.basename($entry);
                    $restored[] = $document;
                    $this->restoreEntry($zip, $entry, $document, $data['sha256'][$entry] ?? null);
                }
            } finally {
                if (is_file($temporaryDocument)) {
                    unlink($temporaryDocument);
                }
            }

            $complete = true;

            return count($paths);
        } finally {
            if (isset($zip)) {
                $zip->close();
            }
            if ($restoreDirectory === null || ! $complete) {
                foreach (array_unique($restored) as $file) {
                    if (is_file($file)) {
                        unlink($file);
                    }
                }
                if ($restoreDirectory !== null) {
                    if (isset($documentsDirectory) && is_dir($documentsDirectory)) {
                        rmdir($documentsDirectory);
                    }
                    rmdir($restoreDirectory);
                }
            }
        }
    }

    /** @return list<string> */
    private function documentPaths(string $database): array
    {
        $pdo = new PDO('sqlite:'.$database);
        $pdo->exec('PRAGMA query_only = ON');
        $integrity = $pdo->query('PRAGMA integrity_check');
        $foreignKeys = $pdo->query('PRAGMA foreign_key_check');
        if ($integrity === false || $foreignKeys === false
            || $integrity->fetchAll(PDO::FETCH_COLUMN) !== ['ok'] || $foreignKeys->fetch() !== false) {
            throw new RuntimeException('The backup database failed integrity or foreign-key verification.');
        }

        $documents = $pdo->query('SELECT DISTINCT path FROM document_revisions ORDER BY path');
        if ($documents === false) {
            throw new RuntimeException('The backup document register could not be read.');
        }

        $paths = [];
        foreach ($documents->fetchAll(PDO::FETCH_COLUMN) as $path) {
            if (! is_string($path) || ! preg_match('~\Acontrolled-documents/[a-zA-Z0-9][a-zA-Z0-9._-]*\z~', $path)) {
                throw new RuntimeException('A controlled document has an invalid storage path.');
            }
            $paths[] = $path;
        }

        return $paths;
    }

    private function requireZipSupport(): void
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('The PHP ZIP extension is required for recovery bundles.');
        }
    }

    private function openZip(string $path, int $flags): ZipArchive
    {
        $zip = new ZipArchive;
        if ($zip->open($path, $flags) !== true) {
            throw new RuntimeException('Could not open the recovery archive.');
        }

        return $zip;
    }

    private function addFile(ZipArchive $zip, string $source, string $entry): string
    {
        if (! is_file($source) || ($hash = hash_file('sha256', $source)) === false || ! $zip->addFile($source, $entry)) {
            throw new RuntimeException("Could not back up {$entry}.");
        }

        return $hash;
    }

    private function restoreEntry(ZipArchive $zip, string $entry, string $destination, mixed $expectedHash): void
    {
        if (! is_string($expectedHash) || ($source = $zip->getStream($entry)) === false) {
            throw new RuntimeException("The archive is missing {$entry} or its checksum.");
        }

        try {
            $output = fopen($destination, 'wb');
            if ($output === false) {
                throw new RuntimeException('Could not open the isolated restore file.');
            }

            try {
                $bytes = stream_copy_to_stream($source, $output);
            } finally {
                fclose($output);
            }
        } finally {
            fclose($source);
        }

        if ($bytes === false || hash_file('sha256', $destination) !== $expectedHash) {
            throw new RuntimeException("Checksum verification failed for {$entry}.");
        }
    }
}
