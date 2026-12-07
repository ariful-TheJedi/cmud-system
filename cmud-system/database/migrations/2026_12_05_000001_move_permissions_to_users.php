<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Replace group-based permission assignment with direct user assignments. */
    public function up(): void
    {
        Schema::create('user_permissions', function (Blueprint $table): void {
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained('permissions')->cascadeOnDelete();
            $table->primary(['user_id', 'permission_id']);
            $table->index(['permission_id', 'user_id']);
        });

        // Preserve current effective access by copying each user's group permissions.
        DB::table('user_permissions')->insertUsing(
            ['user_id', 'permission_id'],
            DB::table('users')
                ->join('permissions', 'permissions.permission_group_id', '=', 'users.permission_group_id')
                ->select(['users.id', 'permissions.id'])
                ->distinct(),
        );

        // Retain the legacy column but make it unused by the direct-assignment design.
        Schema::table('permissions', function (Blueprint $table): void {
            $table->foreignId('permission_group_id')->nullable()->change();
        });
        DB::table('users')->update(['permission_group_id' => null]);
        DB::table('permissions')->update(['permission_group_id' => null]);

        // SQLite cannot drop named foreign keys with ALTER TABLE. Keep the now-unused,
        // fully nulled legacy references there so the test schema remains valid; production
        // drivers detach them and remove the obsolete group table as intended.
        if (Schema::getConnection()->getDriverName() !== 'sqlite') {
            $this->dropForeignKeysForColumn('users', 'permission_group_id');
            $this->dropForeignKeysForColumn('permissions', 'permission_group_id');
            Schema::drop('permission_groups');
        }
    }

    /** Restore a minimal legacy group table and foreign keys for migration rollback. */
    public function down(): void
    {
        if (! Schema::hasTable('permission_groups')) {
            Schema::create('permission_groups', function (Blueprint $table): void {
                $table->id();
                $table->string('name', 100)->unique();
                $table->text('description')->nullable();
                $table->timestamp('created_at');
                $table->timestamp('updated_at');
            });
        }

        // Recreate placeholder groups for any legacy IDs still stored on existing rows.
        $groupIds = DB::table('users')->whereNotNull('permission_group_id')->pluck('permission_group_id')
            ->merge(DB::table('permissions')->pluck('permission_group_id'))
            ->unique();

        foreach ($groupIds as $groupId) {
            DB::table('permission_groups')->insert([
                'id' => $groupId,
                'name' => 'legacy-group-' . $groupId,
                'description' => 'Restored placeholder during rollback.',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $fallbackGroupId = $groupIds->first();
        if ($fallbackGroupId === null) {
            $fallbackGroupId = DB::table('permission_groups')->insertGetId([
                'name' => 'legacy-unassigned',
                'description' => 'Fallback group restored during rollback.',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        DB::table('permissions')->whereNull('permission_group_id')->update(['permission_group_id' => $fallbackGroupId]);
        DB::table('users')->whereNull('permission_group_id')->update(['permission_group_id' => $fallbackGroupId]);

        Schema::table('permissions', function (Blueprint $table): void {
            $table->foreignId('permission_group_id')->nullable(false)->change();
        });

        if (Schema::getConnection()->getDriverName() !== 'sqlite') {
            Schema::table('users', function (Blueprint $table): void {
                $table->foreign('permission_group_id', 'legacy_users_permission_group_fk')
                    ->references('id')->on('permission_groups')->restrictOnDelete();
            });

            Schema::table('permissions', function (Blueprint $table): void {
                $table->foreign('permission_group_id', 'legacy_permissions_permission_group_fk')
                    ->references('id')->on('permission_groups')->restrictOnDelete();
            });
        }

        Schema::dropIfExists('user_permissions');
    }

    /** Drop the actual database constraint name instead of assuming how it was generated. */
    private function dropForeignKeysForColumn(string $tableName, string $columnName): void
    {
        foreach (Schema::getForeignKeys($tableName) as $foreignKey) {
            if (
                in_array($columnName, $foreignKey['columns'], true)
                && $foreignKey['foreign_table'] === 'permission_groups'
            ) {
                Schema::table($tableName, function (Blueprint $table) use ($foreignKey): void {
                    $table->dropForeign($foreignKey['name']);
                });
            }
        }
    }
};
