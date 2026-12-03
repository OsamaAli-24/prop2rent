<!DOCTYPE html>
<html class="public-theme" lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Manage rent, utility charges, and tenant payments with Prop2Rent.">
    <meta name="color-scheme" content="light dark">
    <title>Prop2Rent | Rent and utility billing</title>
    <link rel="stylesheet" href="{{ asset('brand.css') }}">
    <link rel="stylesheet" href="{{ asset('landing.css') }}">
    <script src="{{ asset('landing.js') }}" defer></script>
</head>
<body>
    <a class="skip-link" href="#main">Skip to content</a>

    <header id="top" class="shell site-header" tabindex="-1">
        <x-product-wordmark />

        <nav class="section-nav" aria-label="Main navigation">
            <a href="#billing">How it works</a>
            <a href="#deployment">Deployment</a>
        </nav>

        <div class="account-nav">
            @auth
                <a class="button button-small" href="{{ route('dashboard') }}">Dashboard</a>
            @else
                <a class="button button-small button-outline" href="{{ route('login') }}">Sign in</a>
            @endauth
        </div>
    </header>

    <main id="main" class="shell">
        <section class="hero" aria-labelledby="hero-title">
            <div class="hero-copy">
                <h1 id="hero-title">Run your building.<br><span>Simplify billing.</span></h1>
                <p>Manage rent, utility charges, and tenant payments in one place.</p>

                <div class="hero-actions">
                    <a class="button" href="{{ route(auth()->check() ? 'dashboard' : 'register') }}">
                        {{ auth()->check() ? 'Dashboard' : 'Create account' }}
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M5 12h14m-7-7 7 7-7 7"/>
                        </svg>
                    </a>
                    <a class="text-link" href="#billing">See how it works</a>
                </div>
            </div>

            <picture class="hero-media">
                <source media="(max-width: 760px)" srcset="{{ asset('images/landing-courtyard-small.webp') }}">
                <img src="{{ asset('images/landing-courtyard.webp') }}" width="1280" height="960"
                     alt="Sunlit limestone offices beside a tree-lined courtyard" fetchpriority="high">
            </picture>
        </section>

        <section class="billing" id="billing" aria-labelledby="billing-title">
            <h2 id="billing-title">A simpler billing cycle</h2>
            <ol class="billing-steps">
                <li>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18m-12 5h2m3 0h2"/>
                    </svg>
                    <h3>Set up charges</h3>
                    <p>Set rent, enter grid and solar readings, and split shared lift costs.</p>
                </li>
                <li>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9z"/><path d="M14 3v6h6M8 13h8m-8 4h8"/>
                    </svg>
                    <h3>Issue monthly bills</h3>
                    <p>Prepare invoices for active leases. Tenants see their own charges in their portal.</p>
                </li>
                <li>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 10h18m-14 5h4"/>
                    </svg>
                    <h3>Review payments</h3>
                    <p>Tenants upload proof of payment. Owners review submissions and track balances.</p>
                </li>
            </ol>
        </section>

        <section class="deployment" id="deployment" aria-labelledby="deployment-title">
            <img src="{{ asset('images/landing-lobby.webp') }}" width="880" height="660" loading="lazy" decoding="async"
                 alt="Elevator lobby with stone walls and floor-to-ceiling windows">

            <div class="deployment-copy">
                <h2 id="deployment-title">Run in the cloud or on site</h2>
                <dl>
                    <div>
                        <dt>Cloud deployment</dt>
                        <dd>Manage multiple property workspaces from one installation, with separate access for each team.</dd>
                    </div>
                    <div>
                        <dt>Self-hosted deployment</dt>
                        <dd>Install with Docker Compose and manage the database, storage, and backups on your own infrastructure.</dd>
                    </div>
                </dl>
            </div>
        </section>
    </main>

    <footer class="shell site-footer">
        <span>&copy; {{ now()->year }} Prop2Rent</span>
        <a class="back-to-top" href="#top">
            <svg viewBox="0 0 40 40" width="32" height="32" fill="none" aria-hidden="true">
                <circle class="back-to-top-track" cx="20" cy="20" r="16" />
                <circle class="back-to-top-progress" cx="20" cy="20" r="16" pathLength="1" />
                <path class="back-to-top-arrow" d="M20 26V14m-5 5 5-5 5 5" />
            </svg>
            Back to top
        </a>
    </footer>
</body>
</html>
