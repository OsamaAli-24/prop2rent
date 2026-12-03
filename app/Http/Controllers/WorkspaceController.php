<?php

namespace App\Http\Controllers;

use App\Enums\WorkspaceRole;
use App\Models\Bill;
use App\Models\Workspace;
use App\Services\WorkspaceAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class WorkspaceController extends Controller
{
    public function index(Request $request, WorkspaceAccess $access): View
    {
        $memberships = $request->user()->workspaceMemberships()->where('role', WorkspaceRole::Admin->value)
            ->with('workspace')->orderBy('workspace_id')->get();
        $active = $access->activeAdmin($request)?->workspace;
        $buildings = $active?->buildings()->orderBy('name')->get() ?? collect();
        $support = $active?->supportGrants()->with('requester')->latest('id')->limit(25)->get() ?? collect();
        $supportHistory = $active?->events()->where('action', 'like', 'support%')->with('actor')->latest('id')->limit(25)->get() ?? collect();

        return view('workspaces.index', compact('memberships', 'active', 'buildings', 'support', 'supportHistory'));
    }

    public function select(Request $request, Workspace $workspace): RedirectResponse
    {
        abort_unless($request->user()->workspaceMemberships()->where('workspace_id', $workspace->id)
            ->where('role', WorkspaceRole::Admin->value)->exists(), 403);
        abort_if($workspace->suspended_at, 403);

        $request->session()->put('admin_workspace_id', $workspace->id);

        return redirect()->route('workspaces.index');
    }

    public function exportInvoices(Request $request, Workspace $workspace, WorkspaceAccess $access): StreamedResponse
    {
        abort_unless($access->activeAdmin($request)?->workspace_id === $workspace->id, 403);
        $workspace->events()->create(['actor_id' => $request->user()->id, 'action' => 'invoice_export_requested']);

        return response()->streamDownload(function () use ($workspace) {
            $output = fopen('php://output', 'wb');
            fputcsv($output, ['Invoice ID', 'Period', 'Currency', 'Published total', 'Adjusted total', 'Balance', 'Status'], escape: '');
            Bill::query()->where('workspace_id', $workspace->id)->where('status', '!=', 'draft')
                ->withSum('adjustments', 'amount')->withSum('effectivePayments', 'amount')->eachById(function (Bill $bill) use ($output) {
                    fputcsv($output, [
                        $bill->id, $this->csvText($bill->month), $this->csvText($bill->currency),
                        $bill->total, $bill->effectiveTotal(), $bill->balance(), $this->csvText($bill->status),
                    ], escape: '');
                });
            fclose($output);
        }, "workspace-{$workspace->id}-invoices.csv", ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    private function csvText(string $value): string
    {
        return preg_match('/^\s*[=+@-]|^[\t\r\n]/', $value) === 1 ? "'".$value : $value;
    }
}
