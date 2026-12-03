<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BillingCycle extends Model
{
    protected $fillable = ['month', 'lift_total', 'published_at'];

    public function bills(): HasMany
    {
        return $this->hasMany(Bill::class);
    }
}
