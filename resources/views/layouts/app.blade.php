<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" 
      class="{{ Auth::user() && Auth::user()->theme === 'dark' ? 'dark' : '' }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>Prop2Rent</title>
        <link rel="stylesheet" href="{{ asset('brand.css') }}">

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="product-app antialiased">
        <div class="min-h-[100dvh]">
            <a class="product-skip" href="#app-content">Skip to content</a>
            @include('layouts.navigation')

            <!-- Page Heading -->
            @isset($header)
                <header class="product-page-header">
                    <div class="max-w-7xl mx-auto py-6 px-4 sm:px-6 lg:px-8">
                        {{ $header }}
                    </div>
                </header>
            @endisset

            <!-- Page Content -->
            <main id="app-content">
                {{ $slot }}
            </main>
        </div>
    </body>
</html>
