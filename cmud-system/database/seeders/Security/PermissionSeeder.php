<?php

namespace Database\Seeders\Security;

use App\Models\Security\Permission;
use Illuminate\Database\Seeder;

class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        // Keep dashboard chart access independently grantable in User Control.
        foreach ([
            'dashboard.view' => ['Dashboard access', 'Open the dashboard and view its summary metrics.'],
            'dashboard.admission_analytics.view' => ['View admission analytics', 'View admission analytics charts on the dashboard.'],
            'dashboard.revenue_analytics.view' => ['View revenue analytics', 'View revenue analytics charts on the dashboard.'],
        ] as $key => [$label, $description]) {
            Permission::query()->updateOrCreate(
                ['name' => $key, 'guard_name' => 'web'],
                ['label' => $label, 'description' => $description],
            );
        }
    }
}
