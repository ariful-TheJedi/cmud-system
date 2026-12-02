<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Allow certificate issuance to be tracked before document templates are implemented. */
    public function up(): void
    {
        DB::statement('ALTER TABLE certificates ALTER COLUMN certificate_template_id DROP NOT NULL');
    }

    /** Restore the required template link when no template-less certificate rows exist. */
    public function down(): void
    {
        DB::statement('ALTER TABLE certificates ALTER COLUMN certificate_template_id SET NOT NULL');
    }
};
