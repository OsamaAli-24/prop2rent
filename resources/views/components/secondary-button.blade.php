<button {{ $attributes->merge(['type' => 'button', 'class' => 'product-secondary']) }}>
    {{ $slot }}
</button>
