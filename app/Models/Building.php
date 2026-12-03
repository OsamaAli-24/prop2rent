<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Building extends Model
{
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function leases(): HasMany
    {
        return $this->hasMany(Lease::class);
    }

    public function billingCycles(): HasMany
    {
        return $this->hasMany(BillingCycle::class);
    }

    public function leasesOn(string $date): HasMany
    {
        return $this->leases()->where('starts_on', '<=', $date)
            ->where(fn ($query) => $query->whereNull('ends_on')->orWhere('ends_on', '>=', $date));
    }

    use HasFactory;

    // Allow these columns to be saved
    protected $fillable = ['name', 'user_id'];

    protected $attributes = ['is_approved' => true];

    protected function casts(): array
    {
        return ['is_approved' => 'boolean'];
    }

    /**
     * Relationship: A Building has many Floors.
     */
    public function floors()
    {
        return $this->hasMany(Floor::class);
    }

    /**
     * Relationship: A Building has many Tenants (Users).
     */
    public function tenants()
    {
        return $this->hasMany(User::class);
    }
}
