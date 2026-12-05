<?php

namespace App\Models;

use Database\Factories\RiskMitigationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['title', 'instructions', 'assignee_id', 'assignee_name', 'due_on', 'evidence', 'completed_at'])]
class RiskMitigation extends Model
{
    /** @use HasFactory<RiskMitigationFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['completed_at' => 'datetime'];
    }
}
