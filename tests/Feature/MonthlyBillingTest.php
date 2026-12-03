<?php

use App\Models\Bill;
use App\Models\Building;
use App\Models\User;
use App\Notifications\InvoicePublished;
use App\Notifications\OverdueInvoice;
use App\Services\MonthlyBilling;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-11-20 10:00:00', 'Asia/Karachi'));
    $this->landlord = User::factory()->create(['role' => 'landlord']);
    $this->building = Building::create(['user_id' => $this->landlord->id, 'name' => 'Two Oaks']);
    $this->building->floors()->create(['floor_number' => 'First', 'type' => 'residential']);
    $this->billingUrl = "/landlord/building/{$this->building->id}/billing";
});

it('runs a monthly billing cycle from account setup to payment', function () {
    Storage::fake('local');
    Notification::fake();
    $this->actingAs($this->landlord)->get($this->billingUrl)->assertOk()->assertSee('Add a tenant account');

    foreach (['Ada', 'Sam'] as $i => $name) {
        $email = strtolower($name).'@example.com';
        $this->post($this->billingUrl.'/tenants', [
            'name' => $name, 'email' => $email, 'password' => 'temporary-password', 'password_confirmation' => 'temporary-password',
        ])->assertSessionHasNoErrors();
        $tenant = User::where('email', $email)->firstOrFail();
        $this->post($this->billingUrl.'/leases', [
            'tenant_id' => $tenant->id, 'floor' => 'First', 'unit' => 'Unit '.($i + 1),
            'starts_on' => '2026-11-01', 'rent' => 10000, 'due_day' => 10,
        ])->assertSessionHasNoErrors();
    }

    $this->artisan('billing:prepare')->assertSuccessful();
    $this->post($this->billingUrl.'/cycles', ['month' => '2026-11'])->assertSessionHasNoErrors();
    $cycle = $this->building->billingCycles()->sole();
    [$adaBill, $samBill] = $cycle->bills()->orderBy('lease_id')->get()->all();
    $this->assertDatabaseCount('bills', 2);
    $this->get($this->billingUrl.'?month=2026-11')->assertOk()->assertSee('Publish invoices');
    $this->actingAs($adaBill->tenant)->get('/dashboard')->assertOk()->assertSee('Unit 1')->assertDontSee('2026-11');
    $this->get(route('tenant.invoice.download', $adaBill))->assertNotFound();

    $cycleUrl = $this->billingUrl.'/cycles/'.$cycle->id;
    $charges = ['electricity' => 1200, 'water' => 200, 'gas' => 0, 'internet' => 0, 'maintenance' => 0];
    $data = [
        'lift_total' => 1001,
        'rent' => [$adaBill->id => 10000, $samBill->id => 10000],
        'charges' => [$adaBill->id => $charges, $samBill->id => $charges],
    ];
    $this->actingAs($this->landlord)->post($cycleUrl.'/draft', $data)->assertSessionHasNoErrors();
    $this->get($this->billingUrl)->assertOk()->assertSee('value="1200"', false);
    $this->post($cycleUrl.'/publish', array_replace($data, ['lift_total' => null]))->assertSessionHasErrors('lift_total');
    $this->post($cycleUrl.'/publish', $data)->assertSessionHasNoErrors();
    $this->post($cycleUrl.'/publish', array_replace($data, ['lift_total' => 9000]))->assertSessionHasNoErrors();
    $this->get($this->billingUrl)->assertOk()->assertSee('Lift electricity: Rs. 1,001 across 2 invoices.');
    Notification::assertSentToTimes($adaBill->tenant, InvoicePublished::class, 1);

    $this->actingAs($adaBill->tenant)->get('/dashboard')->assertOk()->assertSee('Balance ₨ 11,901')->assertSee('Overdue');
    $this->get(route('tenant.invoice.download', $adaBill))->assertDownload('Invoice-2026-11.pdf')
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->get(route('tenant.invoice.download', $samBill))->assertNotFound();

    $this->artisan('billing:remind')->assertSuccessful();
    $this->artisan('billing:remind')->assertSuccessful();
    Notification::assertSentToTimes($adaBill->tenant, OverdueInvoice::class, 1);

    $this->post(route('tenant.upload', $adaBill), [
        'payment_proof' => UploadedFile::fake()->create('transfer.pdf', 10, 'application/pdf'),
    ])->assertSessionHasNoErrors();
    Storage::disk('local')->assertExists($adaBill->fresh()->payment_proof);
    $this->get('/dashboard')->assertSee('Verifying');

    $proofUrl = $this->billingUrl.'/invoices/'.$adaBill->id.'/proof';
    $this->get($proofUrl)->assertForbidden();
    $this->actingAs($this->landlord)->get($proofUrl)->assertDownload();
    $paymentUrl = $this->billingUrl.'/invoices/'.$adaBill->id.'/payments';
    $payment = ['amount' => 3000, 'reference' => 'BANK-001', 'proof_version' => $adaBill->fresh()->proofVersion()];
    $this->post($paymentUrl, $payment)->assertSessionHasNoErrors();
    $this->post($paymentUrl, $payment)->assertSessionHasNoErrors();
    $this->post($paymentUrl, ['amount' => 8902, 'reference' => 'BANK-002'])->assertSessionHasErrors('amount');
    $this->actingAs($adaBill->tenant)->get('/dashboard')->assertOk()->assertSee('Balance ₨ 8,901')->assertSee('BANK-001');

    $this->actingAs($this->landlord)->post($paymentUrl, ['amount' => 8901, 'reference' => 'BANK-002'])->assertSessionHasNoErrors();
    $this->actingAs($adaBill->tenant)->get('/dashboard')->assertOk()->assertSee('Paid')->assertSee('Balance ₨ 0');
    $this->actingAs($samBill->tenant)->get('/dashboard')->assertOk()->assertSee('Balance ₨ 11,900');

    $payment = $adaBill->payments()->where('reference', 'BANK-002')->sole();
    $reverse = route('landlord.billing.payment.reverse', [$this->building, $adaBill, $payment]);
    $this->actingAs($this->landlord)->patch($reverse, ['reason' => 'Transfer was returned by the bank.'])->assertSessionHasNoErrors();
    $this->patch($reverse, ['reason' => 'A repeated click.'])->assertSessionHasNoErrors();
    $this->actingAs($adaBill->tenant)->get('/dashboard')->assertSee('Balance ₨ 8,901')->assertSee('Reversed payment');
    $this->post(route('tenant.upload', $adaBill), [
        'payment_proof' => UploadedFile::fake()->create('unclear.pdf', 10, 'application/pdf'),
    ])->assertSessionHasNoErrors();
    $staleProof = $adaBill->fresh()->proofVersion();
    $this->post(route('tenant.upload', $adaBill), [
        'payment_proof' => UploadedFile::fake()->create('replacement.pdf', 10, 'application/pdf'),
    ])->assertSessionHasNoErrors();
    $reject = route('landlord.billing.proof.reject', [$this->building, $adaBill]);
    $this->actingAs($this->landlord)->patch($reject, ['reason' => 'The reference is unreadable.', 'proof_version' => $staleProof])->assertSessionHasErrors('proof_version');
    $this->patch($reject, ['reason' => 'The reference is unreadable.', 'proof_version' => $adaBill->fresh()->proofVersion()])->assertSessionHasNoErrors();
    $this->actingAs($adaBill->tenant)->get('/dashboard')->assertSee('The reference is unreadable.')->assertSee('Balance ₨ 8,901');
    $adjust = route('landlord.billing.adjust', [$this->building, $adaBill]);
    $credit = ['amount' => -500, 'reference' => 'CREDIT-001', 'reason' => 'Corrected the shared electricity allocation.'];
    $this->actingAs($this->landlord)->post($adjust, $credit)->assertSessionHasNoErrors();
    $this->post($adjust, $credit)->assertSessionHasNoErrors();
    $this->post($adjust, array_replace($credit, ['amount' => -8500, 'reference' => 'CREDIT-002']))->assertSessionHasErrors('amount');
    $this->actingAs($adaBill->tenant)->get('/dashboard')->assertSee('Balance ₨ 8,401')->assertSee('Corrected the shared electricity allocation.');
    expect($adaBill->fresh()->total)->toBe(11901);
});

it('reconciles draft invoices after correcting a move-out date', function () {
    $departing = User::factory()->create(['building_id' => $this->building->id]);
    $remaining = User::factory()->create(['building_id' => $this->building->id]);
    foreach ([$departing, $remaining] as $tenant) {
        $this->building->leases()->create([
            'tenant_id' => $tenant->id, 'floor' => 'First', 'unit' => $tenant->name,
            'starts_on' => '2026-10-01', 'rent' => 10000, 'due_day' => 10,
        ]);
    }
    $this->actingAs($this->landlord)->post($this->billingUrl.'/cycles', ['month' => '2026-11'])->assertSessionHasNoErrors();
    $cycle = $this->building->billingCycles()->sole();
    $remainingDraft = $cycle->bills()->where('tenant_id', $remaining->id)->sole();
    $this->patch($this->billingUrl.'/leases/'.$cycle->bills()->where('tenant_id', $departing->id)->sole()->lease_id, [
        'ends_on' => '2026-10-31',
    ])->assertSessionHasNoErrors();
    $this->post($this->billingUrl.'/cycles', ['month' => '2026-11'])->assertSessionHasNoErrors();
    expect($cycle->bills()->sole()->id)->toBe($remainingDraft->id);

    $this->patch($this->billingUrl.'/leases/'.$remainingDraft->lease_id, ['ends_on' => '2026-10-31'])->assertSessionHasNoErrors();
    $this->post($this->billingUrl.'/cycles', ['month' => '2026-11'])->assertSessionHas('error');
    expect($cycle->bills()->count())->toBe(0);
    $this->get($this->billingUrl.'?month=2026-11')->assertOk()
        ->assertSee('No draft invoices for this month')->assertDontSee('Publish invoices');
});

it('validates legacy invoice amounts before calculating totals and allows signed prior adjustments', function () {
    $tenant = User::factory()->create(['role' => 'tenant', 'building_id' => $this->building->id]);
    $data = ['tenant_id' => $tenant->id, 'month' => 'Nov / 2026', 'rent' => 5500, 'currency' => 'PKR', 'arrears' => -1000];
    $this->actingAs($this->landlord)->post(route('landlord.bill.store'), $data + ['electricity' => 'unknown'])
        ->assertSessionHasErrors('electricity');
    $this->assertDatabaseCount('bills', 0);
    $this->post(route('landlord.bill.store'), $data + ['electricity' => 1500])->assertSessionHasNoErrors();
    $bill = Bill::sole();
    expect($bill->total)->toBe(6000);
    $this->put(route('landlord.bill.update', $bill), $data + ['water' => 'pending'])->assertSessionHasErrors('water');
    expect($bill->fresh()->total)->toBe(6000);
    $this->put(route('landlord.bill.update', $bill), ['month' => 'Nov / 2026', 'rent' => 5600])->assertSessionHasNoErrors();
    expect($bill->fresh()->arrears)->toBe(-1000)->and($bill->fresh()->total)->toBe(6100);
    $this->actingAs($tenant)->get(route('tenant.invoice.download', $bill))->assertDownload('Invoice-Nov - 2026.pdf');
});

it('protects buildings and preserves a former tenant’s invoice', function () {
    Notification::fake();
    $tenant = User::factory()->create(['role' => 'tenant', 'building_id' => $this->building->id]);
    $replacement = User::factory()->create(['role' => 'tenant', 'building_id' => $this->building->id]);
    $this->actingAs(User::factory()->create(['role' => 'landlord']))->get($this->billingUrl)->assertForbidden();
    $this->post($this->billingUrl.'/cycles', ['month' => '2026-11'])->assertForbidden();

    $this->actingAs($this->landlord);
    $data = ['tenant_id' => $tenant->id, 'floor' => 'First', 'starts_on' => '2026-11-01', 'rent' => 10000, 'due_day' => 10];
    $this->post($this->billingUrl.'/leases', $data)->assertSessionHasNoErrors();
    $this->post($this->billingUrl.'/leases', array_replace($data, ['tenant_id' => $replacement->id, 'unit' => 'A']))->assertSessionHasErrors('starts_on');
    $this->post($this->billingUrl.'/cycles', ['month' => '2026-11'])->assertSessionHasNoErrors();
    $old = Bill::sole();
    $cycleUrl = $this->billingUrl.'/cycles/'.$old->billing_cycle_id;
    $this->post($cycleUrl.'/publish', [
        'lift_total' => 0,
        'rent' => [$old->id => 10000],
        'charges' => [$old->id => ['electricity' => 0, 'water' => 0, 'gas' => 0, 'internet' => 0, 'maintenance' => 0]],
    ])->assertSessionHasNoErrors();

    $this->patch($this->billingUrl.'/leases/'.$old->lease_id, ['ends_on' => '2026-11-30'])->assertSessionHasNoErrors();
    $this->post($this->billingUrl.'/leases', array_replace($data, ['tenant_id' => $replacement->id, 'starts_on' => '2026-12-01']))->assertSessionHasNoErrors();
    $this->post($this->billingUrl.'/cycles', ['month' => '2026-12'])->assertSessionHasNoErrors();
    $this->assertDatabaseHas('bills', ['month' => '2026-12', 'tenant_id' => $replacement->id, 'status' => 'draft']);
    $this->actingAs($tenant)->get(route('tenant.invoice.download', $old))->assertDownload('Invoice-2026-11.pdf');
    $this->actingAs($replacement)->get(route('tenant.invoice.download', $old))->assertNotFound();
});

it('calculates grid and solar separately and shows the readings and verified receipt on the invoice', function () {
    Notification::fake();
    $tenant = User::factory()->create(['role' => 'tenant', 'building_id' => $this->building->id]);
    $this->actingAs($this->landlord)->post($this->billingUrl.'/leases', [
        'tenant_id' => $tenant->id, 'floor' => 'First', 'starts_on' => '2026-11-01', 'rent' => 10000, 'due_day' => 10,
    ])->assertSessionHasNoErrors();
    $this->post($this->billingUrl.'/cycles', ['month' => '2026-11'])->assertSessionHasNoErrors();
    $bill = Bill::sole();
    $cycleUrl = $this->billingUrl.'/cycles/'.$bill->billing_cycle_id;
    $inputs = [
        'lift_total' => 600, 'rent' => [$bill->id => 10000],
        'charges' => [$bill->id => ['electricity' => null, 'water' => 0, 'gas' => 0, 'internet' => 0, 'maintenance' => 0]],
        'electricity_readings' => [$bill->id => ['opening' => '110.500', 'closing' => null, 'rate' => '40.25']],
        'solar_readings' => [$bill->id => ['opening' => '200.000', 'closing' => null, 'rate' => '25.00']],
    ];
    $this->post($cycleUrl.'/draft', $inputs)->assertSessionHasNoErrors();
    expect(collect($bill->fresh()->solar_reading)->sortKeys()->all())
        ->toBe(['closing' => null, 'opening' => '200.000', 'rate' => '25.00']);
    $this->get($this->billingUrl)->assertSee('Add solar meter readings')->assertSee('Utilities for 2026-10');
    $this->post($cycleUrl.'/publish', $inputs)->assertSessionHasErrors("electricity_readings.{$bill->id}");
    $inputs['electricity_readings'][$bill->id]['closing'] = '110.450';
    $this->post($cycleUrl.'/publish', $inputs)->assertSessionHasErrors("electricity_readings.{$bill->id}");
    $inputs['electricity_readings'][$bill->id]['closing'] = '123.249';
    $this->post($cycleUrl.'/publish', $inputs)->assertSessionHasErrors("solar_readings.{$bill->id}");
    $inputs['solar_readings'][$bill->id]['closing'] = '199.000';
    $this->post($cycleUrl.'/publish', $inputs)->assertSessionHasErrors("solar_readings.{$bill->id}");
    $inputs['solar_readings'][$bill->id]['closing'] = '240.000';
    $this->post($cycleUrl.'/publish', $inputs)->assertSessionHasNoErrors();
    $this->get($this->billingUrl)->assertOk()->assertSee('Total Rs. 12,113');
    $bill->refresh();
    expect(collect($bill->electricity_reading)->sortKeys()->all())
        ->toBe(['closing' => '123.249', 'opening' => '110.500', 'rate' => '40.25'])
        ->and($bill->solar_electricity)->toBe(1000)
        ->and($bill->utility_month)->toBe('2026-10');
    $this->view('pdf.invoice', ['bill' => $bill])->assertSee('Solar electricity')->assertSee('Rs. 12,113.00')->assertDontSee('Payment receipts');
    $this->post(route('landlord.billing.payment', [$this->building, $bill]), [
        'amount' => 2000, 'reference' => 'Demo transfer',
    ])->assertSessionHasNoErrors();
    $this->view('pdf.invoice', ['bill' => $bill->fresh()])->assertSee('Payment receipts')->assertSee('Demo transfer')->assertSee('Rs. 10,113.00');
    $this->actingAs($tenant)->get('/dashboard')->assertOk()
        ->assertSee('How electricity was calculated')->assertSee('40 kWh')->assertSee('Utility period 2026-10');
    $this->get(route('tenant.invoice.download', $bill))->assertDownload('Invoice-2026-11.pdf');
});

it('pauses overdue notices while a dispute is open and records a single notice after resolution', function () {
    Notification::fake();
    $tenant = User::factory()->create(['role' => 'tenant', 'building_id' => $this->building->id]);
    $this->building->leases()->create([
        'tenant_id' => $tenant->id, 'floor' => 'First', 'starts_on' => '2026-10-01', 'rent' => 10000, 'due_day' => 10,
    ]);
    foreach (['2026-10', '2026-11'] as $month) {
        $cycle = app(MonthlyBilling::class)->prepare($this->building, $month);
        $cycle->bills()->update(['status' => $month === '2026-10' ? 'paid' : 'unpaid']);
    }
    $bill = Bill::where('month', '2026-11')->sole();
    $this->travelTo(now(config('app.billing_timezone'))->setDate(2026, 11, 20));
    $this->actingAs($tenant)->post(route('tenant.disputes.store', $bill), ['reason' => 'The lift allocation appears on my invoice twice.'])->assertSessionHasNoErrors();
    $this->get('/dashboard')->assertSee('Disputed');
    $this->artisan('billing:remind')->assertSuccessful();
    Notification::assertNotSentTo($tenant, OverdueInvoice::class);

    $dispute = $bill->disputes()->sole();
    $this->actingAs($this->landlord)->patch(route('landlord.billing.disputes.resolve', [$this->building, $bill, $dispute]), [
        'reason' => 'Checked the shared electricity calculation.',
    ])->assertSessionHasNoErrors();
    $this->artisan('billing:remind')->assertSuccessful();
    $this->artisan('billing:remind')->assertSuccessful();
    Notification::assertSentToTimes($tenant, OverdueInvoice::class, 1);
    $this->assertDatabaseCount('bill_notices', 1);
    $this->assertDatabaseHas('bill_notices', ['bill_id' => $bill->id, 'kind' => 'overdue', 'outcome' => 'sent']);
});

it('records a failed notice and retries without marking the invoice as notified prematurely', function () {
    $tenant = User::factory()->create(['role' => 'tenant', 'building_id' => $this->building->id]);
    $this->building->leases()->create([
        'tenant_id' => $tenant->id, 'floor' => 'First', 'starts_on' => '2026-11-01', 'rent' => 10000, 'due_day' => 10,
    ]);
    $cycle = app(MonthlyBilling::class)->prepare($this->building, '2026-11');
    $bill = $cycle->bills()->sole();
    $bill->update(['status' => 'unpaid']);
    $this->travelTo(now(config('app.billing_timezone'))->setDate(2026, 11, 20));

    $dispatcher = Mockery::mock(Dispatcher::class);
    $dispatcher->shouldReceive('send')->once()->andThrow(new RuntimeException('Simulated mail connection failure'));
    $dispatcher->shouldReceive('send')->once()->andReturnNull();
    $this->app->instance(Dispatcher::class, $dispatcher);
    $this->artisan('billing:remind')->assertFailed();
    expect($bill->fresh()->overdue_notified_at)->toBeNull();
    $this->assertDatabaseHas('bill_notices', ['bill_id' => $bill->id, 'outcome' => 'failed']);

    $this->artisan('billing:remind')->assertSuccessful();
    $this->assertDatabaseCount('bill_notices', 2);
    $this->assertDatabaseHas('bill_notices', ['bill_id' => $bill->id, 'outcome' => 'sent']);
});
