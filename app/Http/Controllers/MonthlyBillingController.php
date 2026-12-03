<?php

namespace App\Http\Controllers;

use App\Enums\WorkspaceRole;
use App\Http\Requests\MonthlyBillingRequest;
use App\Models\Bill;
use App\Models\Building;
use App\Models\Unit;
use App\Services\InvoiceProofs;
use App\Services\MonthlyBilling;
use App\Services\WorkspaceAccess;
use App\Services\WorkspaceInvitations;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MonthlyBillingController extends Controller
{
    public function index(Request $request, Building $building, WorkspaceAccess $access): View
    {
        abort_unless($access->manages($request, $building), 403);

        $leases = $building->leases()->with('tenant')->orderByDesc('starts_on')->get();
        $tenants = $building->tenants()->where('role', 'tenant')->orderBy('name')->get();
        $propertyFloors = $building->floors()->with('units')->orderBy('id')->get();
        $tenantInvites = $building->workspace?->invites()->where('building_id', $building->id)
            ->where('role', WorkspaceRole::Tenant->value)->latest('id')->limit(20)->get() ?? collect();
        $floors = $propertyFloors->pluck('floor_number');
        $cycles = $building->billingCycles()->orderByDesc('month')->get();
        $cycle = $request->filled('month') ? $cycles->firstWhere('month', $request->query('month')) : $cycles->first();
        $bills = $cycle?->bills()->where('workspace_id', $building->workspace_id)
            ->with(['tenant', 'lease', 'payments', 'proofRejections', 'adjustments', 'disputes', 'notices'])->orderBy('lease_id')->get();
        $previousElectricity = collect();
        if ($cycle && ! $cycle->published_at) {
            $previousMonth = Carbon::createFromFormat('!Y-m', $cycle->month)->subMonth()->format('Y-m');
            $previousCycle = $cycles->firstWhere('month', $previousMonth);
            if ($previousCycle?->published_at) {
                $previousElectricity = $previousCycle->bills()->where('workspace_id', $building->workspace_id)->pluck('electricity', 'lease_id');
            }
        }

        return view('landlord.billing', compact('building', 'leases', 'tenants', 'floors', 'propertyFloors', 'tenantInvites', 'cycles', 'cycle', 'bills', 'previousElectricity'));
    }

    public function lease(MonthlyBillingRequest $request, Building $building): RedirectResponse
    {
        $data = $request->validated();

        DB::transaction(function () use ($building, $data) {
            Building::query()->whereKey($building->id)->lockForUpdate()->firstOrFail();
            abort_unless($building->tenants()->where('role', 'tenant')->whereKey($data['tenant_id'])->exists(), 404);
            $floor = $building->floors()->where('floor_number', $data['floor'])->firstOrFail();
            $unitName = $data['unit'] ?? null;
            $unitRecord = $unitName === null ? null : $floor->units()->where('name_key', Unit::keyFor($unitName))->first();

            $conflict = $building->leases()
                ->when($data['ends_on'] ?? null, fn ($query, $end) => $query->where('starts_on', '<=', $end))
                ->where(fn ($query) => $query->whereNull('ends_on')->orWhere('ends_on', '>=', $data['starts_on']))
                ->get()
                ->contains(function ($lease) use ($data, $floor, $unitName, $unitRecord) {
                    $sameFloor = $lease->floor_id !== null ? $lease->floor_id === $floor->id : strcasecmp($lease->floor, $data['floor']) === 0;
                    $overlappingSpace = $lease->unit === null || $unitName === null
                        || ($lease->unit_id !== null ? $lease->unit_id === $unitRecord?->id : strcasecmp($lease->unit, $unitName) === 0);

                    return $lease->tenant_id === (int) $data['tenant_id'] || ($sameFloor && $overlappingSpace);
                });

            if ($conflict) {
                throw ValidationException::withMessages(['starts_on' => 'A lease already covers the tenant, unit, or whole floor on these dates.']);
            }

            $start = Carbon::parse($data['starts_on']);
            $firstMonth = ($start->day === 1 ? $start : $start->addMonthNoOverflow())->format('Y-m');
            $lastMonth = isset($data['ends_on']) ? substr($data['ends_on'], 0, 7) : null;
            if ($building->billingCycles()->whereNotNull('published_at')->where('month', '>=', $firstMonth)
                ->when($lastMonth, fn ($query) => $query->where('month', '<=', $lastMonth))->exists()) {
                throw ValidationException::withMessages(['starts_on' => 'These dates include an already published billing cycle.']);
            }

            if ($unitName !== null && ! $unitRecord) {
                $unitRecord = $floor->units()->create(['name' => $unitName, 'name_key' => Unit::keyFor($unitName)]);
            }

            $building->leases()->create(array_replace($data, [
                'floor' => $floor->floor_number, 'unit' => $unitRecord?->name,
                'floor_id' => $floor->id, 'unit_id' => $unitRecord?->id,
            ]));
        });

        return back()->with('success', 'Lease created.');
    }

    public function tenant(MonthlyBillingRequest $request, Building $building): RedirectResponse
    {
        DB::transaction(function () use ($request, $building) {
            $tenant = $building->tenants()->create($request->validated() + ['role' => 'tenant']);
            $building->workspace?->memberships()->create([
                'user_id' => $tenant->id,
                'role' => WorkspaceRole::Tenant,
            ]);
        });

        return back()->with('success', 'Tenant account created. Assign its lease below.');
    }

    public function inviteTenant(MonthlyBillingRequest $request, Building $building, WorkspaceInvitations $invites): RedirectResponse
    {
        abort_unless($building->workspace, 409, 'Assign this building to a workspace before sending invitations.');

        return back()->with('invite_url', $invites->issue($building->workspace, $request->validated('email'), $request->user(), WorkspaceRole::Tenant, $building));
    }

    public function revokeTenantInvite(MonthlyBillingRequest $request, Building $building, int $invite, WorkspaceInvitations $invites): RedirectResponse
    {
        abort_unless($building->workspace, 404);
        $invites->revoke($building->workspace, $invite, $request->user(), WorkspaceRole::Tenant, $building->id);

        return back()->with('success', 'Tenant invitation revoked.');
    }

    public function storeUnit(MonthlyBillingRequest $request, Building $building, int $floor): RedirectResponse
    {
        DB::transaction(function () use ($request, $building, $floor) {
            Building::query()->lockForUpdate()->findOrFail($building->id);
            $units = $building->floors()->findOrFail($floor)->units();
            $name = $request->validated('name');
            $units->firstOrCreate(['name_key' => Unit::keyFor($name)], ['name' => $name]);
        });

        return back()->with('success', 'Unit saved.');
    }

    public function updateUnit(MonthlyBillingRequest $request, Building $building, int $floor, int $unit): RedirectResponse
    {
        DB::transaction(function () use ($request, $building, $floor, $unit) {
            Building::query()->lockForUpdate()->findOrFail($building->id);
            $floor = $building->floors()->findOrFail($floor);
            $unit = $floor->units()->findOrFail($unit);
            $name = $request->validated('name');
            $key = Unit::keyFor($name);
            if ($floor->units()->where('name_key', $key)->whereKeyNot($unit->id)->exists()) {
                throw ValidationException::withMessages(['name' => 'Another unit on this floor already has that name.']);
            }
            $unit->update(['name' => $name, 'name_key' => $key]);
        });

        return back()->with('success', 'Unit renamed. Existing invoice labels were preserved.');
    }

    public function end(MonthlyBillingRequest $request, Building $building, int $lease): RedirectResponse
    {
        $end = $request->validated('ends_on');

        DB::transaction(function () use ($building, $lease, $end) {
            Building::query()->whereKey($building->id)->lockForUpdate()->firstOrFail();
            $lease = $building->leases()->findOrFail($lease);
            $lastBilledMonth = Bill::query()->where('lease_id', $lease->id)->where('status', '!=', 'draft')->max('month');

            if ($end < $lease->starts_on || ($lease->ends_on && $end > $lease->ends_on)
                || ($lastBilledMonth && $end < $lastBilledMonth.'-01')) {
                throw ValidationException::withMessages(['ends_on' => 'Choose an end date within the lease that preserves periods already billed.']);
            }

            $lease->update(['ends_on' => $end]);
        });

        return back()->with('success', 'Lease end date saved. Prepare drafts again to refresh any unpublished invoices.');
    }

    public function prepare(MonthlyBillingRequest $request, Building $building, MonthlyBilling $billing): RedirectResponse
    {
        $month = $request->validated('month');
        $cycle = $billing->prepare($building, $month);

        return redirect()->route('landlord.billing.index', [$building, 'month' => $month])
            ->with($cycle ? 'success' : 'error', $cycle ? 'Billing cycle ready.' : 'No leases were active on the first day of this month.');
    }

    public function publish(MonthlyBillingRequest $request, Building $building, int $cycle, MonthlyBilling $billing): RedirectResponse
    {
        $cycle = $building->billingCycles()->findOrFail($cycle);
        $data = $request->validated();

        if (array_diff_key($data['charges'], $data['rent'])) {
            throw ValidationException::withMessages(['rent' => 'Enter rent for every draft invoice.']);
        }

        $billing->publish($building, $cycle, $data['lift_total'], $data['charges'], $data['rent'], $data['electricity_readings'] ?? [], $data['solar_readings'] ?? []);

        return redirect()->route('landlord.billing.index', [$building, 'month' => $cycle->month])->with('success', 'Invoices published to tenant accounts.');
    }

    public function save(MonthlyBillingRequest $request, Building $building, int $cycle, MonthlyBilling $billing): RedirectResponse
    {
        $cycle = $building->billingCycles()->findOrFail($cycle);
        $data = $request->validated();
        $billing->saveDraft($building, $cycle, $data['lift_total'] ?? null, $data['charges'], $data['rent'], $data['electricity_readings'] ?? [], $data['solar_readings'] ?? []);

        return back()->with('success', 'Draft charges saved.');
    }

    public function payment(MonthlyBillingRequest $request, Building $building, int $bill, MonthlyBilling $billing): RedirectResponse
    {
        $bill = $this->buildingInvoice($building, $bill);
        $billing->recordPayment($bill, $request->validated('amount'), $request->validated('reference'), $request->user()->id, $request->validated('proof_version'));

        return back()->with('success', 'Payment recorded.');
    }

    public function rejectProof(MonthlyBillingRequest $request, Building $building, int $bill, MonthlyBilling $billing): RedirectResponse
    {
        $billing->rejectProof($this->buildingInvoice($building, $bill), $request->validated('reason'), $request->user()->id, $request->validated('proof_version'));

        return back()->with('success', 'Proof rejected. The tenant can submit a replacement.');
    }

    public function reversePayment(MonthlyBillingRequest $request, Building $building, int $bill, int $payment, MonthlyBilling $billing): RedirectResponse
    {
        $billing->reversePayment($this->buildingInvoice($building, $bill), $payment, $request->validated('reason'), $request->user()->id);

        return back()->with('success', 'Payment reversed and the balance updated.');
    }

    public function adjust(MonthlyBillingRequest $request, Building $building, int $bill, MonthlyBilling $billing): RedirectResponse
    {
        $data = $request->validated();
        $billing->adjustInvoice($this->buildingInvoice($building, $bill), $data['amount'], $data['reference'], $data['reason'], $request->user()->id);

        return back()->with('success', 'Adjustment recorded. The original invoice was preserved.');
    }

    public function resolveDispute(MonthlyBillingRequest $request, Building $building, int $bill, int $dispute): RedirectResponse
    {
        $invoice = $this->buildingInvoice($building, $bill);
        DB::transaction(function () use ($request, $invoice, $dispute) {
            $invoice = Bill::query()->lockForUpdate()->findOrFail($invoice->id);
            $dispute = $invoice->disputes()->findOrFail($dispute);
            if (! $dispute->resolved_at) {
                $dispute->update([
                    'resolved_at' => now(), 'resolved_by' => $request->user()->id, 'resolution' => $request->validated('reason'),
                ]);
            }
        }, attempts: 3);

        return back()->with('success', 'Dispute resolved.');
    }

    public function proof(Request $request, WorkspaceAccess $access, InvoiceProofs $proofs, Building $building, int $bill, ?int $payment = null): StreamedResponse
    {
        abort_unless($access->manages($request, $building), 403);
        $bill = $this->buildingInvoice($building, $bill);
        $path = $payment === null ? $bill->payment_proof : $bill->payments()->findOrFail($payment)->proof_path;

        return $proofs->download($path);
    }

    private function buildingInvoice(Building $building, int $bill): Bill
    {
        return Bill::query()->where('workspace_id', $building->workspace_id)
            ->whereHas('lease', fn ($query) => $query->where('building_id', $building->id))->findOrFail($bill);
    }
}
