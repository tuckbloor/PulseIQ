<?php

namespace App\Actions;

use App\Models\CapaAction;
use App\Models\Nonconformance;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class NonconformanceWorkflow
{
    public function __construct(private WorkflowSettings $settings) {}

    /** @param array{title: string, description: string, severity: string, occurred_on: string} $report */
    public function report(User $actor, array $report): Nonconformance
    {
        return DB::transaction(function () use ($actor, $report): Nonconformance {
            $record = Nonconformance::create([
                ...$report, 'status' => 'reported', 'cycle' => 1,
                'reporter_id' => $actor->id, 'reporter_name' => $actor->name,
            ]);
            $this->record($record, $actor, 'Non-conformance reported');

            return $record;
        }, 3);
    }

    public function investigate(Nonconformance $record, User $actor, string $containment, string $rootCause): void
    {
        $this->withLock($record, function (Nonconformance $locked) use ($actor, $containment, $rootCause): void {
            $this->requireStatus($locked, 'reported', 'action_plan');
            $locked->update(['containment' => $containment, 'root_cause' => $rootCause, 'status' => 'action_plan']);
            $this->record($locked, $actor, 'Investigation saved', "Containment: {$containment}\nRoot cause: {$rootCause}");
        });
    }

    /** @param array{type: string, title: string, instructions: string, assignee_id: int, due_on: string} $data */
    public function assign(Nonconformance $record, User $actor, array $data): void
    {
        $this->withLock($record, function (Nonconformance $locked) use ($actor, $data): void {
            $this->requireStatus($locked, 'action_plan');
            $assignee = $this->eligibleUser($data['assignee_id'], User::QUALITY_ROLES, 'assignee_id');
            $action = $locked->actions()->create([
                ...$data, 'cycle' => $locked->cycle, 'assignee_name' => $assignee->name,
            ]);
            $this->record($locked, $actor, 'CAPA action assigned', "{$action->title} → {$assignee->name}, due {$action->due_on}.");
        });
    }

    public function reassign(Nonconformance $record, CapaAction $action, User $actor, int $assigneeId, string $dueOn): void
    {
        $this->withLock($record, function (Nonconformance $locked) use ($action, $actor, $assigneeId, $dueOn): void {
            $this->requireStatus($locked, 'action_plan');
            $assignment = $locked->actions()->findOrFail($action->id);

            if ($assignment->completed_at !== null) {
                throw ValidationException::withMessages(['workflow' => 'Completed actions cannot be reassigned.']);
            }

            $assignee = $this->eligibleUser($assigneeId, User::QUALITY_ROLES, 'assignee_id');
            $assignment->update(['assignee_id' => $assignee->id, 'assignee_name' => $assignee->name, 'due_on' => $dueOn]);
            $this->record($locked, $actor, 'CAPA assignment updated', "{$assignment->title} → {$assignee->name}, due {$dueOn}.");
        });
    }

    public function complete(Nonconformance $record, CapaAction $action, User $actor, string $evidence): void
    {
        $this->withLock($record, function (Nonconformance $locked) use ($action, $actor, $evidence): void {
            $assignment = $locked->actions()->findOrFail($action->id);
            Gate::authorize('completeAction', [Nonconformance::class, $assignment]);

            if ($assignment->completed_at !== null) {
                return;
            }

            $this->requireStatus($locked, 'action_plan');
            $assignment->update(['evidence' => $evidence, 'completed_at' => now()]);
            $this->record($locked, $actor, 'CAPA action completed', $assignment->title);
        });
    }

    public function requestVerification(Nonconformance $record, User $actor, int $verifierId, string $dueOn, string $criteria): void
    {
        $this->withLock($record, function (Nonconformance $locked) use ($actor, $verifierId, $dueOn, $criteria): void {
            $this->requireStatus($locked, 'action_plan', 'verification');

            if (! $locked->actions()->where('cycle', $locked->cycle)->exists()
                || $locked->actions()->whereNull('completed_at')->exists()) {
                throw ValidationException::withMessages(['workflow' => 'Complete the actions in this plan before requesting an effectiveness check.']);
            }

            $roles = $verifierId === $locked->verifier_id ? ['manager', 'reviewer'] : $this->settings->roles('capa_verification_role');
            $verifier = $this->eligibleUser($verifierId, $roles, 'verifier_id');
            if ($locked->actions()->where('assignee_id', $verifier->id)->exists()) {
                throw ValidationException::withMessages(['verifier_id' => 'Choose someone who did not carry out an action on this record.']);
            }

            $event = $locked->status === 'verification' ? 'Effectiveness check updated' : 'Effectiveness check requested';
            $locked->update([
                'status' => 'verification', 'verifier_id' => $verifier->id,
                'verification_due_on' => $dueOn, 'verification_criteria' => $criteria,
            ]);
            $this->record($locked, $actor, $event, "{$verifier->name}, due {$dueOn}.\n{$criteria}");
        });
    }

    public function verify(Nonconformance $record, User $actor, bool $effective, string $evidence): void
    {
        $this->withLock($record, function (Nonconformance $locked) use ($actor, $effective, $evidence): void {
            Gate::authorize('verify', $locked);
            $this->requireStatus($locked, 'verification');

            if ($effective) {
                $locked->update(['status' => 'closed', 'closed_at' => now()]);
                $this->record($locked, $actor, 'Effective — record closed', $evidence);

                return;
            }

            $locked->update([
                'status' => 'action_plan', 'cycle' => $locked->cycle + 1, 'verifier_id' => null,
                'verification_due_on' => null, 'verification_criteria' => null,
            ]);
            $this->record($locked, $actor, 'Ineffective — follow-up required', $evidence);
        });
    }

    /** @param Closure(Nonconformance): void $operation */
    private function withLock(Nonconformance $record, Closure $operation): void
    {
        DB::transaction(fn () => $operation(Nonconformance::query()->lockForUpdate()->findOrFail($record->id)), 3);
    }

    private function requireStatus(Nonconformance $record, string ...$statuses): void
    {
        if (! in_array($record->status, $statuses, true)) {
            throw ValidationException::withMessages(['workflow' => 'This record has moved to another stage. Refresh and check its current status.']);
        }
    }

    /** @param list<string> $roles */
    private function eligibleUser(int $id, array $roles, string $field): User
    {
        $user = User::query()->whereKey($id)->whereIn('quality_role', $roles)->lockForUpdate()->first();

        return $user ?? throw ValidationException::withMessages([$field => 'Choose a user with the required workspace access.']);
    }

    private function record(Nonconformance $record, User $actor, string $event, ?string $details = null): void
    {
        $record->activities()->create([
            'actor_id' => $actor->id, 'actor_name' => $actor->name, 'event' => $event, 'details' => $details,
        ]);
    }
}
