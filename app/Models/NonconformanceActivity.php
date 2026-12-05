<?php

namespace App\Models;

use Database\Factories\NonconformanceActivityFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['actor_id', 'actor_name', 'event', 'details'])]
class NonconformanceActivity extends Model
{
    /** @use HasFactory<NonconformanceActivityFactory> */
    use HasFactory;
}
