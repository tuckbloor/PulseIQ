<?php

namespace App\Models;

use Database\Factories\AuditCheckFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/** @property Carbon|null $answered_at */
#[Fillable(['question', 'outcome', 'evidence', 'answered_by', 'answered_by_name', 'answered_at', 'nonconformance_id'])]
class AuditCheck extends Model
{
    /** @use HasFactory<AuditCheckFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['answered_at' => 'datetime'];
    }

    public const OUTCOMES = ['conforming', 'nonconforming', 'not_applicable'];

    /** @return BelongsTo<QualityAudit, $this> */
    public function audit(): BelongsTo
    {
        return $this->belongsTo(QualityAudit::class, 'quality_audit_id');
    }

    /** @return HasMany<QualityRisk, $this> */
    public function risks(): HasMany
    {
        return $this->hasMany(QualityRisk::class);
    }
}
