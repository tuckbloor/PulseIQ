<?php

namespace App\Models;

use Database\Factories\QualityCustomerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['code', 'name', 'contact_name', 'contact_email'])]
class QualityCustomer extends Model
{
    /** @use HasFactory<QualityCustomerFactory> */
    use HasFactory;

    /** @return HasMany<CustomerFeedback, $this> */
    public function feedback(): HasMany
    {
        return $this->hasMany(CustomerFeedback::class);
    }
}
