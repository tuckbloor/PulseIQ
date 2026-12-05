<?php

namespace App\Http\Controllers;

use App\Actions\NonconformanceWorkflow;
use App\Actions\WorkflowSettings;
use App\Models\CapaAction;
use App\Models\CustomerFeedback;
use App\Models\Nonconformance;
use App\Models\SupplierIncident;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class NonconformanceController extends Controller
{
    public function __construct(private NonconformanceWorkflow $workflow, private WorkflowSettings $settings) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $search = trim($request->string('search')->limit(100, '')->toString());
        $filter = $request->query('filter');
        $status = $request->query('status');
        $records = Nonconformance::query()->visibleTo($user);

        if ($search !== '') {
            $records->where(function (Builder $matches) use ($search): void {
                $matches->whereLike('title', "%{$search}%");
                if (preg_match('/^(?:NCR-)?(\d{1,15})$/i', $search, $reference)) {
                    $matches->orWhere('id', (int) $reference[1]);
                }
            });
        }

        if (in_array($filter, ['mine', 'overdue'], true)) {
            $records->requiringActionFrom($user, overdue: $filter === 'overdue');
        }

        if (in_array($status, Nonconformance::STATUSES, true)) {
            $records->where('status', $status);
        }

        return Inertia::render('nonconformances/Index', [
            'records' => $records->latest('id')->paginate(20, ['id', 'title', 'severity', 'status', 'occurred_on'])->withQueryString()
                ->through(fn (Nonconformance $record): array => ['reference' => $record->reference(), ...$record->getAttributes()]),
            'filters' => [
                'search' => $search,
                'filter' => in_array($filter, ['mine', 'overdue'], true) ? $filter : 'all',
                'status' => in_array($status, Nonconformance::STATUSES, true) ? $status : '',
            ],
            'today' => today()->toDateString(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $report = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'description' => ['required', 'string', 'max:5000'],
            'severity' => ['required', Rule::in(Nonconformance::SEVERITIES)],
            'occurred_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
        ]);

        $record = $this->workflow->report($request->user(), [
            'title' => $report['title'],
            'description' => $report['description'],
            'severity' => $report['severity'],
            'occurred_on' => $report['occurred_on'],
        ]);

        return $this->saved($record, 'Non-conformance reported.');
    }

    public function show(Request $request, Nonconformance $nonconformance): Response
    {
        $user = $request->user();
        abort_unless(Nonconformance::query()->visibleTo($user)->whereKey($nonconformance->id)->exists(), 404);

        $canManage = Gate::allows('manage', Nonconformance::class);
        $nonconformance->load(['actions' => fn ($query) => $query->orderBy('id'), 'activities' => fn ($query) => $query->latest('id'), 'verifier:id,name']);

        $settings = $canManage ? $this->settings->values() : WorkflowSettings::DEFAULTS;

        return Inertia::render('nonconformances/Show', [
            'record' => [
                ...$nonconformance->only(['id', 'title', 'description', 'severity', 'occurred_on', 'status', 'reporter_name', 'containment', 'root_cause', 'cycle', 'verification_due_on', 'verification_criteria', 'closed_at']),
                'reference' => $nonconformance->reference(),
                'verifier' => $nonconformance->verifier,
            ],
            'actions' => $nonconformance->actions->map(fn (CapaAction $action): array => [
                ...$action->only(['id', 'cycle', 'type', 'title', 'instructions', 'assignee_id', 'assignee_name', 'due_on', 'evidence', 'completed_at']),
                'can_complete' => $nonconformance->status === 'action_plan' && $action->completed_at === null
                    && Gate::allows('completeAction', [Nonconformance::class, $action]),
            ]),
            'activity' => $nonconformance->activities->map->only(['id', 'actor_name', 'event', 'details', 'created_at']),
            'relatedSupplier' => $canManage ? SupplierIncident::query()->where('nonconformance_id', $nonconformance->id)->value('quality_supplier_id') : null,
            'relatedComplaint' => $canManage ? CustomerFeedback::query()->where('nonconformance_id', $nonconformance->id)->first(['id', 'quality_customer_id']) : null,
            'canManage' => $canManage,
            'verificationRole' => $settings['capa_verification_role'],
            'actionDue' => today()->addDays((int) $settings['capa_action_days'])->toDateString(),
            'verificationDue' => today()->addDays((int) $settings['capa_verification_days'])->toDateString(),
            'canVerify' => $nonconformance->status === 'verification' && Gate::allows('verify', $nonconformance),
            'members' => $canManage ? User::query()->whereIn('quality_role', User::QUALITY_ROLES)->orderBy('name')->get(['id', 'name', 'email', 'quality_role']) : [],
            'today' => today()->toDateString(),
        ]);
    }

    public function investigate(Request $request, Nonconformance $nonconformance): RedirectResponse
    {
        $data = $request->validate([
            'containment' => ['required', 'string', 'max:5000'],
            'root_cause' => ['required', 'string', 'max:5000'],
        ]);
        $this->workflow->investigate($nonconformance, $request->user(), $data['containment'], $data['root_cause']);

        return $this->saved($nonconformance, 'Investigation saved.');
    }

    public function assign(Request $request, Nonconformance $nonconformance): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(CapaAction::TYPES)],
            'title' => ['required', 'string', 'max:180'],
            'instructions' => ['required', 'string', 'max:3000'],
            'assignee_id' => ['required', 'integer'],
            'due_on' => $this->dueDateRules(),
        ]);
        $this->workflow->assign($nonconformance, $request->user(), [
            'type' => $data['type'],
            'title' => $data['title'],
            'instructions' => $data['instructions'],
            'assignee_id' => (int) $data['assignee_id'],
            'due_on' => $data['due_on'],
        ]);

        return $this->saved($nonconformance, 'CAPA action assigned.');
    }

    public function reassign(Request $request, Nonconformance $nonconformance, CapaAction $action): RedirectResponse
    {
        $data = $request->validate(['assignee_id' => ['required', 'integer'], 'due_on' => $this->dueDateRules()]);
        $this->workflow->reassign($nonconformance, $action, $request->user(), (int) $data['assignee_id'], $data['due_on']);

        return $this->saved($nonconformance, 'Assignment updated.');
    }

    public function complete(Request $request, Nonconformance $nonconformance, CapaAction $action): RedirectResponse
    {
        Gate::authorize('completeAction', [Nonconformance::class, $action]);
        $data = $request->validate(['evidence' => ['required', 'string', 'max:5000']]);
        $this->workflow->complete($nonconformance, $action, $request->user(), $data['evidence']);

        return $this->saved($nonconformance, 'Action completed.');
    }

    public function requestVerification(Request $request, Nonconformance $nonconformance): RedirectResponse
    {
        $data = $request->validate([
            'verifier_id' => ['required', 'integer'],
            'due_on' => $this->dueDateRules(),
            'criteria' => ['required', 'string', 'max:5000'],
        ]);
        $this->workflow->requestVerification($nonconformance, $request->user(), (int) $data['verifier_id'], $data['due_on'], $data['criteria']);

        return $this->saved($nonconformance, 'Effectiveness check assigned.');
    }

    public function verify(Request $request, Nonconformance $nonconformance): RedirectResponse
    {
        Gate::authorize('verify', $nonconformance);
        $data = $request->validate([
            'outcome' => ['required', Rule::in(['effective', 'ineffective'])],
            'evidence' => ['required', 'string', 'max:5000'],
        ]);
        $effective = $data['outcome'] === 'effective';
        $this->workflow->verify($nonconformance, $request->user(), $effective, $data['evidence']);

        return $this->saved($nonconformance, $effective ? 'Effectiveness verified. Record closed.' : 'Follow-up actions required.');
    }

    /** @return list<string> */
    private function dueDateRules(): array
    {
        return ['required', 'date_format:Y-m-d', 'after_or_equal:today'];
    }

    private function saved(Nonconformance $record, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('nonconformances.show', $record);
    }
}
