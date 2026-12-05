<?php

namespace App\Models;

use Database\Factories\CapaActionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['cycle', 'type', 'title', 'instructions', 'assignee_id', 'assignee_name', 'due_on', 'evidence', 'completed_at'])]
class CapaAction extends Model
{
    /** @use HasFactory<CapaActionFactory> */
    use HasFactory;

    public const TYPES = ['corrective', 'preventive'];
}
