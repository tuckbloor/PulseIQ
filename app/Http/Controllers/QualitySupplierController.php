<?php

namespace App\Http\Controllers;

use App\Actions\NonconformanceWorkflow;
use App\Models\Nonconformance;
use App\Models\QualitySupplier;
use App\Models\SupplierAssessment;
use App\Models\SupplierIncident;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class QualitySupplierController extends Controller
{
    public function index(Request $request): Response
    {
        $filter = $request->query('filter');
        $filter = in_array($filter, ['approved', 'due'], true) ? $filter : 'all';
        $search = trim($request->string('search')->limit(100, '')->toString());
        $today = today()->toDateString();
        $suppliers = QualitySupplier::query()->when($search !== '', fn (Builder $query) => $query
            ->where(fn (Builder $match) => $match->whereLike('code', "%{$search}%")->orWhereLike('name', "%{$search}%")))
            ->when($filter === 'approved', fn (Builder $query) => $query->where('status', 'approved'))
            ->when($filter === 'due', fn (Builder $query) => $query->where('next_review_on', '<=', $today));

        return Inertia::render('suppliers/Index', [
            'suppliers' => $suppliers->orderBy('code')->paginate(20, ['id', 'code', 'name', 'status', 'next_review_on'])->withQueryString(),
            'canManage' => Gate::allows('manage', QualitySupplier::class),
            'filter' => $filter, 'search' => $search, 'today' => $today,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $supplier = QualitySupplier::create([...$this->details($request), 'status' => 'pending']);

        return $this->saved($supplier, 'Supplier registered.');
    }

    public function update(Request $request, QualitySupplier $supplier): RedirectResponse
    {
        $supplier->update($this->details($request, $supplier));

        return $this->saved($supplier, 'Supplier details updated.');
    }

    public function show(QualitySupplier $supplier): Response
    {
        $canManage = Gate::allows('manage', QualitySupplier::class);
        $supplier->load('latestAssessment');
        $latest = $supplier->latestAssessment;

        return Inertia::render('suppliers/Show', [
            'supplier' => [
                ...$supplier->only(['id', 'code', 'name', 'scope', 'status', 'next_review_on']),
                'contact_name' => $canManage ? $supplier->contact_name : null,
                'contact_email' => $canManage ? $supplier->contact_email : null,
            ],
            'performance' => $latest ? $this->performance($latest) : null,
            'defects' => [
                'total' => $supplier->incidents()->count(),
                'open' => $supplier->incidents()->whereHas('nonconformance', fn (Builder $query) => $query->where('status', '!=', 'closed'))->count(),
            ],
            'assessments' => $canManage ? $supplier->assessments()->latest('id')->paginate(10, ['*'], 'assessments')->withQueryString()
                ->through(fn (SupplierAssessment $assessment): array => [
                    ...$this->performance($assessment), ...$assessment->only(['id', 'decision', 'next_review_on', 'evidence', 'assessor_name', 'created_at']),
                ]) : null,
            'incidents' => $canManage ? $supplier->incidents()->with('nonconformance:id,title,status,occurred_on')
                ->latest('id')->paginate(10, ['*'], 'incidents')->withQueryString()
                ->through(fn (SupplierIncident $incident): array => [
                    ...$incident->only(['id', 'order_reference']),
                    'ncr' => $incident->nonconformance ? [
                        'reference' => $incident->nonconformance->reference(),
                        ...$incident->nonconformance->only(['id', 'title', 'status', 'occurred_on']),
                    ] : null,
                ]) : null,
            'canManage' => $canManage, 'today' => today()->toDateString(),
        ]);
    }

    public function assess(Request $request, QualitySupplier $supplier): RedirectResponse
    {
        $data = $request->validate([
            'period_from' => ['required', 'date_format:Y-m-d', 'before_or_equal:period_to'],
            'period_to' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'deliveries' => ['required', 'integer', 'between:0,1000000'],
            'on_time_deliveries' => ['required', 'integer', 'min:0', 'lte:deliveries'],
            'rejected_deliveries' => ['required', 'integer', 'min:0', 'lte:deliveries'],
            'decision' => ['required', Rule::in(QualitySupplier::DECISIONS)],
            'next_review_on' => ['nullable', 'required_unless:decision,suspended', 'date_format:Y-m-d', 'after_or_equal:today'],
            'evidence' => ['required', 'string', 'max:5000'],
        ]);
        $actor = $request->user();

        DB::transaction(function () use ($supplier, $actor, $data): void {
            $locked = QualitySupplier::query()->lockForUpdate()->findOrFail($supplier->id);
            $locked->assessments()->create([...$data, 'assessor_id' => $actor->id, 'assessor_name' => $actor->name]);
            $locked->update(['status' => $data['decision'], 'next_review_on' => $data['next_review_on'] ?? null]);
        }, 3);

        return $this->saved($supplier, 'Assessment and approval decision saved.');
    }

    public function raiseDefect(Request $request, QualitySupplier $supplier, NonconformanceWorkflow $workflow): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'description' => ['required', 'string', 'max:4500'],
            'occurred_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'severity' => ['required', Rule::in(Nonconformance::SEVERITIES)],
            'order_reference' => ['nullable', 'string', 'max:180'],
        ]);
        $actor = $request->user();

        $ncr = DB::transaction(function () use ($supplier, $workflow, $data, $actor): Nonconformance {
            $prefix = "Supplier: {$supplier->code} · {$supplier->name}";
            if (isset($data['order_reference'])) {
                $prefix .= "\nOrder or batch: {$data['order_reference']}";
            }

            $record = $workflow->report($actor, [
                'title' => $data['title'], 'description' => $prefix."\n\n".$data['description'],
                'severity' => $data['severity'], 'occurred_on' => $data['occurred_on'],
            ]);
            $supplier->incidents()->create(['nonconformance_id' => $record->id, 'order_reference' => $data['order_reference'] ?? null]);

            return $record;
        }, 3);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Supplier defect linked to an NCR.']);

        return to_route('nonconformances.show', $ncr);
    }

    /** @return array<string, mixed> */
    private function details(Request $request, ?QualitySupplier $supplier = null): array
    {
        $request->merge(['code' => $request->string('code')->upper()->toString()]);

        return $request->validate([
            'code' => ['required', 'string', 'max:40', 'regex:/^[A-Z0-9]+(?:[._-][A-Z0-9]+)*$/', Rule::unique(QualitySupplier::class)->ignore($supplier?->id)],
            'name' => ['required', 'string', 'max:180'],
            'scope' => ['required', 'string', 'max:3000'],
            'contact_name' => ['nullable', 'string', 'max:180'],
            'contact_email' => ['nullable', 'email', 'max:254'],
        ]);
    }

    /** @return array<string, mixed> */
    private function performance(SupplierAssessment $assessment): array
    {
        return [
            ...$assessment->only(['period_from', 'period_to', 'deliveries', 'on_time_deliveries', 'rejected_deliveries']),
            'on_time_rate' => $assessment->onTimeRate(), 'rejection_rate' => $assessment->rejectionRate(),
        ];
    }

    private function saved(QualitySupplier $supplier, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('suppliers.show', $supplier);
    }
}
