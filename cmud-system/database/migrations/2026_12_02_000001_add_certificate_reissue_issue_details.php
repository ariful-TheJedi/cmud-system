<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('certificate_reissue_requests', function (Blueprint $table): void {
            // Preserve the staff-recorded reissue event after a later delivery updates the request.
            $table->timestamp('reissued_at')->nullable();
            $table->foreignId('reissued_by')->nullable()->constrained('users')->restrictOnDelete();
        });

    }

    public function down(): void
    {
        Schema::table('certificate_reissue_requests', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('reissued_by');
            $table->dropColumn('reissued_at');
        });

    }
};
