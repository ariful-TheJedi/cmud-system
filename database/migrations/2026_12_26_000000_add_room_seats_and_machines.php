<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Store classroom seating and machine inventory alongside existing room details. */
    public function up(): void
    {
        Schema::table('rooms', function (Blueprint $table): void {
            $table->unsignedInteger('seat_count')->default(0)->after('capacity');
            $table->json('machines')->nullable()->after('seat_count');
            $table->text('note')->nullable()->after('description');
        });
    }

    /** Remove classroom-only details while preserving existing room records. */
    public function down(): void
    {
        Schema::table('rooms', function (Blueprint $table): void {
            $table->dropColumn(['seat_count', 'machines', 'note']);
        });
    }
};
