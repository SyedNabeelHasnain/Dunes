<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomerMatchSuppression extends Model
{
    protected $fillable = [
        'identifier_type',
        'identifier_hash',
        'identifier_masked',
        'reason',
        'created_by',
    ];
}
