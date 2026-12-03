<x-guest-layout>
    <x-slot name="title">Sign In</x-slot>

    <x-auth-session-status class="mb-4" :status="session('status')" />

    <form method="POST" action="{{ route('login') }}" class="grid gap-5">
        @csrf

        <div>
            <x-input-label for="email" value="Email" />
            <x-text-input id="email" type="email" name="email" :value="old('email')" required autofocus autocomplete="username" class="mt-2 block w-full" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <div x-data="{ show: false }">
            <x-input-label for="password" value="Password" />
            <div class="relative mt-2">
                <x-text-input id="password" type="password" x-bind:type="show ? 'text' : 'password'" name="password" required autocomplete="current-password" class="block w-full pr-16" />
                <button type="button" @click="show = ! show" :aria-pressed="show.toString()" aria-controls="password"
                    class="product-link absolute inset-y-0 right-0 px-3 text-sm font-semibold">
                    <span x-text="show ? 'Hide' : 'Show'">Show</span><span class="sr-only"> password</span>
                </button>
            </div>
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 text-sm">
            <label class="flex items-center gap-2">
                <input type="checkbox" name="remember" class="rounded">
                Remember me
            </label>
            @if (Route::has('password.request'))
                <a class="product-link" href="{{ route('password.request') }}">Forgot Password?</a>
            @endif
        </div>

        <x-primary-button class="w-full justify-center">Sign In</x-primary-button>
    </form>

    <p class="account-footer text-sm">
        Don't have an account?
        <a class="product-link font-semibold" href="{{ route('register') }}">Create one</a>
    </p>
</x-guest-layout>
