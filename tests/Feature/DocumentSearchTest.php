<?php

use App\Actions\DocumentSearch;
use App\Jobs\IndexDocumentRevision;
use App\Models\ControlledDocument;
use App\Models\DocumentDistribution;
use App\Models\DocumentRevision;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

function configureDocumentSearchModel(string $model = 'local-embed:latest'): void
{
    DB::table('quality_ai_settings')->upsert([
        'id' => 1, 'chat_model' => 'local-chat:latest', 'embedding_model' => $model,
    ], ['id'], ['embedding_model']);

    Http::fake([
        '*/api/tags' => Http::response(['models' => [['name' => $model, 'size' => 100]]]),
        '*/api/embed' => fn (Request $request) => Http::response([
            'embeddings' => array_map(
                fn (string $text): array => str_contains($text, 'calibration') ? [1, 0] : [0, 1],
                $request['input'],
            ),
        ]),
    ]);
}

it('indexes approved text and searches only revisions the reader can open', function () {
    Storage::fake('local');
    configureDocumentSearchModel();
    $reader = User::factory()->create(['quality_role' => 'reader']);
    $unassigned = User::factory()->create();
    $visible = DocumentRevision::factory()->create(['status' => 'published']);
    $hidden = DocumentRevision::factory()->create(['status' => 'published']);
    $draft = DocumentRevision::factory()->create();
    Storage::disk('local')->put($visible->path, 'If calibration fails, quarantine the equipment and inform the quality team.');
    Storage::disk('local')->put($hidden->path, 'Restricted calibration exception.');
    Storage::disk('local')->put($draft->path, 'Draft calibration guidance.');
    DocumentDistribution::factory()->create(['document_revision_id' => $visible->id, 'recipient_id' => $reader->id]);

    $search = app(DocumentSearch::class);
    foreach ([$visible, $hidden, $draft] as $revision) {
        $search->index($revision->id);
    }

    $this->assertDatabaseCount('document_search_passages', 2);
    $this->actingAs($reader)->get(route('documents.search', ['q' => 'What if calibration fails?']))
        ->assertInertia(fn (Assert $page) => $page->component('documents/Search')->has('results', 1)
            ->where('results.0.revision_id', $visible->id)->where('index', null));
    $this->post(route('documents.reindex'))->assertForbidden();
    $this->actingAs($unassigned)->get(route('documents.search', ['q' => 'calibration']))->assertForbidden();

    $visible->update(['status' => 'superseded']);
    $this->actingAs($reader)->get(route('documents.search', ['q' => 'calibration']))
        ->assertInertia(fn (Assert $page) => $page->has('results', 0));
});

it('retires the prior index on publication and queues the approved replacement', function () {
    Queue::fake();
    Storage::fake('local');
    configureDocumentSearchModel();
    $admin = User::factory()->create(['quality_role' => 'manager']);
    $document = ControlledDocument::factory()->create(['owner_id' => $admin->id]);
    $old = DocumentRevision::factory()->for($document, 'document')->create(['status' => 'published']);
    $replacement = DocumentRevision::factory()->for($document, 'document')->create(['number' => 2, 'status' => 'approved']);
    Storage::disk('local')->put($old->path, 'Old calibration procedure.');
    app(DocumentSearch::class)->index($old->id);
    $this->assertDatabaseHas('document_search_indexes', ['revision_id' => $old->id, 'status' => 'ready']);

    $this->actingAs($admin)->post(route('documents.publish', [$document, $replacement]), [
        'recipient_ids' => [$admin->id], 'due_on' => today()->toDateString(),
    ])->assertSessionHasNoErrors()->assertRedirect();

    $this->assertDatabaseMissing('document_search_indexes', ['revision_id' => $old->id]);
    $this->assertDatabaseMissing('document_search_passages', ['revision_id' => $old->id]);
    Queue::assertPushed(IndexDocumentRevision::class, fn (IndexDocumentRevision $job): bool => $job->revisionId === $replacement->id && $job->afterCommit);
});

it('surfaces extraction failures and stops serving vectors from a previous embedding model', function () {
    Storage::fake('local');
    configureDocumentSearchModel();
    $admin = User::factory()->create(['quality_role' => 'manager']);
    $text = DocumentRevision::factory()->create(['status' => 'published']);
    $spreadsheet = DocumentRevision::factory()->create(['status' => 'published', 'filename' => 'unsupported.bin']);
    Storage::disk('local')->put($text->path, 'A calibration procedure.');
    Storage::disk('local')->put($spreadsheet->path, 'Unsupported.');
    $search = app(DocumentSearch::class);
    $search->index($text->id);
    $search->index($spreadsheet->id);

    $this->actingAs($admin)->get(route('documents.search'))->assertInertia(fn (Assert $page) => $page
        ->where('index.ready', 1)->where('index.failed', 1)->has('index.examples', 1));

    configureDocumentSearchModel('replacement-embed:latest');
    $this->get(route('documents.search', ['q' => 'calibration']))->assertInertia(fn (Assert $page) => $page
        ->where('index.ready', 0)->has('results', 0));

    Queue::fake();
    $this->post(route('documents.reindex'))->assertRedirect(route('documents.search'));
    Queue::assertPushed(IndexDocumentRevision::class, 2);
});

it('extracts DOCX paragraphs and prioritises an exact procedure code', function () {
    $disk = Storage::fake('local');
    configureDocumentSearchModel();
    $admin = User::factory()->create(['quality_role' => 'manager']);
    $procedure = DocumentRevision::factory()->for(ControlledDocument::factory()->state(['code' => 'SOP-CAL-014']), 'document')
        ->create(['status' => 'published', 'filename' => 'procedure.docx', 'path' => 'controlled-documents/procedure.docx']);
    $other = DocumentRevision::factory()->create(['status' => 'published']);
    $disk->makeDirectory('controlled-documents');
    $zip = new ZipArchive;
    expect($zip->open($disk->path($procedure->path), ZipArchive::CREATE))->toBeTrue();
    $zip->addFromString('word/document.xml', '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>Quarantine the gauge.</w:t></w:r></w:p><w:p><w:r><w:t>Tell the supervisor.</w:t></w:r></w:p></w:body></w:document>');
    $zip->close();
    $disk->put($other->path, 'Unrelated calibration notes.');

    $search = app(DocumentSearch::class);
    $search->index($procedure->id);
    $search->index($other->id);

    $this->actingAs($admin)->get(route('documents.search', ['q' => 'Show SOP-CAL-014 calibration']))
        ->assertInertia(fn (Assert $page) => $page->has('results', 2)
            ->where('results.0.revision_id', $procedure->id)
            ->where('results.0.content', "Quarantine the gauge.\n\nTell the supervisor."));
});
