@props(['reading'])

@php($meter = \App\Billing\ElectricityReading::fromDraft($reading))
{{ $meter->consumption() }} kWh ({{ $meter->opening }} to {{ $meter->closing }}) at Rs. {{ $meter->rate }} per kWh
