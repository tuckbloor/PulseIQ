<?php

namespace App\Models;

use Database\Factories\ControlledDocumentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['code', 'title', 'owner_id'])]
class ControlledDocument extends Model
{
    /** @use HasFactory<ControlledDocumentFactory> */
    use HasFactory;

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @return HasMany<DocumentRevision, $this> */
    public function revisions(): HasMany
    {
        return $this->hasMany(DocumentRevision::class);
    }

    /** @return HasOne<DocumentRevision, $this> */
    public function latestRevision(): HasOne
    {
        return $this->hasOne(DocumentRevision::class)->ofMany('number', 'max');
    }

    /** @return HasOne<DocumentRevision, $this> */
    public function currentRevision(): HasOne
    {
        return $this->hasOne(DocumentRevision::class)->ofMany(
            ['number' => 'max'],
            fn (Builder $query) => $query->where('status', 'published'),
        );
    }

    /**
     * @param  Builder<ControlledDocument>  $query
     * @return Builder<ControlledDocument>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->quality_role === 'manager') {
            return $query;
        }

        return $query->where(fn (Builder $documents) => $documents
            ->whereHas('currentRevision.distributions', fn (Builder $distributions) => $distributions->where('recipient_id', $user->id))
            ->when($user->quality_role === 'author', fn (Builder $visible) => $visible->orWhere('owner_id', $user->id))
            ->when($user->quality_role === 'reviewer', fn (Builder $visible) => $visible
                ->orWhereHas('revisions', fn (Builder $revisions) => $revisions->where('reviewer_id', $user->id))));
    }

    /**
     * @param  Builder<ControlledDocument>  $query
     * @return Builder<ControlledDocument>
     */
    public function scopeRequiringActionFrom(Builder $query, User $user, bool $overdueOnly = false): Builder
    {
        $today = today()->toDateString();

        return $query->where(function (Builder $tasks) use ($user, $overdueOnly, $today): void {
            $tasks->whereHas('currentRevision.distributions', fn (Builder $assignments) => $assignments
                ->where('recipient_id', $user->id)->whereNull('acknowledged_at')
                ->when($overdueOnly, fn (Builder $pending) => $pending->where('due_on', '<', $today)));

            if (in_array($user->quality_role, ['manager', 'reviewer'], true)) {
                $tasks->orWhereHas('latestRevision', fn (Builder $revisions) => $revisions
                    ->where('status', 'in_review')->where('reviewer_id', $user->id)
                    ->when($overdueOnly, fn (Builder $pending) => $pending->where('review_due_on', '<', $today)));
            }
        });
    }
}
