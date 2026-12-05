<?php

namespace App\Http\Controllers;

use App\Actions\DocumentWorkflow;
use App\Models\ControlledDocument;
use App\Models\DocumentRevision;
use App\Models\TrainingRecord;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class TrainingController extends Controller
{
    public function index(Request $request): Response|RedirectResponse
    {
        if (Gate::allows('assign', TrainingRecord::class) && $request->integer('revision') > 0) {
            $revision = DocumentRevision::query()->where('status', 'published')->find($request->integer('revision'));
            if ($revision !== null) {
                return to_route('documents.training.create', [$revision->controlled_document_id, $revision]);
            }
        }

        return $this->register($request);
    }

    public function createForRevision(Request $request, ControlledDocument $document, DocumentRevision $revision): Response
    {
        abort_unless($document->currentRevision()->first()?->id === $revision->id, 404);

        return $this->register($request, $revision);
    }

    public function storeForRevision(Request $request, ControlledDocument $document, DocumentRevision $revision, DocumentWorkflow $documents): RedirectResponse
    {
        abort_unless($document->currentRevision()->first()?->id === $revision->id, 404);
        $request->merge(['document_revision_id' => $revision->id, 'type' => 'training']);

        return $this->store($request, $documents);
    }

    private function register(Request $request, ?DocumentRevision $selectedRevision = null): Response
    {
        $user = $request->user();
        $canAssign = Gate::allows('assign', TrainingRecord::class);
        $filter = $request->query('filter');
        $filter = in_array($filter, ['mine', 'overdue', 'review', 'renew'], true) ? $filter : 'all';
        $learnerId = $canAssign ? $request->integer('learner') : 0;
        $today = today()->toDateString();

        $records = TrainingRecord::query()->visibleTo($user)->with('revision:id,status')
            ->when($learnerId > 0, fn (Builder $query) => $query->where('learner_id', $learnerId));

        match ($filter) {
            'mine' => $records->where('learner_id', $user->id),
            'overdue' => $records->where('status', 'assigned')->where('due_on', '<', $today)
                ->whereDoesntHave('revision', fn (Builder $revision) => $revision->where('status', 'superseded')),
            'review' => $records->where('status', 'submitted')
                ->whereDoesntHave('revision', fn (Builder $revision) => $revision->where('status', 'superseded')),
            'renew' => $records->where(fn (Builder $query) => $query
                ->where(fn (Builder $expired) => $expired->where('status', 'verified')->where('expires_on', '<', $today))
                ->orWhereHas('revision', fn (Builder $revision) => $revision->where('status', 'superseded'))),
            default => null,
        };

        $revisions = $canAssign ? DocumentRevision::query()->where('status', 'published')
            ->with('document:id,code,title')->orderBy('controlled_document_id')->get(['id', 'number', 'controlled_document_id']) : collect();

        return Inertia::render('training/Index', [
            'records' => $records->latest('id')->paginate(20)->withQueryString()
                ->through(fn (TrainingRecord $record): array => $this->summary($record)),
            'canAssign' => $canAssign,
            'members' => $canAssign ? User::query()->whereIn('quality_role', User::QUALITY_ROLES)->orderBy('name')->get(['id', 'name', 'email']) : [],
            'revisions' => $revisions->map(fn (DocumentRevision $revision): array => [
                'id' => $revision->id, 'number' => $revision->number, 'document' => $revision->document,
            ]),
            'selectedRevision' => $selectedRevision === null ? 0 : $selectedRevision->id,
            'selectedDocument' => $selectedRevision?->controlled_document_id,
            'learner' => $learnerId,
            'filter' => $filter,
            'today' => $today,
        ]);
    }

    public function store(Request $request, DocumentWorkflow $documents): RedirectResponse
    {
        $actor = $request->user();
        $data = $request->validate([
            'learner_id' => ['required', 'integer'],
            'type' => ['required', Rule::in(TrainingRecord::TYPES)],
            'title' => ['required', 'string', 'max:180'],
            'requirements' => ['required', 'string', 'max:5000'],
            'due_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'document_revision_id' => ['nullable', 'prohibited_if:type,qualification', 'integer'],
        ]);

        $record = DB::transaction(function () use ($data, $actor, $documents): TrainingRecord {
            $learner = User::query()->whereKey((int) $data['learner_id'])->whereIn('quality_role', User::QUALITY_ROLES)->first()
                ?? throw ValidationException::withMessages(['learner_id' => 'Choose an active workspace member.']);

            $revision = null;
            if (isset($data['document_revision_id'])) {
                $target = DocumentRevision::query()->find((int) $data['document_revision_id']);
                $document = $target?->document()->lockForUpdate()->first();
                $revision = $document?->currentRevision()->first();

                if (! $document || ! $revision || $revision->id !== (int) $data['document_revision_id']) {
                    throw ValidationException::withMessages(['document_revision_id' => 'Choose the current published revision.']);
                }
                if (TrainingRecord::where('learner_id', $learner->id)->where('document_revision_id', $revision->id)->exists()) {
                    throw ValidationException::withMessages(['document_revision_id' => 'This person already has training for the selected revision.']);
                }

                $documents->distribute($document, $revision, $actor, [$learner->id], $data['due_on']);
            }

            return TrainingRecord::create([
                'learner_id' => $learner->id, 'learner_name' => $learner->name, 'type' => $data['type'],
                'title' => $data['title'], 'requirements' => $data['requirements'], 'due_on' => $data['due_on'],
                'document_revision_id' => $revision?->id, 'assigned_by' => $actor->id, 'status' => 'assigned',
            ]);
        }, 3);

        return $this->saved($record, 'Training or qualification assigned.');
    }

    public function show(Request $request, TrainingRecord $training): Response
    {
        $actor = $request->user();
        abort_unless(TrainingRecord::query()->visibleTo($actor)->whereKey($training->id)->exists(), 404);
        $training->load('revision.document:id,code,title');
        $revision = $training->revision;
        $isCurrent = $revision === null || $revision->status === 'published';
        $acknowledged = $revision === null || $revision->distributions()->where('recipient_id', $training->learner_id)
            ->whereNotNull('acknowledged_at')->exists();

        return Inertia::render('training/Show', [
            'record' => [
                ...$this->summary($training),
                ...$training->only(['requirements', 'evidence', 'submitted_at', 'review_note', 'reviewer_name', 'reviewed_at']),
            ],
            'document' => $revision?->document ? [
                ...$revision->document->only(['id', 'code', 'title']), 'revision' => $revision->number,
                'canOpen' => Gate::allows('viewRevision', [$revision->document, $revision]),
            ] : null,
            'acknowledged' => $acknowledged,
            'canSubmit' => $isCurrent && $training->status === 'assigned' && Gate::allows('submit', $training),
            'canReview' => $isCurrent && $training->status === 'submitted' && Gate::allows('review', $training),
            'today' => today()->toDateString(),
        ]);
    }

    public function submit(Request $request, TrainingRecord $training): RedirectResponse
    {
        Gate::authorize('submit', $training);
        $data = $request->validate(['evidence' => ['required', 'string', 'max:5000']]);

        DB::transaction(function () use ($training, $data): void {
            $record = TrainingRecord::query()->lockForUpdate()->findOrFail($training->id);
            Gate::authorize('submit', $record);
            $revision = $this->checkCurrentRevision($record);

            if ($record->status !== 'assigned') {
                throw ValidationException::withMessages(['workflow' => 'Only an open assignment can be submitted.']);
            }
            if ($revision && ! $revision->distributions()->where('recipient_id', $record->learner_id)->whereNotNull('acknowledged_at')->exists()) {
                throw ValidationException::withMessages(['workflow' => 'Acknowledge the controlled document before submitting your evidence.']);
            }

            $record->update(['evidence' => $data['evidence'], 'submitted_at' => now(), 'status' => 'submitted']);
        }, 3);

        return $this->saved($training, 'Evidence submitted for review.');
    }

    public function review(Request $request, TrainingRecord $training): RedirectResponse
    {
        Gate::authorize('review', $training);
        $data = $request->validate([
            'decision' => ['required', Rule::in(['verified', 'returned'])],
            'review_note' => ['required', 'string', 'max:5000'],
            'expires_on' => ['nullable', 'prohibited_if:decision,returned', 'date_format:Y-m-d', 'after_or_equal:today'],
        ]);
        $actor = $request->user();

        DB::transaction(function () use ($training, $data, $actor): void {
            $record = TrainingRecord::query()->lockForUpdate()->findOrFail($training->id);
            Gate::authorize('review', $record);
            $this->checkCurrentRevision($record);

            if ($record->status !== 'submitted') {
                throw ValidationException::withMessages(['workflow' => 'Only submitted evidence can be reviewed.']);
            }

            $record->update([
                'status' => $data['decision'] === 'verified' ? 'verified' : 'assigned',
                'review_note' => $data['review_note'], 'reviewer_id' => $actor->id, 'reviewer_name' => $actor->name,
                'reviewed_at' => now(), 'expires_on' => $data['expires_on'] ?? null,
            ]);
        }, 3);

        return $this->saved($training, 'Review recorded.');
    }

    private function checkCurrentRevision(TrainingRecord $record): ?DocumentRevision
    {
        if ($record->document_revision_id === null) {
            return null;
        }

        $revision = $record->revision;
        $document = ControlledDocument::query()->whereKey($revision?->controlled_document_id)->lockForUpdate()->first();

        if (! $revision || $document?->currentRevision()->first()?->id !== $revision->id) {
            throw ValidationException::withMessages(['workflow' => 'This revision has been superseded. Request training on the current copy.']);
        }

        return $revision;
    }

    /** @return array<string, mixed> */
    private function summary(TrainingRecord $record): array
    {
        return [
            ...$record->only(['id', 'learner_name', 'type', 'title', 'due_on', 'status', 'expires_on']),
            'superseded' => $record->revision?->status === 'superseded',
        ];
    }

    private function saved(TrainingRecord $training, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('training.show', $training);
    }
}
