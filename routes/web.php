<?php

use App\Enums\WorkspaceRole;
use App\Http\Controllers\LandlordController;
use App\Http\Controllers\MonthlyBillingController;
use App\Http\Controllers\PlatformWorkspaceController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\TenantController;
use App\Http\Controllers\WorkspaceController;
use App\Http\Controllers\WorkspaceInviteController;
use App\Http\Controllers\WorkspaceSupportController;
use App\Http\Middleware\IsSuperAdmin;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
*/

Route::get('/', function () {
    return view('welcome');
});

// --- MAIN DASHBOARD ROUTE ---
Route::get('/dashboard', function () {
    if (Auth::user()->is_super_admin) {
        return redirect()->route('platform.workspaces.index');
    }

    // 1. If user is a Landlord, redirect to their panel
    if (Auth::user()->role === 'landlord') {
        return redirect()->route('landlord.dashboard');
    }

    if (Auth::user()->workspaceMemberships()->where('role', WorkspaceRole::Admin->value)->exists()) {
        return redirect()->route('workspaces.index');
    }

    // 2. If user is a Tenant, let the Controller handle the math
    return app(TenantController::class)->index();
})->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/workspaces', [WorkspaceController::class, 'index'])->name('workspaces.index');
    Route::post('/workspaces/{workspace}/select', [WorkspaceController::class, 'select'])->name('workspaces.select');
    Route::get('/workspaces/{workspace}/invoices.csv', [WorkspaceController::class, 'exportInvoices'])->name('workspaces.invoices.export');
    Route::patch('/workspaces/{workspace}/support/{grant}/approve', [WorkspaceSupportController::class, 'approve'])->name('workspaces.support.approve');
    Route::patch('/workspaces/{workspace}/support/{grant}/revoke', [WorkspaceSupportController::class, 'revoke'])->name('workspaces.support.revoke');
    Route::get('/workspace-invites/{token}', [WorkspaceInviteController::class, 'show'])
        ->where('token', '[a-f0-9]{64}')->middleware('throttle:30,1')->name('workspace-invites.show');
    Route::post('/workspace-invites/{token}', [WorkspaceInviteController::class, 'accept'])
        ->where('token', '[a-f0-9]{64}')->middleware('throttle:15,1')->name('workspace-invites.accept');
});

Route::middleware(['auth', 'verified', IsSuperAdmin::class])->prefix('platform/workspaces')
    ->name('platform.workspaces.')->controller(PlatformWorkspaceController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('/{workspace}', 'show')->name('show');
        Route::patch('/{workspace}/buildings/{building}/approve', 'approveBuilding')->whereNumber('building')->name('buildings.approve');
        Route::post('/{workspace}/invites', 'invite')->name('invite');
        Route::patch('/{workspace}/invites/{invite}/revoke', 'revoke')->name('revoke');
        Route::patch('/{workspace}/status', 'status')->name('status');
        Route::patch('/{workspace}/subscription', 'subscription')->name('subscription');
        Route::post('/{workspace}/support', [WorkspaceSupportController::class, 'requestGrant'])->name('support.request');
        Route::get('/{workspace}/support/{grant}', [WorkspaceSupportController::class, 'summary'])->name('support.summary');
    });

Route::middleware(['auth', 'verified'])->prefix('landlord')->name('landlord.')->group(function () {
    Route::prefix('building/{building}/billing')->name('billing.')->controller(MonthlyBillingController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/tenants', 'tenant')->name('tenant');
        Route::post('/tenant-invites', 'inviteTenant')->name('invites.store');
        Route::patch('/tenant-invites/{invite}/revoke', 'revokeTenantInvite')->name('invites.revoke');
        Route::post('/floors/{floor}/units', 'storeUnit')->name('units.store');
        Route::patch('/floors/{floor}/units/{unit}', 'updateUnit')->name('units.update');
        Route::post('/leases', 'lease')->name('lease');
        Route::patch('/leases/{lease}', 'end')->name('end');
        Route::post('/cycles', 'prepare')->name('prepare');
        Route::post('/cycles/{cycle}/publish', 'publish')->name('publish');
        Route::post('/cycles/{cycle}/draft', 'save')->name('save');
        Route::post('/invoices/{bill}/payments', 'payment')->name('payment');
        Route::patch('/invoices/{bill}/proof/reject', 'rejectProof')->name('proof.reject');
        Route::patch('/invoices/{bill}/payments/{payment}/reverse', 'reversePayment')->name('payment.reverse');
        Route::post('/invoices/{bill}/adjustments', 'adjust')->name('adjust');
        Route::patch('/invoices/{bill}/disputes/{dispute}', 'resolveDispute')->name('disputes.resolve');
        Route::get('/invoices/{bill}/proof/{payment?}', 'proof')->name('proof');
    });
});

// --- LANDLORD ROUTES ---
Route::middleware(['auth', 'verified', 'IsLandlord'])->prefix('landlord')->name('landlord.')->group(function () {

    Route::get('/dashboard', [LandlordController::class, 'dashboard'])->name('dashboard');

    // Buildings & Tenants
    Route::post('/building', [LandlordController::class, 'storeBuilding'])->name('building.store');
    Route::delete('/building/{id}', [LandlordController::class, 'destroyBuilding'])->name('building.destroy');
    Route::post('/tenant', [LandlordController::class, 'storeTenant'])->name('tenant.store');
    Route::delete('/tenant/{id}', [LandlordController::class, 'destroyTenant'])->name('tenant.destroy');

    // Bills
    Route::post('/bill', [LandlordController::class, 'storeBill'])->name('bill.store');
    Route::patch('/bill/{id}', [LandlordController::class, 'updateBillStatus'])->name('bill.status');
    Route::delete('/bill/{id}', [LandlordController::class, 'destroyBill'])->name('bill.destroy');

    // ✅ UNCOMMENTED THESE ROUTES TO FIX YOUR ERROR
    Route::get('/bill/{id}/edit', [LandlordController::class, 'editBill'])->name('bill.edit');
    Route::put('/bill/{id}', [LandlordController::class, 'updateBill'])->name('bill.update');

    // Proofs
    Route::get('/bill/{id}/proof/{field?}', [LandlordController::class, 'downloadProof'])->name('proof.download');

    // Settings
    Route::get('/settings', function () {
        return view('landlord.settings');
    })->name('settings');
});

// --- TENANT ROUTES ---
Route::middleware(['auth', 'verified'])->prefix('portal')->name('tenant.')->group(function () {

    // 1. Upload Payment Proof
    Route::post('/bill/{id}/upload', [TenantController::class, 'uploadProof'])->name('upload');

    // 2. Download Invoice PDF
    Route::get('/bill/{id}/pdf', [TenantController::class, 'downloadInvoice'])->name('invoice.download');
    Route::get('/bill/{id}/proof/{field}', [TenantController::class, 'downloadUtilityProof'])->name('proof.download');
    Route::post('/bill/{id}/disputes', [TenantController::class, 'dispute'])->name('disputes.store');

    // 3. Optional: Reviews
    Route::post('/review', [TenantController::class, 'submitReview'])->name('review.store');
});

// --- PROFILE ROUTES ---
Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    Route::patch('/profile/theme', [ProfileController::class, 'updateTheme'])->name('profile.theme');
});

require __DIR__.'/auth.php';
