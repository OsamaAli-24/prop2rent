<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BillDispute extends Model
{
    protected $fillable = ['opened_by', 'reason', 'resolved_by', 'resolution', 'resolved_at'];
}
