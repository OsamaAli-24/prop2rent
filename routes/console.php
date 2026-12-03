<?php

use App\Models\Bill;
use App\Models\Building;
use App\Models\Lease;
use App\Models\User;
use App\Notifications\OverdueInvoice;
use App\Services\MonthlyBilling;
use App\Services\WorkspaceAccess;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('billing:grant-landlord {email}', function () {
    $user = User::query()->where('email', $this->argument('email'))->first();
    if (! $user) {
        $this->error('Register the landlord account first.');

        return 1;
    }

    if ($user->is_super_admin || $user->building_id || Lease::query()->where('tenant_id', $user->id)->exists()) {
        $this->error('This account has a tenant assignment or lease history.');

        return 1;
    }

    $user->update(['role' => 'landlord']);
    $this->info('Landlord access granted.');

    return 0;
})->purpose('Grant landlord access to an existing, unassigned account');

Artisan::command('billing:prepare', function (MonthlyBilling $billing) {
    $month = now(config('app.billing_timezone'))->format('Y-m');
    Building::query()->whereHas('leases')->eachById(fn ($building) => $billing->prepare($building, $month));
})->purpose('Prepare the current month’s rent invoice drafts');

Schedule::command('billing:prepare')->dailyAt('01:00')->timezone(config('app.billing_timezone'))->withoutOverlapping();

Artisan::command('billing:remind', function (WorkspaceAccess $access) {
    if (! config('app.billing_email_enabled')) {
        return 0;
    }

    $today = now(config('app.billing_timezone'))->toDateString();
    $failed = false;
    Bill::query()->whereNotNull('billing_cycle_id')->where('status', 'unpaid')
        ->where('due_date', '<', $today)->whereNull('overdue_notified_at')
        ->whereDoesntHave('disputes', fn ($query) => $query->whereNull('resolved_at'))
        ->with(['tenant', 'payments'])->eachById(function (Bill $bill) use ($access, &$failed) {
            $bill->refresh();
            if ($bill->status !== 'unpaid' || $bill->overdue_notified_at || $bill->disputes()->whereNull('resolved_at')->exists()) {
                return;
            }
            if (! $access->tenantMayReceiveInvoice($bill->tenant, $bill)) {
                return;
            }
            try {
                $bill->tenant->notify(new OverdueInvoice($bill));
                $bill->forceFill(['overdue_notified_at' => now()])->save();
                $bill->notices()->create(['kind' => 'overdue', 'outcome' => 'sent']);
            } catch (Throwable $error) {
                $failed = true;
                report($error);
                $bill->notices()->create(['kind' => 'overdue', 'outcome' => 'failed']);
                $this->error('Could not send the reminder for invoice #'.$bill->id.'.');
            }
        });

    return $failed ? 1 : 0;
})->purpose('Email one overdue reminder per published invoice');

Schedule::command('billing:remind')->dailyAt('09:00')->timezone(config('app.billing_timezone'))->withoutOverlapping();
