<?php

namespace App\Http\Controllers;

use App\Models\AuditCheck;
use App\Models\QualityRisk;
use App\Models\RiskMitigation;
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

class QualityRiskController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $filter = $request->query('filter');
        $filter = in_array($filter, ['overdue', 'closed'], true) ? $filter : 'open';
        $findingId = $request->integer('finding');
        $source = $findingId > 0 ? $this->availableFinding($user, $findingId) : null;

        return Inertia::render('risks/Index', [
            'risks' => QualityRisk::query()->visibleTo($user)
                ->when($filter === 'closed', fn (Builder $query) => $query->whereNotNull('closed_at'), fn (Builder $query) => $query->whereNull('closed_at'))
                ->when($filter === 'overdue', fn (Builder $query) => $query->where(function (Builder $overdue): void {
                    $date = today()->toDateString();
                    $overdue->where('review_due_on', '<', $date)
                        ->orWhereHas('mitigations', fn (Builder $pending) => $pending->whereNull('completed_at')->where('due_on', '<', $date));
                }))
                ->withCount(['mitigations as open_mitigations' => fn (Builder $query) => $query->whereNull('completed_at')])
                ->orderBy('review_due_on')->orderBy('id')->paginate(20)->withQueryString()
                ->through(fn (QualityRisk $risk): array => [
                    'reference' => $risk->reference(),
                    ...$risk->only(['id', 'title', 'owner_name', 'likelihood', 'impact', 'residual_likelihood', 'residual_impact', 'review_due_on', 'closed_at', 'open_mitigations']),
                ]),
            'filter' => $filter,
            'today' => today()->toDateString(),
            'source' => $source?->only(['id', 'question']),
            'owners' => $user->quality_role === 'manager' ? $this->members()->get(['id', 'name', 'email']) : [],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'description' => ['required', 'string', 'max:5000'],
            'likelihood' => $this->scoreRules(),
            'impact' => $this->scoreRules(),
            'review_due_on' => $this->dateRules(),
            'finding_id' => ['nullable', 'integer', 'min:1'],
            'owner_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $risk = DB::transaction(function () use ($data, $user): QualityRisk {
            $owner = $user->quality_role === 'manager' && isset($data['owner_id'])
                ? $this->findMember((int) $data['owner_id'], 'owner_id')
                : $user;
            $finding = null;
            if (isset($data['finding_id'])) {
                $finding = $this->availableFinding($user, (int) $data['finding_id'])
                    ?? throw ValidationException::withMessages(['finding_id' => 'That audit finding is unavailable.']);
            }

            return QualityRisk::create([
                'title' => $data['title'], 'description' => $data['description'],
                'likelihood' => $data['likelihood'], 'impact' => $data['impact'], 'review_due_on' => $data['review_due_on'],
                'owner_id' => $owner->id, 'owner_name' => $owner->name, 'audit_check_id' => $finding?->id,
            ]);
        }, 3);

        return $this->saved($risk, 'Risk registered.');
    }

    public function show(Request $request, QualityRisk $risk): Response
    {
        $user = $request->user();
        abort_unless(QualityRisk::query()->visibleTo($user)->whereKey($risk->id)->exists(), 404);
        $risk->load(['mitigations' => fn ($query) => $query->orderBy('due_on')->orderBy('id')]);
        $canManage = $risk->closed_at === null && Gate::allows('manage', $risk);
        $finding = $risk->audit_check_id ? $this->availableFinding($user, $risk->audit_check_id) : null;
        $sourceAudit = $finding?->audit;

        return Inertia::render('risks/Show', [
            'risk' => ['reference' => $risk->reference(), ...$risk->only([
                'id', 'title', 'description', 'owner_name', 'likelihood', 'impact', 'review_due_on',
                'residual_likelihood', 'residual_impact', 'review_evidence', 'reviewed_by_name', 'reviewed_at', 'closed_at',
            ])],
            'source' => $sourceAudit ? ['audit_id' => $sourceAudit->id, 'reference' => $sourceAudit->reference(), 'question' => $finding->question] : null,
            'mitigations' => $risk->mitigations->map(fn (RiskMitigation $mitigation): array => [
                ...$mitigation->only(['id', 'title', 'instructions', 'assignee_id', 'assignee_name', 'due_on', 'evidence', 'completed_at']),
                'can_complete' => $risk->closed_at === null && $mitigation->completed_at === null
                    && Gate::allows('completeMitigation', [QualityRisk::class, $mitigation]),
            ]),
            'canManage' => $canManage,
            'canReview' => $risk->closed_at === null && Gate::allows('accept', QualityRisk::class),
            'members' => $canManage ? $this->members()->get(['id', 'name', 'email']) : [],
            'today' => today()->toDateString(),
        ]);
    }

    public function assign(Request $request, QualityRisk $risk): RedirectResponse
    {
        Gate::authorize('manage', $risk);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'instructions' => ['required', 'string', 'max:3000'],
            'assignee_id' => ['required', 'integer'],
            'due_on' => $this->dateRules(),
        ]);

        DB::transaction(function () use ($risk, $data): void {
            $locked = $this->lockOpenRisk($risk);
            Gate::authorize('manage', $locked);
            $member = $this->findMember((int) $data['assignee_id'], 'assignee_id');
            $locked->mitigations()->create([
                'title' => $data['title'], 'instructions' => $data['instructions'], 'due_on' => $data['due_on'],
                'assignee_id' => $member->id, 'assignee_name' => $member->name,
            ]);
        }, 3);

        return $this->saved($risk, 'Mitigation assigned.');
    }

    public function reassign(Request $request, QualityRisk $risk, RiskMitigation $mitigation): RedirectResponse
    {
        Gate::authorize('manage', $risk);
        $data = $request->validate(['assignee_id' => ['required', 'integer'], 'due_on' => $this->dateRules()]);

        DB::transaction(function () use ($risk, $mitigation, $data): void {
            $locked = $this->lockOpenRisk($risk);
            Gate::authorize('manage', $locked);
            $action = $locked->mitigations()->findOrFail($mitigation->id);
            if ($action->completed_at !== null) {
                throw ValidationException::withMessages(['workflow' => 'Completed mitigations cannot be reassigned.']);
            }

            $member = $this->findMember((int) $data['assignee_id'], 'assignee_id');
            $action->update(['assignee_id' => $member->id, 'assignee_name' => $member->name, 'due_on' => $data['due_on']]);
        }, 3);

        return $this->saved($risk, 'Mitigation assignment updated.');
    }

    public function complete(Request $request, QualityRisk $risk, RiskMitigation $mitigation): RedirectResponse
    {
        Gate::authorize('completeMitigation', [QualityRisk::class, $mitigation]);
        $data = $request->validate(['evidence' => ['required', 'string', 'max:5000']]);

        DB::transaction(function () use ($risk, $mitigation, $data): void {
            $locked = $this->lockOpenRisk($risk);
            $action = $locked->mitigations()->findOrFail($mitigation->id);
            Gate::authorize('completeMitigation', [QualityRisk::class, $action]);

            if ($action->completed_at === null) {
                $action->update(['evidence' => $data['evidence'], 'completed_at' => now()]);
            }
        }, 3);

        return $this->saved($risk, 'Mitigation completed.');
    }

    public function review(Request $request, QualityRisk $risk): RedirectResponse
    {
        Gate::authorize('accept', QualityRisk::class);
        $data = $request->validate([
            'residual_likelihood' => $this->scoreRules(),
            'residual_impact' => $this->scoreRules(),
            'review_evidence' => ['required', 'string', 'max:5000'],
            'decision' => ['required', Rule::in(['monitor', 'close'])],
            'review_due_on' => ['nullable', 'required_if:decision,monitor', 'date_format:Y-m-d', 'after_or_equal:today'],
        ]);
        $actor = $request->user();

        DB::transaction(function () use ($risk, $data, $actor): void {
            $locked = $this->lockOpenRisk($risk);
            $closing = $data['decision'] === 'close';
            if ($closing && $locked->mitigations()->whereNull('completed_at')->exists()) {
                throw ValidationException::withMessages(['workflow' => 'Complete all outstanding mitigations before closing the risk.']);
            }

            $locked->update([
                'residual_likelihood' => $data['residual_likelihood'], 'residual_impact' => $data['residual_impact'],
                'review_evidence' => $data['review_evidence'], 'reviewed_by' => $actor->id, 'reviewed_by_name' => $actor->name, 'reviewed_at' => now(),
                'closed_at' => $closing ? now() : null,
                'review_due_on' => $closing ? $locked->review_due_on : $data['review_due_on'],
            ]);
        }, 3);

        return $this->saved($risk, 'Risk review saved.');
    }

    private function lockOpenRisk(QualityRisk $risk): QualityRisk
    {
        $locked = QualityRisk::query()->lockForUpdate()->findOrFail($risk->id);
        if ($locked->closed_at !== null) {
            throw ValidationException::withMessages(['workflow' => 'This risk is closed.']);
        }

        return $locked;
    }

    private function availableFinding(User $user, int $id): ?AuditCheck
    {
        return AuditCheck::query()->whereKey($id)->where('outcome', 'nonconforming')
            ->whereNotNull('nonconformance_id')
            ->whereHas('audit', fn (Builder $audit) => $audit->visibleTo($user))->first();
    }

    /** @return Builder<User> */
    private function members(): Builder
    {
        return User::query()->whereIn('quality_role', User::QUALITY_ROLES)->orderBy('name');
    }

    private function findMember(int $id, string $field): User
    {
        return $this->members()->whereKey($id)->lockForUpdate()->first()
            ?? throw ValidationException::withMessages([$field => 'Select an active workspace user.']);
    }

    /** @return list<string> */
    private function scoreRules(): array
    {
        return ['required', 'integer', 'between:1,5'];
    }

    /** @return list<string> */
    private function dateRules(): array
    {
        return ['required', 'date_format:Y-m-d', 'after_or_equal:today'];
    }

    private function saved(QualityRisk $risk, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('risks.show', $risk);
    }
}
