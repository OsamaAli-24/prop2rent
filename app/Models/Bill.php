<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Bill extends Model
{
    use HasFactory;

    protected $fillable = [
        'tenant_id', 'month', 'due_date', 'lease_id', 'lift_electricity', 'workspace_id', 'electricity_reading',
        'utility_month', 'solar_electricity', 'solar_reading',
        'rent', 'arrears', 'maintenance', 'notes',
        'utilities', 'total', 'currency', 'status', 'payment_proof',
        // Individual Utils
        'electricity', 'electricity_proof',
        'water', 'water_proof',
        'gas', 'gas_proof',
        'internet', 'internet_proof',
    ];

    protected function casts(): array
    {
        return ['electricity_reading' => 'array', 'solar_reading' => 'array'];
    }

    public function tenant()
    {
        return $this->belongsTo(User::class, 'tenant_id');
    }

    public function lease(): BelongsTo
    {
        return $this->belongsTo(Lease::class);
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(BillPayment::class);
    }

    public function effectivePayments(): HasMany
    {
        return $this->payments()->whereNull('reversed_at');
    }

    public function proofRejections(): HasMany
    {
        return $this->hasMany(BillProofRejection::class)->latest('id');
    }

    public function adjustments(): HasMany
    {
        return $this->hasMany(BillAdjustment::class);
    }

    public function disputes(): HasMany
    {
        return $this->hasMany(BillDispute::class)->latest('id');
    }

    public function notices(): HasMany
    {
        return $this->hasMany(BillNotice::class)->latest('id');
    }

    public function effectiveTotal(): int
    {
        return $this->total + ($this->adjustments_sum_amount
            ?? ($this->relationLoaded('adjustments') ? $this->adjustments->sum('amount') : $this->adjustments()->sum('amount')));
    }

    public function proofVersion(): ?string
    {
        return $this->payment_proof ? hash('sha256', $this->payment_proof) : null;
    }

    public function balance(): int
    {
        if ($this->status === 'paid') {
            return 0;
        }

        $received = $this->effective_payments_sum_amount
            ?? ($this->relationLoaded('payments') ? $this->payments->whereNull('reversed_at')->sum('amount') : $this->effectivePayments()->sum('amount'));

        return $this->effectiveTotal() - $received;
    }
}
