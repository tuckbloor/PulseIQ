<?php

namespace App\Http\Controllers;

use App\Actions\DocumentSearch;
use App\Models\DocumentRevision;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class DocumentSearchController extends Controller
{
    public function index(Request $request, DocumentSearch $search): Response
    {
        $validated = $request->validate(['q' => ['nullable', 'string', 'min:2', 'max:240']]);
        $question = $validated['q'] ?? '';
        $model = $search->model();
        $results = [];
        $error = null;

        if ($model !== null && $question !== '') {
            try {
                set_time_limit(65);
                $results = $search->search($request->user(), $question);
            } catch (QueryException $exception) {
                report($exception);
                $error = 'Document search is temporarily unavailable.';
            } catch (RuntimeException $exception) {
                $error = $exception->getMessage();
            }
        }

        return Inertia::render('documents/Search', [
            'question' => $question,
            'enabled' => $model !== null,
            'results' => $results,
            'error' => $error,
            'index' => Gate::allows('manage-quality-ai') ? $this->indexStatus($model) : null,
        ]);
    }

    public function reindex(Request $request, DocumentSearch $search): RedirectResponse
    {
        if ($search->model() === null) {
            throw ValidationException::withMessages(['index' => 'Choose an embedding model in AI settings first.']);
        }

        $request->validate(['rebuild' => ['sometimes', 'boolean']]);
        $rebuild = $request->boolean('rebuild');
        $search->queueCurrent($rebuild);
        Inertia::flash('toast', ['type' => 'success', 'message' => $rebuild ? 'Published revisions have been queued for rebuilding.' : 'Unindexed revisions have been queued.']);

        return to_route('documents.search');
    }

    /** @return array{total: int, ready: int, failed: int, examples: list<object>, engine: string} */
    private function indexStatus(?string $model): array
    {
        $indexed = DB::table('document_search_indexes as indexed')
            ->join('document_revisions as revision', 'revision.id', '=', 'indexed.revision_id')
            ->where('revision.status', 'published')->where('indexed.model', $model);

        return [
            'total' => DocumentRevision::query()->where('status', 'published')->count(),
            'ready' => (clone $indexed)->where('indexed.status', 'ready')->count(),
            'failed' => (clone $indexed)->where('indexed.status', 'failed')->count(),
            'examples' => array_values($indexed->where('indexed.status', 'failed')
                ->join('controlled_documents as document', 'document.id', '=', 'revision.controlled_document_id')
                ->orderBy('document.code')->limit(8)->get(['document.code', 'indexed.message'])->all()),
            'engine' => DB::getDriverName() === 'pgsql' ? 'PostgreSQL / pgvector' : 'SQLite / local vector search',
        ];
    }
}
