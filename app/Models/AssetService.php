<?php

namespace App\Models;

use Database\Factories\AssetServiceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['type', 'instructions', 'assignee_id', 'assignee_name', 'due_on', 'repeat_every_days', 'outcome', 'evidence', 'completed_at'])]
class AssetService extends Model
{
    /** @use HasFactory<AssetServiceFactory> */
    use HasFactory;

    public const TYPES = ['maintenance', 'calibration', 'inspection'];

    protected function casts(): array
    {
        return ['completed_at' => 'datetime'];
    }
}
