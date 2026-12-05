<?php

namespace App\Models;

use Database\Factories\TrainingRecordFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['learner_id', 'learner_name', 'type', 'title', 'requirements', 'document_revision_id', 'assigned_by', 'due_on', 'status', 'evidence', 'submitted_at', 'reviewer_id', 'reviewer_name', 'review_note', 'reviewed_at', 'expires_on'])]
class TrainingRecord extends Model
{
    /** @use HasFactory<TrainingRecordFactory> */
    use HasFactory;

    public const TYPES = ['training', 'qualification'];

    /** @return BelongsTo<DocumentRevision, $this> */
    public function revision(): BelongsTo
    {
        return $this->belongsTo(DocumentRevision::class, 'document_revision_id');
    }

    /** @param Builder<TrainingRecord> $query */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->quality_role !== 'manager') {
            $query->where('learner_id', $user->id);
        }
    }

    protected function casts(): array
    {
        return ['submitted_at' => 'datetime', 'reviewed_at' => 'datetime'];
    }
}
