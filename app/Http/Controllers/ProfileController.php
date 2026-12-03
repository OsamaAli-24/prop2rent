<?php

namespace App\Http\Controllers;

use App\Enums\WorkspaceRole;
use App\Http\Requests\ProfileUpdateRequest;
use App\Models\Bill;
use App\Models\Building;
use App\Models\Lease;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): View
    {
        return view('profile.edit', [
            'user' => $request->user(),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validateWithBag('userDeletion', [
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        if ($user->workspaceMemberships()->where('role', WorkspaceRole::Admin->value)->exists()) {
            return back()->withErrors(['password' => 'Contact your installation administrator to transfer workspace access before closing this account.'], 'userDeletion');
        }

        if ($user->is_super_admin || Bill::where('tenant_id', $user->id)->exists() || Building::where('user_id', $user->id)->exists()
            || Lease::where('tenant_id', $user->id)->exists()
            || Lease::whereHas('building', fn ($query) => $query->where('user_id', $user->id))->exists()) {
            return back()->withErrors(['password' => 'This account has lease history. Contact the building administrator about account closure.'], 'userDeletion');
        }

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }

    /**
     * Update the user's theme preference.
     */
    public function updateTheme(Request $request)
    {
        // 1. Validate input (must be light or dark)
        $request->validate([
            'theme' => 'required|in:light,dark',
        ]);

        // 2. Update User
        $user = $request->user();
        $user->theme = $request->theme;
        $user->save();

        // 3. Return back
        return back()->with('success', 'Theme updated successfully!');
    }
}
