<?php

namespace App\Models;

use Database\Factories\QualityRiskFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['title', 'description', 'owner_id', 'owner_name', 'audit_check_id', 'likelihood', 'impact', 'review_due_on', 'residual_likelihood', 'residual_impact', 'review_evidence', 'reviewed_by', 'reviewed_by_name', 'reviewed_at', 'closed_at'])]
class QualityRisk extends Model
{
    /** @use HasFactory<QualityRiskFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['closed_at' => 'datetime', 'reviewed_at' => 'datetime'];
    }

    /** @return HasMany<RiskMitigation, $this> */
    public function mitigations(): HasMany
    {
        return $this->hasMany(RiskMitigation::class);
    }

    /** @return BelongsTo<AuditCheck, $this> */
    public function auditCheck(): BelongsTo
    {
        return $this->belongsTo(AuditCheck::class);
    }

    public function reference(): string
    {
        return sprintf('RSK-%04d', $this->id);
    }

    /** @param Builder<QualityRisk> $query */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->quality_role === 'manager') {
            return;
        }

        $query->where(fn (Builder $visible) => $visible->where('owner_id', $user->id)
            ->orWhereHas('mitigations', fn (Builder $actions) => $actions->where('assignee_id', $user->id)));
    }
}
