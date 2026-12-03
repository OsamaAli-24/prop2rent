<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## Local development

Use PHP 8.4.1 or newer, Composer, and Node.js 20.19+ or 22.12+. For Homebrew's versioned PHP 8.4 installation, put it first on your shell's path:

```sh
export PATH="/opt/homebrew/opt/php@8.4/bin:$PATH"
```

Run `composer setup` from the project directory. It installs the locked dependencies, creates local configuration and a SQLite database on a fresh checkout, runs migrations, and builds frontend assets. An existing `.env` determines the database connection on later runs.

Start the app with `composer dev`. If port 8000 is busy, run `SERVER_PORT=8001 APP_URL=http://127.0.0.1:8001 composer dev` and open `http://127.0.0.1:8001`.

Run the tests with `composer test` after building the frontend assets.

## Monthly billing

For the first landlord, register an account and grant it access from the application host with `php artisan billing:grant-landlord your-email@example.com`. Sign in, add a building and floors, then open **Monthly billing & leases** on the building card. Add tenant accounts and lease terms there.

Monthly drafts include leases active on the first day of the month. A due day beyond the end of the month falls on its last day. Review rent, enter utility charges in whole rupees, and enter the building's total lift electricity cost. Save a draft while gathering charges and publish it when ready. The portal accepts payment proof, and the landlord records verified transfers against individual invoices.

In the billing workspace, **Calculate electricity from meter readings** accepts opening and closing kWh and an entered rate. The charge rounds to the nearest rupee. Lift shares retain the whole building cost, with leftover rupees assigned to the first invoices in lease order. After publication, enter a credit or additional charge with a reference and reason. The original invoice stays intact. Tenants can dispute a published bill, which pauses overdue reminders until the owner records a resolution.

`composer dev` runs the local scheduler and queue listener. For a deployed app, run `php artisan schedule:run` once a minute, run a queue worker, and configure a mail transport to deliver invoice notifications and overdue reminders. Billing uses `Asia/Karachi` unless `BILLING_TIMEZONE` is set.

## Workspace migration rehearsal

After running the migrations, run `php artisan workspaces:backfill` against an isolated copy of the database and proof files. The command reports ownership, invoice totals and missing or ambiguous records without changing data. If the inventory is clean, run `php artisan workspaces:backfill --apply` on that copy, then rerun the report and verify balances and proof downloads.

Run `php artisan billing:privatize-proofs` to inventory legacy public copies. With billing writers paused and backups in place, `php artisan billing:privatize-proofs --apply` copies and verifies referenced files before removing their public copies. It reports unreferenced files for manual review. Verify authorized downloads and confirm that old public URLs are blocked before opening shared SaaS access.

To initialize the first installation super admin, register a dedicated account with no building, lease or workspace assignments and run `php artisan workspaces:bootstrap-admin admin@example.com` on the application host. This grants the installation role. Customer access still requires workspace membership.

## Container deployment

The Compose bundle uses the same image for web requests, queued mail, and scheduled billing. MySQL and file storage use persistent volumes. Copy `deploy/env.example` to `.env.deploy`, generate an independent database password and Laravel key, and set the public URL. Set `SESSION_SECURE_COOKIE=true` when serving HTTPS. The example binds to localhost for a reverse proxy or a local trial.

```sh
docker compose --env-file .env.deploy build web
docker compose --env-file .env.deploy up -d db
docker compose --env-file .env.deploy run --rm --user www-data web php artisan migrate --force
docker compose --env-file .env.deploy up -d
docker compose --env-file .env.deploy ps
```

Check `/up` and register and bootstrap the super admin. Provision an owner workspace from the installation dashboard and share the single-use invite link privately. An on-premises operator can load prebuilt application and database images locally and run the same bundle. Set `BILLING_EMAIL_ENABLED=true` only after configuring a reachable SMTP service. Manual billing does not depend on an external payment or AI service.

Before upgrading, stop the web, worker and scheduler, and take a database backup plus a matching archive of the application storage volume. Keep the deployment configuration and app key in a separate protected backup. Restore the pair into an isolated instance and verify invoice totals, proof downloads, and workspace access before reopening the app. Use a versioned image tag for each release so the restored database can run with its matching app version.

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework. You can also check out [Laravel Learn](https://laravel.com/learn), where you will be guided through building a modern Laravel application.

If you don't feel like reading, [Laracasts](https://laracasts.com) can help. Laracasts contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

## Laravel Sponsors

We would like to extend our thanks to the following sponsors for funding Laravel development. If you are interested in becoming a sponsor, please visit the [Laravel Partners program](https://partners.laravel.com).

### Premium Partners

- **[Vehikl](https://vehikl.com)**
- **[Tighten Co.](https://tighten.co)**
- **[Kirschbaum Development Group](https://kirschbaumdevelopment.com)**
- **[64 Robots](https://64robots.com)**
- **[Curotec](https://www.curotec.com/services/technologies/laravel)**
- **[DevSquad](https://devsquad.com/hire-laravel-developers)**
- **[Redberry](https://redberry.international/laravel-development)**
- **[Active Logic](https://activelogic.com)**

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
