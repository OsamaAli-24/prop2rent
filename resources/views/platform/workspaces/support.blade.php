<x-app-layout>
    <div class="mx-auto max-w-5xl space-y-4 px-4 py-8 text-gray-900 dark:text-gray-100 sm:px-6">
        <a class="text-sm underline" href="{{ route('platform.workspaces.show', $workspace) }}">Back to {{ $workspace->name }}</a>
        <h1 class="text-2xl font-semibold">{{ $workspace->name }} billing summary</h1>
        <p class="text-sm">Read-only support access. Each view appears in the workspace audit history.</p>
        <div class="overflow-x-auto rounded-xl bg-white p-4 shadow-sm dark:bg-gray-800">
            <table class="w-full text-left text-sm">
                <thead><tr><th>Invoice</th><th>Month</th><th>Status</th><th>Total</th><th>Balance</th></tr></thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                    @forelse ($invoices as $invoice)
                        <tr>
                            <td class="py-2">#{{ $invoice->id }}</td>
                            <td>{{ $invoice->month }}</td>
                            <td>{{ ucfirst($invoice->status) }}</td>
                            <td>{{ $invoice->currency }} {{ number_format($invoice->effectiveTotal()) }}</td>
                            <td>{{ $invoice->currency }} {{ number_format($invoice->balance()) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-3">No published invoices.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-app-layout>
