<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Register permissions used by the independent Class Room module. */
    public function up(): void
    {
        $permissions = [
            'institute.class_rooms.view' => 'View class rooms and their equipment',
            'institute.class_rooms.create' => 'Create a class room',
            'institute.class_rooms.update' => 'Update a class room',
            'institute.class_rooms.delete' => 'Delete a class room without assigned assets',
        ];
        $now = now();
        DB::table('permissions')->insertOrIgnore(array_map(
            fn (string $label, string $name): array => [
                'name' => $name,
                'guard_name' => 'web',
                'label' => $label,
                'description' => null,
                'permission_group_id' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            array_values($permissions),
            array_keys($permissions),
        ));
    }

    public function down(): void
    {
        // Keep permissions and any user grants intact when rolling back this feature.
    }
};
