<?php

namespace App\Services;

use App\Enums\WorkspaceRole;
use App\Models\Bill;
use App\Models\Building;
use App\Models\User;
use App\Models\WorkspaceMembership;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class WorkspaceAccess
{
    public function activeAdmin(Request $request): ?WorkspaceMembership
    {
        $memberships = $request->user()->workspaceMemberships()->where('role', WorkspaceRole::Admin->value)
            ->whereHas('workspace', fn ($query) => $query->whereNull('suspended_at'));
        if ($request->session()->has('admin_workspace_id')) {
            return $memberships->where('workspace_id', $request->session()->get('admin_workspace_id'))->first();
        }

        $choices = $memberships->limit(2)->get();

        return $choices->count() === 1 ? $choices->first() : null;
    }

    public function manages(Request $request, Building $building): bool
    {
        if (! $building->is_approved) {
            return false;
        }

        if ($building->workspace_id === null) {
            return $request->user()->role === 'landlord' && $building->user_id === $request->user()->id;
        }

        return $this->activeAdmin($request)?->workspace_id === $building->workspace_id;
    }

    public function tenantWorkspaces(User $user): Builder
    {
        return WorkspaceMembership::query()->where('user_id', $user->id)
            ->where('role', WorkspaceRole::Tenant->value)
            ->whereHas('workspace', fn ($query) => $query->whereNull('suspended_at'))->select('workspace_id');
    }

    public function tenantMayReceiveInvoice(User $tenant, Bill $bill): bool
    {
        return $tenant->id === $bill->tenant_id && $bill->status !== 'draft'
            && ($bill->workspace_id === null || $this->tenantWorkspaces($tenant)->where('workspace_id', $bill->workspace_id)->exists());
    }
}
