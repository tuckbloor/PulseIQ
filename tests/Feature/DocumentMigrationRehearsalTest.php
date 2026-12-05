<?php

use App\Models\ControlledDocument;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

it('rehearses revision and vector import in an isolated database without changing the current installation', function () {
    $disk = Storage::fake('local');
    $disk->put('source/register.csv', "code,title,revision,status,filename\nMIG-001,Calibration,3,superseded,old.txt\nMIG-001,Calibration,4,published,current.txt");
    $disk->put('source/files/old.txt', 'Old cabinet Q-02.');
    $disk->put('source/files/current.txt', 'Put failed gauges into cabinet Q-03.');
    ControlledDocument::factory()->create(['code' => 'MIG-001']);
    DB::table('quality_ai_settings')->insert(['id' => 1, 'chat_model' => 'local-chat', 'embedding_model' => 'local-embed']);
    Http::fake([
        '*/api/tags' => Http::response(['models' => [['name' => 'local-embed', 'size' => 1]]]),
        '*/api/embed' => fn (Request $request) => Http::response(['embeddings' => array_fill(0, count($request['input']), [1, 0])]),
    ]);

    $this->artisan('quality:migration-rehearse', [
        'register' => $disk->path('source/register.csv'),
        'originals' => $disk->path('source/files'),
    ])->expectsOutput('Documents: 1. Revisions: 2. Published revisions indexed: 1 of 1.')->assertSuccessful();

    $this->assertDatabaseCount('controlled_documents', 1);
    $this->assertDatabaseCount('document_revisions', 0);
    $this->assertDatabaseCount('document_search_passages', 0);

    $folder = collect($disk->directories('migration-rehearsals'))->sole();
    $disk->assertExists($folder.'/reconciliation.json');
    $database = new PDO('sqlite:'.$disk->path($folder.'/database.sqlite'));
    $current = $database->query("SELECT number, path, published_at FROM document_revisions WHERE status = 'published'")->fetch(PDO::FETCH_ASSOC);
    expect($current['number'])->toBe(4)->and($current['published_at'])->toBeNull();
    expect($disk->get($folder.'/private/'.$current['path']))->toBe('Put failed gauges into cabinet Q-03.');
    expect($database->query('SELECT content FROM document_search_passages')->fetchAll(PDO::FETCH_COLUMN))
        ->toBe(['Put failed gauges into cabinet Q-03.']);
    expect(json_decode($disk->get($folder.'/reconciliation.json'), true)['reconciliation']['indexed'])->toBe(1);
});

it('refuses to create a rehearsal when the original file is missing', function () {
    $disk = Storage::fake('local');
    $disk->makeDirectory('source/files');
    $disk->put('source/register.csv', "code,title,revision,status,filename\nMIG-001,Calibration,1,draft,missing.txt");

    $this->artisan('quality:migration-rehearse', [
        'register' => $disk->path('source/register.csv'),
        'originals' => $disk->path('source/files'),
    ])->expectsOutputToContain('The original file was not supplied.')->assertFailed();

    expect($disk->directories('migration-rehearsals'))->toBe([]);
});
