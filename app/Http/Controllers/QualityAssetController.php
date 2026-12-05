<?php

namespace App\Http\Controllers;

use App\Models\AssetService;
use App\Models\QualityAsset;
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

class QualityAssetController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $filter = $request->query('filter');
        $filter = in_array($filter, ['mine', 'overdue'], true) ? $filter : 'all';
        $search = trim($request->string('search')->limit(100, '')->toString());
        $today = today()->toDateString();

        $assets = QualityAsset::query()
            ->with(['latestCalibration', 'latestInspection', 'latestMaintenance'])
            ->withMin(['services as next_due_on' => fn (Builder $query) => $query->whereNull('completed_at')], 'due_on')
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $matches) => $matches
                ->whereLike('tag', "%{$search}%")->orWhereLike('name', "%{$search}%")->orWhereLike('location', "%{$search}%")))
            ->when($filter === 'mine', fn (Builder $query) => $query->whereHas('services', fn (Builder $pending) => $pending
                ->whereNull('completed_at')->where('assignee_id', $user->id)))
            ->when($filter === 'overdue', fn (Builder $query) => $query->whereHas('services', fn (Builder $pending) => $pending
                ->whereNull('completed_at')->where('due_on', '<', $today)));

        return Inertia::render('assets/Index', [
            'assets' => $assets->orderBy('tag')->paginate(20)->withQueryString()->through(fn (QualityAsset $asset): array => [
                ...$asset->only(['id', 'tag', 'name', 'location', 'next_due_on']), 'on_hold' => $asset->onHold(),
            ]),
            'filter' => $filter, 'search' => $search, 'today' => $today,
            'canManage' => Gate::allows('manage', QualityAsset::class),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['tag' => $request->string('tag')->upper()->toString()]);
        $data = $request->validate([
            'tag' => ['required', 'string', 'max:40', 'regex:/^[A-Z0-9]+(?:[._-][A-Z0-9]+)*$/', Rule::unique(QualityAsset::class)],
            'name' => ['required', 'string', 'max:180'],
            'location' => ['required', 'string', 'max:180'],
            'serial_number' => ['nullable', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:3000'],
        ]);

        return $this->saved(QualityAsset::create($data), 'Asset registered.');
    }

    public function show(QualityAsset $asset): Response
    {
        $canManage = Gate::allows('manage', QualityAsset::class);
        $asset->load(['latestCalibration', 'latestInspection', 'latestMaintenance']);

        return Inertia::render('assets/Show', [
            'asset' => [...$asset->only(['id', 'tag', 'name', 'location', 'serial_number', 'description']), 'on_hold' => $asset->onHold()],
            'pending' => $asset->services()->whereNull('completed_at')->orderBy('due_on')->get()->map(fn (AssetService $service): array => [
                ...$service->only(['id', 'type', 'instructions', 'assignee_id', 'assignee_name', 'due_on', 'repeat_every_days']),
                'can_complete' => Gate::allows('completeService', [QualityAsset::class, $service]),
            ]),
            'history' => $asset->services()->whereNotNull('completed_at')->latest('completed_at')->orderByDesc('id')->paginate(12)->through(
                fn (AssetService $service): array => $service->only(['id', 'type', 'assignee_name', 'due_on', 'outcome', 'evidence', 'completed_at']),
            ),
            'canManage' => $canManage,
            'members' => $canManage ? User::query()->whereIn('quality_role', User::QUALITY_ROLES)->orderBy('name')->get(['id', 'name', 'email']) : [],
            'today' => today()->toDateString(),
        ]);
    }

    public function schedule(Request $request, QualityAsset $asset): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(AssetService::TYPES)],
            'instructions' => ['required', 'string', 'max:3000'],
            'assignee_id' => ['required', 'integer'],
            'due_on' => $this->dateRules(),
            'repeat_every_days' => ['nullable', 'integer', 'between:1,3650'],
        ]);

        DB::transaction(function () use ($asset, $data): void {
            $locked = $this->lockAsset($asset);

            if ($locked->services()->where('type', $data['type'])->whereNull('completed_at')->exists()) {
                throw ValidationException::withMessages(['type' => 'An open service of this type is already scheduled for this asset.']);
            }

            $member = $this->findMember((int) $data['assignee_id']);
            $locked->services()->create([
                'type' => $data['type'], 'instructions' => $data['instructions'], 'due_on' => $data['due_on'],
                'assignee_id' => $member->id, 'assignee_name' => $member->name,
                'repeat_every_days' => $data['repeat_every_days'] ?? null,
            ]);
        }, 3);

        return $this->saved($asset, 'Service scheduled.');
    }

    public function reassign(Request $request, QualityAsset $asset, AssetService $service): RedirectResponse
    {
        $data = $request->validate(['assignee_id' => ['required', 'integer'], 'due_on' => $this->dateRules()]);

        DB::transaction(function () use ($asset, $service, $data): void {
            $task = $this->lockAsset($asset)->services()->findOrFail($service->id);
            if ($task->completed_at !== null) {
                throw ValidationException::withMessages(['workflow' => 'Completed services cannot be reassigned.']);
            }

            $member = $this->findMember((int) $data['assignee_id']);
            $task->update(['assignee_id' => $member->id, 'assignee_name' => $member->name, 'due_on' => $data['due_on']]);
        }, 3);

        return $this->saved($asset, 'Service assignment updated.');
    }

    public function complete(Request $request, QualityAsset $asset, AssetService $service): RedirectResponse
    {
        Gate::authorize('completeService', [QualityAsset::class, $service]);
        $data = $request->validate([
            'outcome' => ['required', Rule::in(['passed', 'failed'])],
            'evidence' => ['required', 'string', 'max:5000'],
        ]);

        DB::transaction(function () use ($asset, $service, $data, $request): void {
            $locked = $this->lockAsset($asset);
            $task = $locked->services()->findOrFail($service->id);
            Gate::authorize('completeService', [QualityAsset::class, $task]);

            if ($task->completed_at !== null) {
                return;
            }

            $task->update(['outcome' => $data['outcome'], 'evidence' => $data['evidence'], 'completed_at' => now()]);
            if ($data['outcome'] === 'passed' && $task->repeat_every_days !== null) {
                $locked->services()->create([
                    ...$task->only(['type', 'instructions', 'assignee_id', 'repeat_every_days']),
                    'assignee_name' => $request->user()->name,
                    'due_on' => today()->addDays($task->repeat_every_days)->toDateString(),
                ]);
            }
        }, 3);

        return $this->saved($asset, 'Service result recorded.');
    }

    private function lockAsset(QualityAsset $asset): QualityAsset
    {
        return QualityAsset::query()->lockForUpdate()->findOrFail($asset->id);
    }

    private function findMember(int $id): User
    {
        return User::query()->whereKey($id)->whereIn('quality_role', User::QUALITY_ROLES)->lockForUpdate()->first()
            ?? throw ValidationException::withMessages(['assignee_id' => 'Select an active workspace user.']);
    }

    /** @return list<string> */
    private function dateRules(): array
    {
        return ['required', 'date_format:Y-m-d', 'after_or_equal:today'];
    }

    private function saved(QualityAsset $asset, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('assets.show', $asset);
    }
}
