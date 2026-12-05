<?php

namespace App\Http\Controllers;

use App\Actions\DocumentSearch;
use App\Actions\DocumentText;
use App\Actions\DocumentWorkflow;
use App\Actions\WorkflowSettings;
use App\Models\ControlledDocument;
use App\Models\DocumentRevision;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentController extends Controller
{
    public function __construct(private DocumentWorkflow $workflow, private WorkflowSettings $settings) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $search = trim($request->string('search')->limit(100, '')->toString());
        $filter = $request->query('filter');

        $documents = ControlledDocument::query()->visibleTo($user)
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $matches) => $matches
                ->whereLike('code', "%{$search}%")->orWhereLike('title', "%{$search}%")))
            ->with([
                'currentRevision' => fn ($revision) => $revision
                    ->select('document_revisions.id', 'document_revisions.controlled_document_id', 'document_revisions.number', 'document_revisions.status')
                    ->visibleTo($user),
                'latestRevision' => fn ($revision) => $revision
                    ->select('document_revisions.id', 'document_revisions.controlled_document_id', 'document_revisions.number', 'document_revisions.status', 'document_revisions.review_due_on')
                    ->visibleTo($user),
            ])
            ->withExists(['currentRevision as has_acknowledgment_due' => fn (Builder $revision) => $revision
                ->whereHas('distributions', fn (Builder $assignments) => $assignments->where('recipient_id', $user->id)->whereNull('acknowledged_at'))]);

        if (in_array($filter, ['mine', 'overdue'], true)) {
            $documents->requiringActionFrom($user, overdueOnly: $filter === 'overdue');
        }

        return Inertia::render('documents/Index', [
            'documents' => $documents->orderBy('code')->paginate(20)->withQueryString(),
            'filters' => ['search' => $search, 'filter' => in_array($filter, ['mine', 'overdue'], true) ? $filter : 'all'],
            'canCreate' => Gate::allows('create', ControlledDocument::class),
            'unreadCount' => $user->unreadNotifications()->count(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', ControlledDocument::class);
        $data = $this->validateNewDocument($request);

        $document = $this->workflow->create($request->user(), $data['code'], $data['title'], $data['file'], $data['summary']);

        return $this->updated($document, 'Document created.');
    }

    public function bulk(DocumentSearch $search): Response
    {
        Gate::authorize('create', ControlledDocument::class);

        return Inertia::render('documents/BulkUpload', ['ready' => $search->model() !== null]);
    }

    public function bulkStore(Request $request, DocumentSearch $search, DocumentText $text): JsonResponse
    {
        Gate::authorize('create', ControlledDocument::class);
        if ($search->model() === null) {
            throw ValidationException::withMessages(['file' => 'Choose an embedding model in AI settings before bulk uploading.']);
        }

        $data = $this->validateNewDocument($request);

        try {
            $text->extract($data['file']->getPathname(), $data['file']->getClientOriginalName());
        } catch (RuntimeException $exception) {
            throw ValidationException::withMessages(['file' => $exception->getMessage()]);
        }

        $document = $this->workflow->create($request->user(), $data['code'], $data['title'], $data['file'], $data['summary']);

        return response()->json(['id' => $document->id], 201);
    }

    /** @return array{code: string, title: string, summary: string, file: UploadedFile} */
    private function validateNewDocument(Request $request): array
    {
        $request->merge(['code' => $request->string('code')->upper()->toString()]);

        $request->validate([
            'code' => ['required', 'string', 'max:40', 'regex:/^[A-Z0-9]+(?:[._-][A-Z0-9]+)*$/', Rule::unique(ControlledDocument::class)],
            'title' => ['required', 'string', 'max:200'],
            ...$this->revisionRules(),
        ]);

        $file = $request->file('file');
        if (! $file instanceof UploadedFile) {
            throw ValidationException::withMessages(['file' => 'Choose a document file.']);
        }

        return [
            'code' => $request->string('code')->toString(),
            'title' => $request->string('title')->toString(),
            'summary' => $request->string('summary')->toString(),
            'file' => $file,
        ];
    }

    public function show(Request $request, ControlledDocument $document): Response
    {
        $user = $request->user();
        abort_unless(ControlledDocument::query()->visibleTo($user)->whereKey($document->id)->exists(), 404);

        $canManage = Gate::allows('manage', $document);
        $adminSelfApproval = $canManage && (bool) $this->settings->values()['allow_admin_self_approval'];
        $revisions = $document->revisions()->with(['reviewer:id,name', 'distributions', 'activities' => fn ($query) => $query->orderBy('id')])
            ->orderByDesc('number')->get()
            ->filter(fn (DocumentRevision $revision): bool => Gate::allows('viewRevision', [$document, $revision]))
            ->map(function (DocumentRevision $revision) use ($user, $document, $canManage, $adminSelfApproval): array {
                $assignment = $revision->distributions->firstWhere('recipient_id', $user->id);
                $canSeeHistory = Gate::allows('viewHistory', [$document, $revision]);

                return [
                    'id' => $revision->id,
                    'number' => $revision->number,
                    'status' => $revision->status,
                    'filename' => $revision->filename,
                    'summary' => $revision->summary,
                    'published_at' => $revision->published_at,
                    'reviewer' => $canSeeHistory ? $revision->reviewer : null,
                    'review_due_on' => $canSeeHistory ? $revision->review_due_on : null,
                    'can_review' => $revision->status === 'in_review' && Gate::allows('review', [$document, $revision]),
                    'admin_self_approval' => $adminSelfApproval,
                    'reviewer_exclusions' => $canManage ? array_values(array_filter([$document->owner_id, $revision->author_id])) : [],
                    'assignment' => $assignment?->only(['due_on', 'acknowledged_at']),
                    'distributions' => $canManage ? $revision->distributions->map->only(['id', 'recipient_id', 'recipient_name', 'due_on', 'acknowledged_at']) : [],
                    'activity' => $canSeeHistory ? $revision->activities->map->only(['id', 'actor_name', 'action', 'details', 'created_at']) : [],
                ];
            })->values();

        $settings = $canManage ? $this->settings->values() : WorkflowSettings::DEFAULTS;

        return Inertia::render('documents/Show', [
            'document' => $document->only(['id', 'code', 'title']),
            'revisions' => $revisions,
            'today' => today()->toDateString(),
            'canManage' => $canManage,
            'canPublish' => $canManage && ($user->quality_role === 'manager' || $settings['document_publish_role'] === 'owner_or_admin'),
            'reviewRole' => $settings['document_review_role'],
            'reviewDue' => today()->addDays((int) $settings['document_review_days'])->toDateString(),
            'acknowledgmentDue' => today()->addDays((int) $settings['document_acknowledgment_days'])->toDateString(),
            'users' => $canManage ? User::query()->whereIn('quality_role', User::QUALITY_ROLES)->orderBy('name')
                ->get(['id', 'name', 'email', 'quality_role']) : [],
        ]);
    }

    public function revise(Request $request, ControlledDocument $document, DocumentRevision $revision): RedirectResponse
    {
        Gate::authorize('manage', $document);
        $data = $request->validate($this->revisionRules());
        $this->workflow->revise($document, $revision, $request->user(), $data['file'], $data['summary']);

        return $this->updated($document, 'Draft revision uploaded.');
    }

    public function submit(Request $request, ControlledDocument $document, DocumentRevision $revision): RedirectResponse
    {
        Gate::authorize('manage', $document);
        $data = $request->validate([
            'reviewer_id' => ['required', 'integer'],
            'due_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
        ]);
        $this->workflow->submit($document, $revision, $request->user(), (int) $data['reviewer_id'], $data['due_on']);

        return $this->updated($document, 'Review assignment saved.');
    }

    public function withdraw(Request $request, ControlledDocument $document, DocumentRevision $revision): RedirectResponse
    {
        Gate::authorize('manage', $document);
        $data = $request->validate(['reason' => ['required', 'string', 'max:2000']]);
        $this->workflow->withdraw($document, $revision, $request->user(), $data['reason']);

        return $this->updated($document, 'Revision withdrawn.');
    }

    public function decide(Request $request, ControlledDocument $document, DocumentRevision $revision): RedirectResponse
    {
        Gate::authorize('review', [$document, $revision]);
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'changes_requested'])],
            'note' => ['nullable', 'required_if:decision,changes_requested', 'string', 'max:2000'],
        ]);
        $this->workflow->decide($document, $revision, $request->user(), $data['decision'], $data['note'] ?? null);

        return $this->updated($document, 'Review decision recorded.');
    }

    public function publish(Request $request, ControlledDocument $document, DocumentRevision $revision): RedirectResponse
    {
        Gate::authorize('manage', $document);
        $data = $this->validateDistribution($request);
        $this->workflow->publish($document, $revision, $request->user(), $data['recipient_ids'], $data['due_on']);

        return $this->updated($document, 'Revision published and distributed.');
    }

    public function distribute(Request $request, ControlledDocument $document, DocumentRevision $revision): RedirectResponse
    {
        Gate::authorize('manage', $document);
        $data = $this->validateDistribution($request);
        $this->workflow->distribute($document, $revision, $request->user(), $data['recipient_ids'], $data['due_on']);

        return $this->updated($document, 'Distribution saved.');
    }

    public function acknowledge(Request $request, ControlledDocument $document, DocumentRevision $revision): RedirectResponse
    {
        $revision->load('distributions');
        Gate::authorize('viewRevision', [$document, $revision]);
        $this->workflow->acknowledge($document, $revision, $request->user());

        return $this->updated($document, 'Receipt acknowledged.');
    }

    public function download(ControlledDocument $document, DocumentRevision $revision): StreamedResponse
    {
        $revision->load('distributions');
        Gate::authorize('viewRevision', [$document, $revision]);
        $storage = Storage::disk('local');

        abort_unless($storage->exists($revision->path), 404, 'The revision file is unavailable.');

        return $storage->download($revision->path, $revision->filename, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** @return array{file: list<string|File>, summary: list<string>} */
    private function revisionRules(): array
    {
        return [
            'file' => ['required', File::types(['pdf', 'docx', 'xlsx', 'pptx', 'csv', 'txt'])->max('2mb'), 'extensions:pdf,docx,xlsx,pptx,csv,txt'],
            'summary' => ['required', 'string', 'max:2000'],
        ];
    }

    /** @return array{recipient_ids: list<int>, due_on: string} */
    private function validateDistribution(Request $request): array
    {
        $data = $request->validate([
            'recipient_ids' => ['required', 'list', 'min:1', 'max:500'],
            'recipient_ids.*' => ['required', 'integer', 'distinct'],
            'due_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
        ]);

        return ['recipient_ids' => array_values(array_map(intval(...), $data['recipient_ids'])), 'due_on' => $data['due_on']];
    }

    private function updated(ControlledDocument $document, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('documents.show', $document);
    }
}
