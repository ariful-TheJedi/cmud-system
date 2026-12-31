<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Keep every original and reissue delivery without overwriting the certificate. */
    public function up(): void
    {
        Schema::table('certificate_reissue_requests', function (Blueprint $table): void {
            // PostgreSQL requires a unique parent key for the matching-certificate foreign key.
            $table->unique(['id', 'original_certificate_id'], 'cert_reissue_id_original_unique');
        });

        Schema::create('certificate_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('certificate_id')->constrained('certificates')->restrictOnDelete();
            // A null application identifies the original certificate delivery.
            $table->foreignId('certificate_reissue_request_id')->nullable();
            $table->timestamp('delivered_at');
            $table->string('received_by');
            $table->foreignId('delivered_by')->constrained('users')->restrictOnDelete();
            $table->string('delivery_method', 50);
            $table->string('delivery_reference')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            // A request cannot deliver a different student's or semester's certificate.
            $table->foreign(['certificate_reissue_request_id', 'certificate_id'], 'cert_deliveries_reissue_certificate_fk')
                ->references(['id', 'original_certificate_id'])->on('certificate_reissue_requests')->restrictOnDelete();
            $table->unique('certificate_reissue_request_id', 'cert_deliveries_reissue_unique');
            $table->index(['certificate_id', 'delivered_at'], 'cert_deliveries_certificate_date_index');
            $table->index(['delivered_by', 'delivered_at'], 'cert_deliveries_staff_date_index');
        });

        // Nullable application IDs permit many reissues but only one original delivery.
        DB::statement('CREATE UNIQUE INDEX cert_deliveries_original_unique ON certificate_deliveries (certificate_id) WHERE certificate_reissue_request_id IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('certificate_deliveries');
        Schema::table('certificate_reissue_requests', function (Blueprint $table): void {
            $table->dropUnique('cert_reissue_id_original_unique');
        });
    }
};
