<?php

namespace App\Console\Commands;

use App\Models\Bill;
use App\Models\Lease;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BootstrapSuperAdmin extends Command
{
    protected $signature = 'workspaces:bootstrap-admin {email : Email of a dedicated registered account}';

    protected $description = 'Grant installation access to the first super admin';

    public function handle(): int
    {
        return DB::transaction(function () {
            User::query()->orderBy('id')->lockForUpdate()->first(['id']);
            $user = User::query()->where('email', $this->argument('email'))->first();
            if (! $user) {
                $this->error('Register the dedicated super admin account first.');

                return self::FAILURE;
            }

            if ($user->is_super_admin) {
                $this->info('This account is already an installation super admin.');

                return self::SUCCESS;
            }

            if (User::query()->where('is_super_admin', true)->exists()) {
                $this->error('This installation already has a super admin.');

                return self::FAILURE;
            }

            if ($user->role === 'landlord' || $user->building_id || $user->workspaceMemberships()->exists()
                || Lease::query()->where('tenant_id', $user->id)->exists()
                || Bill::query()->where('tenant_id', $user->id)->exists()) {
                $this->error('Use a separate account with no property or tenant assignments.');

                return self::FAILURE;
            }

            $user->forceFill(['is_super_admin' => true])->save();
            $this->info('Installation super admin access granted.');

            return self::SUCCESS;
        }, attempts: 3);
    }
}
