<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BillPayment extends Model
{
    protected $fillable = ['amount', 'reference', 'proof_path', 'recorded_by', 'reversed_at', 'reversed_by', 'reversal_reason'];
}
