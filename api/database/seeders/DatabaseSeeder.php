<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RolePermissionSeeder::class,
            PlanSeeder::class,
        ]);

        if (app()->environment(['local', 'testing']) || config('eduverse.seed_demo')) {
            $this->call(DemoSeeder::class);
        }
    }
}
