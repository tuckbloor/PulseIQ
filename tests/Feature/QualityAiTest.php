<?php

use App\Models\User;
use Illuminate\Http\Client\Request as OllamaRequest;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

it('restricts AI settings and Ollama requests to administrators', function () {
    Http::fake();
    $this->get(route('quality-ai.edit'))->assertRedirect(route('login'));

    $this->actingAs(User::factory()->create(['quality_role' => 'reviewer']));
    $this->get(route('quality-ai.edit'))->assertForbidden();
    $this->patch(route('quality-ai.update'))->assertForbidden();
    $this->post(route('quality-ai.test'))->assertForbidden();
    $this->post(route('quality-ai.pull'))->assertForbidden();
    Http::assertNothingSent();
});

it('lists local models and saves only models with the right capabilities', function () {
    Http::fake([
        '*/api/tags' => Http::response(['models' => [
            ['name' => 'chat:latest', 'size' => 100],
            ['name' => 'embedding:latest', 'size' => 100],
            ['name' => 'proxy:cloud', 'size' => 100],
            ['name' => 'proxy:latest', 'size' => 0],
        ]]),
        '*/api/show' => fn (OllamaRequest $request) => Http::response([
            'capabilities' => [$request['model'] === 'chat:latest' ? 'completion' : 'embedding'],
        ]),
    ]);

    $this->actingAs(User::factory()->create(['quality_role' => 'manager']));
    $this->get(route('quality-ai.edit'))->assertInertia(fn (Assert $page) => $page
        ->component('QualityAi')->where('models', ['chat:latest', 'embedding:latest'])->where('selection', null));

    $this->patch(route('quality-ai.update'), ['chat_model' => 'embedding:latest', 'embedding_model' => 'embedding:latest'])
        ->assertSessionHasErrors('chat_model');
    $this->patch(route('quality-ai.update'), ['chat_model' => 'proxy:cloud', 'embedding_model' => 'embedding:latest'])
        ->assertSessionHasErrors('chat_model');

    $selection = ['chat_model' => 'chat:latest', 'embedding_model' => 'embedding:latest'];
    $this->patch(route('quality-ai.update'), $selection)->assertSessionHasNoErrors()->assertRedirect();
    $this->assertDatabaseHas('quality_ai_settings', $selection);
});

it('shows a connection error while preserving saved settings', function () {
    Http::fake(['*/api/tags' => Http::failedConnection()]);

    $this->actingAs(User::factory()->create(['quality_role' => 'manager']))
        ->get(route('quality-ai.edit'))->assertInertia(fn (Assert $page) => $page
        ->has('models', 0)->where('connectionError', 'Ollama could not be reached or took too long to respond. Check that it is running.'));
});

it('tests both model types and downloads a local model by name', function () {
    Http::fake([
        '*/api/tags' => Http::response(['models' => [
            ['name' => 'chat:latest', 'size' => 100], ['name' => 'embedding:latest', 'size' => 100],
        ]]),
        '*/api/show' => fn (OllamaRequest $request) => Http::response([
            'capabilities' => [$request['model'] === 'chat:latest' ? 'completion' : 'embedding'],
        ]),
        '*/api/chat' => Http::response(['message' => ['content' => 'OK']]),
        '*/api/embed' => Http::response(['embeddings' => [[0.1, 0.2, 0.3]]]),
        '*/api/pull' => Http::response(['status' => 'success']),
    ]);

    $this->actingAs(User::factory()->create(['quality_role' => 'manager']));
    $this->post(route('quality-ai.test'), ['model' => 'chat:latest', 'purpose' => 'chat'])->assertSessionHasNoErrors()->assertRedirect();
    $this->post(route('quality-ai.test'), ['model' => 'embedding:latest', 'purpose' => 'embedding'])->assertSessionHasNoErrors()->assertRedirect();
    $this->post(route('quality-ai.pull'), ['name' => 'gemma4:e2b'])->assertSessionHasNoErrors()->assertRedirect();
    $this->post(route('quality-ai.pull'), ['name' => 'gemma4:cloud'])->assertSessionHasErrors('name');

    Http::assertSent(fn (OllamaRequest $request) => str_ends_with($request->url(), '/api/chat') && $request['model'] === 'chat:latest');
    Http::assertSent(fn (OllamaRequest $request) => str_ends_with($request->url(), '/api/embed') && $request['model'] === 'embedding:latest');
    Http::assertSent(fn (OllamaRequest $request) => str_ends_with($request->url(), '/api/pull') && $request['model'] === 'gemma4:e2b');
    Http::assertNotSent(fn (OllamaRequest $request) => str_ends_with($request->url(), '/api/pull') && $request['model'] === 'gemma4:cloud');
});
