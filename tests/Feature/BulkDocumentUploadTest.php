<?php

use App\Actions\DocumentSearch;
use App\Jobs\IndexDocumentRevision;
use App\Models\ControlledDocument;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

it('creates individual bulk drafts and indexes each published revision', function () {
    Storage::fake('local');
    Queue::fake();
    Http::fake([
        '*/api/tags' => Http::response(['models' => [['name' => 'local-embed', 'size' => 1]]]),
        '*/api/embed' => fn (Request $request) => Http::response(['embeddings' => array_fill(0, count($request['input']), [1, 0])]),
    ]);
    $author = User::factory()->create(['quality_role' => 'author']);
    $reviewer = User::factory()->create(['quality_role' => 'reviewer']);
    $this->actingAs($author)->get(route('documents.bulk'))
        ->assertInertia(fn (Assert $page) => $page->component('documents/BulkUpload')->where('ready', false));

    $upload = fn (string $code, string $content): array => [
        'code' => $code, 'title' => 'Procedure '.$code, 'summary' => 'Bulk upload test.',
        'file' => UploadedFile::fake()->createWithContent($code.'.txt', $content),
    ];

    $this->post(route('documents.bulk-store'), $upload('SOP-A', 'Inspect the gauge.'), ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors('file');

    DB::table('quality_ai_settings')->insert(['id' => 1, 'chat_model' => 'local-chat', 'embedding_model' => 'local-embed']);
    $ids = [];
    foreach (['SOP-A' => 'Inspect the gauge.', 'SOP-B' => 'Inspect the fixture.'] as $code => $content) {
        $result = $this->post(route('documents.bulk-store'), $upload($code, $content), ['Accept' => 'application/json'])->assertCreated();
        $ids[] = $result->json('id');
    }
    $this->post(route('documents.bulk-store'), $upload('SOP-A', 'Duplicate text.'), ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors('code');
    $this->post(route('documents.bulk-store'), $upload('SOP-C', " \n\t "), ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors('file');
    $this->assertDatabaseCount('controlled_documents', 2);
    $this->assertDatabaseCount('document_search_passages', 0);
    Queue::assertNothingPushed();

    foreach ($ids as $id) {
        $document = ControlledDocument::findOrFail($id);
        $revision = $document->revisions()->sole();
        $targets = [$document, $revision];
        $due = today()->toDateString();

        $this->actingAs($author)->post(route('documents.submit', $targets), ['reviewer_id' => $reviewer->id, 'due_on' => $due])->assertSessionHasNoErrors();
        $this->actingAs($reviewer)->post(route('documents.decide', $targets), ['decision' => 'approved'])->assertSessionHasNoErrors();
        $this->actingAs($author)->post(route('documents.publish', $targets), ['recipient_ids' => [$reviewer->id], 'due_on' => $due])->assertSessionHasNoErrors();

        Queue::assertPushed(IndexDocumentRevision::class, fn (IndexDocumentRevision $job): bool => $job->revisionId === $revision->id);
        app(DocumentSearch::class)->index($revision->id);
        $this->assertDatabaseHas('document_search_indexes', ['revision_id' => $revision->id, 'status' => 'ready', 'dimensions' => 2]);
    }
    $this->assertDatabaseCount('document_search_passages', 2);
});
