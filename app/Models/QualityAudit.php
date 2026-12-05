<?php

namespace App\Models;

use Database\Factories\QualityAuditFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/** @property Carbon|null $closed_at */
#[Fillable(['title', 'scope', 'scheduled_on', 'auditor_id', 'auditor_name', 'closed_by', 'closed_by_name', 'closed_at'])]
class QualityAudit extends Model
{
    /** @use HasFactory<QualityAuditFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['closed_at' => 'datetime'];
    }

    /** @return HasMany<AuditCheck, $this> */
    public function checks(): HasMany
    {
        return $this->hasMany(AuditCheck::class);
    }

    public function reference(): string
    {
        return sprintf('AUD-%04d', $this->id);
    }

    /** @param Builder<QualityAudit> $query */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->quality_role === 'manager') {
            return;
        }

        if ($user->quality_role === 'reviewer') {
            $query->where('auditor_id', $user->id);

            return;
        }

        $query->whereKey([]);
    }
}
