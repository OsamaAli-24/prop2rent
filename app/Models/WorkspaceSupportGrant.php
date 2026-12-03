<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkspaceSupportGrant extends Model
{
    protected $fillable = ['requested_by', 'approved_by', 'reason', 'expires_at', 'revoked_at'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function state(): string
    {
        return match (true) {
            $this->revoked_at !== null => 'Revoked',
            $this->expires_at === null => 'Awaiting approval',
            $this->expires_at->isFuture() => 'Active',
            default => 'Expired',
        };
    }
}
