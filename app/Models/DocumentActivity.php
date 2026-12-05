<?php

namespace App\Models;

use Database\Factories\DocumentActivityFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['actor_id', 'actor_name', 'action', 'details'])]
class DocumentActivity extends Model
{
    /** @use HasFactory<DocumentActivityFactory> */
    use HasFactory;
}
