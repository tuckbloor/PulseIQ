<?php

namespace App\Http\Controllers;

use App\Actions\WorkflowDeadlines;
use App\Models\ControlledDocument;
use App\Models\DocumentRevision;
use App\Models\Nonconformance;
use App\Models\QualityAudit;
use App\Models\SupplierIncident;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request, WorkflowDeadlines $deadlines): Response
    {
        if (Gate::denies('viewAny', ControlledDocument::class)) {
            return Inertia::render('Dashboard', ['overview' => null]);
        }

        $user = $request->user();
        $documents = ControlledDocument::query()->visibleTo($user);

        return Inertia::render('Dashboard', [
            'overview' => [
                'documents' => (clone $documents)->count(),
                'actionRequired' => (clone $documents)->requiringActionFrom($user)->count(),
                'overdue' => $documents->requiringActionFrom($user, overdueOnly: true)->count(),
                'capaAssignments' => Nonconformance::query()->visibleTo($user)->requiringActionFrom($user)->count(),
                'unread' => $user->unreadNotifications()->count(),
                'activity' => $this->activity($user),
                ...$deadlines->forUser($user),
            ],
        ]);
    }

    /** @return list<array{kind: string, id: int, reference: string, title: string, event: string, occurred_at: string}> */
    private function activity(User $user): array
    {
        $revisions = DocumentRevision::query()->visibleTo($user)->where('status', 'published')->whereNotNull('published_at')
            ->with('document:id,code,title')->latest('published_at')->orderByDesc('id')->limit(5)->get();

        $nonconformances = Nonconformance::query()->visibleTo($user)->latest('created_at')->orderByDesc('id')
            ->limit(5)->get(['id', 'title', 'created_at']);
        $supplierDefects = $user->quality_role === 'manager' && $nonconformances->isNotEmpty()
            ? SupplierIncident::query()->whereIn('nonconformance_id', $nonconformances->modelKeys())->pluck('nonconformance_id')
            : collect();

        $audits = QualityAudit::query()->visibleTo($user)->whereNotNull('closed_at')->latest('closed_at')->orderByDesc('id')
            ->limit(5)->get(['id', 'title', 'closed_at']);

        $activity = $revisions->toBase()->map(fn (DocumentRevision $revision): array => [
            'kind' => 'document',
            'id' => $revision->controlled_document_id,
            'reference' => $revision->document->code ?? '',
            'title' => $revision->document->title ?? $revision->filename,
            'event' => "Revision {$revision->number} published",
            'occurred_at' => CarbonImmutable::parse($revision->published_at)->utc()->toIso8601String(),
        ])->concat($nonconformances->map(fn (Nonconformance $record): array => [
            'kind' => 'nonconformance',
            'id' => $record->id,
            'reference' => $record->reference(),
            'title' => $record->title,
            'event' => $supplierDefects->contains($record->id) ? 'Supplier defect raised' : 'Non-conformance reported',
            'occurred_at' => CarbonImmutable::parse($record->created_at)->utc()->toIso8601String(),
        ]))->concat($audits->map(fn (QualityAudit $audit): array => [
            'kind' => 'audit',
            'id' => $audit->id,
            'reference' => $audit->reference(),
            'title' => $audit->title,
            'event' => 'Audit completed',
            'occurred_at' => CarbonImmutable::parse($audit->closed_at)->utc()->toIso8601String(),
        ]));

        return array_values($activity->sortByDesc('occurred_at')->take(5)->all());
    }
}
