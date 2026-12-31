<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Add explicit branch scope and selected-branch assignments for user access control. */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            // Existing users retain their current branch restriction by default.
            $table->string('branch_access_mode', 20)->default('assigned');
        });

        Schema::create('user_branches', function (Blueprint $table): void {
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->primary(['user_id', 'branch_id']);
            $table->index(['branch_id', 'user_id']);
        });

        // Preserve each regular user's existing single-branch scope in the new assignment table.
        DB::table('users')
            ->where('is_super_admin', false)
            ->whereNotNull('branch_id')
            ->orderBy('id')
            ->chunkById(500, function ($users): void {
                $assignments = $users->map(fn ($user): array => [
                    'user_id' => $user->id,
                    'branch_id' => $user->branch_id,
                ])->all();

                DB::table('user_branches')->insertOrIgnore($assignments);
            });
    }

    /** Remove the multi-branch access structure and its explicit scope setting. */
    public function down(): void
    {
        Schema::dropIfExists('user_branches');

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('branch_access_mode');
        });
    }
};
