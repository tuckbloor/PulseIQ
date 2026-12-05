<?php

use App\Models\ControlledDocument;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

it('reconciles document rows, files and indexability without writing records or calling Ollama', function () {
    $disk = Storage::fake('local');
    Http::fake();
    $admin = User::factory()->create(['quality_role' => 'manager']);
    ControlledDocument::factory()->create(['code' => 'EXISTING']);

    $register = UploadedFile::fake()->createWithContent('register.csv', implode("\n", [
        "\xEF\xBB\xBFcode,title,revision,status,filename",
        'SOP-ONE,First,1,superseded,old.txt',
        'sop-one,First,2,published,current.txt',
        'SOP-TWO,Second,1,published,empty.txt',
        'EXISTING,Conflicts,1,draft,missing.txt',
        'DUPE,Duplicate,1,published,old.txt',
        'DUPE,Duplicate,1,published,old.txt',
    ]));
    $files = array_map(
        fn (string $name, string $text) => UploadedFile::fake()->createWithContent($name, $text),
        ['old.txt', 'current.txt', 'empty.txt', 'unused.txt'],
        ['Archived procedure.', 'Approved current procedure.', " \n\t ", 'An unmatched file.'],
    );
    $this->actingAs($admin)->get(route('document-migration.index'))
        ->assertInertia(fn (Assert $page) => $page->component('DocumentMigration'));
    $this->post(route('document-migration.preview'), ['register' => $register, 'files' => $files], ['Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('ready', 2)->assertJsonPath('blocked', 4)
        ->assertJsonPath('rows.1.code', 'SOP-ONE')->assertJsonPath('rows.1.warnings.0', 'Verify the original approval evidence before importing as published.')
        ->assertJsonPath('rows.2.issues.0', 'The published file cannot be indexed: No searchable text was found. Scanned PDFs need OCR first.')
        ->assertJsonPath('rows.3.issues.0', 'This document code already exists in PulseIQ.')
        ->assertJsonPath('rows.3.issues.1', 'The original file was not supplied.')
        ->assertJsonPath('rows.4.issues.0', 'This document code and revision appear more than once.')
        ->assertJsonPath('rows.4.issues.1', 'More than one revision is marked published for this document.')
        ->assertJsonPath('unused_files.0', 'unused.txt');
    $this->assertDatabaseCount('controlled_documents', 1);
    $this->assertDatabaseCount('document_revisions', 0);
    expect($disk->allFiles())->toBe([]);
    Http::assertNothingSent();
});

it('restricts preview to administrators and rejects unrecognised register headers', function () {
    $reader = User::factory()->create(['quality_role' => 'reader']);
    $this->actingAs($reader)->get(route('document-migration.index'))->assertForbidden();
    $this->postJson(route('document-migration.preview'))->assertForbidden();

    $this->actingAs(User::factory()->create(['quality_role' => 'manager']))
        ->post(route('document-migration.preview'), [
            'register' => UploadedFile::fake()->createWithContent('register.csv', "Code,Unexpected\nA,B"),
        ], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors('register');
});
