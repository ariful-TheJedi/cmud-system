<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Each reissue has its own print step; the original certificate already has printed_at.
        Schema::table('certificate_reissue_requests', function (Blueprint $table): void {
            $table->timestamp('printed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('certificate_reissue_requests', fn (Blueprint $table) => $table->dropColumn('printed_at'));
    }
};
