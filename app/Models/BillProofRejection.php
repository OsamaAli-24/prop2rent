<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BillProofRejection extends Model
{
    protected $fillable = ['reviewed_by', 'proof_path', 'reason'];
}
