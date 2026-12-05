<?php

namespace App\Http\Controllers;

use App\Actions\DocumentSearch;
use App\Actions\OllamaModels;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class QualityAiController extends Controller
{
    public function edit(OllamaModels $ollama): Response
    {
        $models = [];
        $connectionError = null;

        try {
            $models = $ollama->installed();
        } catch (RuntimeException $exception) {
            $connectionError = $exception->getMessage();
        }

        return Inertia::render('QualityAi', [
            'selection' => DB::table('quality_ai_settings')->where('id', 1)->first(['chat_model', 'embedding_model']),
            'models' => $models,
            'connectionError' => $connectionError,
        ]);
    }

    public function update(Request $request, OllamaModels $ollama, DocumentSearch $search): RedirectResponse
    {
        $rules = ['required', 'string', 'max:160', 'regex:'.OllamaModels::MODEL_PATTERN];
        $data = $request->validate(['chat_model' => $rules, 'embedding_model' => $rules]);

        $this->validateModel($ollama, $data['chat_model'], 'completion', 'chat_model');
        $this->validateModel($ollama, $data['embedding_model'], 'embedding', 'embedding_model');

        $oldModel = $search->model();
        DB::table('quality_ai_settings')->upsert(['id' => 1, ...$data], ['id'], ['chat_model', 'embedding_model']);
        if ($oldModel !== $data['embedding_model']) {
            $search->queueCurrent();
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => 'AI model settings saved.']);

        return back();
    }

    public function test(Request $request, OllamaModels $ollama): RedirectResponse
    {
        $data = $request->validate([
            'model' => ['required', 'string', 'max:160', 'regex:'.OllamaModels::MODEL_PATTERN],
            'purpose' => ['required', 'in:chat,embedding'],
        ]);
        $capability = $data['purpose'] === 'chat' ? 'completion' : 'embedding';
        $this->validateModel($ollama, $data['model'], $capability, 'model');

        try {
            set_time_limit(100);
            $message = $ollama->test($data['model'], $capability);
        } catch (RuntimeException $exception) {
            throw ValidationException::withMessages(['model' => $exception->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }

    public function pull(Request $request, OllamaModels $ollama): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:160', 'regex:'.OllamaModels::MODEL_PATTERN]]);
        if (! $ollama->isLocalName($data['name'])) {
            throw ValidationException::withMessages(['name' => 'Choose a local model.']);
        }

        $lock = Cache::lock('quality-ai-model-download', 620);
        if (! $lock->get()) {
            throw ValidationException::withMessages(['name' => 'A model download is already in progress.']);
        }

        try {
            set_time_limit(610);
            $ollama->pull($data['name']);
        } catch (RuntimeException $exception) {
            throw ValidationException::withMessages(['name' => $exception->getMessage()]);
        } finally {
            $lock->release();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Model downloaded and available to select.']);

        return back();
    }

    private function validateModel(OllamaModels $ollama, string $model, string $capability, string $field): void
    {
        try {
            if (! in_array($model, $ollama->installed(), true)) {
                throw new RuntimeException('Choose a locally installed model from the list.');
            }

            if (! $ollama->supports($model, $capability)) {
                throw new RuntimeException($capability === 'completion' ? 'Choose a model that supports chat.' : 'Choose a model that supports embeddings.');
            }
        } catch (RuntimeException $exception) {
            throw ValidationException::withMessages([$field => $exception->getMessage()]);
        }
    }
}
