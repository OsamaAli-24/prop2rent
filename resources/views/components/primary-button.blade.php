<button {{ $attributes->merge(['type' => 'submit', 'class' => 'product-primary']) }}>
    {{ $slot }}
</button>
