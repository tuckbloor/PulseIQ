<?php

namespace App\Actions;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class OllamaModels
{
    public const MODEL_PATTERN = '/\A(?:[a-z0-9][a-z0-9._-]*\/)?[a-z0-9][a-z0-9._-]*(?::[a-z0-9][a-z0-9._-]*)?\z/i';

    /** @return list<string> */
    public function installed(): array
    {
        $models = $this->request('/api/tags')['models'] ?? null;
        if (! is_array($models)) {
            throw new RuntimeException('Ollama returned an unreadable model list.');
        }

        $local = [];
        foreach ($models as $model) {
            $name = $model['name'] ?? null;
            if (is_string($name) && $this->isLocalName($name) && ($model['size'] ?? 0) > 0
                && empty($model['remote_host']) && empty($model['remote_model'])) {
                $local[] = $name;
            }
        }

        sort($local, SORT_NATURAL | SORT_FLAG_CASE);

        return $local;
    }

    public function isLocalName(string $name): bool
    {
        return preg_match(self::MODEL_PATTERN, $name) === 1
            && preg_match('/(?:[:.-])cloud(?:$|[.-])/i', $name) !== 1;
    }

    public function supports(string $model, string $capability): bool
    {
        $info = $this->request('/api/show', ['model' => $model]);
        $capabilities = $info['capabilities'] ?? null;

        return empty($info['remote_host']) && empty($info['remote_model'])
            && is_array($capabilities) && in_array($capability, $capabilities, true);
    }

    public function test(string $model, string $capability): string
    {
        if ($capability === 'completion') {
            $response = $this->request('/api/chat', [
                'model' => $model,
                'messages' => [['role' => 'user', 'content' => 'Reply with only the word OK.']],
                'stream' => false,
                'think' => false,
                'options' => ['num_predict' => 64],
            ], 90);
            $reply = $response['message']['content'] ?? '';

            if (is_string($reply) && trim($reply) !== '') {
                return 'Chat model responded successfully.';
            }
        } else {
            $vector = $this->embed($model, ['Controlled document approval.'])[0];

            return 'Embedding model returned a vector with '.count($vector).' dimensions.';
        }

        throw new RuntimeException('The model returned an empty test result.');
    }

    /** @param list<string> $texts
     * @return list<list<float|int>>
     */
    public function embed(string $model, array $texts): array
    {
        if (! $this->isLocalName($model) || ! in_array($model, $this->installed(), true)) {
            throw new RuntimeException('The configured embedding model is unavailable. Check AI settings.');
        }

        $vectors = $this->request('/api/embed', ['model' => $model, 'input' => $texts, 'truncate' => false], 55)['embeddings'] ?? null;
        if (! is_array($vectors) || ! array_is_list($vectors) || count($vectors) !== count($texts)) {
            throw new RuntimeException('Ollama did not return an embedding for each passage.');
        }

        $dimensions = is_array($vectors[0] ?? null) ? count($vectors[0]) : 0;
        foreach ($vectors as $vector) {
            if (! is_array($vector) || ! array_is_list($vector) || $dimensions === 0 || count($vector) !== $dimensions
                || array_filter($vector, fn (mixed $value): bool => (! is_float($value) && ! is_int($value)) || ! is_finite((float) $value)) !== []
                || max(array_map(abs(...), $vector)) <= 0) {
                throw new RuntimeException('Ollama returned an invalid embedding.');
            }
        }

        return $vectors;
    }

    /** @param array<string, mixed> $context
     * @param  array<string, mixed>  $schema
     * @return array<array-key, mixed>|null
     */
    public function answer(string $model, string $instructions, array $context, array $schema): ?array
    {
        if (! in_array($model, $this->installed(), true) || ! $this->supports($model, 'completion')) {
            throw new RuntimeException('The configured chat model is unavailable. Check AI settings.');
        }

        $result = $this->request('/api/chat', [
            'model' => $model,
            'messages' => [
                ['role' => 'system', 'content' => $instructions],
                ['role' => 'user', 'content' => json_encode($context, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)],
            ],
            'stream' => false,
            'think' => false,
            'format' => $schema,
            'options' => ['temperature' => 0, 'num_predict' => 600, 'num_ctx' => 8192],
        ], 85);

        $message = $result['message']['content'] ?? null;
        $decoded = is_string($message) ? json_decode($message, true) : null;

        return is_array($decoded) ? $decoded : null;
    }

    public function pull(string $model): void
    {
        $result = $this->request('/api/pull', ['model' => $model, 'stream' => false], 600);

        if (($result['status'] ?? null) !== 'success') {
            throw new RuntimeException('Ollama did not confirm the download. Refresh the model list before retrying.');
        }
    }

    /** @param array<string, mixed>|null $payload
     * @return array<string, mixed>
     */
    private function request(string $path, ?array $payload = null, int $timeout = 8): array
    {
        $http = Http::baseUrl((string) config('services.ollama.url'))
            ->acceptJson()->withoutRedirecting()->connectTimeout(3)->timeout($timeout);

        try {
            $response = $payload === null ? $http->get($path) : $http->post($path, $payload);
        } catch (ConnectionException) {
            throw new RuntimeException('Ollama could not be reached or took too long to respond. Check that it is running.');
        }

        $data = $response->json();
        if (! $response->successful() || ! is_array($data) || isset($data['error'])) {
            throw new RuntimeException(match ($path) {
                '/api/pull' => 'Ollama could not download that model. Check its name, available disk space and internet connection.',
                '/api/show' => 'Ollama could not read that model. Refresh the model list and choose an installed model.',
                default => 'Ollama could not complete the request. Check the server and model, then retry.',
            });
        }

        return $data;
    }
}
