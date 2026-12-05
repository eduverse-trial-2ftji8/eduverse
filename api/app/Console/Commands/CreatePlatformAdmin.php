<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class CreatePlatformAdmin extends Command
{
    protected $signature = 'eduverse:create-admin {--email=} {--password=} {--name=Platform Owner}';

    protected $description = 'Create or update the platform Super Admin (reads ADMIN_EMAIL / ADMIN_PASSWORD when options are omitted)';

    public function handle(): int
    {
        $email = $this->option('email') ?: env('ADMIN_EMAIL');
        $password = $this->option('password') ?: env('ADMIN_PASSWORD');

        if (! $email || ! $password) {
            $this->warn('ADMIN_EMAIL / ADMIN_PASSWORD not set, skipping admin creation.');

            return self::SUCCESS;
        }
        if (strlen($password) < 12) {
            $this->error('ADMIN_PASSWORD must be at least 12 characters.');

            return self::FAILURE;
        }

        $user = User::updateOrCreate(
            ['email' => $email],
            ['name' => $this->option('name'), 'password' => $password, 'is_platform_staff' => true, 'email_verified_at' => now()]
        );
        $role = \App\Models\Role::where('name', 'super_admin')->where('scope', 'platform')->first();
        if ($role) {
            $user->roles()->syncWithoutDetaching([$role->id => ['tenant_id' => null]]);
        }
        $this->info("Platform admin ready: {$email}");

        return self::SUCCESS;
    }
}
