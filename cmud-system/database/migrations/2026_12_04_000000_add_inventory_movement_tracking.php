<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stocks', function (Blueprint $table): void {
            $table->foreignId('stock_category_id')->nullable()->after('branch_id')
                ->constrained('stock_categories')->restrictOnDelete();
            $table->boolean('is_active')->default(true)->after('reorder_level');
            $table->unique(['branch_id', 'item_code']);
        });

        Schema::table('stock_movements', function (Blueprint $table): void {
            $table->foreignId('source_branch_id')->nullable()->constrained('branches')->restrictOnDelete();
            $table->foreignId('destination_branch_id')->nullable()->constrained('branches')->restrictOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('transaction_key')->nullable()->unique();
        });

        Schema::create('asset_movements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('asset_id')->constrained('assets')->restrictOnDelete();
            $table->string('movement_type');
            $table->foreignId('source_branch_id')->nullable()->constrained('branches')->restrictOnDelete();
            $table->foreignId('destination_branch_id')->nullable()->constrained('branches')->restrictOnDelete();
            $table->foreignId('source_room_id')->nullable()->constrained('rooms')->nullOnDelete();
            $table->foreignId('destination_room_id')->nullable()->constrained('rooms')->nullOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason');
            $table->timestamp('movement_date');
            $table->text('notes')->nullable();
            $table->uuid('transaction_key')->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_movements');

        Schema::table('stock_movements', function (Blueprint $table): void {
            $table->dropUnique(['transaction_key']);
            $table->dropConstrainedForeignId('source_branch_id');
            $table->dropConstrainedForeignId('destination_branch_id');
            $table->dropConstrainedForeignId('recorded_by');
            $table->dropColumn('transaction_key');
        });

        Schema::table('stocks', function (Blueprint $table): void {
            $table->dropUnique(['branch_id', 'item_code']);
            $table->dropConstrainedForeignId('stock_category_id');
            $table->dropColumn('is_active');
        });
    }
};
