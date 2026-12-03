<?php

use App\Models\Bill;
use App\Models\Building;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

it('moves a referenced public attachment without breaking the authorized download', function () {
    Storage::fake('public');
    Storage::fake('local');
    $owner = User::factory()->create(['role' => 'landlord']);
    $building = Building::create(['name' => 'Spruce House', 'user_id' => $owner->id]);
    $tenant = User::factory()->create(['building_id' => $building->id]);
    $path = 'utility_proofs/october.pdf';
    Storage::disk('public')->put($path, 'October electricity bill');
    $bill = Bill::create([
        'tenant_id' => $tenant->id, 'month' => 'Oct 2026', 'rent' => 9000, 'total' => 10000,
        'currency' => 'PKR', 'electricity_proof' => $path,
    ]);
    $this->artisan('workspaces:backfill', ['--apply' => true])->assertSuccessful();
    $this->artisan('billing:privatize-proofs')->expectsOutput('Referenced public copies to relocate: 1.')->assertSuccessful();
    Storage::disk('public')->assertExists($path);
    Storage::disk('local')->assertMissing($path);

    $this->artisan('billing:privatize-proofs', ['--apply' => true])->assertSuccessful();
    $this->artisan('billing:privatize-proofs', ['--apply' => true])->expectsOutput('Referenced public copies to relocate: 0.')->assertSuccessful();
    Storage::disk('public')->assertMissing($path);
    expect(Storage::disk('local')->get($path))->toBe('October electricity bill');
    $this->artisan('workspaces:backfill')->assertSuccessful();

    $route = route('tenant.proof.download', [$bill->id, 'electricity_proof']);
    $response = $this->actingAs($tenant)->get($route);
    $response->assertDownload('october.pdf');
    expect($response->streamedContent())->toBe('October electricity bill');
    $this->actingAs(User::factory()->create())->get($route)->assertNotFound();
    $this->actingAs($owner)->get(route('landlord.proof.download', [$bill->id, 'electricity_proof']))->assertDownload('october.pdf');
});
