<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Invoice #{{ $bill->id }}</title>
    <style>
        @page { margin: 34pt 42pt; }
        body { margin: 0; font: 10pt 'DejaVu Sans', sans-serif; color: #172923; }
        h1, h2, p { margin: 0; }
        h1 { font-size: 24pt; line-height: 1.2; }
        h2 { margin: 19pt 0 7pt; font-size: 12pt; }
        table { border-collapse: collapse; width: 100%; }
        th, td { text-align: left; vertical-align: top; }
        .amount { text-align: right; white-space: nowrap; }
        .brand { color: #075d51; font-size: 11pt; font-weight: bold; margin-bottom: 8pt; }
        .muted { color: #4b6057; }
        .meta td { width: 50%; padding: 11pt 0; }
        .meta { margin: 10pt 0 15pt; border-bottom: 1pt solid #d7e4dd; }
        .label { color: #4b6057; font-size: 8pt; font-weight: bold; }
        .due { background: #eaf5ee; margin-bottom: 15pt; }
        .due td { padding: 10pt 12pt; vertical-align: middle; }
        .due strong { font-size: 16pt; }
        .charges thead { display: table-header-group; }
        .charges th { background: #075d51; color: #fff; padding: 7pt 9pt; }
        .charges td { border-bottom: 1pt solid #e3ece7; padding: 6pt 9pt; overflow-wrap: break-word; }
        .charges tr { page-break-inside: avoid; }
        .reading { color: #4b6057; font-size: 8pt; }
        .summary { margin-top: 6pt; page-break-inside: avoid; }
        .summary td { padding: 5pt 9pt; }
        .summary .total td { border-top: 1pt solid #a7c3b6; font-weight: bold; }
        .note { margin-top: 14pt; font-size: 9pt; line-height: 1.4; }
    </style>
</head>
<body>
    @php
        $symbol = match ($bill->currency) {
            'PKR' => 'Rs. ',
            'EUR' => '€',
            'GBP' => '£',
            default => '$',
        };
        $money = fn ($amount) => ($amount < 0 ? '-' : '').$symbol.number_format(abs($amount), 2);
        $building = $bill->lease?->building ?? $bill->tenant->building;
        $location = $bill->lease?->location() ?? $bill->tenant->room_number;
        $confirmedPayments = $bill->payments->whereNull('reversed_at');
        $status = match ($bill->status) {
            'paid' => 'Paid',
            'pending' => 'Payment under review',
            'defaulter' => 'Overdue',
            default => 'Unpaid',
        };
    @endphp

    <table>
        <tr>
            <td>
                <p class="brand">Prop2Rent</p>
                <h1>Rent and utilities invoice</h1>
            </td>
            <td class="amount">
                <strong>Invoice #{{ $bill->id }}</strong><br>
                <span class="muted">{{ $status }}</span>
            </td>
        </tr>
    </table>

    <table class="meta">
        <tr>
            <td>
                <span class="label">BILL TO</span><br>
                <strong>{{ $bill->tenant->name }}</strong><br>
                {{ $bill->tenant->email }}
                @if ($building)
                    <br>{{ $building->name }}@if ($location), {{ $location }}@endif
                @endif
            </td>
            <td class="amount">
                <span class="label">BILLING PERIODS</span><br>
                Rent {{ $bill->month }}
                @if ($bill->utility_month)
                    <br>Utilities {{ $bill->utility_month }}
                @endif
            </td>
        </tr>
    </table>

    <table class="due">
        <tr>
            <td>
                <span class="label">PAYMENT DUE</span><br>
                {{ $bill->due_date ?? 'On receipt' }}
            </td>
            <td class="amount">
                <span class="label">BALANCE DUE</span><br>
                <strong>{{ $money($bill->balance()) }}</strong>
            </td>
        </tr>
    </table>

    <table class="charges">
        <thead><tr><th>Charge</th><th class="amount">Amount</th></tr></thead>
        <tbody>
            <tr><td>Rent</td><td class="amount">{{ $money($bill->rent) }}</td></tr>
            @foreach (['maintenance' => 'Maintenance', 'electricity' => 'Grid electricity', 'solar_electricity' => 'Solar electricity', 'lift_electricity' => 'Lift electricity (shared)', 'water' => 'Water', 'gas' => 'Gas', 'internet' => 'Internet', 'arrears' => 'Prior balance adjustment'] as $field => $label)
                @php($reading = match ($field) {
                    'electricity' => $bill->electricity_reading,
                    'solar_electricity' => $bill->solar_reading,
                    default => null,
                })
                @if ($bill->{$field} || $reading)
                    <tr>
                        <td>{{ $label }}
                            @if ($reading)
                                <br><span class="reading"><x-invoice-meter-detail :reading="$reading" /></span>
                            @endif
                        </td>
                        <td class="amount">{{ $money($bill->{$field}) }}</td>
                    </tr>
                @endif
            @endforeach
            @foreach ($bill->adjustments as $entry)
                <tr>
                    <td>{{ $entry->amount < 0 ? 'Credit' : 'Additional charge' }} {{ $entry->reference }}<br><span class="reading">{{ $entry->reason }}</span></td>
                    <td class="amount">{{ $money($entry->amount) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="summary">
        <tr><td>Invoice total after adjustments</td><td class="amount">{{ $money($bill->effectiveTotal()) }}</td></tr>
        @if ($confirmedPayments->isNotEmpty())
            <tr><td>Payments recorded</td><td class="amount">{{ $money($confirmedPayments->sum('amount')) }}</td></tr>
        @endif
        <tr class="total"><td>Balance due</td><td class="amount">{{ $money($bill->balance()) }}</td></tr>
    </table>

    @if ($confirmedPayments->isNotEmpty())
        <h2>Payment receipts</h2>
        <table class="charges">
            <thead><tr><th>Date and reference</th><th class="amount">Amount received</th></tr></thead>
            <tbody>
                @foreach ($confirmedPayments as $payment)
                    <tr>
                        <td>{{ $payment->created_at->toDateString() }} · {{ $payment->reference }}</td>
                        <td class="amount">{{ $money($payment->amount) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if ($bill->notes)
        <p class="note"><strong>Note</strong><br>{{ $bill->notes }}</p>
    @endif
    @if ($bill->balance() > 0)
        <p class="note muted">Upload your transfer receipt from this invoice in the tenant portal for verification.</p>
    @endif
</body>
</html>
