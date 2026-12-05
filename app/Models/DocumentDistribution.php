<?php

namespace App\Models;

use Database\Factories\DocumentDistributionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['recipient_id', 'recipient_name', 'due_on', 'acknowledged_at'])]
class DocumentDistribution extends Model
{
    /** @use HasFactory<DocumentDistributionFactory> */
    use HasFactory;
}
