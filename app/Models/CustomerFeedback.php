<?php

namespace App\Models;

use Database\Factories\CustomerFeedbackFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['nonconformance_id', 'reported_by', 'type', 'title', 'description', 'received_on', 'due_on', 'response', 'responded_on', 'responder_name', 'resolution', 'closed_by_name', 'closed_at'])]
class CustomerFeedback extends Model
{
    /** @use HasFactory<CustomerFeedbackFactory> */
    use HasFactory;

    public const TYPES = ['complaint', 'feedback'];

    /** @return BelongsTo<Nonconformance, $this> */
    public function nonconformance(): BelongsTo
    {
        return $this->belongsTo(Nonconformance::class);
    }

    public function reference(): string
    {
        return sprintf('CUS-%04d', $this->id);
    }

    protected function casts(): array
    {
        return ['closed_at' => 'datetime'];
    }
}
