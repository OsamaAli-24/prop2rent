<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BillAdjustment extends Model
{
    protected $fillable = ['recorded_by', 'amount', 'reference', 'reason'];
}
