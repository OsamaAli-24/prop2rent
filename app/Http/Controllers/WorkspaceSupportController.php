<?php

namespace App\Http\Controllers;

use App\Http\Requests\SupportGrantRequest;
use App\Models\Bill;
use App\Models\Workspace;
use App\Services\WorkspaceAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class WorkspaceSupportController extends Controller
{
    public function requestGrant(SupportGrantRequest $request, Workspace $workspace): RedirectResponse
    {
        DB::transaction(function () use ($request, $workspace) {
            $workspace = Workspace::query()->lockForUpdate()->findOrFail($workspace->id);
            abort_if($workspace->suspended_at, 409);
            $grant = $workspace->supportGrants()->create(['requested_by' => $request->user()->id, 'reason' => $request->validated('reason')]);
            $workspace->events()->create(['actor_id' => $request->user()->id, 'action' => 'support_requested', 'details' => ['grant_id' => $grant->id]]);
        });

        return back()->with('status', 'Support access requested. An owner must approve it.');
    }

    public function approve(Request $request, Workspace $workspace, int $grant, WorkspaceAccess $access): RedirectResponse
    {
        DB::transaction(function () use ($request, $workspace, $grant, $access) {
            $workspace = Workspace::query()->lockForUpdate()->findOrFail($workspace->id);
            abort_unless($access->activeAdmin($request)?->workspace_id === $workspace->id, 403);
            $grant = $workspace->supportGrants()->findOrFail($grant);
            abort_if($grant->requested_by === $request->user()->id, 403);
            abort_unless($grant->state() === 'Awaiting approval', 409);
            $grant->update(['approved_by' => $request->user()->id, 'expires_at' => now()->addMinutes(30)]);
            $workspace->events()->create(['actor_id' => $request->user()->id, 'action' => 'support_approved', 'details' => ['grant_id' => $grant->id]]);
        });

        return back()->with('status', 'Support access approved for 30 minutes.');
    }

    public function revoke(Request $request, Workspace $workspace, int $grant, WorkspaceAccess $access): RedirectResponse
    {
        DB::transaction(function () use ($request, $workspace, $grant, $access) {
            $workspace = Workspace::query()->lockForUpdate()->findOrFail($workspace->id);
            abort_unless($access->activeAdmin($request)?->workspace_id === $workspace->id, 403);
            $grant = $workspace->supportGrants()->findOrFail($grant);
            if ($grant->revoked_at) {
                return;
            }
            $grant->update(['revoked_at' => now()]);
            $workspace->events()->create(['actor_id' => $request->user()->id, 'action' => 'support_revoked', 'details' => ['grant_id' => $grant->id]]);
        });

        return back()->with('status', 'Support access revoked.');
    }

    public function summary(Request $request, Workspace $workspace, int $grant): Response
    {
        $invoices = DB::transaction(function () use ($request, $workspace, $grant) {
            $workspace = Workspace::query()->lockForUpdate()->findOrFail($workspace->id);
            $grant = $workspace->supportGrants()->findOrFail($grant);
            abort_unless(! $workspace->suspended_at && $grant->requested_by === $request->user()->id && $grant->state() === 'Active', 403);
            $invoices = Bill::query()->where('workspace_id', $workspace->id)->where('status', '!=', 'draft')
                ->select(['id', 'month', 'total', 'currency', 'status'])->withSum('effectivePayments', 'amount')->withSum('adjustments', 'amount')
                ->latest('id')->limit(100)->get();
            $workspace->events()->create(['actor_id' => $request->user()->id, 'action' => 'support_billing_summary_viewed', 'details' => ['grant_id' => $grant->id]]);

            return $invoices;
        });

        return response()->view('platform.workspaces.support', compact('workspace', 'invoices'), 200, ['Cache-Control' => 'private, no-store']);
    }
}
