<?php

namespace App\Http\Controllers;

use App\Enums\WorkspaceRole;
use App\Http\Requests\PlatformWorkspaceRequest;
use App\Models\Workspace;
use App\Services\WorkspaceInvitations;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class PlatformWorkspaceController extends Controller
{
    public function index(Request $request): View
    {
        $search = is_string($request->query('q')) ? Str::limit(trim($request->query('q')), 100, '') : '';
        $workspaces = Workspace::query()->when($search !== '', fn ($query) => $query->where('name', 'like', '%'.$search.'%'))
            ->withCount(['memberships', 'buildings', 'buildings as pending_buildings_count' => fn ($query) => $query->where('is_approved', false)])
            ->orderBy('name')->paginate(20)->withQueryString();
        $key = (string) Str::uuid();

        return view('platform.workspaces.index', compact('workspaces', 'search', 'key'));
    }

    public function show(Workspace $workspace): View
    {
        $workspace->loadCount(['memberships', 'buildings']);
        $pendingBuildings = $workspace->buildings()->where('is_approved', false)->withCount('floors')->orderBy('name')->get();
        $ownerAdministrators = $workspace->memberships()->where('role', WorkspaceRole::Admin->value)->with('user')->orderBy('id')->get();
        $invites = $workspace->invites()->where('role', WorkspaceRole::Admin->value)->latest('id')->limit(25)->get();
        $events = $workspace->events()->with('actor')->latest('id')->limit(25)->get();
        $support = $workspace->supportGrants()->where('requested_by', auth()->id())->latest('id')->limit(25)->get();

        return view('platform.workspaces.show', compact('workspace', 'pendingBuildings', 'ownerAdministrators', 'invites', 'events', 'support'));
    }

    public function approveBuilding(Request $request, Workspace $workspace, int $building): RedirectResponse
    {
        $approved = DB::transaction(function () use ($request, $workspace, $building) {
            $workspace = Workspace::query()->lockForUpdate()->findOrFail($workspace->id);
            abort_if($workspace->suspended_at, 403);
            $property = $workspace->buildings()->lockForUpdate()->findOrFail($building);
            if ($property->is_approved) {
                return false;
            }

            $property->forceFill(['is_approved' => true])->save();
            $workspace->events()->create([
                'actor_id' => $request->user()->id,
                'action' => 'building_approved',
                'details' => ['building_id' => $property->id],
            ]);

            return true;
        }, attempts: 3);

        return redirect()->route('platform.workspaces.show', $workspace)
            ->with('status', $approved ? 'Building approved.' : 'Building is already approved.');
    }

    public function store(PlatformWorkspaceRequest $request, WorkspaceInvitations $invites): RedirectResponse
    {
        $data = $request->validated();
        [$workspace, $url] = DB::transaction(function () use ($request, $data, $invites) {
            $workspace = Workspace::query()->firstOrCreate(['provisioning_key' => $data['provisioning_key']], ['name' => $data['name']]);
            abort_unless($workspace->name === $data['name'], 409);
            if (! $workspace->wasRecentlyCreated) {
                return [$workspace, null];
            }
            $workspace->events()->create(['actor_id' => $request->user()->id, 'action' => 'workspace_created']);

            return [$workspace, $invites->issue($workspace, $data['email'], $request->user())];
        }, attempts: 3);

        return redirect()->route('platform.workspaces.show', $workspace)->with('invite_url', $url);
    }

    public function invite(PlatformWorkspaceRequest $request, Workspace $workspace, WorkspaceInvitations $invites): RedirectResponse
    {
        return back()->with('invite_url', $invites->issue($workspace, $request->validated('email'), $request->user()));
    }

    public function revoke(Request $request, Workspace $workspace, int $invite, WorkspaceInvitations $invites): RedirectResponse
    {
        $invites->revoke($workspace, $invite, $request->user());

        return back()->with('status', 'Invitation revoked.');
    }

    public function status(PlatformWorkspaceRequest $request, Workspace $workspace): RedirectResponse
    {
        $suspend = $request->validated('status') === 'suspended';
        DB::transaction(function () use ($request, $workspace, $suspend) {
            $workspace = Workspace::query()->lockForUpdate()->findOrFail($workspace->id);
            if ($suspend === ($workspace->suspended_at !== null)) {
                return;
            }
            $workspace->update(['suspended_at' => $suspend ? now() : null]);
            $workspace->events()->create(['actor_id' => $request->user()->id, 'action' => $suspend ? 'workspace_suspended' : 'workspace_reactivated']);
        }, attempts: 3);

        return back()->with('status', $suspend ? 'Workspace suspended.' : 'Workspace reactivated.');
    }

    public function subscription(PlatformWorkspaceRequest $request, Workspace $workspace): RedirectResponse
    {
        $terms = $request->validated('subscription');
        $subscription = [
            'plan' => $terms['plan'],
            'deployment' => $terms['deployment'],
            'interval' => $terms['interval'],
            'price' => (int) $terms['price'],
            'setup_fee' => (int) ($terms['setup_fee'] ?? 0),
            'status' => $terms['status'],
            'renewal_date' => $terms['interval'] === 'one_time' && $terms['status'] !== 'trial' ? null : ($terms['renewal_date'] ?? null),
        ];

        DB::transaction(function () use ($request, $workspace, $subscription): void {
            $workspace = Workspace::query()->lockForUpdate()->findOrFail($workspace->id);
            $previous = $workspace->subscription;
            if ($previous !== null && array_replace($subscription, $previous) === $subscription) {
                return;
            }

            $workspace->update(['subscription' => $subscription]);
            $workspace->events()->create([
                'actor_id' => $request->user()->id,
                'action' => 'subscription_updated',
                'details' => ['before' => $previous, 'after' => $subscription],
            ]);
        }, attempts: 3);

        return redirect()->route('platform.workspaces.show', $workspace)->with('status', 'Subscription terms saved.');
    }
}
