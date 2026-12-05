<?php

use App\Actions\DocumentSearch;
use App\Models\DocumentDistribution;
use App\Models\DocumentRevision;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

function configureAskPulseIq(array $points, ?Closure $onChat = null): void
{
    Storage::fake('local');
    DB::table('quality_ai_settings')->insert(['id' => 1, 'chat_model' => 'chat:latest', 'embedding_model' => 'embed:latest']);
    Http::fake([
        '*/api/tags' => Http::response(['models' => [
            ['name' => 'chat:latest', 'size' => 100], ['name' => 'embed:latest', 'size' => 100],
        ]]),
        '*/api/show' => Http::response(['capabilities' => ['completion']]),
        '*/api/embed' => fn (Request $request) => Http::response(['embeddings' => array_fill(0, count($request['input']), [1, 0])]),
        '*/api/chat' => function () use ($points, $onChat) {
            $onChat?->__invoke();

            return Http::response(['message' => ['content' => json_encode(['points' => $points], JSON_THROW_ON_ERROR)]]);
        },
    ]);
}

function indexedAskRevision(string $text, ?User $recipient = null): DocumentRevision
{
    $revision = DocumentRevision::factory()->create(['status' => 'published']);
    Storage::disk('local')->put($revision->path, $text);

    if ($recipient !== null) {
        DocumentDistribution::factory()->create(['document_revision_id' => $revision->id, 'recipient_id' => $recipient->id]);
    }

    app(DocumentSearch::class)->index($revision->id);

    return $revision;
}

it('answers from visible passages and resolves the exact citation on the server', function () {
    $quote = 'Place the failed gauge in quarantine cabinet Q-03.';
    configureAskPulseIq([['text' => 'Put it in cabinet Q-03.', 'source' => 1, 'quote' => $quote]]);
    $reader = User::factory()->create(['quality_role' => 'reader']);
    $published = indexedAskRevision($quote, $reader);
    indexedAskRevision('Restricted instruction for cabinet R-91.');

    $this->actingAs($reader)->get(route('documents.ask'))->assertInertia(fn (Assert $page) => $page
        ->component('documents/Ask')->where('ready', true));
    $this->postJson(route('documents.answer'), ['question' => 'Where should the gauge go?'])
        ->assertOk()->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('points.0.text', 'Put it in cabinet Q-03.')
        ->assertJsonPath('points.0.quote', $quote)
        ->assertJsonPath('points.0.source.revision_id', $published->id)
        ->assertJsonPath('points.0.source.document_id', $published->controlled_document_id);

    Http::assertSent(function (Request $request) use ($quote): bool {
        if (! str_ends_with($request->url(), '/api/chat')) {
            return false;
        }

        $context = json_decode($request['messages'][1]['content'], true, flags: JSON_THROW_ON_ERROR);

        return count($context['passages']) === 1 && $context['passages'][0]['text'] === $quote;
    });
});

it('returns no answer when no documents are visible and rejects accounts without quality access', function () {
    configureAskPulseIq([]);
    indexedAskRevision('Restricted approved procedure.');
    $reader = User::factory()->create(['quality_role' => 'reader']);
    $unassigned = User::factory()->create(['quality_role' => null]);

    $this->actingAs($unassigned)->postJson(route('documents.answer'), ['question' => 'Show the procedure.'])->assertForbidden();
    $this->actingAs($reader)->postJson(route('documents.answer'), ['question' => 'Show the procedure.'])->assertExactJson(['points' => []]);
    Http::assertNotSent(fn (Request $request) => str_ends_with($request->url(), '/api/chat'));
});

it('returns no answer for insufficient evidence or an invalid citation', function (array $points) {
    configureAskPulseIq($points);
    $reader = User::factory()->create(['quality_role' => 'reader']);
    indexedAskRevision('Place the failed gauge in quarantine cabinet Q-03.', $reader);

    $this->actingAs($reader)->postJson(route('documents.answer'), ['question' => 'How much does a gauge cost?'])
        ->assertOk()->assertExactJson(['points' => []]);
})->with([
    'model abstains' => [[]],
    'invented quote' => [[['text' => 'It costs ten pounds.', 'source' => 1, 'quote' => 'The gauge costs ten pounds.']]],
    'invented source' => [[['text' => 'Use Q-03.', 'source' => 999, 'quote' => 'Place the failed gauge in quarantine cabinet Q-03.']]],
]);

it('withholds generated text when a source is superseded during generation', function () {
    $quote = 'Place the failed gauge in quarantine cabinet Q-03.';
    $revision = null;
    configureAskPulseIq([['text' => 'Use Q-03.', 'source' => 1, 'quote' => $quote]], function () use (&$revision): void {
        $revision->update(['status' => 'superseded']);
    });

    $reader = User::factory()->create(['quality_role' => 'reader']);
    $revision = indexedAskRevision($quote, $reader);

    $this->actingAs($reader)->postJson(route('documents.answer'), ['question' => 'Where should the gauge go?'])
        ->assertOk()->assertExactJson(['points' => []]);
});
