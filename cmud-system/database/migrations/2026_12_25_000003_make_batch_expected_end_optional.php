<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('batches', function (Blueprint $table): void {
            $table->date('expected_ends_on')->nullable()->change();
        });
    }

    public function down(): void
    {
        DB::table('batches')->whereNull('expected_ends_on')->update([
            'expected_ends_on' => DB::raw('starts_on'),
        ]);

        Schema::table('batches', function (Blueprint $table): void {
            $table->date('expected_ends_on')->nullable(false)->change();
        });
    }
};
