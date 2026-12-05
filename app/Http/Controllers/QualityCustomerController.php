<?php

namespace App\Http\Controllers;

use App\Actions\NonconformanceWorkflow;
use App\Models\CustomerFeedback;
use App\Models\Nonconformance;
use App\Models\QualityCustomer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class QualityCustomerController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim($request->string('search')->limit(100, '')->toString());
        $today = today()->toDateString();
        $customers = QualityCustomer::query()
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $matches) => $matches
                ->whereLike('code', "%{$search}%")->orWhereLike('name', "%{$search}%")))
            ->withCount([
                'feedback as open_complaints' => fn (Builder $query) => $query->where('type', 'complaint')->whereNull('closed_at'),
                'feedback as overdue_responses' => fn (Builder $query) => $this->overdueResponses($query, $today),
            ]);

        return Inertia::render('customers/Index', [
            'customers' => $customers->orderBy('code')->paginate(20)->withQueryString()->through(
                fn (QualityCustomer $customer): array => $customer->only(['id', 'code', 'name', 'open_complaints', 'overdue_responses']),
            ),
            'search' => $search,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->customerSaved(QualityCustomer::create($this->details($request)), 'Customer registered.');
    }

    public function update(Request $request, QualityCustomer $customer): RedirectResponse
    {
        $customer->update($this->details($request, $customer));

        return $this->customerSaved($customer, 'Customer details updated.');
    }

    public function show(Request $request, QualityCustomer $customer): Response
    {
        $filter = $request->query('filter');
        $filter = in_array($filter, ['all', 'overdue', 'closed'], true) ? $filter : 'open';
        $today = today()->toDateString();
        $entries = $customer->feedback()
            ->when($filter === 'open', fn ($query) => $query->whereNull('closed_at'))
            ->when($filter === 'closed', fn ($query) => $query->whereNotNull('closed_at'))
            ->when($filter === 'overdue', fn (Builder $query) => $this->overdueResponses($query, $today));

        return Inertia::render('customers/Show', [
            'customer' => $customer->only(['id', 'code', 'name', 'contact_name', 'contact_email']),
            'entries' => $entries->latest('received_on')->orderByDesc('id')->paginate(20)->withQueryString()->through(
                fn (CustomerFeedback $feedback): array => [
                    'reference' => $feedback->reference(),
                    ...$feedback->only(['id', 'type', 'title', 'received_on', 'due_on', 'responded_on', 'closed_at']),
                ],
            ),
            'filter' => $filter, 'today' => $today,
        ]);
    }

    public function logFeedback(Request $request, QualityCustomer $customer): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(CustomerFeedback::TYPES)],
            'title' => ['required', 'string', 'max:180'],
            'description' => ['required', 'string', 'max:4500'],
            'received_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'due_on' => ['nullable', 'required_if:type,complaint', 'date_format:Y-m-d', 'after_or_equal:received_on'],
        ]);
        $feedback = $customer->feedback()->create([...$data, 'reported_by' => $request->user()->id]);

        return $this->feedbackSaved($customer, $feedback, 'Customer contact logged.');
    }

    public function feedback(QualityCustomer $customer, CustomerFeedback $feedback): Response
    {
        $feedback->load('nonconformance:id,status');
        $ncr = $feedback->nonconformance;

        return Inertia::render('customers/Feedback', [
            'customer' => $customer->only(['id', 'code', 'name']),
            'entry' => [
                'reference' => $feedback->reference(),
                ...$feedback->only([
                    'id', 'type', 'title', 'description', 'received_on', 'due_on', 'response', 'responded_on',
                    'responder_name', 'resolution', 'closed_at', 'closed_by_name',
                ]),
            ],
            'ncr' => $ncr ? ['reference' => $ncr->reference(), ...$ncr->only(['id', 'status'])] : null,
            'today' => today()->toDateString(),
        ]);
    }

    public function respond(Request $request, QualityCustomer $customer, CustomerFeedback $feedback): RedirectResponse
    {
        $data = $request->validate([
            'response' => ['required', 'string', 'max:5000'],
            'responded_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after_or_equal:'.$feedback->received_on],
        ]);

        DB::transaction(function () use ($customer, $feedback, $request, $data): void {
            $locked = $this->lockOpenFeedback($customer, $feedback);
            if ($locked->responded_on !== null) {
                throw ValidationException::withMessages(['workflow' => 'A response is already recorded for this entry.']);
            }

            $locked->update([...$data, 'responder_name' => $request->user()->name]);
        }, 3);

        return $this->feedbackSaved($customer, $feedback, 'Customer response recorded.');
    }

    public function raiseComplaint(Request $request, QualityCustomer $customer, CustomerFeedback $feedback, NonconformanceWorkflow $workflow): RedirectResponse
    {
        $data = $request->validate(['severity' => ['required', Rule::in(Nonconformance::SEVERITIES)]]);
        $actor = $request->user();

        DB::transaction(function () use ($customer, $feedback, $actor, $workflow, $data): void {
            $locked = $this->lockOpenFeedback($customer, $feedback);
            if ($locked->type !== 'complaint') {
                throw ValidationException::withMessages(['workflow' => 'Raise an NCR from a complaint record.']);
            }

            if ($locked->nonconformance_id !== null) {
                return;
            }

            $ncr = $workflow->report($actor, [
                'title' => $locked->title,
                'description' => "Customer complaint {$locked->reference()} · {$customer->code}\n\n{$locked->description}",
                'severity' => $data['severity'], 'occurred_on' => $locked->received_on,
            ]);
            $locked->update(['nonconformance_id' => $ncr->id]);
        }, 3);

        return $this->feedbackSaved($customer, $feedback, 'Complaint linked to an NCR.');
    }

    public function close(Request $request, QualityCustomer $customer, CustomerFeedback $feedback): RedirectResponse
    {
        $data = $request->validate(['resolution' => ['required', 'string', 'max:5000']]);

        DB::transaction(function () use ($customer, $feedback, $data, $request): void {
            $locked = $this->lockOpenFeedback($customer, $feedback);
            if ($locked->type === 'complaint' && $locked->responded_on === null) {
                throw ValidationException::withMessages(['workflow' => 'Record the customer response before closing the complaint.']);
            }

            $ncr = $locked->nonconformance;
            if ($ncr !== null && $ncr->status !== 'closed') {
                throw ValidationException::withMessages(['workflow' => 'Complete the linked NCR and CAPA workflow before closing this complaint.']);
            }

            $locked->update(['resolution' => $data['resolution'], 'closed_by_name' => $request->user()->name, 'closed_at' => now()]);
        }, 3);

        return $this->feedbackSaved($customer, $feedback, 'Customer entry closed.');
    }

    private function lockOpenFeedback(QualityCustomer $customer, CustomerFeedback $feedback): CustomerFeedback
    {
        $locked = $customer->feedback()->lockForUpdate()->findOrFail($feedback->id);
        if ($locked->closed_at !== null) {
            throw ValidationException::withMessages(['workflow' => 'This entry is closed.']);
        }

        return $locked;
    }

    /**
     * @param  Builder<CustomerFeedback>  $query
     * @return Builder<CustomerFeedback>
     */
    private function overdueResponses(Builder $query, string $today): Builder
    {
        return $query->whereNull('closed_at')->whereNull('responded_on')->where('due_on', '<', $today);
    }

    /** @return array<string, mixed> */
    private function details(Request $request, ?QualityCustomer $customer = null): array
    {
        $request->merge(['code' => $request->string('code')->upper()->toString()]);

        return $request->validate([
            'code' => ['required', 'string', 'max:40', 'regex:/^[A-Z0-9]+(?:[._-][A-Z0-9]+)*$/', Rule::unique(QualityCustomer::class)->ignore($customer?->id)],
            'name' => ['required', 'string', 'max:180'],
            'contact_name' => ['nullable', 'string', 'max:180'],
            'contact_email' => ['nullable', 'email', 'max:254'],
        ]);
    }

    private function customerSaved(QualityCustomer $customer, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('customers.show', $customer);
    }

    private function feedbackSaved(QualityCustomer $customer, CustomerFeedback $feedback, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('customers.feedback', [$customer, $feedback]);
    }
}
