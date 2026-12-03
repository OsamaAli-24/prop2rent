<?php

namespace App\Http\Controllers;

use App\Enums\WorkspaceRole;
use App\Http\Requests\LegacyInvoiceRequest;
use App\Models\Bill;
use App\Models\Building;
use App\Models\Lease;
use App\Models\User;
use App\Models\Workspace;
use App\Services\InvoiceProofs;
use App\Services\WorkspaceAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LandlordController extends Controller
{
    private function ownedBuildings(?bool $approved = true): Builder
    {
        $membership = app(WorkspaceAccess::class)->activeAdmin(request());

        $buildings = $membership
            ? Building::query()->where('workspace_id', $membership->workspace_id)
            : Building::query()->whereNull('workspace_id')->where('user_id', Auth::id());

        return $buildings->when($approved !== null, fn (Builder $query) => $query->where('is_approved', $approved));
    }

    private function ownedTenants(): Builder
    {
        return User::query()->where('role', 'tenant')
            ->whereIn('building_id', $this->ownedBuildings()->select('id'));
    }

    private function legacyBills(): Builder
    {
        $membership = app(WorkspaceAccess::class)->activeAdmin(request());
        $bills = Bill::query()->whereNull('billing_cycle_id');

        return $membership
            ? $bills->where('workspace_id', $membership->workspace_id)
            : $bills->whereNull('workspace_id')->whereIn('tenant_id', $this->ownedTenants()->select('id'));
    }

    private function legacyBill(int $id): Bill
    {
        return $this->legacyBills()->findOrFail($id);
    }

    // ==========================================
    // DASHBOARD & STATS
    // ==========================================
    public function dashboard(Request $request)
    {
        // 1. Fetch Data
        $tenants = $this->ownedTenants()->get();
        $buildings = $this->ownedBuildings()->with(['floors', 'tenants'])->get();
        $pendingBuildings = $this->ownedBuildings(approved: false)->orderBy('name')->get();
        $bills = $this->legacyBills()
            ->with(['tenant.building' => fn ($query) => $query->whereIn('buildings.id', $buildings->modelKeys())])
            ->latest()->get();

        // 2. Handle Currency Filter
        $selectedCurrency = $request->input('currency', 'USD');

        $currencySymbol = match ($selectedCurrency) {
            'PKR' => '₨',
            'EUR' => '€',
            'GBP' => '£',
            default => '$'
        };

        // 3. Calculate Stats (Filtered by Selected Currency)
        $billsForStats = $bills->where('currency', $selectedCurrency);

        $managed = Bill::query()->whereHas('lease', fn ($query) => $query->whereIn('building_id', $buildings->modelKeys()))
            ->where('currency', $selectedCurrency)->where('status', '!=', 'draft')->withSum('effectivePayments', 'amount')->withSum('adjustments', 'amount')->get();
        $totalReceived = $billsForStats->where('status', 'paid')->sum('total') + $managed->sum('effective_payments_sum_amount');
        $totalPending = $billsForStats->where('status', '!=', 'paid')->sum('total') + $managed->sum(fn (Bill $bill) => $bill->balance());

        $totalTenants = $tenants->count();
        $totalBuildings = $buildings->count();

        return view('landlord.dashboard', compact(
            'tenants',
            'buildings',
            'pendingBuildings',
            'bills',
            'totalReceived',
            'totalPending',
            'totalTenants',
            'totalBuildings',
            'selectedCurrency',
            'currencySymbol'
        ));
    }

    // ==========================================
    // BILLING MANAGEMENT
    // ==========================================
    public function storeBill(LegacyInvoiceRequest $request, InvoiceProofs $proofs): RedirectResponse
    {
        $tenant = $this->ownedTenants()->with('building')->find($request->validated('tenant_id'));
        if ($tenant === null) {
            throw ValidationException::withMessages(['tenant_id' => 'Select a tenant from an approved building you manage.']);
        }

        if (Lease::where('tenant_id', $request->tenant_id)->exists()) {
            return back()->withInput()->withErrors(['tenant_id' => 'This tenant has a lease. Use Monthly billing & leases to issue their invoice.']);
        }

        // 2. Calculate Total
        $utilities = ($request->electricity ?? 0) + ($request->water ?? 0) + ($request->gas ?? 0) + ($request->internet ?? 0);
        $total = $request->rent + $utilities + ($request->maintenance ?? 0) + ($request->arrears ?? 0);
        if ($total < 0) {
            throw ValidationException::withMessages(['arrears' => 'A credit cannot make the invoice total negative.']);
        }

        // 3. Handle File Uploads
        $attachments = [];
        foreach (InvoiceProofs::UTILITIES as $field) {
            if ($request->hasFile($field)) {
                $attachments[$field] = $proofs->store($request->file($field), $tenant->building->workspace_id);
            }
        }

        // 4. Create Bill
        Bill::create([
            'tenant_id' => $request->tenant_id,
            'workspace_id' => $tenant->building->workspace_id,
            'month' => $request->month,
            'due_date' => $request->due_date,
            'currency' => $request->currency ?? 'USD',

            'rent' => $request->rent,
            'arrears' => $request->arrears ?? 0,
            'maintenance' => $request->maintenance ?? 0,
            'notes' => $request->notes,

            // Utilities & Proofs
            'electricity' => $request->electricity,

            'water' => $request->water,

            'gas' => $request->gas,

            'internet' => $request->internet,

            'utilities' => $utilities,
            'total' => $total,
            'status' => 'unpaid',
        ] + $attachments);

        return back()->with('success', 'Bill generated successfully with proofs!');
    }

    // Show Edit Page
    public function editBill($id)
    {
        $bill = $this->legacyBill($id);
        $tenants = $this->ownedTenants()->get();

        return view('landlord.bills.edit', compact('bill', 'tenants'));
    }

    // Handle Update
    public function updateBill(LegacyInvoiceRequest $request, int $id, InvoiceProofs $proofs): RedirectResponse
    {
        $bill = $this->legacyBill($id);

        // 1. Update Basic Fields
        $bill->rent = $request->rent;
        $bill->month = $request->month;
        $bill->due_date = $request->due_date;
        $bill->currency = $request->validated('currency', $bill->currency);
        $bill->arrears = $request->validated('arrears', $bill->arrears) ?? 0;
        $bill->maintenance = $request->maintenance ?? 0;
        $bill->notes = $request->notes;

        // 2. Update Utility Amounts
        if ($request->has('electricity')) {
            $bill->electricity = $request->electricity;
        }
        if ($request->has('water')) {
            $bill->water = $request->water;
        }
        if ($request->has('gas')) {
            $bill->gas = $request->gas;
        }
        if ($request->has('internet')) {
            $bill->internet = $request->internet;
        }

        $bill->utilities = ($bill->electricity ?? 0) + ($bill->water ?? 0) + ($bill->gas ?? 0) + ($bill->internet ?? 0);
        $bill->total = $bill->rent + $bill->utilities + $bill->maintenance + $bill->arrears;
        if ($bill->total < 0) {
            throw ValidationException::withMessages(['arrears' => 'A credit cannot make the invoice total negative.']);
        }

        foreach (InvoiceProofs::UTILITIES as $field) {
            if ($request->hasFile($field)) {
                $bill->{$field} = $proofs->store($request->file($field), $bill->workspace_id);
            }
        }

        $bill->save();

        return redirect()->route('landlord.dashboard')->with('success', 'Invoice updated successfully!');
    }

    public function updateBillStatus(Request $request, $id)
    {
        $bill = $this->legacyBill($id);
        $bill->status = $request->validate(['status' => 'required|in:paid,unpaid,pending,defaulter'])['status'];
        $bill->save();

        return back()->with('success', 'Status Updated');
    }

    public function destroyBill($id)
    {
        $bill = $this->legacyBill($id);
        $bill->delete();

        return back()->with('success', 'Invoice deleted successfully.');
    }

    public function downloadProof(InvoiceProofs $proofs, int $id, string $field = 'payment_proof'): StreamedResponse
    {
        $bill = $this->legacyBill($id);
        abort_unless(in_array($field, ['payment_proof', ...InvoiceProofs::UTILITIES], true), 404);

        return $proofs->download($bill->{$field});
    }

    // ==========================================
    // BUILDING MANAGEMENT
    // ==========================================
    public function storeBuilding(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'floors' => 'required|array',
            'floors.*.name' => 'required|string|distinct:ignore_case',
            'floors.*.type' => 'required|string',
        ]);

        DB::transaction(function () use ($request) {
            $user = User::query()->whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            $workspace = app(WorkspaceAccess::class)->activeAdmin($request)?->workspace;
            if (! $workspace) {
                abort_unless($user->role === 'landlord' && ! $request->session()->has('admin_workspace_id')
                    && ! $user->workspaceMemberships()->where('role', WorkspaceRole::Admin->value)->exists()
                    && ! Workspace::query()->where('legacy_owner_id', $user->id)->exists(), 403);
                $workspace = Workspace::create(['name' => $user->name, 'legacy_owner_id' => $user->id]);
                $workspace->memberships()->create(['user_id' => $user->id, 'role' => WorkspaceRole::Admin]);
            }

            $building = $workspace->buildings()->make(['name' => $request->name, 'user_id' => $user->id]);
            $building->forceFill(['is_approved' => false])->save();
            foreach ($request->floors as $floorData) {
                $building->floors()->create([
                    'floor_number' => $floorData['name'],
                    'type' => $floorData['type'],
                    'offices' => $floorData['offices'] ?? 0,
                    'washrooms' => $floorData['washrooms'] ?? 0,
                    'faculty' => $floorData['faculty'] ?? 0,
                ]);
            }
        });

        return back()->with('success', 'Building submitted for approval.');
    }

    public function destroyBuilding($id)
    {
        $building = $this->ownedBuildings(approved: null)->findOrFail($id);
        if ($building->leases()->exists() || $building->tenants()->exists() || $building->workspace?->invites()->where('building_id', $building->id)->exists()) {
            return back()->with('error', 'This building has tenant, invitation, or lease records and cannot be deleted.');
        }
        $building->delete();

        return back()->with('success', 'Building deleted successfully.');
    }

    // ==========================================
    // TENANT MANAGEMENT (UPDATED WITH PHONE)
    // ==========================================
    public function storeTenant(Request $request)
    {
        // 1. Validation
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'phone' => 'nullable|string|max:20', // <--- ADDED PHONE VALIDATION
            'password' => 'required|string|min:8',
            'building_id' => ['required', 'integer'],
            'units' => 'required|array',
            'units.*.floor' => 'required|string',
            'units.*.room' => 'nullable|string',
        ]);

        // 2. Occupancy Check
        $buildingId = $request->building_id;
        $building = $this->ownedBuildings()->findOrFail($buildingId);
        $existingTenants = User::where('role', 'tenant')->where('building_id', $buildingId)
            ->whereNotIn('id', Lease::query()->where('building_id', $buildingId)->select('tenant_id'))->get();

        foreach ($request->units as $newUnit) {
            $newFloor = trim($newUnit['floor']);
            $newRoom = trim($newUnit['room'] ?? '');

            foreach ($existingTenants as $tenant) {
                $tFloors = array_map('trim', explode(',', $tenant->floor_number));
                $tRooms = array_map('trim', explode(',', $tenant->room_number));

                foreach ($tFloors as $index => $tFloor) {
                    $tRoom = $tRooms[$index] ?? '';
                    // Check Match
                    if (strcasecmp($tFloor, $newFloor) == 0 && strcasecmp($tRoom, $newRoom) == 0) {
                        return back()->withInput()->with('error', "Occupancy Error: Room '$newRoom' on Floor '$newFloor' is already occupied by ".$tenant->name.'.');
                    }
                }
            }
        }

        // 3. Save Tenant
        $floors = collect($request->units)->pluck('floor')->implode(', ');
        $rooms = collect($request->units)->pluck('room')->implode(', ');

        DB::transaction(function () use ($building, $request, $floors, $rooms) {
            $tenant = $building->tenants()->create([
                'name' => $request->name,
                'email' => $request->email,
                'phone' => $request->phone,
                'password' => $request->password,
                'role' => 'tenant',
                'floor_number' => $floors,
                'room_number' => $rooms,
            ]);
            $building->workspace?->memberships()->create(['user_id' => $tenant->id, 'role' => WorkspaceRole::Tenant]);
        });

        return back()->with('success', 'Tenant registered successfully!');
    }

    public function destroyTenant($id)
    {
        $tenant = $this->ownedTenants()->findOrFail($id);
        if (Lease::where('tenant_id', $tenant->id)->exists() || Bill::where('tenant_id', $tenant->id)->exists()) {
            return back()->with('error', 'End the lease to release the unit and keep the tenant’s invoices.');
        }

        $tenant->delete();

        return back()->with('success', 'Tenant removed successfully.');
    }

    // ==========================================
    // SETTINGS & PROFILE
    // ==========================================
    public function settings()
    {
        return view('landlord.settings', ['user' => Auth::user()]);
    }

    public function updateProfile(Request $request)
    {
        $user = Auth::user();
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email,'.$user->id,
        ]);

        $user->update([
            'name' => $request->name,
            'email' => $request->email,
        ]);

        return back()->with('success', 'Profile updated successfully.');
    }

    public function updatePreferences(Request $request)
    {
        $user = Auth::user();
        $request->validate(['theme' => 'required|in:light,dark', 'language' => 'required|in:en,ur,es']);

        $user->update([
            'theme' => $request->theme,
            'language' => $request->language,
        ]);

        return back()->with('success', 'Preferences saved!');
    }

    public function updatePassword(Request $request)
    {
        $request->validate([
            'current_password' => 'required|current_password',
            'password' => 'required|min:8|confirmed',
        ]);

        Auth::user()->update(['password' => Hash::make($request->password)]);

        return back()->with('success', 'Password changed successfully.');
    }
}
