<?php

namespace App\Models;

use Database\Factories\SupplierIncidentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['nonconformance_id', 'order_reference'])]
class SupplierIncident extends Model
{
    /** @use HasFactory<SupplierIncidentFactory> */
    use HasFactory;

    /** @return BelongsTo<Nonconformance, $this> */
    public function nonconformance(): BelongsTo
    {
        return $this->belongsTo(Nonconformance::class);
    }
}
