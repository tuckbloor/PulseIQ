<?php

namespace App\Models;

use Database\Factories\NonconformanceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['title', 'description', 'severity', 'occurred_on', 'status', 'reporter_id', 'reporter_name', 'containment', 'root_cause', 'cycle', 'verifier_id', 'verification_due_on', 'verification_criteria', 'closed_at'])]
class Nonconformance extends Model
{
    /** @use HasFactory<NonconformanceFactory> */
    use HasFactory;

    public const SEVERITIES = ['minor', 'major', 'critical'];

    public const STATUSES = ['reported', 'action_plan', 'verification', 'closed'];

    /** @return HasMany<CapaAction, $this> */
    public function actions(): HasMany
    {
        return $this->hasMany(CapaAction::class);
    }

    /** @return HasMany<NonconformanceActivity, $this> */
    public function activities(): HasMany
    {
        return $this->hasMany(NonconformanceActivity::class);
    }

    /** @return BelongsTo<User, $this> */
    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verifier_id');
    }

    public function reference(): string
    {
        return sprintf('NCR-%04d', $this->id);
    }

    /** @param Builder<Nonconformance> $query */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->quality_role === 'manager') {
            return;
        }

        $query->where(fn (Builder $records) => $records
            ->where('reporter_id', $user->id)
            ->orWhereHas('actions', fn (Builder $actions) => $actions->where('assignee_id', $user->id))
            ->when($user->quality_role === 'reviewer', fn (Builder $assigned) => $assigned->orWhere('verifier_id', $user->id)));
    }

    /** @param Builder<Nonconformance> $query */
    public function scopeRequiringActionFrom(Builder $query, User $user, bool $overdue = false): void
    {
        $today = today()->toDateString();

        $query->where(function (Builder $records) use ($user, $overdue, $today): void {
            $records->whereHas('actions', fn (Builder $actions) => $actions->where('assignee_id', $user->id)
                ->whereNull('completed_at')
                ->when($overdue, fn (Builder $pending) => $pending->where('due_on', '<', $today)));

            if (in_array($user->quality_role, ['manager', 'reviewer'], true)) {
                $records->orWhere(fn (Builder $verification) => $verification
                    ->where('status', 'verification')->where('verifier_id', $user->id)
                    ->when($overdue, fn (Builder $pending) => $pending->where('verification_due_on', '<', $today)));
            }
        });
    }
}
