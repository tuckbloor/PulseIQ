<?php

namespace App\Models;

use Database\Factories\QualitySupplierFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['code', 'name', 'scope', 'contact_name', 'contact_email', 'status', 'next_review_on'])]
class QualitySupplier extends Model
{
    /** @use HasFactory<QualitySupplierFactory> */
    use HasFactory;

    public const DECISIONS = ['approved', 'conditional', 'suspended'];

    /** @return HasMany<SupplierAssessment, $this> */
    public function assessments(): HasMany
    {
        return $this->hasMany(SupplierAssessment::class);
    }

    /** @return HasOne<SupplierAssessment, $this> */
    public function latestAssessment(): HasOne
    {
        return $this->hasOne(SupplierAssessment::class)->latestOfMany();
    }

    /** @return HasMany<SupplierIncident, $this> */
    public function incidents(): HasMany
    {
        return $this->hasMany(SupplierIncident::class);
    }
}
