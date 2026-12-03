<x-app-layout>
    <div class="tenant-dashboard px-4 py-8 sm:px-6 sm:py-12">
        <div class="max-w-7xl mx-auto lg:px-2">
            
            @if(session('success'))
                <div class="mb-6 bg-green-50 dark:bg-green-900/30 border-l-4 border-green-500 text-green-700 dark:text-green-300 px-4 py-3 rounded shadow-sm flex items-center">
                    <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                    <span class="font-medium">{{ session('success') }}</span>
                </div>
            @endif
            @if ($errors->any())
                <div role="alert" class="mb-6 rounded-lg bg-red-100 p-3 text-red-900">{{ $errors->first() }}</div>
            @endif

            <header class="mb-7 sm:mb-9">
                <h1 class="product-title">Tenant Portal</h1>
                <p class="product-muted mt-2 text-sm">Welcome home, {{ $user->name }}.</p>
            </header>

            <div class="grid items-start gap-5 lg:grid-cols-[minmax(15rem,1fr)_minmax(0,2fr)]">
                <aside class="grid gap-4" aria-label="Tenancy overview">
                    <section class="product-overview" aria-labelledby="current-residence">
                        <h2 id="current-residence" class="product-muted text-sm font-semibold">Current residence</h2>
                        <p class="mt-2 text-xl font-semibold tracking-tight break-words">{{ $lease?->building->name ?? ($leases->isEmpty() ? $legacyBuilding?->name : null) ?? 'No current lease' }}</p>
                        @if ($lease || ($leases->isEmpty() && $legacyBuilding))
                            <dl class="mt-4 grid grid-cols-2 gap-3 border-t border-solid border-[var(--brand-line)] pt-4 text-sm">
                                <div><dt class="product-muted">Floor</dt><dd class="mt-1 break-words font-semibold">{{ $lease?->floor ?? $user->floor_number ?? 'Unassigned' }}</dd></div>
                                <div><dt class="product-muted">Unit</dt><dd class="mt-1 break-words font-semibold">{{ $lease ? ($lease->unitRecord?->name ?? $lease->unit ?? 'Whole floor') : ($user->room_number ?? 'Unassigned') }}</dd></div>
                            </dl>
                        @endif
                        @if ($lease)
                            <p class="product-muted mt-4 text-sm">Rs. {{ number_format($lease->rent) }} per month · Due day {{ $lease->due_day }}</p>
                        @endif
                    </section>

                    <section class="product-panel p-5" aria-labelledby="tenant-balance">
                        <h2 id="tenant-balance" class="product-muted text-sm font-semibold">Total outstanding</h2>
                        @forelse ($balances as $currency => $balance)
                            <p class="mt-2 text-2xl font-semibold tabular-nums tracking-tight">{{ $currency }} {{ number_format($balance) }}</p>
                        @empty
                            <p class="mt-2 text-2xl font-semibold">0</p>
                        @endforelse
                    </section>
                </aside>

                <div class="product-panel min-w-0 overflow-hidden">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-[var(--brand-line)] px-5 py-4 sm:px-6">
                        <h2 class="text-xl font-semibold tracking-tight">Rent Invoices</h2>
                        <span class="product-muted text-sm font-semibold tabular-nums">{{ $bills->count() }} {{ Str::plural('invoice', $bills->count()) }}</span>
                    </div>

                    @if($bills->isEmpty())
                        <div class="px-5 py-12 text-center">
                            <div class="inline-flex items-center justify-center w-16 h-16 rounded-full bg-gray-50 dark:bg-gray-700 mb-4">
                                <svg class="w-8 h-8 text-gray-300 dark:text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                            </div>
                            <h3 class="text-gray-900 dark:text-white font-bold">No Invoices Found</h3>
                            <p class="text-gray-500 dark:text-gray-400 text-sm mt-1">Published invoices will appear here.</p>
                        </div>
                    @else
                        <div class="overflow-x-auto">
                            <table class="tenant-invoices w-full text-left" role="table" aria-label="Rent invoices">
                                <thead role="rowgroup" class="bg-gray-50 dark:bg-gray-900 text-xs uppercase text-gray-500 dark:text-gray-400 font-bold border-b border-gray-100 dark:border-gray-700">
                                    <tr role="row">
                                        <th scope="col" role="columnheader" class="px-6 py-4">Month</th>
                                        <th scope="col" role="columnheader" class="px-6 py-4">Due Date</th>
                                        <th scope="col" role="columnheader" class="px-6 py-4">Total Amount</th>
                                        <th scope="col" role="columnheader" class="px-6 py-4">Status</th>
                                        <th scope="col" role="columnheader" class="px-6 py-4 text-right">Action</th>
                                    </tr>
                                </thead>
                                <tbody role="rowgroup" class="divide-y divide-gray-100 dark:divide-gray-700 text-sm">
                                    @foreach($bills as $bill)
                                    @php 
                                        $sym = '$'; if($bill->currency == 'PKR') $sym = '₨ '; if($bill->currency == 'EUR') $sym = '€'; if($bill->currency == 'GBP') $sym = '£'; 
                                    @endphp
                                    <tr role="row" x-data="{ showDetails: false, showUpload: false }">
                                        <td role="cell" class="px-6 py-4 font-bold text-gray-900 dark:text-white"><span class="invoice-mobile-label" aria-hidden="true">Month</span>{{ $bill->month }}</td>
                                        <td role="cell" class="px-6 py-4 text-gray-500 dark:text-gray-400 font-medium"><span class="invoice-mobile-label" aria-hidden="true">Due date</span>{{ $bill->due_date ?? 'N/A' }}</td>
                                        <td role="cell" class="px-6 py-4 font-black text-gray-800 dark:text-gray-200">
                                            <span class="invoice-mobile-label" aria-hidden="true">Total amount</span>{{ $sym }}{{ number_format($bill->effectiveTotal()) }}
                                            @if ($bill->billing_cycle_id)
                                                <p class="text-xs font-normal">Balance {{ $sym }}{{ number_format($bill->balance()) }}</p>
                                            @endif
                                        </td>
                                        <td role="cell" class="px-6 py-4">
                                            <span class="invoice-mobile-label" aria-hidden="true">Status</span>
                                            @if($bill->disputes->whereNull('resolved_at')->isNotEmpty())
                                                <span class="text-sm font-semibold text-amber-800 dark:text-amber-200">Disputed</span>
                                            @elseif($bill->status == 'paid')
                                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-400 border border-green-200 dark:border-green-800">
                                                    <span class="w-1.5 h-1.5 bg-green-500 rounded-full mr-1.5"></span> Paid
                                                </span>
                                            @elseif($bill->status == 'pending')
                                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold bg-blue-100 text-blue-800 dark:bg-blue-900/30 dark:text-blue-400 border border-blue-200 dark:border-blue-800">
                                                    <span class="w-1.5 h-1.5 bg-blue-500 rounded-full mr-1.5 animate-pulse"></span> Verifying
                                                </span>
                                            @else
                                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold bg-yellow-100 text-yellow-800 dark:bg-yellow-900/30 dark:text-yellow-400 border border-yellow-200 dark:border-yellow-800">
                                                    <span class="w-1.5 h-1.5 bg-yellow-500 rounded-full mr-1.5"></span>
                                                    {{ $bill->due_date && $bill->due_date < now(config('app.billing_timezone'))->toDateString() ? 'Overdue' : 'Unpaid' }}
                                                </span>
                                            @endif
                                        </td>
                                        
                                        <td role="cell" class="px-6 py-4 invoice-actions text-left sm:text-right flex flex-wrap items-center justify-end gap-2">
                                            <button type="button" @click="showDetails = true; $nextTick(() => $refs.invoiceClose.focus())" x-ref="invoiceView" class="product-secondary">
                                                View
                                            </button>

                                            <a href="{{ route('tenant.invoice.download', $bill->id) }}" class="product-secondary" title="Download PDF">
                                                PDF
                                            </a>

                                            @if($bill->balance() > 0)
                                                <button @click="showUpload = true" class="product-primary whitespace-nowrap">
                                                    {{ $bill->status === 'pending' ? 'Replace proof' : 'Upload payment proof' }}
                                                </button>
                                            @endif

                                            <div x-show="showDetails" @keydown.escape.stop="showDetails = false; $refs.invoiceView.focus()" style="display: none;" class="fixed inset-0 z-50 overflow-y-auto" aria-labelledby="invoice-title-{{ $bill->id }}" role="dialog" aria-modal="true">
                                                <div class="flex items-end justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
                                                    <div class="fixed inset-0 bg-gray-900 bg-opacity-75 transition-opacity backdrop-blur-sm" @click="showDetails = false"></div>
                                                    <span class="hidden sm:inline-block sm:align-middle sm:h-screen" aria-hidden="true">&#8203;</span>
                                                    <div class="inline-block align-bottom bg-white dark:bg-gray-800 rounded-xl text-left overflow-hidden shadow-2xl transform transition-all sm:my-8 sm:align-middle sm:max-w-md sm:w-full border border-gray-200 dark:border-gray-700">
                                                        <div class="bg-white dark:bg-gray-800 p-6">
                                                            <div class="flex justify-between items-center mb-6">
                                                                <h3 id="invoice-title-{{ $bill->id }}" class="text-lg font-bold text-gray-900 dark:text-white flex items-center gap-2">
                                                                    <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                                                                    Invoice Breakdown
                                                                </h3>
                                                                <button type="button" x-ref="invoiceClose" aria-label="Close invoice breakdown" @click="showDetails = false; $refs.invoiceView.focus()" class="text-gray-400 hover:text-gray-600 dark:hover:text-white bg-gray-100 dark:bg-gray-700 rounded-full p-1 transition">&times;</button>
                                                            </div>
                                                            
                                                            <div class="space-y-3">
                                                                <div class="flex justify-between text-sm py-2 border-b border-gray-100 dark:border-gray-700">
                                                                    <span class="text-gray-500 dark:text-gray-400">Base Rent</span>
                                                                    <span class="font-bold text-gray-900 dark:text-white">{{ $sym }}{{ number_format($bill->rent) }}</span>
                                                                </div>
                                                                <div class="flex justify-between text-sm py-2 border-b border-gray-100 dark:border-gray-700">
                                                                    <span class="text-gray-500 dark:text-gray-400">Maintenance</span>
                                                                    <span class="font-bold text-gray-900 dark:text-white">{{ $sym }}{{ number_format($bill->maintenance) }}</span>
                                                                </div>
                                                                @if ($bill->billing_cycle_id)
                                                                    <p class="text-sm text-gray-600 dark:text-gray-300">Billed to {{ $bill->lease->building->name }} · {{ $bill->lease->location() }}</p>
                                                                    @if ($bill->utility_month)
                                                                        <p class="text-sm text-gray-600 dark:text-gray-300">Rent period {{ $bill->month }} · Utility period {{ $bill->utility_month }}</p>
                                                                    @endif
                                                                    <p class="text-sm text-gray-600 dark:text-gray-300">Lift electricity: {{ $sym }}{{ number_format($bill->lift_electricity) }}</p>
                                                                    <p class="text-sm text-gray-600 dark:text-gray-300">Balance: {{ $sym }}{{ number_format($bill->balance()) }}</p>
                                                                    @foreach ($bill->payments as $payment)
                                                                        <p class="text-sm text-gray-600 dark:text-gray-300">{{ $payment->reversed_at ? 'Reversed payment' : 'Payment' }} {{ $sym }}{{ number_format($payment->amount) }} · {{ $payment->reference }} · {{ $payment->created_at->toDateString() }}</p>
                                                                    @endforeach
                                                                    @foreach ($bill->proofRejections as $rejection)
                                                                        <p class="text-sm text-amber-800 dark:text-amber-200">Proof rejected · {{ $rejection->reason }}</p>
                                                                    @endforeach
                                                                    @foreach ($bill->adjustments as $entry)
                                                                        <p class="text-sm text-gray-600 dark:text-gray-300">{{ $entry->amount < 0 ? 'Credit' : 'Additional charge' }} {{ $sym }}{{ number_format(abs($entry->amount)) }} · {{ $entry->reason }}</p>
                                                                    @endforeach
                                                                    @foreach ($bill->disputes as $dispute)
                                                                        <p class="text-sm">Dispute · {{ $dispute->reason }} · {{ $dispute->resolved_at ? $dispute->resolution : 'Awaiting review' }}</p>
                                                                    @endforeach
                                                                    @if ($bill->disputes->whereNull('resolved_at')->isEmpty())
                                                                        <form method="POST" action="{{ route('tenant.disputes.store', $bill) }}" class="mt-2 space-y-2">
                                                                            @csrf
                                                                            <label class="block text-left text-sm">Dispute this invoice
                                                                                <x-text-input name="reason" minlength="5" maxlength="1000" required class="mt-1 block w-full" />
                                                                            </label>
                                                                            <x-secondary-button type="submit">Send dispute</x-secondary-button>
                                                                        </form>
                                                                    @endif
                                                                @endif
                                                                @if($bill->arrears > 0)
                                                                <div class="flex justify-between text-sm py-2 border-b border-red-100 dark:border-red-900/30 bg-red-50 dark:bg-red-900/20 px-2 rounded">
                                                                    <span class="text-red-500 dark:text-red-400 font-bold">Arrears (Debt)</span>
                                                                    <span class="font-bold text-red-600 dark:text-red-400">{{ $sym }}{{ number_format($bill->arrears) }}</span>
                                                                </div>
                                                                @endif

                                                                <div class="bg-gray-50 dark:bg-gray-700/50 p-3 rounded-lg mt-3">
                                                                    <h4 class="text-xs font-bold text-gray-400 uppercase mb-2">Utilities</h4>
                                                                    @if ($bill->electricity_reading || $bill->solar_reading)
                                                                        <details class="mb-3 text-sm text-gray-700 dark:text-gray-200">
                                                                            <summary class="cursor-pointer font-semibold">How electricity was calculated</summary>
                                                                            <ul class="mt-2 grid gap-2">
                                                                                @if ($bill->electricity_reading)
                                                                                    <li>Grid: <x-invoice-meter-detail :reading="$bill->electricity_reading" /></li>
                                                                                @endif
                                                                                @if ($bill->solar_reading)
                                                                                    <li>Solar: <x-invoice-meter-detail :reading="$bill->solar_reading" /></li>
                                                                                @endif
                                                                            </ul>
                                                                        </details>
                                                                    @endif
                                                                    @if ($bill->solar_reading)
                                                                        <div class="mb-2 flex justify-between gap-3 text-sm">
                                                                            <span>Solar electricity</span>
                                                                            <strong>{{ $sym }}{{ number_format($bill->solar_electricity) }}</strong>
                                                                        </div>
                                                                    @endif
                                                                    
                                                                    @if($bill->electricity)
                                                                    <div class="flex justify-between items-center text-sm mb-2">
                                                                        <div class="flex items-center text-gray-700 dark:text-gray-300"><span class="w-2 h-2 bg-yellow-400 rounded-full mr-2"></span>Electricity</div>
                                                                        <div class="flex items-center gap-2">
                                                                            <span class="font-bold text-gray-900 dark:text-white">{{ $sym }}{{ $bill->electricity }}</span>
                                                                            @if($bill->electricity_proof)
                                                                                <a href="{{ route('tenant.proof.download', [$bill->id, 'electricity_proof']) }}" target="_blank" class="flex items-center px-2 py-0.5 bg-yellow-100 text-yellow-700 rounded text-[10px] font-bold hover:bg-yellow-200 transition">
                                                                                    <svg class="w-3 h-3 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"></path></svg>
                                                                                    View
                                                                                </a>
                                                                            @endif
                                                                        </div>
                                                                    </div>
                                                                    @endif

                                                                    @if($bill->water)
                                                                    <div class="flex justify-between items-center text-sm mb-2">
                                                                        <div class="flex items-center text-gray-700 dark:text-gray-300"><span class="w-2 h-2 bg-blue-400 rounded-full mr-2"></span>Water</div>
                                                                        <div class="flex items-center gap-2">
                                                                            <span class="font-bold text-gray-900 dark:text-white">{{ $sym }}{{ $bill->water }}</span>
                                                                            @if($bill->water_proof)
                                                                                <a href="{{ route('tenant.proof.download', [$bill->id, 'water_proof']) }}" target="_blank" class="flex items-center px-2 py-0.5 bg-blue-100 text-blue-700 rounded text-[10px] font-bold hover:bg-blue-200 transition">
                                                                                    <svg class="w-3 h-3 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"></path></svg>
                                                                                    View
                                                                                </a>
                                                                            @endif
                                                                        </div>
                                                                    </div>
                                                                    @endif

                                                                    @if($bill->gas)
                                                                    <div class="flex justify-between items-center text-sm mb-2">
                                                                        <div class="flex items-center text-gray-700 dark:text-gray-300"><span class="w-2 h-2 bg-red-400 rounded-full mr-2"></span>Gas</div>
                                                                        <div class="flex items-center gap-2">
                                                                            <span class="font-bold text-gray-900 dark:text-white">{{ $sym }}{{ $bill->gas }}</span>
                                                                            @if($bill->gas_proof)
                                                                                <a href="{{ route('tenant.proof.download', [$bill->id, 'gas_proof']) }}" target="_blank" class="flex items-center px-2 py-0.5 bg-red-100 text-red-700 rounded text-[10px] font-bold hover:bg-red-200 transition">
                                                                                    <svg class="w-3 h-3 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"></path></svg>
                                                                                    View
                                                                                </a>
                                                                            @endif
                                                                        </div>
                                                                    </div>
                                                                    @endif

                                                                    @if($bill->internet)
                                                                    <div class="flex justify-between items-center text-sm">
                                                                        <div class="flex items-center text-gray-700 dark:text-gray-300"><span class="w-2 h-2 bg-emerald-400 rounded-full mr-2"></span>Internet</div>
                                                                        <div class="flex items-center gap-2">
                                                                            <span class="font-bold text-gray-900 dark:text-white">{{ $sym }}{{ $bill->internet }}</span>
                                                                            @if($bill->internet_proof)
                                                                                <a href="{{ route('tenant.proof.download', [$bill->id, 'internet_proof']) }}" target="_blank" class="flex items-center px-2 py-0.5 bg-emerald-100 text-emerald-700 rounded text-[10px] font-bold hover:bg-emerald-200 transition">
                                                                                    <svg class="w-3 h-3 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"></path></svg>
                                                                                    View
                                                                                </a>
                                                                            @endif
                                                                        </div>
                                                                    </div>
                                                                    @endif
                                                                </div>

                                                                @if($bill->notes)
                                                                    <div class="mt-3 p-3 bg-yellow-50 dark:bg-yellow-900/20 border border-yellow-100 dark:border-yellow-900 rounded text-xs text-yellow-800 dark:text-yellow-400 italic">
                                                                        <strong>Note:</strong> {{ $bill->notes }}
                                                                    </div>
                                                                @endif

                                                                <div class="flex justify-between text-lg font-black pt-4 border-t border-gray-200 dark:border-gray-600 mt-2 text-gray-900 dark:text-white">
                                                                    <span>Invoice total after adjustments</span>
                                                                    <span>{{ $sym }}{{ number_format($bill->effectiveTotal()) }}</span>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>

                                            <div x-show="showUpload" style="display: none;" class="fixed inset-0 z-50 overflow-y-auto" aria-labelledby="upload-title-{{ $bill->id }}" role="dialog" aria-modal="true">
                                                <div class="flex items-end justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
                                                    <div class="fixed inset-0 bg-gray-900 bg-opacity-75 transition-opacity backdrop-blur-sm" @click="showUpload = false"></div>
                                                    <span class="hidden sm:inline-block sm:align-middle sm:h-screen" aria-hidden="true">&#8203;</span>
                                                    <div class="inline-block align-bottom bg-white dark:bg-gray-800 rounded-lg text-left overflow-hidden shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-lg sm:w-full border border-gray-200 dark:border-gray-700">
                                                        <form action="{{ route('tenant.upload', $bill->id) }}" method="POST" enctype="multipart/form-data">
                                                            @csrf
                                                            <div class="bg-white dark:bg-gray-800 px-4 pt-5 pb-4 sm:p-6 sm:pb-4">
                                                                <h3 class="text-lg leading-6 font-bold text-gray-900 dark:text-white mb-2" id="upload-title-{{ $bill->id }}">Upload Payment Proof</h3>
                                                                <div class="mt-2">
                                                                    <p class="text-sm text-gray-500 dark:text-gray-400 mb-4">Please upload a clear screenshot of your bank transfer or payment receipt.</p>
                                                                    <input type="file" name="payment_proof" class="w-full border border-gray-300 dark:border-gray-600 rounded p-2 text-sm bg-gray-50 dark:bg-gray-700 dark:text-gray-300 focus:ring-blue-500 focus:border-blue-500" required>
                                                                </div>
                                                            </div>
                                                            <div class="bg-gray-50 dark:bg-gray-700/50 px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse border-t border-gray-100 dark:border-gray-700">
                                                                <button type="submit" class="w-full inline-flex justify-center rounded-md border border-transparent shadow-sm px-4 py-2 bg-blue-600 text-base font-medium text-white hover:bg-blue-700 focus:outline-none sm:ml-3 sm:w-auto sm:text-sm">
                                                                    Submit Proof
                                                                </button>
                                                                <button type="button" @click="showUpload = false" class="mt-3 w-full inline-flex justify-center rounded-md border border-gray-300 dark:border-gray-600 shadow-sm px-4 py-2 bg-white dark:bg-gray-800 text-base font-medium text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 focus:outline-none sm:mt-0 sm:ml-3 sm:w-auto sm:text-sm">
                                                                    Cancel
                                                                </button>
                                                            </div>
                                                        </form>
                                                    </div>
                                                </div>
                                            </div>

                                        </td>
                                    </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>

            </div>
        </div>
    </div>
</x-app-layout>
