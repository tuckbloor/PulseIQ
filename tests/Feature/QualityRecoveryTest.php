<?php

use App\Actions\QualityRecovery;
use App\Models\ControlledDocument;
use App\Models\DocumentDistribution;
use App\Models\DocumentRevision;
use App\Models\Nonconformance;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    if (! class_exists(ZipArchive::class)) {
        $this->markTestSkipped('The PHP ZIP extension is required for the recovery tests.');
    }
});

it('rehearses an older database upgrade and restores document bytes, access and audit history', function () {
    $disk = Storage::fake('local');
    $disk->put('older.sqlite', '');
    $original = DB::getDefaultConnection();
    config(['database.connections.recovery_fixture' => [
        ...config('database.connections.sqlite'), 'url' => null, 'database' => $disk->path('older.sqlite'),
    ]]);

    try {
        DB::setDefaultConnection('recovery_fixture');
        $olderMigrations = collect(glob(database_path('migrations/*.php')))
            ->reject(fn (string $path): bool => str_contains($path, 'saved_quality_reports') || str_contains($path, 'quality_workflow_settings'))
            ->values()->all();
        expect(Artisan::call('migrate', ['--path' => $olderMigrations, '--realpath' => true]))->toBe(0);

        $author = User::factory()->create(['quality_role' => 'author']);
        $reader = User::factory()->create(['quality_role' => 'reader']);
        $otherReader = User::factory()->create(['quality_role' => 'reader']);
        $document = ControlledDocument::factory()->create(['owner_id' => $author->id]);
        $revision = DocumentRevision::factory()->for($document, 'document')->create(['status' => 'published', 'published_at' => now()]);
        DocumentDistribution::factory()->create(['document_revision_id' => $revision->id, 'recipient_id' => $reader->id]);
        $revision->activities()->create(['actor_id' => $author->id, 'actor_name' => $author->name, 'action' => 'Published']);
        $record = Nonconformance::factory()->create();
        $contents = "Inspection procedure\nRevision one";
        $disk->put($revision->path, $contents);

        expect(Artisan::call('migrate'))->toBe(0);

        $recovery = app(QualityRecovery::class);
        $backup = $recovery->backup();
        expect($backup['documents'])->toBe(1)->and($recovery->verify(basename($backup['path'])))->toBe(1);

        $restore = $recovery->restore(basename($backup['path']));
        expect($restore['documents'])->toBe(1);
        expect(file_get_contents($restore['path'].'/'.$revision->path))->toBe($contents);
        $disk->delete($revision->path);
        $disk->put($revision->path, file_get_contents($restore['path'].'/'.$revision->path));

        config(['database.connections.restored_fixture' => [
            ...config('database.connections.recovery_fixture'), 'database' => $restore['path'].'/database.sqlite',
        ]]);
        DB::setDefaultConnection('restored_fixture');

        $this->assertDatabaseHas('nonconformances', ['id' => $record->id, 'title' => $record->title]);
        $this->assertDatabaseHas('document_activities', ['document_revision_id' => $revision->id, 'action' => 'Published']);
        $this->assertDatabaseHas('migrations', ['migration' => '2026_12_04_205948_create_saved_quality_reports_table']);

        $download = route('documents.download', [$document, $revision]);
        $result = $this->actingAs(User::findOrFail($reader->id))->get($download)->assertOk();
        expect($result->streamedContent())->toBe($contents);
        $this->actingAs(User::findOrFail($otherReader->id))->get($download)->assertForbidden();
    } finally {
        DB::setDefaultConnection($original);
        DB::purge('restored_fixture');
        DB::purge('recovery_fixture');
    }
});

it('rejects missing source documents and refuses to publish an incomplete backup', function () {
    $disk = Storage::fake('local');
    $disk->put('missing.sqlite', '');
    $original = DB::getDefaultConnection();
    config(['database.connections.recovery_fixture' => [
        ...config('database.connections.sqlite'), 'url' => null, 'database' => $disk->path('missing.sqlite'),
    ]]);

    try {
        DB::setDefaultConnection('recovery_fixture');
        expect(Artisan::call('migrate'))->toBe(0);
        DocumentRevision::factory()->create();

        $this->artisan('quality:recovery')->expectsOutputToContain('Could not back up controlled-documents/')->assertFailed();
        expect($disk->files('quality-backups'))->toBe([]);
    } finally {
        DB::setDefaultConnection($original);
        DB::purge('recovery_fixture');
    }
});

it('rejects a recovery archive when a controlled file no longer matches its checksum', function () {
    $disk = Storage::fake('local');
    $disk->put('tamper.sqlite', '');
    $original = DB::getDefaultConnection();
    config(['database.connections.recovery_fixture' => [
        ...config('database.connections.sqlite'), 'url' => null, 'database' => $disk->path('tamper.sqlite'),
    ]]);

    try {
        DB::setDefaultConnection('recovery_fixture');
        expect(Artisan::call('migrate'))->toBe(0);
        $revision = DocumentRevision::factory()->create();
        $disk->put($revision->path, 'Controlled original');

        $backup = app(QualityRecovery::class)->backup();
        $archive = new ZipArchive;
        expect($archive->open($backup['path']))->toBeTrue();
        $archive->addFromString($revision->path, 'Corrupted copy');
        $archive->close();

        $this->artisan('quality:recovery', ['--verify' => basename($backup['path'])])
            ->expectsOutputToContain('Checksum verification failed')->assertFailed();
        $this->artisan('quality:recovery', ['--restore' => basename($backup['path'])])
            ->expectsOutputToContain('Checksum verification failed')->assertFailed();
        expect($disk->files('quality-backups'))->toHaveCount(1);
        expect($disk->directories('quality-restores'))->toBe([]);
    } finally {
        DB::setDefaultConnection($original);
        DB::purge('recovery_fixture');
    }
});
