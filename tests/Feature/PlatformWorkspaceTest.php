<?php

use App\Enums\WorkspaceRole;
use App\Models\Bill;
use App\Models\User;
use App\Models\Workspace;
use App\Services\MonthlyBilling;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

function platformOperator(): User
{
    return User::factory()->create(['is_super_admin' => true]);
}

it('requires installation approval before a property admin can bill a new building', function () {
    $owner = User::factory()->create();
    $operator = platformOperator();
    $workspace = Workspace::create(['name' => 'Cedar Group']);
    $otherWorkspace = Workspace::create(['name' => 'Other Group']);
    $workspace->memberships()->create(['user_id' => $owner->id, 'role' => WorkspaceRole::Admin]);
    $existing = $workspace->buildings()->create(['name' => 'Existing House', 'user_id' => $owner->id]);

    $this->actingAs($owner)->get(route('workspaces.index'))->assertOk()->assertSee('Open property dashboard');
    $this->from(route('landlord.dashboard'))->post(route('landlord.building.store'), [
        'name' => 'Cedar House',
        'is_approved' => true,
        'floors' => [['name' => 'Ground', 'type' => 'residential']],
    ])->assertRedirect(route('landlord.dashboard'))->assertSessionHas('success', 'Building submitted for approval.');
    $building = $workspace->buildings()->where('name', 'Cedar House')->sole();
    expect($building->user_id)->toBe($owner->id);
    $billing = route('landlord.billing.index', $building);
    $approval = route('platform.workspaces.buildings.approve', [$workspace, $building]);

    $this->get(route('landlord.dashboard'))
        ->assertOk()
        ->assertSee('Buildings awaiting approval')
        ->assertSee('Cedar House')
        ->assertSee('aria-controls="tenant-form"', false)
        ->assertSee('<dialog id="tenant-form"', false)
        ->assertSee('aria-labelledby="tenant-form-title"', false)
        ->assertSee('aria-label="Close tenant form"', false)
        ->assertSee('aria-label="Close invoice form"', false);
    $this->get(route('workspaces.index'))->assertOk()->assertSee('Pending approval')->assertDontSee($billing);
    $this->get(route('landlord.billing.index', $existing))->assertOk();
    $this->get($billing)->assertForbidden();
    $this->post(route('landlord.billing.prepare', $building), ['month' => '2026-12'])->assertForbidden();
    $this->post(route('landlord.tenant.store'), [
        'building_id' => $building->id,
        'name' => 'New tenant',
        'email' => 'tenant@example.test',
        'password' => 'password',
        'units' => [['floor' => 'Ground']],
    ])->assertNotFound();
    $this->patch($approval)->assertForbidden();
    $this->get(route('platform.workspaces.show', $workspace))->assertForbidden();

    $this->actingAs($operator)->get(route('platform.workspaces.index'))->assertOk()->assertSee('1 pending approval');
    $this->get(route('platform.workspaces.show', $workspace))->assertOk()->assertSee('Cedar House')->assertSee('1 floor');
    $this->patch(route('platform.workspaces.buildings.approve', [$otherWorkspace, $building]))->assertNotFound();
    $workspace->update(['suspended_at' => now()]);
    $this->patch($approval)->assertForbidden();
    $workspace->update(['suspended_at' => null]);
    $this->patch($approval)->assertRedirect(route('platform.workspaces.show', $workspace))->assertSessionHas('status', 'Building approved.');
    $this->patch($approval)->assertSessionHas('status', 'Building is already approved.');
    $this->assertDatabaseHas('workspace_events', ['workspace_id' => $workspace->id, 'actor_id' => $operator->id, 'action' => 'building_approved']);
    expect($workspace->events()->where('action', 'building_approved')->count())->toBe(1);

    $this->actingAs($owner)->get(route('workspaces.index'))->assertOk()->assertSee($billing)->assertDontSee('Pending approval');
    $this->get($billing)->assertOk()->assertSee('Cedar House');
});

it('lets a super admin set audited subscription terms while only the owner sees workspace pricing', function () {
    $this->travelTo(now(config('app.billing_timezone'))->setDate(2026, 12, 3)->startOfDay());
    $owner = User::factory()->create();
    $otherOwner = User::factory()->create();
    $tenant = User::factory()->create();
    $operator = platformOperator();
    $workspace = Workspace::create(['name' => 'Cedar Group']);
    $other = Workspace::create(['name' => 'Other Group']);
    $workspace->memberships()->create(['user_id' => $owner->id, 'role' => WorkspaceRole::Admin]);
    $workspace->memberships()->create(['user_id' => $tenant->id, 'role' => WorkspaceRole::Tenant]);
    $other->memberships()->create(['user_id' => $otherOwner->id, 'role' => WorkspaceRole::Admin]);
    $url = route('platform.workspaces.subscription', $workspace);
    $terms = [
        'plan' => 'Cedar Portfolio', 'deployment' => 'hosted', 'interval' => 'monthly',
        'price' => '12500', 'setup_fee' => '2500', 'status' => 'active', 'renewal_date' => '2026-12-15',
    ];

    $this->actingAs($owner)->get(route('workspaces.index'))->assertSeeText('Unassigned');
    $this->patch($url, ['subscription' => $terms])->assertForbidden();
    $this->actingAs($tenant)->patch($url, ['subscription' => $terms])->assertForbidden();
    $this->actingAs($operator)->patch($url, ['subscription' => $terms])->assertRedirect(route('platform.workspaces.show', $workspace));
    $this->patch($url, ['subscription' => $terms])->assertRedirect(route('platform.workspaces.show', $workspace));

    $event = $workspace->events()->where('action', 'subscription_updated')->sole();
    expect($event->actor_id)->toBe($operator->id)
        ->and($event->details['before'])->toBeNull()
        ->and($event->details['after']['price'])->toBe(12500);

    $this->get(route('platform.workspaces.show', $workspace))->assertSeeText('Owner administrators')->assertSeeText($owner->email);
    $this->actingAs($owner)->get(route('workspaces.index'))
        ->assertSeeText('Cedar Portfolio')->assertSeeText('PKR 12,500')->assertSeeText('PKR 2,500');
    $this->actingAs($tenant)->get(route('workspaces.index'))->assertDontSeeText('Cedar Portfolio');
    $this->actingAs($otherOwner)->get(route('workspaces.index'))->assertDontSeeText('Cedar Portfolio');

    $this->travelTo(now(config('app.billing_timezone'))->setDate(2026, 12, 15)->startOfDay());
    $this->actingAs($owner)->get(route('workspaces.index'))->assertSeeText('Renewal due');
    $this->get(route('landlord.dashboard'))->assertOk();
    expect($workspace->fresh()->suspended_at)->toBeNull();
    $this->assertDatabaseCount('bills', 0);
});

it('validates plan prices and dates and supports an on-premises one-time license', function () {
    $workspace = Workspace::create(['name' => 'Cedar Group']);
    $operator = platformOperator();
    $url = route('platform.workspaces.subscription', $workspace);
    $terms = [
        'plan' => 'Local License', 'deployment' => 'on_premises', 'interval' => 'one_time',
        'price' => 100000, 'status' => 'active',
    ];

    $this->actingAs($operator)->patch($url, ['subscription' => array_replace($terms, ['price' => -1, 'status' => 'trial'])])
        ->assertSessionHasErrorsIn('subscription', ['subscription.price', 'subscription.renewal_date']);
    $this->patch($url, ['subscription' => array_replace($terms, ['interval' => 'yearly'])])
        ->assertSessionHasErrorsIn('subscription', ['subscription.renewal_date']);
    expect($workspace->fresh()->subscription)->toBeNull();

    $this->patch($url, ['subscription' => $terms])->assertRedirect(route('platform.workspaces.show', $workspace));
    expect($workspace->fresh()->subscription['renewal_date'])->toBeNull()
        ->and($workspace->fresh()->subscription['setup_fee'])->toBe(0);
});

it('provisions once and grants only the invited account an owner membership', function () {
    $owner = User::factory()->create(['email' => 'workspace-owner@example.com']);
    $other = User::factory()->create();
    $operator = platformOperator();
    $data = ['name' => 'Cedar Group', 'email' => $owner->email, 'provisioning_key' => (string) Str::uuid()];
    $this->actingAs($other)->post(route('platform.workspaces.store'), $data)->assertForbidden();
    $this->actingAs($operator)->get(route('platform.workspaces.index'))->assertOk();
    $this->post(route('platform.workspaces.store'), $data)->assertSessionHas('invite_url');
    $url = session('invite_url');
    $workspace = Workspace::sole();
    $this->post(route('platform.workspaces.store'), $data)->assertRedirect(route('platform.workspaces.show', $workspace));
    $this->assertDatabaseCount('workspace_invites', 1);
    $this->assertDatabaseCount('workspace_memberships', 0);
    $this->get(route('platform.workspaces.show', $workspace))->assertOk()->assertSee('Cedar Group');

    $this->actingAs($other)->post($url)->assertForbidden();
    $this->actingAs($owner)->get($url)->assertOk()->assertSee('Join Cedar Group');
    $this->post($url)->assertRedirect(route('workspaces.index'));
    $this->post($url)->assertGone();
    $this->get(route('workspaces.index'))->assertSee('Cedar Group · Active');
    $this->assertDatabaseHas('workspace_memberships', ['workspace_id' => $workspace->id, 'user_id' => $owner->id, 'role' => 'admin']);
    $this->assertDatabaseHas('workspace_events', ['workspace_id' => $workspace->id, 'actor_id' => $owner->id, 'action' => 'invite_accepted']);
});

it('retires superseded, revoked and expired invitation links', function () {
    $owner = User::factory()->create();
    $operator = platformOperator();
    $workspace = Workspace::create(['name' => 'Cedar Group']);
    $url = route('platform.workspaces.invite', $workspace);
    $this->actingAs($operator)->post($url, ['email' => $owner->email])->assertSessionHas('invite_url');
    $old = session('invite_url');
    $this->post($url, ['email' => $owner->email])->assertSessionHas('invite_url');
    $replacement = session('invite_url');
    $this->actingAs($owner)->get($old)->assertGone();
    $this->get($replacement)->assertOk();
    $last = $workspace->invites()->latest('id')->firstOrFail();
    $this->actingAs($operator)->patch(route('platform.workspaces.revoke', [$workspace, $last]))->assertRedirect();
    $this->post($url, ['email' => $owner->email])->assertSessionHas('invite_url');
    $expiring = session('invite_url');
    $this->actingAs($owner)->post($replacement)->assertGone();
    $this->travel(4)->days();
    $this->post($expiring)->assertGone();
    $this->assertDatabaseCount('workspace_memberships', 0);
});

it('suspends existing access and scheduled drafts without deleting invoices', function () {
    Storage::fake('local');
    $owner = User::factory()->create();
    $tenant = User::factory()->create();
    $operator = platformOperator();
    $workspace = Workspace::create(['name' => 'Cedar Group']);
    $workspace->memberships()->create(['user_id' => $owner->id, 'role' => WorkspaceRole::Admin]);
    $workspace->memberships()->create(['user_id' => $tenant->id, 'role' => WorkspaceRole::Tenant]);
    $building = $workspace->buildings()->create(['name' => 'House', 'user_id' => $owner->id]);
    $building->leases()->create(['tenant_id' => $tenant->id, 'floor' => 'Ground', 'starts_on' => '2026-11-01', 'rent' => 10000, 'due_day' => 10]);
    $bill = app(MonthlyBilling::class)->prepare($building, '2026-11')->bills()->sole();
    $bill->update(['status' => 'unpaid', 'payment_proof' => 'billing-proofs/transfer.pdf']);
    Storage::disk('local')->put($bill->payment_proof, 'proof');
    $proof = route('landlord.billing.proof', [$building, $bill]);
    $invoice = route('tenant.invoice.download', $bill);
    $status = route('platform.workspaces.status', $workspace);

    $this->actingAs($owner)->post(route('workspaces.select', $workspace))->assertRedirect();
    $export = route('workspaces.invoices.export', $workspace);
    $csv = $this->get($export);
    $csv->assertDownload("workspace-{$workspace->id}-invoices.csv");
    expect($csv->streamedContent())->toContain('2026-11,PKR,10000,10000,10000,unpaid');
    $this->get($proof)->assertDownload()->assertHeader('Cache-Control', 'no-store, private')
        ->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->actingAs($tenant)->get($invoice)->assertDownload();
    $this->actingAs($operator)->patch($status, ['status' => 'suspended'])->assertRedirect();
    $this->get($export)->assertForbidden();
    $this->actingAs($owner)->get($proof)->assertForbidden();
    $this->get($export)->assertForbidden();
    $this->actingAs($tenant)->get($invoice)->assertNotFound();
    $this->travelTo(now(config('app.billing_timezone'))->setDate(2026, 12, 2));
    $this->artisan('billing:prepare')->assertSuccessful();
    $this->assertDatabaseMissing('bills', ['month' => '2026-12']);
    expect(Bill::sole()->id)->toBe($bill->id);

    $this->actingAs($operator)->patch($status, ['status' => 'active'])->assertRedirect();
    $this->actingAs($owner)->get($proof)->assertDownload();
    $this->artisan('billing:prepare')->assertSuccessful();
    $this->assertDatabaseHas('bills', ['month' => '2026-12', 'workspace_id' => $workspace->id]);
});

it('limits audited support views to the approved operator and expiry window', function () {
    $owner = User::factory()->create();
    $tenant = User::factory()->create();
    $operator = platformOperator();
    $otherOperator = platformOperator();
    $workspace = Workspace::create(['name' => 'Cedar Group']);
    $other = Workspace::create(['name' => 'Maple Group']);
    $workspace->memberships()->create(['user_id' => $owner->id, 'role' => WorkspaceRole::Admin]);
    Bill::create(['workspace_id' => $workspace->id, 'tenant_id' => $tenant->id, 'month' => '2026-11', 'rent' => 11500, 'total' => 11500, 'currency' => 'PKR']);
    Bill::create(['workspace_id' => $other->id, 'tenant_id' => $tenant->id, 'month' => '2026-10', 'rent' => 45250, 'total' => 45250, 'currency' => 'PKR']);
    $request = route('platform.workspaces.support.request', $workspace);
    $this->actingAs($operator)->post($request, ['reason' => ''])->assertSessionHasErrors('reason');
    $this->post($request, ['reason' => 'Investigate the reported invoice balance.'])->assertRedirect();
    $grant = $workspace->supportGrants()->sole();
    $summary = route('platform.workspaces.support.summary', [$workspace, $grant]);
    $approve = route('workspaces.support.approve', [$workspace, $grant]);
    $this->get($summary)->assertForbidden();
    $this->patch($approve)->assertForbidden();
    $this->actingAs($owner)->get(route('workspaces.index'))->assertSee('Investigate the reported invoice balance.');
    $this->patch($approve)->assertRedirect();
    $this->actingAs($otherOperator)->get($summary)->assertForbidden();
    $this->actingAs($operator)->get($summary)->assertOk()->assertSee('PKR 11,500')->assertDontSee('45,250');
    $this->actingAs($owner)->get(route('workspaces.index'))->assertSee('Support Billing Summary Viewed');
    $this->patch(route('workspaces.support.revoke', [$workspace, $grant]))->assertRedirect();
    $this->actingAs($operator)->get($summary)->assertForbidden();

    $this->post($request, ['reason' => 'Verify the new customer report.'])->assertRedirect();
    $newGrant = $workspace->supportGrants()->latest('id')->firstOrFail();
    $this->actingAs($owner)->patch(route('workspaces.support.approve', [$workspace, $newGrant]))->assertRedirect();
    $this->travel(31)->minutes();
    $this->actingAs($operator)->get(route('platform.workspaces.support.summary', [$workspace, $newGrant]))->assertForbidden();
});

it('assigns an invited tenant to one building and keeps the original lease label after a unit rename', function () {
    $owner = User::factory()->create();
    $tenant = User::factory()->create();
    $otherTenant = User::factory()->create();
    $operator = platformOperator();
    $workspace = Workspace::create(['name' => 'Cedar Group']);
    $workspace->memberships()->create(['user_id' => $owner->id, 'role' => WorkspaceRole::Admin]);
    $building = $workspace->buildings()->create(['name' => 'House', 'user_id' => $owner->id]);
    $floor = $building->floors()->create(['floor_number' => 'Ground', 'type' => 'residential']);

    $this->actingAs($owner)->post(route('landlord.billing.invites.store', $building), ['email' => $tenant->email])->assertSessionHas('invite_url');
    $url = session('invite_url');
    $invite = $workspace->invites()->sole();
    $this->actingAs($operator)->get(route('platform.workspaces.show', $workspace))->assertDontSee($tenant->email);
    $this->patch(route('platform.workspaces.revoke', [$workspace, $invite]))->assertNotFound();
    $this->actingAs($tenant)->post($url)->assertRedirect(route('dashboard'));
    expect($tenant->fresh()->building_id)->toBe($building->id);
    $this->assertDatabaseHas('workspace_memberships', ['workspace_id' => $workspace->id, 'user_id' => $tenant->id, 'role' => 'tenant']);

    $otherTenant->update(['building_id' => $building->id]);
    $data = ['tenant_id' => $tenant->id, 'floor' => 'Ground', 'unit' => 'A', 'starts_on' => '2026-11-01', 'rent' => 10000, 'due_day' => 10];
    $this->actingAs($owner)->post(route('landlord.billing.lease', $building), $data)->assertSessionHasNoErrors();
    $lease = $building->leases()->sole();
    $unit = $floor->units()->sole();
    $this->patch(route('landlord.billing.units.update', [$building, $floor, $unit]), ['name' => 'Suite A'])->assertSessionHasNoErrors();
    expect($lease->fresh()->unit_id)->toBe($unit->id)
        ->and($lease->fresh()->location())->toBe('Ground / A')
        ->and($unit->fresh()->name)->toBe('Suite A');
    $this->post(route('landlord.billing.lease', $building), array_replace($data, ['tenant_id' => $otherTenant->id, 'unit' => 'Suite A']))->assertSessionHasErrors('starts_on');
});
