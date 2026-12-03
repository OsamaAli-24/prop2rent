<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Lease extends Model
{
    protected $fillable = ['tenant_id', 'floor', 'unit', 'floor_id', 'unit_id', 'starts_on', 'ends_on', 'rent', 'due_day'];

    public function unitRecord(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'unit_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    public function location(): string
    {
        return $this->unit !== null ? "{$this->floor} / {$this->unit}" : "{$this->floor} (whole floor)";
    }
}
