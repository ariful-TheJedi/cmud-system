<?php

namespace Database\Seeders\Setup;

use Illuminate\Database\Seeder;

class SetupSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            PermissionSeeder::class,
            InstituteSetupSeeder::class,
            AcademySetupSeeder::class,
            PaymentMethodSeeder::class,
        ]);
    }
}
