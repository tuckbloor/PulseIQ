<?php

namespace App\Models;

use Database\Factories\DocumentRevisionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['number', 'status', 'filename', 'path', 'summary', 'author_id', 'reviewer_id', 'review_due_on', 'published_at'])]
#[Hidden(['path'])]
class DocumentRevision extends Model
{
    /** @use HasFactory<DocumentRevisionFactory> */
    use HasFactory;

    /** @return BelongsTo<ControlledDocument, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(ControlledDocument::class, 'controlled_document_id');
    }

    /** @return HasMany<DocumentDistribution, $this> */
    public function distributions(): HasMany
    {
        return $this->hasMany(DocumentDistribution::class);
    }

    /** @return HasMany<DocumentActivity, $this> */
    public function activities(): HasMany
    {
        return $this->hasMany(DocumentActivity::class);
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    /** @param Builder<DocumentRevision> $query */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->quality_role === 'manager') {
            return;
        }

        $query->where(function (Builder $visible) use ($user): void {
            $visible->where(fn (Builder $published) => $published->where('status', 'published')
                ->whereHas('distributions', fn (Builder $assignments) => $assignments->where('recipient_id', $user->id)));

            if ($user->quality_role === 'author') {
                $visible->orWhereHas('document', fn (Builder $document) => $document->where('owner_id', $user->id));
            }

            if ($user->quality_role === 'reviewer') {
                $visible->orWhere('reviewer_id', $user->id);
            }
        });
    }
}
