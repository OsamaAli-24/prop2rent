<x-app-layout>
    <div class="mx-auto max-w-5xl space-y-6 px-4 py-8 text-gray-900 dark:text-gray-100 sm:px-6">
        <header class="product-overview">
            <h1 class="product-title">Owner workspaces</h1>
            @if ($active)
                <p class="product-muted mt-2 text-sm">{{ $active->name }} is your current workspace.</p>
                <p class="product-muted mt-1 text-sm">As an owner administrator, you can manage buildings, tenants, and billing in this workspace.</p>
                <a href="{{ route('landlord.dashboard') }}" class="product-primary mt-4">Open property dashboard</a>
            @endif
        </header>
        @if (session('status'))
            <p role="status" class="rounded-lg bg-teal-50 p-3 text-teal-900">{{ session('status') }}</p>
        @endif
        <section class="product-panel p-5 sm:p-6" aria-labelledby="workspace-list-heading">
            <h2 id="workspace-list-heading" class="text-lg font-semibold">Select a workspace</h2>
            <div class="mt-4 flex flex-wrap gap-3">
                @forelse ($memberships as $membership)
                    @if ($membership->workspace->suspended_at)
                        <span class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ $membership->workspace->name }} · Suspended</span>
                    @elseif ($active?->id === $membership->workspace_id)
                        <span class="rounded-lg bg-teal-50 px-3 py-2 text-sm font-semibold text-teal-900 dark:bg-teal-900 dark:text-teal-50">
                            {{ $membership->workspace->name }} · Active
                        </span>
                    @else
                        <form method="POST" action="{{ route('workspaces.select', $membership->workspace) }}">
                            @csrf
                            <x-secondary-button type="submit">{{ $membership->workspace->name }}</x-secondary-button>
                        </form>
                    @endif
                @empty
                    <p class="text-sm">You do not have access to an owner workspace.</p>
                @endforelse
            </div>
        </section>
        @if ($active)
            <section class="product-panel p-5 sm:p-6" aria-labelledby="workspace-buildings-heading">
                <h2 id="workspace-buildings-heading" class="text-lg font-semibold">{{ $active->name }} buildings</h2>
                <div class="mt-2 flex flex-wrap gap-4 text-sm text-teal-800 dark:text-teal-200">
                    <a href="{{ route('workspaces.invoices.export', $active) }}" class="underline">Download invoice CSV</a>
                </div>
                <div class="mt-4 divide-y divide-gray-200 dark:divide-gray-700">
                    @forelse ($buildings as $building)
                        @if ($building->is_approved)
                            <a href="{{ route('landlord.billing.index', $building) }}" class="block py-3 text-sm font-semibold text-teal-800 underline dark:text-teal-200">{{ $building->name }}</a>
                        @else
                            <p class="flex flex-wrap items-center gap-3 py-3 text-sm">
                                <span class="font-semibold">{{ $building->name }}</span>
                                <span class="rounded-full bg-amber-100 px-2 py-1 text-xs text-amber-900">Pending approval</span>
                            </p>
                        @endif
                    @empty
                        <p class="text-sm">There are no buildings in this workspace yet.</p>
                    @endforelse
                </div>
            </section>
            <section class="product-panel p-5 sm:p-6" aria-labelledby="owner-subscription-heading">
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <h2 id="owner-subscription-heading" class="text-lg font-semibold">Prop2Rent subscription</h2>
                    <span class="product-muted text-sm font-medium">{{ $active->subscriptionStatus() }}</span>
                </div>
                @if ($subscription = $active->subscription)
                    <dl class="mt-4 grid gap-4 text-sm sm:grid-cols-3">
                        <div>
                            <dt class="product-muted">Plan</dt>
                            <dd class="font-semibold [overflow-wrap:anywhere]">{{ $subscription['plan'] }}</dd>
                            <dd>{{ $subscription['deployment'] === 'hosted' ? 'Hosted SaaS' : 'On-premises' }}</dd>
                        </div>
                        <div>
                            <dt class="product-muted">Plan price</dt>
                            <dd class="font-semibold">PKR {{ number_format($subscription['price']) }}</dd>
                            <dd>{{ $subscription['interval'] === 'one_time' ? 'One-time license' : ucfirst($subscription['interval']) }}</dd>
                        </div>
                        <div>
                            <dt class="product-muted">One-time setup fee</dt>
                            <dd class="font-semibold">PKR {{ number_format($subscription['setup_fee']) }}</dd>
                        </div>
                        @if ($subscription['renewal_date'] !== null && $subscription['status'] !== 'cancelled')
                            <div>
                                <dt class="product-muted">{{ $subscription['status'] === 'trial' ? 'Trial ends' : 'Renewal date' }}</dt>
                                <dd><time datetime="{{ $subscription['renewal_date'] }}">{{ $subscription['renewal_date'] }}</time></dd>
                            </div>
                        @endif
                    </dl>
                    <p class="product-muted mt-4 text-sm">Contact your installation administrator to arrange payment or renew your plan.</p>
                @else
                    <p class="product-muted mt-2 text-sm">Your installation administrator can assign a plan and share its pricing here.</p>
                @endif
            </section>
            <section class="product-panel p-5 sm:p-6">
                <h2 class="text-lg font-semibold">Support access</h2>
                <p class="mt-1 text-sm">Approval lets the requesting operator view a read-only billing summary for 30 minutes.</p>
                <ul class="mt-3 divide-y divide-gray-200 dark:divide-gray-700">
                    @forelse ($support as $grant)
                        <li class="py-3 text-sm">
                            <p class="font-semibold">{{ $grant->requester->name }} · {{ $grant->state() }}</p>
                            <p class="my-1">{{ $grant->reason }}</p>
                            <div class="flex gap-2">
                                @if ($grant->state() === 'Awaiting approval')
                                    <form method="POST" action="{{ route('workspaces.support.approve', [$active, $grant]) }}">
                                        @csrf
                                        @method('PATCH')
                                        <x-primary-button>Approve read-only access</x-primary-button>
                                    </form>
                                @endif
                                @if (in_array($grant->state(), ['Awaiting approval', 'Active'], true))
                                    <form method="POST" action="{{ route('workspaces.support.revoke', [$active, $grant]) }}">
                                        @csrf
                                        @method('PATCH')
                                        <x-secondary-button type="submit">Revoke</x-secondary-button>
                                    </form>
                                @endif
                            </div>
                        </li>
                    @empty
                        <li class="py-3 text-sm">No support requests.</li>
                    @endforelse
                </ul>
                @if ($supportHistory->isNotEmpty())
                    <h3 class="mt-4 font-semibold">Recent support activity</h3>
                    <ul class="mt-2 space-y-2 text-sm">
                        @foreach ($supportHistory as $event)
                            <li>{{ \Illuminate\Support\Str::headline($event->action) }} · {{ $event->actor?->name ?? 'Former account' }} · {{ $event->created_at->toDateTimeString() }}</li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @endif
    </div>
</x-app-layout>
