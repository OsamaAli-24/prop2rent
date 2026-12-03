<x-app-layout>
    <div class="mx-auto max-w-xl px-4 py-10 text-gray-900 dark:text-gray-100">
        <section class="rounded-xl bg-white p-6 shadow-sm dark:bg-gray-800">
            <h1 class="text-2xl font-semibold">Join {{ $invite->workspace->name }}</h1>
            <p class="mt-2 text-sm">Accept this invitation as {{ auth()->user()->email }} to join as {{ $invite->role->value === 'admin' ? 'an owner admin' : 'a tenant' }}.</p>
            <form method="POST" action="{{ route('workspace-invites.accept', $token) }}" class="mt-4">
                @csrf
                <x-primary-button>Accept invitation</x-primary-button>
            </form>
        </section>
    </div>
</x-app-layout>
