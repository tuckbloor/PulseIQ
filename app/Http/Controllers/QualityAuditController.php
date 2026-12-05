<?php

namespace App\Http\Controllers;

use App\Actions\NonconformanceWorkflow;
use App\Models\AuditCheck;
use App\Models\Nonconformance;
use App\Models\QualityAudit;
use App\Models\QualityRisk;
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

class QualityAuditController extends Controller
{
    public function index(Request $request): Response
    {
        $canSchedule = Gate::allows('schedule', QualityAudit::class);
        $filter = $request->query('filter');
        $filter = in_array($filter, ['overdue', 'closed'], true) ? $filter : 'open';

        return Inertia::render('audits/Index', [
            'audits' => QualityAudit::query()->visibleTo($request->user())
                ->when($filter === 'closed', fn (Builder $query) => $query->whereNotNull('closed_at'), fn (Builder $query) => $query->whereNull('closed_at'))
                ->when($filter === 'overdue', fn (Builder $query) => $query->where('scheduled_on', '<', today()->toDateString()))
                ->withCount(['checks', 'checks as answered_count' => fn (Builder $query) => $query->whereNotNull('outcome')])
                ->orderBy('scheduled_on')->orderBy('id')->paginate(20)->withQueryString()
                ->through(fn (QualityAudit $audit): array => ['reference' => $audit->reference(), ...$audit->only(['id', 'title', 'scheduled_on', 'auditor_name', 'closed_at', 'checks_count', 'answered_count'])]),
            'filter' => $filter,
            'canSchedule' => $canSchedule,
            'auditors' => $canSchedule ? $this->auditors()->get(['id', 'name', 'email']) : [],
            'today' => today()->toDateString(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'scope' => ['required', 'string', 'max:3000'],
            'auditor_id' => ['required', 'integer'],
            'scheduled_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'checklist' => ['required', 'string', 'max:12000'],
        ]);
        $questions = array_values(array_filter(array_map(trim(...), explode("\n", $data['checklist'])), fn (string $line): bool => $line !== ''));
        if ($questions === [] || count($questions) > 50 || $questions !== array_values(array_unique($questions))
            || array_any($questions, fn (string $question): bool => mb_strlen($question) > 250)) {
            throw ValidationException::withMessages(['checklist' => 'Enter 1 to 50 distinct checks, with up to 250 characters per line.']);
        }

        $audit = DB::transaction(function () use ($data, $questions): QualityAudit {
            $auditor = $this->findAuditor((int) $data['auditor_id']);
            $audit = QualityAudit::create([
                'title' => $data['title'], 'scope' => $data['scope'], 'scheduled_on' => $data['scheduled_on'],
                'auditor_id' => $auditor->id, 'auditor_name' => $auditor->name,
            ]);
            $audit->checks()->createMany(array_map(fn (string $question): array => ['question' => $question], $questions));

            return $audit;
        }, 3);

        return $this->saved($audit, 'Audit scheduled.');
    }

    public function show(Request $request, QualityAudit $audit): Response
    {
        $user = $request->user();
        abort_unless(QualityAudit::query()->visibleTo($user)->whereKey($audit->id)->exists(), 404);
        $audit->load(['checks' => fn ($query) => $query->orderBy('id')]);
        $canSchedule = Gate::allows('schedule', QualityAudit::class) && $audit->closed_at === null;
        $checkIds = $audit->checks->modelKeys();
        $ncrs = Nonconformance::query()->whereKey($audit->checks->pluck('nonconformance_id')->filter()->all())
            ->get(['id', 'status'])->keyBy('id');
        $visibleNcrs = Nonconformance::query()->visibleTo($user)->whereKey($ncrs->modelKeys())->pluck('id');
        $risks = QualityRisk::query()->visibleTo($user)->whereIn('audit_check_id', $checkIds)
            ->orderBy('id')->get(['id', 'title', 'audit_check_id'])->groupBy('audit_check_id');

        return Inertia::render('audits/Show', [
            'audit' => ['reference' => $audit->reference(), ...$audit->only(['id', 'title', 'scope', 'scheduled_on', 'auditor_id', 'auditor_name', 'closed_by_name', 'closed_at'])],
            'checks' => $audit->checks->map(function (AuditCheck $check) use ($ncrs, $visibleNcrs, $risks): array {
                $ncr = $ncrs->get($check->nonconformance_id);

                return [
                    ...$check->only(['id', 'question', 'outcome', 'evidence', 'answered_by_name', 'answered_at']),
                    'ncr' => $ncr ? [
                        'reference' => $ncr->reference(), 'status' => $ncr->status,
                        'id' => $visibleNcrs->contains($ncr->id) ? $ncr->id : null,
                    ] : null,
                    'risks' => $risks->get($check->id, collect())->map(fn (QualityRisk $risk): array => [
                        'id' => $risk->id, 'reference' => $risk->reference(), 'title' => $risk->title,
                    ]),
                ];
            }),
            'canConduct' => $audit->closed_at === null && Gate::allows('conduct', $audit),
            'canSchedule' => $canSchedule,
            'auditors' => $canSchedule ? $this->auditors()->get(['id', 'name', 'email']) : [],
            'today' => today()->toDateString(),
        ]);
    }

    public function reschedule(Request $request, QualityAudit $audit): RedirectResponse
    {
        $data = $request->validate([
            'auditor_id' => ['required', 'integer'],
            'scheduled_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
        ]);

        DB::transaction(function () use ($audit, $data): void {
            $locked = $this->lockOpenAudit($audit);
            $auditor = $this->findAuditor((int) $data['auditor_id']);
            $locked->update(['auditor_id' => $auditor->id, 'auditor_name' => $auditor->name, 'scheduled_on' => $data['scheduled_on']]);
        }, 3);

        return $this->saved($audit, 'Audit schedule updated.');
    }

    public function answer(Request $request, QualityAudit $audit, AuditCheck $check): RedirectResponse
    {
        Gate::authorize('conduct', $audit);
        $data = $request->validate([
            'outcome' => ['required', Rule::in(AuditCheck::OUTCOMES)],
            'evidence' => ['required', 'string', 'max:5000'],
        ]);
        $actor = $request->user();

        DB::transaction(function () use ($audit, $check, $data, $actor): void {
            $locked = $this->lockOpenAudit($audit);
            Gate::authorize('conduct', $locked);
            $item = $locked->checks()->findOrFail($check->id);
            if ($item->nonconformance_id !== null) {
                throw ValidationException::withMessages(['workflow' => 'The original finding is retained after an NCR has been raised.']);
            }

            $item->update([
                'outcome' => $data['outcome'], 'evidence' => $data['evidence'],
                'answered_by' => $actor->id, 'answered_by_name' => $actor->name, 'answered_at' => now(),
            ]);
        }, 3);

        return $this->saved($audit, 'Checklist result saved.');
    }

    public function raiseFinding(Request $request, QualityAudit $audit, AuditCheck $check, NonconformanceWorkflow $workflow): RedirectResponse
    {
        Gate::authorize('conduct', $audit);
        $data = $request->validate(['severity' => ['required', Rule::in(Nonconformance::SEVERITIES)]]);
        $actor = $request->user();

        DB::transaction(function () use ($audit, $check, $data, $actor, $workflow): void {
            $locked = $this->lockOpenAudit($audit);
            Gate::authorize('conduct', $locked);
            $item = $locked->checks()->findOrFail($check->id);

            if ($item->nonconformance_id !== null) {
                return;
            }

            if ($item->outcome !== 'nonconforming' || $item->evidence === null) {
                throw ValidationException::withMessages(['workflow' => 'Record a nonconforming result and evidence before raising an NCR.']);
            }

            $ncr = $workflow->report($actor, [
                'title' => str($item->question)->limit(180, '…')->toString(),
                'description' => "{$locked->reference()} · {$locked->title}\n\n{$item->evidence}",
                'severity' => $data['severity'],
                'occurred_on' => $item->answered_at?->toDateString() ?? today()->toDateString(),
            ]);
            $item->update(['nonconformance_id' => $ncr->id]);
        }, 3);

        return $this->saved($audit, 'Finding linked to an NCR.');
    }

    public function close(Request $request, QualityAudit $audit): RedirectResponse
    {
        Gate::authorize('conduct', $audit);

        DB::transaction(function () use ($audit, $request): void {
            $locked = $this->lockOpenAudit($audit);
            Gate::authorize('conduct', $locked);
            if (! $locked->checks()->exists()
                || $locked->checks()->whereNull('outcome')->exists()
                || $locked->checks()->where('outcome', 'nonconforming')->whereNull('nonconformance_id')->exists()) {
                throw ValidationException::withMessages(['workflow' => 'Answer every check and raise an NCR for each nonconforming finding before closing.']);
            }

            $locked->update(['closed_by' => $request->user()->id, 'closed_by_name' => $request->user()->name, 'closed_at' => now()]);
        }, 3);

        return $this->saved($audit, 'Audit closed.');
    }

    private function lockOpenAudit(QualityAudit $audit): QualityAudit
    {
        $locked = QualityAudit::query()->lockForUpdate()->findOrFail($audit->id);
        if ($locked->closed_at !== null) {
            throw ValidationException::withMessages(['workflow' => 'This audit is closed.']);
        }

        return $locked;
    }

    /** @return Builder<User> */
    private function auditors(): Builder
    {
        return User::query()->whereIn('quality_role', ['manager', 'reviewer'])->orderBy('name');
    }

    private function findAuditor(int $id): User
    {
        return $this->auditors()->whereKey($id)->lockForUpdate()->first()
            ?? throw ValidationException::withMessages(['auditor_id' => 'Choose a reviewer or administrator.']);
    }

    private function saved(QualityAudit $audit, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('audits.show', $audit);
    }
}
