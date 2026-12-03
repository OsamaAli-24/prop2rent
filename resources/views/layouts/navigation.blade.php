@php
    $account = auth()->user();
    $hasOwnerWorkspace = $account->workspaceMemberships()->where('role', \App\Enums\WorkspaceRole::Admin->value)->exists();
    $hasActiveOwnerWorkspace = $hasOwnerWorkspace && app(\App\Services\WorkspaceAccess::class)->activeAdmin(request()) !== null;
    $propertyDashboard = ! $account->is_super_admin && ($account->role === 'landlord' || $hasActiveOwnerWorkspace);
    $dashboardRoute = $propertyDashboard ? 'landlord.dashboard' : 'dashboard';
    $dashboardCurrent = $account->is_super_admin
        ? request()->routeIs('platform.workspaces.*')
        : ($propertyDashboard ? request()->routeIs('landlord.dashboard', 'landlord.billing.*') : request()->routeIs('dashboard'));
@endphp

<nav class="product-nav" aria-label="Application navigation">
    <div class="product-nav-inner">
        <x-product-wordmark />

        <div class="product-nav-links">
            <a href="{{ route($dashboardRoute) }}" @if ($dashboardCurrent) aria-current="page" @endif>
                {{ $account->role === 'landlord' && ! $account->is_super_admin ? __('Landlord Panel') : __('My Dashboard') }}
            </a>
            @if ($hasOwnerWorkspace && ! $account->is_super_admin)
                <a href="{{ route('workspaces.index') }}" @if (request()->routeIs('workspaces.*')) aria-current="page" @endif>Owner workspaces</a>
            @endif
        </div>

        <details class="product-account" x-data @click.outside="$el.open = false" @keydown.escape="$el.open = false; $refs.accountTrigger.focus()">
            <summary x-ref="accountTrigger">
                <span class="product-avatar" aria-hidden="true">{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($account->name, 0, 1)) }}</span>
                <span class="product-account-name">{{ $account->name }}</span>
                <span aria-hidden="true">⌄</span>
                <span class="sr-only">Account menu</span>
            </summary>
            <div class="product-account-menu">
                <p class="product-account-email">{{ $account->email }}</p>
                <a href="{{ route('profile.edit') }}">{{ __('Profile') }}</a>
                @if ($account->role === 'landlord')
                    <a href="{{ route('landlord.settings') }}">{{ __('Settings') }}</a>
                @endif
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit">{{ __('Log Out') }}</button>
                </form>
            </div>
        </details>
    </div>
</nav>
