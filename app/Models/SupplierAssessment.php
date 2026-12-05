<?php

namespace App\Models;

use Database\Factories\SupplierAssessmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['assessor_id', 'assessor_name', 'period_from', 'period_to', 'deliveries', 'on_time_deliveries', 'rejected_deliveries', 'decision', 'next_review_on', 'evidence'])]
class SupplierAssessment extends Model
{
    /** @use HasFactory<SupplierAssessmentFactory> */
    use HasFactory;

    public function onTimeRate(): ?float
    {
        return $this->deliveries > 0 ? round(100 * $this->on_time_deliveries / $this->deliveries, 1) : null;
    }

    public function rejectionRate(): ?float
    {
        return $this->deliveries > 0 ? round(100 * $this->rejected_deliveries / $this->deliveries, 1) : null;
    }
}
