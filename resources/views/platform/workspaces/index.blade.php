<x-app-layout>
    <div class="mx-auto max-w-7xl px-4 py-8 sm:px-6 sm:py-12 lg:px-8">
        <header class="mb-7 flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="product-muted mb-2 text-sm font-semibold">Installation administration</p>
                <h1 class="product-title">Workspaces</h1>
            </div>
            <p class="product-muted text-sm tabular-nums">{{ $workspaces->total() }} {{ Str::plural('workspace', $workspaces->total()) }}{{ $search !== '' ? ' found' : '' }}</p>
        </header>
        <div class="grid items-start gap-5 lg:grid-cols-[minmax(0,1.65fr)_minmax(0,1fr)]">
        <section class="product-overview lg:order-2">
            <h2 class="text-lg font-semibold">Provision a workspace</h2>
            <form method="POST" action="{{ route('platform.workspaces.store') }}" class="mt-4 grid gap-3">
                @csrf
                <input type="hidden" name="provisioning_key" value="{{ old('provisioning_key', $key) }}">
                <label class="block text-sm">Workspace name
                    <x-text-input name="name" class="mt-1 block w-full" required maxlength="255" :value="old('name')" />
                </label>
                <label class="block text-sm">Owner email
                    <x-text-input name="email" type="email" class="mt-1 block w-full" required :value="old('email')" />
                </label>
                <x-primary-button class="w-fit">Create workspace</x-primary-button>
                <x-input-error :messages="$errors->all()" class="w-full" />
            </form>
        </section>
        <section class="product-panel min-w-0 p-5 sm:p-6 lg:order-1">
            <form method="GET" action="{{ route('platform.workspaces.index') }}" class="flex flex-wrap items-end gap-3">
                <label class="min-w-0 flex-1 basis-44 text-sm">Search workspaces
                    <x-text-input type="search" name="q" class="mt-1 block w-full" :value="$search" maxlength="100" />
                </label>
                <x-secondary-button type="submit">Search</x-secondary-button>
            </form>
            <div class="my-4 divide-y divide-gray-200 dark:divide-gray-700">
                @forelse ($workspaces as $workspace)
                    <a href="{{ route('platform.workspaces.show', $workspace) }}" class="flex flex-wrap items-center justify-between gap-2 rounded-lg px-2 py-3 hover:bg-[var(--brand-subtle)]">
                        <span class="font-semibold">
                            {{ $workspace->name }}
                            @if ($workspace->pending_buildings_count)
                                <span class="ml-2 rounded-full bg-amber-100 px-2 py-1 text-xs text-amber-900">{{ $workspace->pending_buildings_count }} pending approval</span>
                            @endif
                        </span>
                        <span class="product-muted text-sm">{{ $workspace->suspended_at ? 'Suspended' : 'Active' }} · {{ $workspace->buildings_count }} buildings · {{ $workspace->memberships_count }} members · Plan {{ strtolower($workspace->subscriptionStatus()) }}</span>
                    </a>
                @empty
                    <p class="py-3 text-sm">No workspaces found.</p>
                @endforelse
            </div>
            {{ $workspaces->links() }}
        </section>
        </div>
    </div>
</x-app-layout>
