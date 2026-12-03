<?php

use App\Enums\WorkspaceRole;
use App\Models\Bill;
use App\Models\Building;
use App\Models\User;
use App\Models\Workspace;
use App\Services\MonthlyBilling;
use Illuminate\Support\Facades\Storage;

function workspaceLegacyInvoice(string $buildingName): array
{
    $owner = User::factory()->create(['role' => 'landlord']);
    $building = Building::create(['user_id' => $owner->id, 'name' => $buildingName]);
    $tenant = User::factory()->create(['role' => 'tenant', 'building_id' => $building->id]);
    $building->leases()->create([
        'tenant_id' => $tenant->id, 'floor' => 'First', 'unit' => 'A',
        'starts_on' => '2026-11-01', 'rent' => 10000, 'due_day' => 10,
    ]);
    $cycle = app(MonthlyBilling::class)->prepare($building, '2026-11');
    $bill = $cycle->bills()->sole();
    $path = "billing-proofs/transfer-{$bill->id}.pdf";
    Storage::disk('local')->put($path, "proof for {$buildingName}");
    $bill->update(['status' => 'pending', 'payment_proof' => $path]);

    return [$owner, $building, $tenant, $bill];
}

it('rehearses and repeats the backfill without changing invoice amounts or proof files', function () {
    Storage::fake('local');
    [$owner, $building, $tenant, $bill] = workspaceLegacyInvoice('Cedar House');
    $payment = $bill->payments()->create(['amount' => 2500, 'reference' => 'BANK-001']);
    $legacy = Bill::create([
        'tenant_id' => $tenant->id, 'month' => 'Oct 2026', 'rent' => 9000,
        'total' => 9000, 'currency' => 'PKR', 'status' => 'unpaid',
    ]);

    $this->artisan('workspaces:backfill')
        ->expectsOutput('Inventory: 1 buildings, 1 leases, 2 invoices, 1 payments, 1 proof references.')
        ->expectsOutput('Invoice totals (PKR): 19000')
        ->expectsOutput('Pending ownership: 1 buildings and 2 invoices.')
        ->expectsOutput('Dry run only. No records changed.')
        ->assertSuccessful();
    $this->assertDatabaseCount('workspaces', 0);
    expect($bill->fresh()->workspace_id)->toBeNull();

    $this->artisan('workspaces:backfill', ['--apply' => true])->assertSuccessful();
    $workspace = Workspace::sole();
    expect($building->fresh()->workspace_id)->toBe($workspace->id)
        ->and($bill->fresh()->workspace_id)->toBe($workspace->id)
        ->and($legacy->fresh()->workspace_id)->toBe($workspace->id)
        ->and($bill->fresh()->balance())->toBe(7500)
        ->and($payment->fresh()->amount)->toBe(2500)
        ->and(Storage::disk('local')->get($bill->payment_proof))->toBe('proof for Cedar House');
    $this->assertDatabaseHas('workspace_memberships', ['workspace_id' => $workspace->id, 'user_id' => $owner->id, 'role' => 'admin']);
    $this->assertDatabaseHas('workspace_memberships', ['workspace_id' => $workspace->id, 'user_id' => $tenant->id, 'role' => 'tenant']);

    $workspace->memberships()->where('user_id', $owner->id)->delete();
    $this->artisan('workspaces:backfill', ['--apply' => true])->expectsOutput('Pending ownership: 0 buildings and 0 invoices.')->assertSuccessful();
    $this->assertDatabaseCount('workspaces', 1);
    $this->assertDatabaseMissing('workspace_memberships', ['workspace_id' => $workspace->id, 'user_id' => $owner->id]);

    $late = Building::create(['user_id' => $owner->id, 'name' => 'Unmigrated building']);
    $this->artisan('workspaces:backfill', ['--apply' => true])
        ->expectsOutput("Building #{$late->id}: legacy owner has no admin membership in the existing workspace.")
        ->assertFailed();
    expect($late->fresh()->workspace_id)->toBeNull();
    $this->assertDatabaseMissing('workspace_memberships', ['workspace_id' => $workspace->id, 'user_id' => $owner->id]);
});

it('reports missing proof and ambiguous legacy ownership without applying a partial migration', function () {
    Storage::fake('local');
    [, , $tenant, $bill] = workspaceLegacyInvoice('Cedar House');
    [, $other] = workspaceLegacyInvoice('Maple House');
    $tenant->update(['building_id' => $other->id]);
    $legacy = Bill::create([
        'tenant_id' => $tenant->id, 'month' => 'Oct 2026', 'rent' => 9000,
        'total' => 9000, 'currency' => 'PKR', 'status' => 'unpaid',
    ]);
    Storage::disk('local')->delete($bill->payment_proof);

    $this->artisan('workspaces:backfill', ['--apply' => true])
        ->expectsOutput("Invoice #{$bill->id} payment_proof: stored file is missing.")
        ->expectsOutput("Invoice #{$legacy->id}: ownership is missing, inconsistent or ambiguous.")
        ->assertFailed();
    $this->assertDatabaseCount('workspaces', 0);
    $this->assertDatabaseCount('workspace_memberships', 0);
});

it('checks workspace membership and session selection whenever billing or a proof is opened', function () {
    Storage::fake('local');
    [$ownerA, $buildingA, $tenantA, $billA] = workspaceLegacyInvoice('Cedar House');
    [$ownerB, $buildingB, , $billB] = workspaceLegacyInvoice('Maple House');
    $this->artisan('workspaces:backfill', ['--apply' => true])->assertSuccessful();
    $workspaceA = $buildingA->fresh()->workspace;
    $workspaceB = $buildingB->fresh()->workspace;
    $proofA = route('landlord.billing.proof', [$buildingA, $billA]);
    $proofB = route('landlord.billing.proof', [$buildingB, $billB]);

    $this->actingAs($ownerA)->get($proofA)->assertDownload();
    $this->get(route('landlord.billing.proof', [$buildingA, $billB]))->assertNotFound();
    $this->get($proofB)->assertForbidden();
    $this->post(route('workspaces.select', $workspaceB))->assertForbidden();
    $this->post(route('landlord.billing.prepare', $buildingB), ['month' => '2026-12'])->assertForbidden();
    $this->actingAs($tenantA)->get($proofA)->assertForbidden();
    $this->get(route('tenant.invoice.download', $billA))->assertDownload('Invoice-2026-11.pdf');
    $this->get(route('tenant.invoice.download', $billB))->assertNotFound();
    $workspaceA->memberships()->where('user_id', $tenantA->id)->delete();
    $this->get(route('tenant.invoice.download', $billA))->assertNotFound();

    $delegated = User::factory()->create(['role' => 'tenant']);
    $workspaceA->memberships()->create(['user_id' => $delegated->id, 'role' => WorkspaceRole::Admin]);
    $workspaceB->memberships()->create(['user_id' => $delegated->id, 'role' => WorkspaceRole::Admin]);
    $this->actingAs($delegated)->get($proofA)->assertForbidden();
    $this->post(route('workspaces.select', $workspaceB))->assertRedirect(route('workspaces.index'));
    $this->get(route('workspaces.index'))->assertSee('Maple House')->assertDontSee('Cedar House');
    $this->get($proofB)->assertDownload();
    $this->get($proofA)->assertForbidden();
    $this->get(route('landlord.dashboard'))->assertOk()->assertSee('Maple House')->assertDontSee('Cedar House');
    $otherMembership = $workspaceB->memberships()->where('user_id', $delegated->id)->sole();
    $otherMembership->delete();
    $this->get($proofB)->assertForbidden();

    $superAdmin = User::factory()->create(['role' => 'landlord']);
    $superAdmin->forceFill(['is_super_admin' => true])->save();
    $this->actingAs($superAdmin)->get($proofA)->assertForbidden();
    $this->actingAs($ownerB)->withSession(['admin_workspace_id' => $workspaceB->id])->get($proofB)->assertDownload();
});

it('bootstraps exactly the intended installation admin without giving them customer access', function () {
    Storage::fake('local');
    [$owner, $building, $tenant, $bill] = workspaceLegacyInvoice('Cedar House');
    $this->artisan('workspaces:backfill', ['--apply' => true])->assertSuccessful();
    $operator = User::factory()->create();
    $another = User::factory()->create();

    $this->artisan('workspaces:bootstrap-admin', ['email' => $tenant->email])->assertFailed();
    $this->artisan('workspaces:bootstrap-admin', ['email' => $operator->email])->assertSuccessful();
    $this->artisan('workspaces:bootstrap-admin', ['email' => $operator->email])->assertSuccessful();
    $this->artisan('workspaces:bootstrap-admin', ['email' => $another->email])->assertFailed();
    $this->artisan('billing:grant-landlord', ['email' => $operator->email])->assertFailed();

    expect($operator->fresh()->is_super_admin)->toBeTrue()
        ->and($owner->fresh()->is_super_admin)->toBeFalse()
        ->and($another->fresh()->is_super_admin)->toBeFalse();
    $this->actingAs($operator)->get(route('landlord.billing.proof', [$building, $bill]))->assertForbidden();
    $this->get(route('landlord.dashboard'))->assertForbidden();
});
