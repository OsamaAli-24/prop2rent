<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="guest-theme">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Prop2Rent</title>
    <link rel="stylesheet" href="{{ asset('brand.css') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="product-app antialiased">
    <main class="account-shell">
        <div class="account-content">
            <x-product-wordmark />
            <div class="account-form">
                @isset($title)
                    <h1 class="product-title mb-6">{{ $title }}</h1>
                @endisset
                {{ $slot }}
            </div>
        </div>
        <div class="account-art">
            <img src="{{ asset('images/landing-lobby.webp') }}" alt="" width="880" height="660">
        </div>
    </main>
</body>
</html>
