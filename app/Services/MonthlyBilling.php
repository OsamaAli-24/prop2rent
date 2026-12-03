<?php

namespace App\Services;

use App\Billing\ElectricityReading;
use App\Models\Bill;
use App\Models\BillingCycle;
use App\Models\Building;
use App\Notifications\InvoicePublished;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MonthlyBilling
{
    public const CHARGES = ['electricity', 'water', 'gas', 'internet', 'maintenance'];

    public function prepare(Building $building, string $month): ?BillingCycle
    {
        return DB::transaction(function () use ($building, $month) {
            $building = Building::query()->whereKey($building->id)->lockForUpdate()->firstOrFail();
            if (! $building->is_approved || $building->workspace?->suspended_at) {
                return null;
            }
            $leases = $building->leasesOn($month.'-01')->get();

            $cycle = $building->billingCycles()->where('month', $month)->first();

            if ($cycle?->published_at) {
                return $cycle;
            }

            $cycle?->bills()->where('status', 'draft')->whereNotIn('lease_id', $leases->modelKeys())->delete();
            if ($leases->isEmpty()) {
                return null;
            }

            $cycle ??= $building->billingCycles()->create(['month' => $month]);
            $period = Carbon::createFromFormat('!Y-m', $month);
            $daysInMonth = $period->daysInMonth;
            $utilityMonth = $period->subMonth()->format('Y-m');

            foreach ($leases as $lease) {
                $cycle->bills()->firstOrCreate(['lease_id' => $lease->id], [
                    'tenant_id' => $lease->tenant_id,
                    'workspace_id' => $building->workspace_id,
                    'month' => $month,
                    'utility_month' => $utilityMonth,
                    'due_date' => sprintf('%s-%02d', $month, min($lease->due_day, $daysInMonth)),
                    'currency' => 'PKR',
                    'rent' => $lease->rent,
                    'total' => $lease->rent,
                    'status' => 'draft',
                ]);
            }

            return $cycle;
        }, attempts: 3);
    }

    public function publish(Building $building, BillingCycle $cycle, int $liftTotal, array $charges, array $rent, array $readings = [], array $solarReadings = []): void
    {
        DB::transaction(function () use ($building, $cycle, $liftTotal, $charges, $rent, $readings, $solarReadings) {
            $building = Building::query()->whereKey($building->id)->lockForUpdate()->firstOrFail();
            abort_if(! $building->is_approved || $building->workspace?->suspended_at, 403);
            $cycle = $building->billingCycles()->findOrFail($cycle->id);

            if ($cycle->published_at) {
                return;
            }

            $bills = $cycle->bills()->where('workspace_id', $building->workspace_id)->with('tenant')->orderBy('lease_id')->get();
            $leaseIds = $building->leasesOn($cycle->month.'-01')->orderBy('id')->pluck('id')->all();
            if ($bills->isEmpty() || $bills->pluck('lease_id')->all() !== $leaseIds
                || $bills->pluck('id')->sort()->values()->all() !== collect(array_keys($charges))->sort()->values()->all()) {
                throw ValidationException::withMessages(['charges' => 'The lease or draft list changed. Prepare drafts again and review the charges.']);
            }

            $month = Carbon::createFromFormat('!Y-m', $cycle->month);
            $legacyInvoice = Bill::query()->whereNull('billing_cycle_id')->whereIn('tenant_id', $bills->pluck('tenant_id'))
                ->whereRaw('lower(trim(month)) in (?, ?, ?)', [$cycle->month, strtolower($month->format('M Y')), strtolower($month->format('F Y'))])
                ->exists();
            if ($legacyInvoice) {
                throw ValidationException::withMessages(['charges' => 'A manual invoice already covers a tenant in this cycle. Review the existing invoice before publishing.']);
            }

            $count = $bills->count();
            foreach ($bills as $index => $bill) {
                $liftShare = intdiv($liftTotal, $count) + (int) ($index < $liftTotal % $count);
                $amounts = $charges[$bill->id];
                $reading = ElectricityReading::fromDraft($readings[$bill->id] ?? []);
                $amounts['electricity'] = $reading?->amount($bill->id) ?? ($amounts['electricity'] ?? null);
                if ($amounts['electricity'] === null) {
                    throw ValidationException::withMessages(["charges.{$bill->id}.electricity" => 'Enter an electricity charge or complete the meter readings.']);
                }
                $solar = ElectricityReading::fromDraft($solarReadings[$bill->id] ?? []);
                $solarAmount = $solar?->amount($bill->id, input: 'solar_readings') ?? 0;
                $utilities = $liftShare + $solarAmount + $amounts['electricity'] + $amounts['water'] + $amounts['gas'] + $amounts['internet'];
                $total = $rent[$bill->id] + $utilities + $amounts['maintenance'];

                $bill->update($amounts + [
                    'rent' => $rent[$bill->id],
                    'lift_electricity' => $liftShare,
                    'electricity_reading' => $reading?->data(),
                    'solar_reading' => $solar?->data(),
                    'solar_electricity' => $solarAmount,
                    'utilities' => $utilities,
                    'total' => $total,
                    'status' => $total === 0 ? 'paid' : 'unpaid',
                ]);
            }

            $cycle->update(['lift_total' => $liftTotal, 'published_at' => now()]);

            if (config('app.billing_email_enabled')) {
                foreach ($bills as $bill) {
                    $bill->tenant->notify((new InvoicePublished($bill))->afterCommit());
                }
            }
        }, attempts: 3);
    }

    public function saveDraft(Building $building, BillingCycle $cycle, ?int $liftTotal, array $charges, array $rent, array $readings = [], array $solarReadings = []): void
    {
        DB::transaction(function () use ($building, $cycle, $liftTotal, $charges, $rent, $readings, $solarReadings) {
            $building = Building::query()->whereKey($building->id)->lockForUpdate()->firstOrFail();
            abort_if(! $building->is_approved || $building->workspace?->suspended_at, 403);
            $cycle = $building->billingCycles()->findOrFail($cycle->id);
            abort_if($cycle->published_at, 409);

            foreach ($cycle->bills()->where('workspace_id', $building->workspace_id)->whereIn('id', array_keys($charges))->get() as $bill) {
                $amounts = $charges[$bill->id];
                $reading = ElectricityReading::fromDraft($readings[$bill->id] ?? []);
                $solar = ElectricityReading::fromDraft($solarReadings[$bill->id] ?? []);
                $amounts['electricity'] = $reading?->amount($bill->id, allowIncomplete: true) ?? ($amounts['electricity'] ?? null);
                $amounts['maintenance'] ??= 0;
                $bill->update($amounts + [
                    'rent' => $rent[$bill->id] ?? $bill->rent,
                    'electricity_reading' => $reading?->data(),
                    'solar_reading' => $solar?->data(),
                    'solar_electricity' => $solar?->amount($bill->id, allowIncomplete: true, input: 'solar_readings') ?? 0,
                ]);
            }

            $cycle->update(['lift_total' => $liftTotal]);
        }, attempts: 3);
    }

    public function recordPayment(Bill $bill, int $amount, string $reference, ?int $actor = null, ?string $proofVersion = null): void
    {
        DB::transaction(function () use ($bill, $amount, $reference, $actor, $proofVersion) {
            $bill = Bill::query()->whereKey($bill->id)->lockForUpdate()->firstOrFail();
            $existing = $bill->payments()->where('reference', $reference)->first();

            if ($existing && ! $existing->reversed_at && $existing->amount === $amount) {
                return;
            }

            if ($existing || $bill->status === 'draft' || $amount > $bill->balance()) {
                throw ValidationException::withMessages(['amount' => 'Check the balance and use a unique reference for each payment.']);
            }

            $this->verifyProofVersion($bill, $proofVersion);

            $balance = $bill->balance() - $amount;
            $bill->payments()->create(['amount' => $amount, 'reference' => $reference, 'proof_path' => $bill->payment_proof, 'recorded_by' => $actor]);
            $bill->update(['status' => $balance === 0 ? 'paid' : 'unpaid', 'payment_proof' => null]);
        }, attempts: 3);
    }

    public function rejectProof(Bill $invoice, string $reason, int $actor, string $proofVersion): void
    {
        DB::transaction(function () use ($invoice, $reason, $actor, $proofVersion) {
            $bill = Bill::query()->lockForUpdate()->findOrFail($invoice->id);
            if ($bill->status !== 'pending' || ! $bill->payment_proof) {
                throw ValidationException::withMessages(['reason' => 'This invoice has no payment proof awaiting review.']);
            }
            $this->verifyProofVersion($bill, $proofVersion);
            $bill->proofRejections()->create(['reason' => $reason, 'reviewed_by' => $actor, 'proof_path' => $bill->payment_proof]);
            $bill->update(['status' => $bill->balance() === 0 ? 'paid' : 'unpaid', 'payment_proof' => null]);
        }, attempts: 3);
    }

    private function verifyProofVersion(Bill $bill, ?string $expected): void
    {
        $current = $bill->proofVersion();
        if ($current !== $expected) {
            throw ValidationException::withMessages(['proof_version' => 'The payment proof changed. Reload this invoice and review the current file.']);
        }
    }

    public function reversePayment(Bill $invoice, int $paymentId, string $reason, int $actor): void
    {
        DB::transaction(function () use ($invoice, $paymentId, $reason, $actor) {
            $bill = Bill::query()->lockForUpdate()->findOrFail($invoice->id);
            $payment = $bill->payments()->findOrFail($paymentId);
            if ($payment->reversed_at) {
                return;
            }
            $payment->update(['reversed_at' => now(), 'reversed_by' => $actor, 'reversal_reason' => $reason]);
            $bill->update(['status' => $bill->payment_proof ? 'pending' : 'unpaid']);
        }, attempts: 3);
    }

    public function adjustInvoice(Bill $invoice, int $amount, string $reference, string $reason, int $actor): void
    {
        DB::transaction(function () use ($invoice, $amount, $reference, $reason, $actor) {
            $bill = Bill::query()->lockForUpdate()->findOrFail($invoice->id);
            $existing = $bill->adjustments()->where('reference', $reference)->first();
            if ($existing && $existing->amount === $amount && $existing->reason === $reason) {
                return;
            }
            $balance = $bill->balance() + $amount;
            if ($existing || $bill->status === 'draft' || $amount === 0 || $balance < 0 || $bill->effectiveTotal() + $amount > 2000000000) {
                throw ValidationException::withMessages(['amount' => 'Use a unique reference and an amount within the invoice limit. Credits cannot exceed the outstanding balance.']);
            }
            $bill->adjustments()->create(['amount' => $amount, 'reference' => $reference, 'reason' => $reason, 'recorded_by' => $actor]);
            $bill->update(['status' => $bill->payment_proof ? 'pending' : ($balance === 0 ? 'paid' : 'unpaid')]);
        }, attempts: 3);
    }
}
