<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Workspace extends Model
{
    protected $fillable = ['name', 'legacy_owner_id', 'provisioning_key', 'suspended_at', 'subscription'];

    protected function casts(): array
    {
        return ['suspended_at' => 'datetime', 'subscription' => 'array'];
    }

    public function subscriptionStatus(): string
    {
        $subscription = $this->subscription;

        if ($subscription === null) {
            return 'Unassigned';
        }

        if ($subscription['status'] === 'cancelled') {
            return 'Cancelled';
        }

        if ($subscription['renewal_date'] !== null && $subscription['renewal_date'] <= now(config('app.billing_timezone'))->toDateString()) {
            return $subscription['status'] === 'trial' ? 'Trial ended' : 'Renewal due';
        }

        return $subscription['status'] === 'trial' ? 'Trial' : 'Active';
    }

    public function invites(): HasMany
    {
        return $this->hasMany(WorkspaceInvite::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(WorkspaceEvent::class);
    }

    public function supportGrants(): HasMany
    {
        return $this->hasMany(WorkspaceSupportGrant::class);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(WorkspaceMembership::class);
    }

    public function buildings(): HasMany
    {
        return $this->hasMany(Building::class);
    }
}
