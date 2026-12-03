<?php

namespace App\Services;

use App\Enums\WorkspaceRole;
use App\Models\Building;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceInvite;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class WorkspaceInvitations
{
    public function issue(Workspace $workspace, string $email, User $actor, WorkspaceRole $role = WorkspaceRole::Admin, ?Building $building = null): string
    {
        return DB::transaction(function () use ($workspace, $email, $actor, $role, $building) {
            $workspace = Workspace::query()->lockForUpdate()->findOrFail($workspace->id);
            abort_if($workspace->suspended_at, 409, 'Reactivate the workspace before issuing invitations.');
            abort_if($role === WorkspaceRole::Tenant && $building?->workspace_id !== $workspace->id, 409);
            $email = Str::lower($email);
            $workspace->invites()->where('email', $email)->where('role', $role->value)
                ->whereNull('used_at')->whereNull('revoked_at')->update(['revoked_at' => now()]);
            $token = bin2hex(random_bytes(32));
            $invite = $workspace->invites()->create([
                'building_id' => $building?->id,
                'email' => $email, 'role' => $role, 'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addDays(3),
            ]);
            $workspace->events()->create(['actor_id' => $actor->id, 'action' => 'invite_issued', 'details' => ['invite_id' => $invite->id]]);

            return route('workspace-invites.show', $token);
        }, attempts: 3);
    }

    public function revoke(Workspace $workspace, int $id, User $actor, WorkspaceRole $role = WorkspaceRole::Admin, ?int $buildingId = null): void
    {
        DB::transaction(function () use ($workspace, $id, $actor, $role, $buildingId) {
            $workspace = Workspace::query()->lockForUpdate()->findOrFail($workspace->id);
            $invite = $workspace->invites()->where('role', $role->value)->where('building_id', $buildingId)->findOrFail($id);
            if ($invite->used_at || $invite->revoked_at) {
                return;
            }
            $invite->update(['revoked_at' => now()]);
            $workspace->events()->create(['actor_id' => $actor->id, 'action' => 'invite_revoked', 'details' => ['invite_id' => $invite->id]]);
        }, attempts: 3);
    }

    public function lookup(string $token, User $user): WorkspaceInvite
    {
        $invite = WorkspaceInvite::query()->with('workspace')->where('token_hash', hash('sha256', $token))->firstOrFail();
        $this->authorize($invite, $user);

        return $invite;
    }

    public function accept(string $token, User $user): Workspace
    {
        return DB::transaction(function () use ($token, $user) {
            $id = WorkspaceInvite::query()->where('token_hash', hash('sha256', $token))->firstOrFail()->workspace_id;
            $workspace = Workspace::query()->lockForUpdate()->findOrFail($id);
            $invite = $workspace->invites()->where('token_hash', hash('sha256', $token))->lockForUpdate()->firstOrFail();
            $invite->setRelation('workspace', $workspace);
            $user = User::query()->lockForUpdate()->findOrFail($user->id);
            $this->authorize($invite, $user);
            if ($invite->role === WorkspaceRole::Tenant) {
                abort_if($user->role === 'landlord' || ($user->building_id && $user->building_id !== $invite->building_id), 409, 'This account already has a property assignment.');
                $building = $workspace->buildings()->findOrFail($invite->building_id);
                $user->update(['building_id' => $building->id]);
            }
            $membership = $workspace->memberships()->firstOrCreate(['user_id' => $user->id], ['role' => $invite->role]);
            abort_unless($membership->role === $invite->role, 409, 'This account already has a different workspace role.');
            $invite->update(['used_at' => now()]);
            $workspace->events()->create(['actor_id' => $user->id, 'action' => 'invite_accepted', 'details' => ['invite_id' => $invite->id]]);

            return $workspace;
        }, attempts: 3);
    }

    private function authorize(WorkspaceInvite $invite, User $user): void
    {
        abort_unless(! $user->is_super_admin && Str::lower($user->email) === $invite->email, 403);
        abort_unless($invite->available() && ! $invite->workspace->suspended_at, 410, 'This invitation is unavailable.');
    }
}
