@props(['href' => url('/')])

<a href="{{ $href }}" {{ $attributes->class(['product-wordmark']) }}>
    <span class="product-logo">
        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.55" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M3 21h18M5 21V9l5-2v14m0-1V5l4-2 5 3v15m-6-13v1m3-1v1m-3 3v1m3-1v1m-3 3v1m3-1v1m-9-5v1m0 3v1"/>
        </svg>
    </span>
    Prop2Rent
</a>
