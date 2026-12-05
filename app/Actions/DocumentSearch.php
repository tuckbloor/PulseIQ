<?php

namespace App\Actions;

use App\Jobs\IndexDocumentRevision;
use App\Models\ControlledDocument;
use App\Models\DocumentRevision;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DocumentSearch
{
    public function __construct(private DocumentText $text, private OllamaModels $ollama) {}

    public function model(): ?string
    {
        return DB::table('quality_ai_settings')->where('id', 1)->value('embedding_model');
    }

    public function queueCurrent(bool $rebuild = false): void
    {
        $model = $this->model();
        if ($model === null) {
            return;
        }

        DocumentRevision::query()->where('status', 'published')
            ->when(! $rebuild, fn ($query) => $query->whereNotIn('id', DB::table('document_search_indexes')->where('model', $model)->where('status', 'ready')->select('revision_id')))
            ->lazyById()->each(fn (DocumentRevision $revision) => IndexDocumentRevision::dispatch($revision->id, $rebuild)->afterCommit());
    }

    public function index(int $id, bool $rebuild = false): void
    {
        $lock = Cache::lock('document-search:'.$id, 120);
        if (! $lock->get()) {
            return;
        }

        try {
            $this->buildIndex($id, $rebuild);
        } finally {
            $lock->release();
        }
    }

    private function buildIndex(int $id, bool $rebuild): void
    {
        $model = $this->model();
        $revision = DocumentRevision::query()->where('status', 'published')->find($id);
        if ($revision === null || $model === null) {
            return;
        }
        if (! $rebuild && DB::table('document_search_indexes')->where('revision_id', $id)->where('model', $model)->where('status', 'ready')->exists()) {
            return;
        }

        $passages = [];
        $vectors = [];
        $message = null;
        try {
            $passages = $this->text->passages($revision);
            $vectors = $this->ollama->embed($model, $passages);
        } catch (RuntimeException $exception) {
            $message = $exception->getMessage();
        }

        DB::transaction(function () use ($revision, $model, $passages, $vectors, $message): void {
            $document = ControlledDocument::query()->lockForUpdate()->find($revision->controlled_document_id);
            if ($document?->currentRevision()->value('document_revisions.id') !== $revision->id || $this->model() !== $model) {
                return;
            }

            $dimensions = isset($vectors[0]) ? count($vectors[0]) : null;
            DB::table('document_search_indexes')->upsert([
                'revision_id' => $revision->id,
                'model' => $model,
                'status' => $message === null ? 'ready' : 'failed',
                'message' => $message,
                'dimensions' => $dimensions,
            ], ['revision_id'], ['model', 'status', 'message', 'dimensions']);

            DB::table('document_search_passages')->where('revision_id', $revision->id)->delete();
            foreach (array_chunk($vectors, 100, preserve_keys: true) as $batch) {
                $rows = [];
                foreach ($batch as $position => $vector) {
                    $rows[] = [
                        'revision_id' => $revision->id,
                        'position' => $position + 1,
                        'content' => $passages[$position],
                        'embedding' => json_encode($vector, JSON_THROW_ON_ERROR),
                    ];
                }
                DB::table('document_search_passages')->insert($rows);
            }
        }, 3);
    }

    /** @return list<array{document_id: int, revision_id: int, number: int, position: int, code: string, title: string, content: string}> */
    public function search(User $user, string $question): array
    {
        $model = $this->model();
        if ($model === null) {
            return [];
        }

        $eligible = DocumentRevision::query()->visibleTo($user)->where('status', 'published')->select('document_revisions.id');
        $passages = DB::table('document_search_passages as passage')
            ->join('document_search_indexes as indexed', 'indexed.revision_id', '=', 'passage.revision_id')
            ->join('document_revisions as revision', 'revision.id', '=', 'passage.revision_id')
            ->join('controlled_documents as document', 'document.id', '=', 'revision.controlled_document_id')
            ->whereIn('revision.id', $eligible)
            ->where('indexed.status', 'ready')->where('indexed.model', $model)
            ->select('passage.id', 'document.id as document_id', 'revision.id as revision_id', 'revision.number',
                'passage.position', 'document.code', 'document.title', 'passage.content');

        if (! $passages->exists()) {
            return [];
        }

        $vector = $this->ollama->embed($model, [$question])[0];
        if ($this->model() !== $model) {
            return [];
        }

        $passages->where('indexed.dimensions', count($vector));
        preg_match_all('/[\p{L}\p{N}][\p{L}\p{N}._-]*/u', mb_strtolower($question), $matches);
        $tokens = array_values(array_unique([mb_strtolower($question), ...$matches[0]]));
        $placeholders = implode(', ', array_fill(0, count($tokens), '?'));
        $exactCodeBonus = "CASE WHEN LOWER(document.code) IN ($placeholders) THEN 2.0 ELSE 0.0 END";
        $passages->selectRaw("$exactCodeBonus AS exact_bonus", $tokens);

        $rows = DB::getDriverName() === 'pgsql'
            ? $this->postgresResults($passages, $vector)
            : $this->localResults($passages, $vector);

        return array_map(fn (\stdClass $row): array => [
            'document_id' => (int) $row->document_id,
            'revision_id' => (int) $row->revision_id,
            'number' => (int) $row->number,
            'position' => (int) $row->position,
            'code' => $row->code,
            'title' => $row->title,
            'content' => $row->content,
        ], $rows);
    }

    /** @param list<float|int> $vector
     * @return list<\stdClass>
     */
    private function postgresResults(Builder $query, array $vector): array
    {
        $query->selectRaw('passage.embedding <=> CAST(? AS vector) AS vector_distance', [
            json_encode($vector, JSON_THROW_ON_ERROR),
        ]);
        $rows = DB::query()->fromSub($query, 'ranked_passages')
            ->orderByRaw('vector_distance - exact_bonus')->orderBy('id')->limit(12)->get();

        return array_values($rows->all());
    }

    /** @param list<float|int> $vector
     * @return list<\stdClass>
     */
    private function localResults(Builder $query, array $vector): array
    {
        $results = [];
        $norm = sqrt(array_sum(array_map(fn (float $value): float => $value * $value, $vector)));
        foreach ($query->addSelect('passage.embedding')->lazyById(100, 'passage.id', 'id') as $row) {
            $embedding = json_decode($row->embedding, true, flags: JSON_THROW_ON_ERROR);
            $length = sqrt(array_sum(array_map(fn (float $value): float => $value * $value, $embedding)));
            $dot = array_sum(array_map(fn (float $a, float $b): float => $a * $b, $vector, $embedding));
            $row->score = $dot / ($norm * $length) + $row->exact_bonus;
            $results[] = $row;
            usort($results, fn (object $a, object $b): int => $b->score <=> $a->score ?: $a->id <=> $b->id);
            if (count($results) > 12) {
                array_pop($results);
            }
        }

        return $results;
    }
}
