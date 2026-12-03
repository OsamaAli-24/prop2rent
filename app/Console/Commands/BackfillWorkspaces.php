<?php

namespace App\Console\Commands;

use App\Enums\WorkspaceRole;
use App\Models\Bill;
use App\Models\BillingCycle;
use App\Models\BillPayment;
use App\Models\Building;
use App\Models\Lease;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMembership;
use App\Services\InvoiceProofs;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class BackfillWorkspaces extends Command
{
    protected $signature = 'workspaces:backfill {--apply : Write the verified ownership assignments}';

    protected $description = 'Report existing billing ownership and optionally backfill workspaces';

    public function handle(): int
    {
        return DB::transaction(function () {
            if ($this->option('apply')) {
                Building::query()->orderBy('id')->lockForUpdate()->get(['id']);
            }

            return $this->backfill($this->option('apply'));
        });
    }

    private function backfill(bool $apply): int
    {
        $users = User::query()->get(['id', 'role', 'building_id', 'name'])->keyBy('id');
        $buildings = Building::query()->get()->keyBy('id');
        $leases = Lease::query()->get(['id', 'building_id', 'tenant_id'])->keyBy('id');
        $cycles = BillingCycle::query()->get(['id', 'building_id'])->keyBy('id');
        $existing = Workspace::query()->whereNotNull('legacy_owner_id')->pluck('id', 'legacy_owner_id');
        $errors = [];
        $scope = [];
        $owners = [];
        $members = [];
        $assignments = [];

        foreach ($buildings as $building) {
            if ($building->workspace_id !== null) {
                $scope[$building->id] = 'workspace:'.$building->workspace_id;

                continue;
            }

            $user = $users->get($building->user_id);
            if ($user?->role !== 'landlord') {
                $errors[] = "Building #{$building->id}: no valid legacy landlord.";

                continue;
            }

            $existingWorkspace = $existing->get($user->id);
            if ($existingWorkspace && ! WorkspaceMembership::query()->where('workspace_id', $existingWorkspace)
                ->where('user_id', $user->id)->where('role', WorkspaceRole::Admin->value)->exists()) {
                $errors[] = "Building #{$building->id}: legacy owner has no admin membership in the existing workspace.";

                continue;
            }

            $key = $existingWorkspace ? 'workspace:'.$existingWorkspace : 'legacy:'.$user->id;
            $scope[$building->id] = $key;
            $owners[$key] = $user;
        }

        $leaseScopes = [];
        foreach ($leases as $lease) {
            $key = $scope[$lease->building_id] ?? null;
            if (! $key || ! $users->has($lease->tenant_id)) {
                $errors[] = "Lease #{$lease->id}: building scope or tenant is missing.";

                continue;
            }

            $leaseScopes[$lease->tenant_id][$key] = true;
            if ($buildings[$lease->building_id]->workspace_id === null) {
                $members[$key][$lease->tenant_id] = WorkspaceRole::Tenant;
            }
        }

        foreach ($users as $user) {
            $key = $scope[$user->building_id] ?? null;
            if ($key && $user->role === 'tenant' && $buildings[$user->building_id]->workspace_id === null) {
                $members[$key][$user->id] = WorkspaceRole::Tenant;
            }
        }

        $billCount = 0;
        $proofCount = 0;
        $totals = [];
        Bill::query()->eachById(function (Bill $bill) use ($users, $leases, $cycles, $scope, $leaseScopes, &$errors, &$assignments, &$billCount, &$proofCount, &$totals) {
            $billCount++;
            $totals[$bill->currency] = ($totals[$bill->currency] ?? 0) + $bill->total;
            $tenant = $users->get($bill->tenant_id);
            $key = null;

            if ($bill->lease_id !== null || $bill->billing_cycle_id !== null) {
                $lease = $leases->get($bill->lease_id);
                $cycle = $cycles->get($bill->billing_cycle_id);
                if ($lease && $cycle && $lease->tenant_id === $bill->tenant_id && $lease->building_id === $cycle->building_id) {
                    $key = $scope[$lease->building_id] ?? null;
                }
            } elseif ($bill->workspace_id !== null) {
                $key = 'workspace:'.$bill->workspace_id;
            } else {
                $candidate = $scope[$tenant?->building_id] ?? null;
                $knownLeaseScopes = $leaseScopes[$bill->tenant_id] ?? [];
                if ($candidate && array_diff(array_keys($knownLeaseScopes), [$candidate]) === []) {
                    $key = $candidate;
                }
            }

            if (! $tenant || ! $key || ($bill->workspace_id !== null && $key !== 'workspace:'.$bill->workspace_id)) {
                $errors[] = "Invoice #{$bill->id}: ownership is missing, inconsistent or ambiguous.";
            } elseif ($bill->workspace_id === null) {
                $assignments[$bill->id] = $key;
            }

            foreach (['payment_proof', 'electricity_proof', 'water_proof', 'gas_proof', 'internet_proof'] as $field) {
                if ($bill->{$field}) {
                    $proofCount++;
                    if (! app(InvoiceProofs::class)->disk($bill->{$field})->exists($bill->{$field})) {
                        $errors[] = "Invoice #{$bill->id} {$field}: stored file is missing.";
                    }
                }
            }
        });

        BillPayment::query()->whereNotNull('proof_path')->eachById(function (BillPayment $payment) use (&$errors, &$proofCount) {
            $proofCount++;
            $this->checkProof('local', $payment->proof_path, "Payment #{$payment->id} proof", $errors);
        });

        $this->line(sprintf('Inventory: %d buildings, %d leases, %d invoices, %d payments, %d proof references.',
            $buildings->count(), $leases->count(), $billCount, BillPayment::query()->count(), $proofCount));
        ksort($totals);
        foreach ($totals as $currency => $total) {
            $this->line("Invoice totals ({$currency}): {$total}");
        }

        if ($errors !== []) {
            foreach ($errors as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $pendingBuildings = $buildings->whereNull('workspace_id');
        $this->line(sprintf('Pending ownership: %d buildings and %d invoices.', $pendingBuildings->count(), count($assignments)));
        if (! $apply) {
            $this->info('Dry run only. No records changed.');

            return self::SUCCESS;
        }

        $workspaceIds = [];
        foreach ($owners as $key => $user) {
            $workspace = Workspace::query()->firstOrCreate(['legacy_owner_id' => $user->id], ['name' => $user->name]);
            $workspaceIds[$key] = $workspace->id;
            $workspace->memberships()->firstOrCreate(['user_id' => $user->id], ['role' => WorkspaceRole::Admin]);
        }

        foreach ($members as $key => $tenants) {
            $workspace = Workspace::query()->findOrFail($workspaceIds[$key]);
            foreach ($tenants as $tenantId => $role) {
                $workspace->memberships()->firstOrCreate(['user_id' => $tenantId], ['role' => $role]);
            }
        }

        foreach ($pendingBuildings as $building) {
            $building->workspace_id = $workspaceIds[$scope[$building->id]];
            $building->save();
        }

        foreach ($assignments as $billId => $key) {
            $workspaceId = $workspaceIds[$key] ?? (int) substr($key, strlen('workspace:'));
            Bill::query()->whereKey($billId)->update(['workspace_id' => $workspaceId]);
        }

        $this->info('Workspace ownership backfilled.');

        return self::SUCCESS;
    }

    private function checkProof(string $disk, string $path, string $label, array &$errors): void
    {
        if (! Storage::disk($disk)->exists($path)) {
            $errors[] = "{$label}: stored file is missing.";
        }
    }
}
