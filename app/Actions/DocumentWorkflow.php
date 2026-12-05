<?php

namespace App\Actions;

use App\Jobs\IndexDocumentRevision;
use App\Models\ControlledDocument;
use App\Models\DocumentRevision;
use App\Models\User;
use App\Notifications\DocumentUpdate;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class DocumentWorkflow
{
    public function __construct(private WorkflowSettings $settings, private DocumentSearch $search) {}

    public function create(User $actor, string $code, string $title, UploadedFile $file, string $summary): ControlledDocument
    {
        return $this->withStoredFile($file, function (string $path) use ($actor, $code, $title, $file, $summary): ControlledDocument {
            $document = ControlledDocument::create(['code' => $code, 'title' => $title, 'owner_id' => $actor->id]);
            $this->addRevision($document, $actor, 1, $file, $path, $summary);

            return $document;
        });
    }

    public function revise(ControlledDocument $document, DocumentRevision $base, User $actor, UploadedFile $file, string $summary): void
    {
        $this->withStoredFile($file, function (string $path) use ($document, $base, $actor, $file, $summary): void {
            $document = $this->lockDocument($document);
            Gate::authorize('manage', $document);
            $latest = $document->latestRevision()->firstOrFail();

            if ($latest->id !== $base->id) {
                throw ValidationException::withMessages(['revision' => 'A newer revision already exists. Refresh the page and try again.']);
            }

            $this->requireStatus($latest, ['published', 'changes_requested', 'draft', 'withdrawn']);
            if ($latest->status === 'draft') {
                $latest->update(['status' => 'withdrawn']);
                $this->record($latest, $actor, 'Draft replaced');
            }

            $this->addRevision($document, $actor, $latest->number + 1, $file, $path, $summary);
        });
    }

    public function submit(ControlledDocument $document, DocumentRevision $revision, User $actor, int $reviewerId, string $dueOn): void
    {
        DB::transaction(function () use ($document, $revision, $actor, $reviewerId, $dueOn): void {
            $document = $this->lockDocument($document);
            Gate::authorize('manage', $document);
            $revision = $document->revisions()->findOrFail($revision->id);
            $this->requireStatus($revision, ['draft', 'in_review']);
            $reviewer = User::query()->lockForUpdate()->find($reviewerId);

            if (! $reviewer || ! in_array($reviewer->quality_role, ['manager', 'reviewer'], true)
                || ($reviewer->id !== $revision->reviewer_id && ! in_array($reviewer->quality_role, $this->settings->roles('document_review_role'), true))
                || (in_array($reviewer->id, [$revision->author_id, $document->owner_id], true)
                    && Gate::forUser($reviewer)->denies('reviewOwn', ControlledDocument::class))) {
                throw ValidationException::withMessages(['reviewer_id' => 'Select an eligible reviewer. Own revisions require the admin self-approval setting.']);
            }

            if ($revision->status === 'in_review' && $revision->reviewer_id === $reviewer->id && $revision->review_due_on === $dueOn) {
                return;
            }

            $action = $revision->status === 'draft' ? 'Submitted for review' : 'Review assignment updated';
            $revision->update(['status' => 'in_review', 'reviewer_id' => $reviewer->id, 'review_due_on' => $dueOn]);
            $this->record($revision, $actor, $action, "{$reviewer->name}, due {$dueOn}");
            $this->notify($reviewer, $document, "Review requested for {$document->code}, revision {$revision->number}.");
        }, 3);
    }

    public function withdraw(ControlledDocument $document, DocumentRevision $revision, User $actor, string $reason): void
    {
        DB::transaction(function () use ($document, $revision, $actor, $reason): void {
            $document = $this->lockDocument($document);
            Gate::authorize('manage', $document);
            $revision = $document->revisions()->findOrFail($revision->id);
            $this->requireStatus($revision, ['draft', 'in_review', 'approved']);

            $revision->update(['status' => 'withdrawn']);
            $this->record($revision, $actor, 'Withdrawn', $reason);

            if ($revision->reviewer) {
                $this->notify($revision->reviewer, $document, "Revision {$revision->number} of {$document->code} was withdrawn.");
            }
        }, 3);
    }

    public function decide(ControlledDocument $document, DocumentRevision $revision, User $actor, string $decision, ?string $note): void
    {
        DB::transaction(function () use ($document, $revision, $actor, $decision, $note): void {
            $document = $this->lockDocument($document);
            $revision = $document->revisions()->findOrFail($revision->id);
            Gate::authorize('review', [$document, $revision]);
            $this->requireStatus($revision, ['in_review']);

            $revision->update(['status' => $decision]);
            $action = $decision === 'approved' ? 'Approved' : 'Changes requested';
            $selfApproval = $decision === 'approved' && in_array($actor->id, [$document->owner_id, $revision->author_id], true);
            $this->record($revision, $actor, $selfApproval ? 'Approved by admin (self-approval)' : $action, $note);

            $owner = User::find($document->owner_id);
            if ($owner) {
                $this->notify($owner, $document, "{$action} for {$document->code}, revision {$revision->number}.");
            }
        }, 3);
    }

    /** @param list<int> $recipientIds */
    public function publish(ControlledDocument $document, DocumentRevision $revision, User $actor, array $recipientIds, string $dueOn): void
    {
        DB::transaction(function () use ($document, $revision, $actor, $recipientIds, $dueOn): void {
            $document = $this->lockDocument($document);
            Gate::authorize('manage', $document);
            $revision = $document->revisions()->findOrFail($revision->id);
            $this->requireStatus($revision, ['approved']);
            abort_if($actor->quality_role !== 'manager' && $this->settings->values()['document_publish_role'] === 'manager', 403);

            $current = $document->currentRevision()->first();
            if ($current) {
                $current->update(['status' => 'superseded']);
                DB::table('document_search_indexes')->where('revision_id', $current->id)->delete();
                $this->record($current, $actor, 'Superseded', "Replaced by revision {$revision->number}.");
            }

            $revision->update(['status' => 'published', 'published_at' => now()]);
            $this->record($revision, $actor, 'Published');
            $this->distributeTo($document, $revision, $actor, $recipientIds, $dueOn);
            if ($this->search->model() !== null) {
                IndexDocumentRevision::dispatch($revision->id)->afterCommit();
            }
        }, 3);
    }

    /** @param list<int> $recipientIds */
    public function distribute(ControlledDocument $document, DocumentRevision $revision, User $actor, array $recipientIds, string $dueOn): void
    {
        DB::transaction(function () use ($document, $revision, $actor, $recipientIds, $dueOn): void {
            $document = $this->lockDocument($document);
            Gate::authorize('manage', $document);
            $revision = $document->revisions()->findOrFail($revision->id);
            $this->requireStatus($revision, ['published']);
            $this->distributeTo($document, $revision, $actor, $recipientIds, $dueOn);
        }, 3);
    }

    public function acknowledge(ControlledDocument $document, DocumentRevision $revision, User $actor): void
    {
        DB::transaction(function () use ($document, $revision, $actor): void {
            $document = $this->lockDocument($document);
            $revision = $document->revisions()->findOrFail($revision->id);
            $this->requireStatus($revision, ['published']);
            $distribution = $revision->distributions()->where('recipient_id', $actor->id)->firstOrFail();

            if ($distribution->acknowledged_at === null) {
                $distribution->update(['acknowledged_at' => now()]);
                $this->record($revision, $actor, 'Acknowledged receipt');
            }
        }, 3);
    }

    /** @param list<int> $recipientIds */
    private function distributeTo(ControlledDocument $document, DocumentRevision $revision, User $actor, array $recipientIds, string $dueOn): void
    {
        $recipients = User::query()->whereKey($recipientIds)->whereIn('quality_role', User::QUALITY_ROLES)
            ->orderBy('id')->lockForUpdate()->get();

        if ($recipients->count() !== count($recipientIds)) {
            throw ValidationException::withMessages(['recipient_ids' => 'Select active QMS users.']);
        }

        foreach ($recipients as $recipient) {
            $assignment = $revision->distributions()->firstOrCreate(['recipient_id' => $recipient->id], [
                'recipient_name' => $recipient->name,
                'due_on' => $dueOn,
            ]);

            if ($assignment->wasRecentlyCreated) {
                $this->record($revision, $actor, 'Distributed', "{$recipient->name}, due {$dueOn}");
                $this->notify($recipient, $document, "Acknowledge {$document->code}, revision {$revision->number}, by {$dueOn}.");
            }
        }
    }

    private function addRevision(ControlledDocument $document, User $actor, int $number, UploadedFile $file, string $path, string $summary): void
    {
        $revision = $document->revisions()->create([
            'number' => $number,
            'status' => 'draft',
            'filename' => $file->getClientOriginalName(),
            'path' => $path,
            'summary' => $summary,
            'author_id' => $actor->id,
        ]);
        $this->record($revision, $actor, 'Draft uploaded');
    }

    /** @template TResult
     * @param  Closure(string): TResult  $operation
     * @return TResult
     */
    private function withStoredFile(UploadedFile $file, Closure $operation): mixed
    {
        $path = $file->store('controlled-documents', 'local');

        if ($path === false) {
            throw ValidationException::withMessages(['file' => 'The file could not be stored. Try again.']);
        }

        try {
            return DB::transaction(fn () => $operation($path), 3);
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($path);

            throw $exception;
        }
    }

    private function lockDocument(ControlledDocument $document): ControlledDocument
    {
        return ControlledDocument::query()->lockForUpdate()->findOrFail($document->id);
    }

    /** @param list<string> $statuses */
    private function requireStatus(DocumentRevision $revision, array $statuses): void
    {
        if (! in_array($revision->status, $statuses, true)) {
            throw ValidationException::withMessages(['revision' => 'This revision has changed. Refresh the page and try again.']);
        }
    }

    private function notify(User $recipient, ControlledDocument $document, string $message): void
    {
        $recipient->notify(new DocumentUpdate($document->id, $message));
    }

    private function record(DocumentRevision $revision, User $actor, string $action, ?string $details = null): void
    {
        $revision->activities()->create([
            'actor_id' => $actor->id,
            'actor_name' => $actor->name,
            'action' => $action,
            'details' => $details,
        ]);
    }
}
