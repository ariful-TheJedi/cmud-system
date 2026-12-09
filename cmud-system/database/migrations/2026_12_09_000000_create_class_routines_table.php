<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Store each weekly routine as a record with its class sessions in JSON. */
    public function up(): void
    {
        Schema::create('class_routines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institute_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name');
            $table->string('routine_type', 30);
            $table->string('status', 20)->default('draft');
            $table->date('start_date');
            $table->json('entries');
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            // A week can hold one draft and one published record per routine type.
            $table->unique(
                ['institute_id', 'start_date', 'routine_type', 'status'],
                'class_routines_week_type_status_unique',
            );
        });
    }

    /** Remove weekly routine records. */
    public function down(): void
    {
        Schema::dropIfExists('class_routines');
    }
};
