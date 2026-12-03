<x-app-layout>
    <div class="mx-auto max-w-6xl space-y-6 px-4 py-8 text-gray-900 dark:text-gray-100 sm:px-6">
        <a href="{{ route('platform.workspaces.index') }}" class="text-sm text-teal-800 underline dark:text-teal-200">All workspaces</a>
        <header>
            <h1 class="product-title">{{ $workspace->name }}</h1>
            <p class="product-muted mt-2 text-sm">{{ $workspace->suspended_at ? 'Suspended' : 'Active' }} · {{ $workspace->buildings_count }} buildings · {{ $workspace->memberships_count }} members</p>
        </header>
        @if (session('status'))
            <p role="status" class="rounded-lg bg-teal-50 p-3 text-teal-900">{{ session('status') }}</p>
        @endif
        @if (session('invite_url'))
            <section class="rounded-xl border border-teal-200 bg-teal-50 p-5 text-teal-950">
                <label class="block font-semibold">New invitation link
                    <input type="text" readonly value="{{ session('invite_url') }}" onclick="this.select()" class="mt-2 block w-full rounded-lg border-teal-300 bg-white">
                </label>
                <p class="mt-2 text-sm">Share this link privately with the invited owner. It expires in three days.</p>
            </section>
        @endif
        <section class="product-panel p-5 sm:p-6" aria-labelledby="building-approvals-heading">
            <h2 id="building-approvals-heading" class="text-lg font-semibold">Building approvals</h2>
            @if ($workspace->suspended_at && $pendingBuildings->isNotEmpty())
                <p class="mt-2 text-sm">Reactivate this workspace to approve buildings.</p>
            @endif
            <ul class="mt-2 divide-y divide-gray-200 dark:divide-gray-700">
                @forelse ($pendingBuildings as $building)
                    <li class="flex flex-wrap items-center justify-between gap-3 py-3">
                        <div>
                            <p class="font-semibold">{{ $building->name }}</p>
                            <p class="text-sm">{{ $building->floors_count }} {{ Str::plural('floor', $building->floors_count) }}</p>
                        </div>
                        @unless ($workspace->suspended_at)
                            <form method="POST" action="{{ route('platform.workspaces.buildings.approve', [$workspace, $building]) }}">
                                @csrf
                                @method('PATCH')
                                <x-primary-button>Approve building</x-primary-button>
                            </form>
                        @endunless
                    </li>
                @empty
                    <li class="py-2 text-sm">No buildings are awaiting approval.</li>
                @endforelse
            </ul>
        </section>
        <section class="product-panel p-5 sm:p-6">
            <h2 class="text-lg font-semibold">Workspace access</h2>
            <p class="my-2 text-sm">Suspension pauses owner and tenant access to workspace records and prevents new scheduled billing or reminder work. Records are kept.</p>
            <form method="POST" action="{{ route('platform.workspaces.status', $workspace) }}">
                @csrf
                @method('PATCH')
                <input type="hidden" name="status" value="{{ $workspace->suspended_at ? 'active' : 'suspended' }}">
                <x-secondary-button type="submit">{{ $workspace->suspended_at ? 'Reactivate workspace' : 'Suspend workspace' }}</x-secondary-button>
            </form>
        </section>
        <section class="product-panel p-5 sm:p-6" aria-labelledby="platform-subscription-heading">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h2 id="platform-subscription-heading" class="text-lg font-semibold">Prop2Rent subscription</h2>
                <span class="product-muted text-sm font-medium">{{ $workspace->subscriptionStatus() }}</span>
            </div>
            <p class="product-muted mt-2 text-sm">Set the terms agreed with this owner. Use Workspace access to manage access separately.</p>
            @php($subscription = $workspace->subscription ?? [])
            <form method="POST" action="{{ route('platform.workspaces.subscription', $workspace) }}" class="mt-4 grid min-w-0 gap-4 sm:grid-cols-2 lg:grid-cols-3" aria-labelledby="platform-subscription-heading">
                @csrf
                @method('PATCH')
                <label class="block min-w-0 text-sm">Plan name
                    <x-text-input name="subscription[plan]" class="mt-1 block w-full" maxlength="100" required :value="old('subscription.plan', $subscription['plan'] ?? '')" />
                </label>
                <label class="block min-w-0 text-sm">Deployment
                    <select name="subscription[deployment]" class="product-secondary mt-1 w-full">
                        <option value="hosted" @selected(old('subscription.deployment', $subscription['deployment'] ?? 'hosted') === 'hosted')>Hosted SaaS</option>
                        <option value="on_premises" @selected(old('subscription.deployment', $subscription['deployment'] ?? null) === 'on_premises')>On-premises</option>
                    </select>
                </label>
                <label class="block min-w-0 text-sm">Billing interval
                    <select name="subscription[interval]" class="product-secondary mt-1 w-full">
                        @foreach (['monthly' => 'Monthly', 'yearly' => 'Yearly', 'one_time' => 'One-time license'] as $interval => $label)
                            <option value="{{ $interval }}" @selected(old('subscription.interval', $subscription['interval'] ?? 'monthly') === $interval)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block min-w-0 text-sm">Plan price (PKR)
                    <x-text-input name="subscription[price]" type="number" min="0" max="1000000000" step="1" class="mt-1 block w-full" required :value="old('subscription.price', $subscription['price'] ?? '')" />
                </label>
                <label class="block min-w-0 text-sm">One-time setup fee (PKR)
                    <x-text-input name="subscription[setup_fee]" type="number" min="0" max="1000000000" step="1" class="mt-1 block w-full" :value="old('subscription.setup_fee', $subscription['setup_fee'] ?? '0')" />
                </label>
                <label class="block min-w-0 text-sm">Subscription status
                    <select name="subscription[status]" class="product-secondary mt-1 w-full">
                        @foreach (['active' => 'Active', 'trial' => 'Trial', 'cancelled' => 'Cancelled'] as $status => $label)
                            <option value="{{ $status }}" @selected(old('subscription.status', $subscription['status'] ?? 'active') === $status)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block min-w-0 text-sm">Renewal or trial end date
                    <x-text-input name="subscription[renewal_date]" type="date" class="mt-1 block w-full" :value="old('subscription.renewal_date', $subscription['renewal_date'] ?? '')" />
                </label>
                <div class="flex items-end sm:col-span-2">
                    <x-primary-button>Save subscription</x-primary-button>
                </div>
                @if ($errors->subscription->any())
                    <div role="alert" class="sm:col-span-2 lg:col-span-3">
                        <x-input-error :messages="$errors->subscription->all()" />
                    </div>
                @endif
            </form>
        </section>
        <section class="product-panel p-5 sm:p-6">
            <h2 class="text-lg font-semibold">Owner administrators</h2>
            <p class="product-muted mt-2 text-sm">Building owners can use their own account to administer this workspace.</p>
            <ul class="mt-3 divide-y divide-gray-200 dark:divide-gray-700">
                @forelse ($ownerAdministrators as $membership)
                    <li class="py-2 text-sm [overflow-wrap:anywhere]">
                        <span class="font-semibold">{{ $membership->user->name }}</span>
                        <span class="product-muted">{{ $membership->user->email }}</span>
                    </li>
                @empty
                    <li class="py-2 text-sm">No owner administrator has accepted an invitation yet.</li>
                @endforelse
            </ul>
            <h3 class="mt-5 font-semibold">Owner invitations</h3>
            @unless ($workspace->suspended_at)
                <form method="POST" action="{{ route('platform.workspaces.invite', $workspace) }}" class="my-3 flex flex-wrap items-end gap-3">
                    @csrf
                    <label class="block text-sm">Owner email
                        <x-text-input name="email" type="email" class="mt-1 block" required />
                    </label>
                    <x-primary-button>Issue new link</x-primary-button>
                </form>
                <p class="text-sm">Issuing a new link for an email retires that email's previous unused link.</p>
            @endunless
            <x-input-error :messages="$errors->all()" class="mt-2" />
            <ul class="mt-4 divide-y divide-gray-200 dark:divide-gray-700">
                @forelse ($invites as $invite)
                    <li class="flex flex-wrap items-center justify-between gap-2 py-3 text-sm">
                        <span>{{ $invite->email }} · {{ $invite->used_at ? 'Accepted' : ($invite->revoked_at ? 'Revoked' : ($invite->available() ? 'Pending' : 'Expired')) }}</span>
                        @if ($invite->available())
                            <form method="POST" action="{{ route('platform.workspaces.revoke', [$workspace, $invite]) }}">
                                @csrf
                                @method('PATCH')
                                <x-secondary-button type="submit">Revoke</x-secondary-button>
                            </form>
                        @endif
                    </li>
                @empty
                    <li class="py-3 text-sm">No invitations yet.</li>
                @endforelse
            </ul>
        </section>
        <section class="product-panel p-5 sm:p-6">
            <h2 class="text-lg font-semibold">Request support access</h2>
            @unless ($workspace->suspended_at)
                <form method="POST" action="{{ route('platform.workspaces.support.request', $workspace) }}" class="mt-3 space-y-3">
                    @csrf
                    <label class="block text-sm">Reason for viewing the billing summary
                        <textarea name="reason" minlength="10" maxlength="1000" required class="mt-1 block w-full rounded-lg dark:bg-gray-900">{{ old('reason') }}</textarea>
                    </label>
                    <x-primary-button>Request owner approval</x-primary-button>
                </form>
            @endunless
            <ul class="mt-3 space-y-2 text-sm">
                @foreach ($support as $grant)
                    <li>
                        {{ $grant->state() }} · {{ $grant->reason }}
                        @if ($grant->state() === 'Active' && ! $workspace->suspended_at)
                            <a class="ml-2 underline" href="{{ route('platform.workspaces.support.summary', [$workspace, $grant]) }}">Open billing summary</a>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
        <section class="product-panel p-5 sm:p-6">
            <h2 class="text-lg font-semibold">Recent activity</h2>
            <ul class="mt-3 space-y-2 text-sm">
                @forelse ($events as $event)
                    <li>{{ \Illuminate\Support\Str::headline($event->action) }} · {{ $event->actor?->name ?? 'Former account' }} · {{ $event->created_at->toDateTimeString() }}</li>
                @empty
                    <li>No events recorded yet.</li>
                @endforelse
            </ul>
        </section>
    </div>
</x-app-layout>
