<?php

namespace App\Http\Controllers;

use App\Enums\WorkspaceRole;
use App\Services\WorkspaceInvitations;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class WorkspaceInviteController extends Controller
{
    public function show(Request $request, string $token, WorkspaceInvitations $invites): Response
    {
        $invite = $invites->lookup($token, $request->user());

        return response()->view('workspaces.accept-invite', compact('invite', 'token'), 200, [
            'Cache-Control' => 'private, no-store',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }

    public function accept(Request $request, string $token, WorkspaceInvitations $invites): RedirectResponse
    {
        $workspace = $invites->accept($token, $request->user());
        if ($request->user()->workspaceMemberships()->where('workspace_id', $workspace->id)->where('role', WorkspaceRole::Admin->value)->exists()) {
            $request->session()->put('admin_workspace_id', $workspace->id);

            return redirect()->route('workspaces.index')->with('status', 'Invitation accepted.');
        }

        return redirect()->route('dashboard')->with('status', 'Invitation accepted.');
    }
}
