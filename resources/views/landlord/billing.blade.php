<x-app-layout>
    <div class="billing-workspace mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-6 sm:py-12">
        <header class="product-overview px-5 py-6 sm:px-8 sm:py-8">
            @if ($building->workspace_id)
                <a class="product-link text-sm" href="{{ route('workspaces.index') }}">← Owner workspaces</a>
            @else
                <a class="product-link text-sm" href="{{ route('landlord.dashboard') }}">← Landlord dashboard</a>
            @endif
            <div class="mt-5 flex flex-wrap items-end justify-between gap-5">
                <div>
                    <p class="product-muted text-sm font-medium">{{ $building->name }}</p>
                    <h1 class="product-title mt-1">Billing workspace</h1>
                </div>
                <div class="flex flex-wrap gap-2 text-sm">
                    <a href="#monthly-invoices" class="product-secondary">Monthly invoices</a>
                    <a href="#leases" class="product-secondary">Leases</a>
                </div>
            </div>
        </header>
        @if (session('success'))
            <p role="status" class="rounded-lg bg-green-100 p-3 text-green-900">{{ session('success') }}</p>
        @endif
        @if ($errors->any() || session('error'))
            <div role="alert" class="rounded-lg bg-red-100 p-3 text-red-900">
                {{ session('error') }}
                @foreach ($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif

        <section id="monthly-invoices" class="scroll-mt-6 product-panel p-5 sm:p-6">
            <h2 class="text-lg font-semibold">Monthly invoices</h2>
            <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">Leases active on the first day get a draft. Review rent and enter each utility amount in whole rupees. Enter zero when there is no charge.</p>
            <form method="POST" action="{{ route('landlord.billing.prepare', $building) }}" class="mt-4 flex flex-wrap items-end gap-3">
                @csrf
                <label class="block text-sm">Billing month
                    <x-text-input name="month" type="month" class="mt-1 block" required :value="$cycle?->month ?? now(config('app.billing_timezone'))->format('Y-m')" />
                </label>
                <x-primary-button>Prepare drafts</x-primary-button>
            </form>

            @if ($cycles->isNotEmpty())
                <nav aria-label="Billing months" class="my-4 flex flex-wrap gap-3">
                    @foreach ($cycles as $item)
                        <a class="rounded-lg border px-3 py-1.5 text-sm {{ $item->id === $cycle?->id ? 'border-teal-300 bg-teal-50 font-semibold text-teal-900 dark:border-teal-700 dark:bg-teal-950 dark:text-teal-100' : 'border-gray-200 hover:border-teal-500 dark:border-gray-700' }}" href="{{ route('landlord.billing.index', [$building, 'month' => $item->month]) }}"
                           @if ($item->id === $cycle?->id) aria-current="page" @endif>
                            {{ $item->month }} {{ $item->published_at ? '· Published' : '· Draft' }}
                        </a>
                    @endforeach
                </nav>
            @endif

            @if ($cycle && ! $cycle->published_at && $bills->isNotEmpty())
                @php
                    $draftInputs = [
                        'liftTotal' => old('lift_total', $cycle->lift_total),
                        'invoices' => $bills->map(fn ($bill) => [
                            'previousElectricity' => $previousElectricity->get($bill->lease_id),
                            'readings' => collect(['opening', 'closing', 'rate'])
                                ->mapWithKeys(fn ($field) => [$field => old('electricity_readings.'.$bill->id.'.'.$field, $bill->electricity_reading[$field] ?? null)])->all(),
                            'solarReadings' => collect(['opening', 'closing', 'rate'])
                                ->mapWithKeys(fn ($field) => [$field => old('solar_readings.'.$bill->id.'.'.$field, $bill->solar_reading[$field] ?? null)])->all(),
                            'amounts' => ['rent' => old('rent.'.$bill->id, $bill->rent)] + collect(\App\Services\MonthlyBilling::CHARGES)
                                ->mapWithKeys(fn ($charge) => [$charge => old('charges.'.$bill->id.'.'.$charge, $bill->{$charge})])->all(),
                        ])->all(),
                    ];
                @endphp
                <form method="POST" action="{{ route('landlord.billing.publish', [$building, $cycle]) }}"
                      x-data="billingWorkspace({{ \Illuminate\Support\Js::from($draftInputs) }})" @submit="review($event)"
                      class="grid gap-5 border-t border-gray-200 pt-5 dark:border-gray-700 lg:grid-cols-[minmax(0,1fr)_17rem]">
                    @csrf
                    <div class="min-w-0 space-y-4">
                    <label class="block text-sm">Building lift electricity total (Rs.)
                        <x-text-input type="number" name="lift_total" min="0" max="100000000" step="1" class="mt-1 block max-w-full" required :value="old('lift_total', $cycle->lift_total)" x-model="liftTotal" />
                    </label>
                    <p class="text-sm text-gray-600 dark:text-gray-300">Split equally across {{ $bills->count() }} tenant invoices.</p>
                    @foreach ($bills as $bill)
                        <fieldset class="rounded-lg border border-gray-200 p-3 dark:border-gray-600">
                            <legend class="px-2 font-semibold">{{ $bill->tenant->name }} · {{ $bill->lease->location() }}</legend>
                            <div class="mb-3 flex flex-wrap items-baseline justify-between gap-2 text-sm">
                                <p class="text-gray-600 dark:text-gray-300">Due {{ $bill->due_date }}</p>
                                @if ($bill->utility_month)
                                    <p class="text-gray-600 dark:text-gray-300">Utilities for {{ $bill->utility_month }}</p>
                                @endif
                                <p x-cloak x-show="lift !== null" class="font-medium text-teal-800 dark:text-teal-200">
                                    Lift share <span data-lift-share x-text="money(liftShare({{ $loop->index }}))"></span>
                                </p>
                            </div>
                            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-6">
                                <label class="block text-sm">Rent
                                    <x-text-input type="number" name="rent[{{ $bill->id }}]" min="0" max="100000000" step="1" class="mt-1 block w-full" required :value="old('rent.'.$bill->id, $bill->rent)" x-model="invoices[{{ $loop->index }}].amounts.rent" />
                                </label>
                                @foreach (\App\Services\MonthlyBilling::CHARGES as $charge)
                                    <label class="block text-sm">{{ $charge === 'electricity' ? 'Grid electricity' : ucfirst($charge) }}
                                        @if ($charge === 'electricity')
                                        <x-text-input type="number" name="charges[{{ $bill->id }}][electricity]" min="0" max="100000000" step="1" class="mt-1 block w-full" :value="old('charges.'.$bill->id.'.electricity', $bill->electricity)" x-model="invoices[{{ $loop->parent->index }}].amounts.electricity" x-bind:required="!hasReading(invoices[{{ $loop->parent->index }}])" />
                                        @else
                                        <x-text-input type="number" name="charges[{{ $bill->id }}][{{ $charge }}]" min="0" max="100000000" step="1" class="mt-1 block w-full" required :value="old('charges.'.$bill->id.'.'.$charge, $bill->{$charge})" x-model="invoices[{{ $loop->parent->index }}].amounts.{{ $charge }}" />
                                        @endif
                                    </label>
                                @endforeach
                            </div>
                            <details class="mt-3 text-sm" @if (old('electricity_readings.'.$bill->id, $bill->electricity_reading)) open @endif>
                                <summary class="cursor-pointer font-medium text-teal-800 dark:text-teal-200">Calculate electricity from meter readings</summary>
                                <div class="mt-3 grid gap-3 sm:grid-cols-3">
                                    @foreach (['opening' => 'Opening kWh', 'closing' => 'Closing kWh', 'rate' => 'Rs. per kWh'] as $field => $label)
                                        <label class="block">{{ $label }}
                                            <x-text-input name="electricity_readings[{{ $bill->id }}][{{ $field }}]" type="number" inputmode="decimal"
                                                min="0" :max="$field === 'rate' ? 10000 : 10000000" :step="$field === 'rate' ? '0.01' : '0.001'"
                                                class="mt-1 block w-full" :value="old('electricity_readings.'.$bill->id.'.'.$field, $bill->electricity_reading[$field] ?? null)"
                                                x-model="invoices[{{ $loop->parent->index }}].readings.{{ $field }}" />
                                        </label>
                                    @endforeach
                                </div>
                                <p x-cloak x-show="hasReading(invoices[{{ $loop->index }}])" class="mt-2 text-xs"
                                    x-text="readingCharge(invoices[{{ $loop->index }}]) === null ? 'Check both readings and the rate.' : 'Electricity charge ' + money(readingCharge(invoices[{{ $loop->index }}])) + ' replaces the manual amount.'"></p>
                            </details>
                            <details class="mt-3 text-sm" @if (old('solar_readings.'.$bill->id, $bill->solar_reading)) open @endif>
                                <summary class="cursor-pointer font-medium text-teal-800 dark:text-teal-200">Add solar meter readings</summary>
                                <p class="mt-2 text-gray-600 dark:text-gray-300">Enter only solar kWh that are separate from billed grid usage.</p>
                                <div class="mt-3 grid gap-3 sm:grid-cols-3">
                                    @foreach (['opening' => 'Solar opening kWh', 'closing' => 'Solar closing kWh', 'rate' => 'Solar Rs. per kWh'] as $field => $label)
                                        <label class="block">{{ $label }}
                                            <x-text-input name="solar_readings[{{ $bill->id }}][{{ $field }}]" type="number" inputmode="decimal"
                                                min="0" :max="$field === 'rate' ? 10000 : 10000000" :step="$field === 'rate' ? '0.01' : '0.001'"
                                                class="mt-1 block w-full" :value="old('solar_readings.'.$bill->id.'.'.$field, $bill->solar_reading[$field] ?? null)"
                                                x-model="invoices[{{ $loop->parent->index }}].solarReadings.{{ $field }}" />
                                        </label>
                                    @endforeach
                                </div>
                                <p x-cloak x-show="hasReading(invoices[{{ $loop->index }}], 'solarReadings')" aria-live="polite" class="mt-2 text-xs"
                                    x-text="readingCharge(invoices[{{ $loop->index }}], 'solarReadings') === null ? 'Check both solar readings and the rate.' : 'Solar charge ' + money(readingCharge(invoices[{{ $loop->index }}], 'solarReadings'))"></p>
                            </details>
                            <div x-cloak class="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-gray-100 pt-2 text-sm dark:border-gray-700">
                                <span x-show="electricityChange(invoices[{{ $loop->index }}])" class="font-medium text-amber-800 dark:text-amber-200">
                                    Electricity <span x-text="electricityChange(invoices[{{ $loop->index }}])"></span>
                                </span>
                                <p class="ml-auto">
                                    <span x-text="missing(invoices[{{ $loop->index }}]) || lift === null ? 'Subtotal entered' : 'Invoice total'"></span>
                                    <strong class="ml-1 tabular-nums" data-invoice-total x-text="money(total(invoices[{{ $loop->index }}], {{ $loop->index }}))"></strong>
                                </p>
                            </div>
                        </fieldset>
                    @endforeach
                    <div class="flex flex-wrap gap-2">
                        <button x-ref="publishButton" type="submit" class="product-primary">Publish invoices</button>
                        <x-secondary-button type="submit" formnovalidate formaction="{{ route('landlord.billing.save', [$building, $cycle]) }}">Save draft</x-secondary-button>
                    </div>
                    </div>

                    <aside x-cloak class="h-fit rounded-xl border border-teal-200 bg-teal-50 p-4 dark:border-teal-900 dark:bg-teal-950 lg:sticky lg:top-20" aria-labelledby="billing-insights-heading">
                        <h3 id="billing-insights-heading" class="font-semibold text-teal-950 dark:text-teal-100">Billing insights</h3>
                        <p class="mt-3 text-sm text-teal-900 dark:text-teal-200" x-text="ready ? 'Ready for review' : 'Drafts need attention'"></p>
                        <p class="mt-1 text-2xl font-semibold tabular-nums text-teal-950 dark:text-teal-50" data-cycle-total x-text="money(cycleTotal)"></p>
                        <p class="text-xs text-teal-800 dark:text-teal-200" x-text="ready ? 'Total across all invoices' : 'Subtotal of amounts entered'"></p>
                        <ul class="mt-4 space-y-2 border-t border-teal-200 pt-3 text-sm dark:border-teal-800">
                            <li x-show="lift === null">Enter a lift total, or use 0 if there is no lift charge.</li>
                            <li x-show="incompleteCount" x-text="incompleteCount + (incompleteCount === 1 ? ' invoice has missing or invalid amounts.' : ' invoices have missing or invalid amounts.')"></li>
                            <li x-show="spikeCount" x-text="spikeCount + (spikeCount === 1 ? ' electricity charge is' : ' electricity charges are') + ' substantially higher than last month.'"></li>
                            <li x-show="ready && !spikeCount">All amounts entered. You can review and publish.</li>
                        </ul>
                        @if ($previousElectricity->isEmpty())
                            <p class="mt-3 text-xs text-teal-800 dark:text-teal-200">Electricity comparisons appear when the previous month has published invoices.</p>
                        @endif
                    </aside>

                    <dialog x-ref="review" class="w-[calc(100%-2rem)] max-w-md rounded-xl p-5 text-gray-900 backdrop:bg-slate-950/60 dark:bg-gray-800 dark:text-gray-100" aria-labelledby="publish-review-title">
                        <h3 id="publish-review-title" class="text-lg font-semibold">Review and publish</h3>
                        <p class="mt-2 text-sm">Publish {{ $bills->count() }} invoices totaling <strong x-text="money(cycleTotal)"></strong> for {{ $cycle->month }}?</p>
                        <ul class="mt-3 grid max-h-48 gap-2 overflow-y-auto border-y border-gray-200 py-3 text-sm dark:border-gray-700">
                            @foreach ($bills as $bill)
                                <li class="flex justify-between gap-3">
                                    <span>{{ $bill->tenant->name }} · {{ $bill->lease->location() }}</span>
                                    <strong class="shrink-0 tabular-nums" x-text="money(total(invoices[{{ $loop->index }}], {{ $loop->index }}))"></strong>
                                </li>
                            @endforeach
                        </ul>
                        <p x-show="spikeCount" class="mt-2 text-sm text-amber-800 dark:text-amber-200">Review the highlighted electricity charges before publishing.</p>
                        <div class="mt-5 flex flex-wrap justify-end gap-2">
                            <x-secondary-button type="button" @click="$refs.review.close()">Keep editing</x-secondary-button>
                            <button type="button" @click="publish()" class="product-primary">Confirm publish</button>
                        </div>
                    </dialog>
                </form>
            @elseif ($cycle?->published_at)
                @php
                    $today = now(config('app.billing_timezone'))->toDateString();
                    $statusByInvoice = $bills->mapWithKeys(fn ($bill) => [
                        $bill->id => $bill->disputes->whereNull('resolved_at')->isNotEmpty()
                            ? 'disputed' : ($bill->status === 'unpaid' && $bill->due_date < $today ? 'overdue' : $bill->status),
                    ]);
                    $statusCounts = $statusByInvoice->countBy();
                @endphp
                <div x-data="{ filter: 'all', counts: {{ \Illuminate\Support\Js::from($statusCounts->all()) }} }" class="space-y-4">
                <div class="flex flex-wrap items-baseline justify-between gap-3">
                    <p class="text-sm">Lift electricity: Rs. {{ number_format($cycle->lift_total) }} across {{ $bills->count() }} invoices.</p>
                    <p class="text-sm font-semibold tabular-nums">Outstanding Rs. {{ number_format($bills->sum(fn ($bill) => $bill->balance())) }}</p>
                </div>
                <div x-cloak role="group" aria-label="Filter published invoices" class="flex flex-wrap gap-2">
                    @foreach (['all' => 'All', 'pending' => 'Proof to review', 'disputed' => 'Disputed', 'overdue' => 'Overdue', 'paid' => 'Paid'] as $key => $label)
                        <button type="button" @click="filter = '{{ $key }}'" :aria-pressed="filter === '{{ $key }}'"
                                class="rounded-lg border border-gray-200 px-3 py-1.5 text-sm hover:border-teal-500 aria-pressed:border-teal-500 aria-pressed:bg-teal-50 aria-pressed:text-teal-950 dark:border-gray-700 dark:aria-pressed:bg-teal-950 dark:aria-pressed:text-teal-100">
                            {{ $label }} <span class="ml-1 tabular-nums">{{ $key === 'all' ? $bills->count() : $statusCounts->get($key, 0) }}</span>
                        </button>
                    @endforeach
                </div>
                <div class="space-y-4">
                    <p x-cloak x-show="filter !== 'all' && !counts[filter]" class="rounded-lg bg-gray-50 p-4 text-sm dark:bg-gray-900">There are no invoices in this view.</p>
                    @foreach ($bills as $bill)
                        <article x-show="filter === 'all' || filter === '{{ $statusByInvoice[$bill->id] }}'" class="rounded-lg border border-gray-300 p-4 dark:border-gray-600">
                            <h3 class="font-semibold">{{ $bill->tenant->name }} · {{ $bill->lease->location() }}</h3>
                            @if ($bill->solar_reading)
                                <p class="mt-1 text-sm">Solar electricity {{ 'Rs. '.number_format($bill->solar_electricity) }}</p>
                            @endif
                            <p class="mt-1 text-sm">Invoice #{{ $bill->id }} · {{ $bill->status === 'pending' ? 'Proof to review' : ucfirst($statusByInvoice[$bill->id]) }} · Due {{ $bill->due_date }}</p>
                            <p class="mt-1 text-sm">Total Rs. {{ number_format($bill->effectiveTotal()) }} · Lift share Rs. {{ number_format($bill->lift_electricity) }} · Balance Rs. {{ number_format($bill->balance()) }}</p>
                            @foreach ($bill->adjustments as $entry)
                                <p class="mt-2 text-sm">{{ $entry->amount < 0 ? 'Credit' : 'Additional charge' }} Rs. {{ number_format(abs($entry->amount)) }} · {{ $entry->reference }} · {{ $entry->reason }}</p>
                            @endforeach
                            @foreach ($bill->disputes as $dispute)
                                <div class="mt-2 rounded-lg border border-amber-200 p-3 text-sm">
                                    <p class="font-semibold">{{ $dispute->resolved_at ? 'Dispute resolved' : 'Dispute awaiting review' }}</p>
                                    <p>{{ $dispute->reason }}</p>
                                    @if ($dispute->resolved_at)
                                        <p>{{ $dispute->resolution }}</p>
                                    @else
                                        <form class="mt-2 flex flex-wrap items-end gap-2" method="POST" action="{{ route('landlord.billing.disputes.resolve', [$building, $bill, $dispute]) }}">
                                            @csrf
                                            @method('PATCH')
                                            <label>Resolution
                                                <x-text-input name="reason" minlength="5" maxlength="1000" required class="mt-1 block" />
                                            </label>
                                            <x-secondary-button type="submit">Resolve dispute</x-secondary-button>
                                        </form>
                                    @endif
                                </div>
                            @endforeach
                            @if ($bill->notices->isNotEmpty())
                                <details class="mt-2 text-sm">
                                    <summary class="cursor-pointer">Overdue notice history</summary>
                                    @foreach ($bill->notices as $notice)
                                        <p class="mt-1">{{ ucfirst($notice->outcome) }} · {{ $notice->created_at->toDateTimeString() }}</p>
                                    @endforeach
                                </details>
                            @endif
                            <details class="mt-2 text-sm">
                                <summary class="cursor-pointer">Adjust invoice</summary>
                                <form method="POST" action="{{ route('landlord.billing.adjust', [$building, $bill]) }}" class="mt-2 flex flex-wrap items-end gap-2">
                                    @csrf
                                    <label class="block">Amount (negative for credit)
                                        <x-text-input name="amount" type="number" step="1" class="mt-1 block" required />
                                    </label>
                                    <label class="block">Adjustment reference
                                        <x-text-input name="reference" maxlength="255" class="mt-1 block" required />
                                    </label>
                                    <label class="block">Reason
                                        <x-text-input name="reason" minlength="5" maxlength="1000" class="mt-1 block" required />
                                    </label>
                                    <x-secondary-button type="submit">Apply adjustment</x-secondary-button>
                                </form>
                            </details>
                            @if ($bill->payment_proof)
                                <a class="mt-2 block text-sm underline" href="{{ route('landlord.billing.proof', [$building, $bill]) }}">Download pending payment proof</a>
                                <details class="mt-2 text-sm">
                                    <summary class="cursor-pointer">Reject this proof</summary>
                                    <form method="POST" action="{{ route('landlord.billing.proof.reject', [$building, $bill]) }}" class="mt-2 flex flex-wrap items-end gap-2">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="proof_version" value="{{ $bill->proofVersion() }}">
                                        <label class="block">Reason for the tenant
                                            <x-text-input name="reason" class="mt-1 block" minlength="5" maxlength="1000" required />
                                        </label>
                                        <x-secondary-button type="submit">Reject proof</x-secondary-button>
                                    </form>
                                </details>
                            @endif
                            @foreach ($bill->proofRejections as $rejection)
                                <p class="mt-2 text-sm">Proof rejected {{ $rejection->created_at->toDateString() }} · {{ $rejection->reason }}</p>
                            @endforeach
                            @if ($bill->payments->isNotEmpty())
                                <ul class="mt-2 space-y-1 text-sm">
                                    @foreach ($bill->payments as $payment)
                                        <li>
                                            Rs. {{ number_format($payment->amount) }} · {{ $payment->reference }} · {{ $payment->created_at->toDateString() }}
                                            @if ($payment->proof_path)
                                                <a class="underline" href="{{ route('landlord.billing.proof', [$building, $bill, $payment]) }}">Proof</a>
                                            @endif
                                            @if ($payment->reversed_at)
                                                <span class="font-semibold">Reversed · {{ $payment->reversal_reason }}</span>
                                            @else
                                                <details class="mt-1">
                                                    <summary class="cursor-pointer">Reverse payment</summary>
                                                    <form method="POST" action="{{ route('landlord.billing.payment.reverse', [$building, $bill, $payment]) }}" class="mt-2 flex flex-wrap items-end gap-2">
                                                        @csrf
                                                        @method('PATCH')
                                                        <label class="block">Correction reason
                                                            <x-text-input name="reason" class="mt-1 block" minlength="5" maxlength="1000" required />
                                                        </label>
                                                        <x-secondary-button type="submit">Reverse payment</x-secondary-button>
                                                    </form>
                                                </details>
                                            @endif
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                            @if ($bill->balance() > 0)
                                <form method="POST" action="{{ route('landlord.billing.payment', [$building, $bill]) }}" class="mt-3 flex flex-wrap items-end gap-3">
                                    @csrf
                                    <input type="hidden" name="proof_version" value="{{ $bill->proofVersion() }}">
                                    <label class="block text-sm">Verified amount (Rs.)
                                        <x-text-input type="number" name="amount" min="1" max="{{ $bill->balance() }}" step="1" class="mt-1 block" required />
                                    </label>
                                    <label class="block text-sm">Transfer or receipt reference
                                        <x-text-input name="reference" maxlength="255" class="mt-1 block" required />
                                    </label>
                                    <x-primary-button>Record payment</x-primary-button>
                                </form>
                            @endif
                        </article>
                    @endforeach
                </div>
                </div>
            @elseif ($cycle)
                <p class="mt-4 text-sm">No draft invoices for this month. Check the lease dates and prepare drafts again when ready.</p>
            @endif
        </section>

        <section id="leases" class="scroll-mt-6 product-panel p-5 sm:p-6">
            <h2 class="text-lg font-semibold">Leases</h2>
            @if ($building->workspace_id)
                <details class="my-4 rounded-lg border border-gray-300 p-3 dark:border-gray-600" @if (session('invite_url')) open @endif>
                    <summary class="cursor-pointer font-semibold">Invite a tenant</summary>
                    @if (session('invite_url'))
                        <label class="mt-3 block text-sm">Share this private link. It expires in three days.
                            <x-text-input type="text" readonly onclick="this.select()" class="mt-1 block w-full" :value="session('invite_url')" />
                        </label>
                    @endif
                    <form method="POST" action="{{ route('landlord.billing.invites.store', $building) }}" class="mt-3 flex flex-wrap items-end gap-2">
                        @csrf
                        <label class="block text-sm">Tenant email
                            <x-text-input name="email" type="email" class="mt-1 block" required />
                        </label>
                        <x-primary-button>Issue tenant link</x-primary-button>
                    </form>
                    @foreach ($tenantInvites as $invite)
                        <div class="mt-2 flex flex-wrap items-center justify-between gap-2 text-sm">
                            <span>{{ $invite->email }} · {{ $invite->used_at ? 'Accepted' : ($invite->revoked_at ? 'Revoked' : ($invite->available() ? 'Pending' : 'Expired')) }}</span>
                            @if ($invite->available())
                                <form method="POST" action="{{ route('landlord.billing.invites.revoke', [$building, $invite]) }}">
                                    @csrf
                                    @method('PATCH')
                                    <x-secondary-button type="submit">Revoke</x-secondary-button>
                                </form>
                            @endif
                        </div>
                    @endforeach
                </details>
            @endif
            <details class="my-4 rounded-lg border border-gray-300 p-3 dark:border-gray-600">
                <summary class="cursor-pointer font-semibold">Manage units</summary>
                <div class="mt-3 grid gap-4 sm:grid-cols-2">
                    @forelse ($propertyFloors as $floor)
                        <div class="rounded-lg border border-gray-200 p-3 dark:border-gray-700">
                            <h3 class="font-semibold">{{ $floor->floor_number }}</h3>
                            @foreach ($floor->units as $unit)
                                <form method="POST" action="{{ route('landlord.billing.units.update', [$building, $floor, $unit]) }}" class="mt-2 flex flex-wrap items-end gap-2">
                                    @csrf
                                    @method('PATCH')
                                    <label class="block text-sm">Unit name
                                        <x-text-input name="name" :value="$unit->name" class="mt-1 block" maxlength="255" required />
                                    </label>
                                    <x-secondary-button type="submit">Rename</x-secondary-button>
                                </form>
                            @endforeach
                            <form method="POST" action="{{ route('landlord.billing.units.store', [$building, $floor]) }}" class="mt-2 flex flex-wrap items-end gap-2">
                                @csrf
                                <label class="block text-sm">New unit name
                                    <x-text-input name="name" class="mt-1 block" maxlength="255" required />
                                </label>
                                <x-secondary-button type="submit">Add unit</x-secondary-button>
                            </form>
                        </div>
                    @empty
                        <p class="text-sm">Configure floors from the landlord dashboard first.</p>
                    @endforelse
                </div>
            </details>
            <details class="my-4 rounded-lg border border-gray-300 p-3 dark:border-gray-600">
                <summary class="cursor-pointer font-semibold">Add a tenant account</summary>
                <form method="POST" action="{{ route('landlord.billing.tenant', $building) }}" class="mt-3 grid grid-cols-2 items-end gap-3 sm:grid-cols-3">
                    @csrf
                    <label class="block text-sm">Name
                        <x-text-input name="name" maxlength="255" class="mt-1 block w-full" autocomplete="off" required :value="old('name')" />
                    </label>
                    <label class="block text-sm">Email
                        <x-text-input name="email" type="email" class="mt-1 block w-full" autocomplete="off" required :value="old('email')" />
                    </label>
                    <label class="block text-sm">Phone (optional)
                        <x-text-input name="phone" type="tel" maxlength="20" class="mt-1 block w-full" :value="old('phone')" />
                    </label>
                    <label class="block text-sm">Initial password
                        <x-text-input name="password" type="password" autocomplete="new-password" class="mt-1 block w-full" required />
                    </label>
                    <label class="block text-sm">Confirm password
                        <x-text-input name="password_confirmation" type="password" autocomplete="new-password" class="mt-1 block w-full" required />
                    </label>
                    <x-primary-button class="justify-center">Create tenant account</x-primary-button>
                </form>
            </details>
            @if ($tenants->isEmpty() || $floors->isEmpty())
                <p class="mt-2 text-sm">A lease needs a tenant account and a floor. Configure floors from the landlord dashboard.</p>
            @else
                <form method="POST" action="{{ route('landlord.billing.lease', $building) }}" class="mt-3 grid grid-cols-2 items-end gap-3 sm:grid-cols-3 lg:grid-cols-4">
                    @csrf
                    <label class="block text-sm">Tenant
                        <select name="tenant_id" class="mt-1 block w-full rounded-md dark:bg-gray-900" required>
                            @foreach ($tenants as $tenant)
                                <option value="{{ $tenant->id }}" @selected(old('tenant_id') == $tenant->id)>{{ $tenant->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="block text-sm">Floor
                        <select name="floor" class="mt-1 block w-full rounded-md dark:bg-gray-900" required>
                            @foreach ($floors as $floor)
                                <option @selected(old('floor') === $floor)>{{ $floor }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="block text-sm">Unit (blank for whole floor)
                        <x-text-input name="unit" maxlength="255" class="mt-1 block w-full" :value="old('unit')" />
                    </label>
                    <label class="block text-sm">Monthly rent (Rs.)
                        <x-text-input name="rent" type="number" min="0" max="100000000" step="1" class="mt-1 block w-full" required :value="is_scalar(old('rent')) ? old('rent') : ''" />
                    </label>
                    <label class="block text-sm">Start date
                        <x-text-input name="starts_on" type="date" class="mt-1 block w-full" required :value="old('starts_on')" />
                    </label>
                    <label class="block text-sm">End date (optional)
                        <x-text-input name="ends_on" type="date" class="mt-1 block w-full" :value="old('ends_on')" />
                    </label>
                    <label class="block text-sm">Due day (1–31)
                        <x-text-input name="due_day" type="number" min="1" max="31" class="mt-1 block w-full" required :value="old('due_day', 10)" />
                    </label>
                    <x-primary-button class="justify-center">Create lease</x-primary-button>
                </form>
            @endif
            @foreach ($leases as $lease)
                <div class="mt-4 flex flex-wrap items-end justify-between gap-3 border-t border-gray-200 pt-3 dark:border-gray-700">
                    <div>
                        <p class="font-semibold">{{ $lease->tenant->name }} · {{ $lease->location() }}</p>
                        <p class="text-sm">{{ $lease->starts_on }} to {{ $lease->ends_on ?? 'open' }} · Rs. {{ number_format($lease->rent) }} per month · Due day {{ $lease->due_day }}</p>
                    </div>
                    @if (! $lease->ends_on || $lease->ends_on > now(config('app.billing_timezone'))->toDateString())
                        <form method="POST" action="{{ route('landlord.billing.end', [$building, $lease]) }}" class="flex flex-wrap items-end gap-2">
                            @csrf
                            @method('PATCH')
                            <label class="block text-sm">Last day of tenancy
                                <x-text-input name="ends_on" type="date" class="mt-1 block" required />
                            </label>
                            <x-secondary-button type="submit">Save end date</x-secondary-button>
                        </form>
                    @endif
                </div>
            @endforeach
        </section>
    </div>
</x-app-layout>
