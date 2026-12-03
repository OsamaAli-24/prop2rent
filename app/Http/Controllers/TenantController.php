<?php

namespace App\Http\Controllers;

use App\Models\Bill;
use App\Models\Lease;
use App\Services\InvoiceProofs;
use App\Services\WorkspaceAccess;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TenantController extends Controller
{
    private function invoices(): Builder
    {
        $workspaces = app(WorkspaceAccess::class)->tenantWorkspaces(Auth::user());

        return Bill::query()->where('tenant_id', Auth::id())->where('status', '!=', 'draft')
            ->where(fn (Builder $query) => $query->whereNull('workspace_id')->orWhereIn('workspace_id', $workspaces));
    }

    /**
     * Display the Tenant Dashboard
     */
    public function index()
    {
        $user = Auth::user();

        // 1. Fetch Bills
        // FIXED: Changed 'building' to 'tenant.building'
        $bills = $this->invoices()->with(['tenant.building', 'lease.building', 'payments', 'proofRejections', 'adjustments', 'disputes'])->latest()->get();
        $balances = $bills->groupBy('currency')->map(fn ($invoices) => $invoices->sum(fn (Bill $bill) => $bill->balance()));
        $outstanding = $balances->sum();
        $today = now(config('app.billing_timezone'))->toDateString();
        $workspaces = app(WorkspaceAccess::class)->tenantWorkspaces($user);
        $leases = Lease::query()->where('tenant_id', $user->id)
            ->whereHas('building', fn ($query) => $query->whereNull('workspace_id')->orWhereIn('workspace_id', $workspaces))
            ->with(['building', 'unitRecord'])->latest('starts_on')->get();
        $lease = $leases->first(fn (Lease $lease) => $lease->starts_on <= $today && (! $lease->ends_on || $lease->ends_on >= $today));
        $legacyBuilding = $user->building?->workspace_id === null ? $user->building : null;

        return view('dashboard', compact('user', 'bills', 'outstanding', 'balances', 'lease', 'leases', 'legacyBuilding'));
    }

    /**
     * Upload Payment Proof
     */
    public function uploadProof(Request $request, int $id, InvoiceProofs $proofs)
    {
        $request->validate([
            'payment_proof' => 'required|file|mimes:jpeg,png,jpg,pdf|max:5120',
        ]);

        $bill = $this->invoices()->findOrFail($id);

        DB::transaction(function () use ($request, $bill, $proofs) {
            $bill = $this->invoices()->lockForUpdate()->findOrFail($bill->id);
            if ($bill->balance() <= 0) {
                throw ValidationException::withMessages(['payment_proof' => 'This invoice has no outstanding balance.']);
            }

            $path = $proofs->store($request->file('payment_proof'), $bill->workspace_id);
            $bill->update(['payment_proof' => $path, 'status' => 'pending']);
        });

        return back()->with('success', 'Proof uploaded for verification.');
    }

    public function downloadUtilityProof(InvoiceProofs $proofs, int $id, string $field): StreamedResponse
    {
        abort_unless(in_array($field, InvoiceProofs::UTILITIES, true), 404);
        $bill = $this->invoices()->findOrFail($id);

        return $proofs->download($bill->{$field});
    }

    public function dispute(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:1000']]);
        DB::transaction(function () use ($request, $id, $data) {
            $bill = $this->invoices()->whereNotNull('billing_cycle_id')->lockForUpdate()->findOrFail($id);
            if (! $bill->disputes()->whereNull('resolved_at')->exists()) {
                $bill->disputes()->create(['opened_by' => $request->user()->id, 'reason' => $data['reason']]);
            }
        }, attempts: 3);

        return back()->with('success', 'Dispute sent for review. Overdue reminders for this invoice are paused.');
    }

    /**
     * Download Invoice
     */
    public function downloadInvoice(int $id): Response
    {
        // FIXED: Changed 'building' to 'tenant.building' here as well
        $bill = $this->invoices()->with(['tenant.building', 'lease.building', 'payments', 'adjustments'])->findOrFail($id);

        $pdf = Pdf::loadView('pdf.invoice', compact('bill'));

        $filenameMonth = preg_replace('/[[:cntrl:]]/u', '', str_replace(['/', chr(92)], '-', $bill->month));

        return $pdf->download('Invoice-'.$filenameMonth.'.pdf')->withHeaders([
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function submitReview(Request $request)
    {
        // ... (Logic for review if you use it)
    }
}
