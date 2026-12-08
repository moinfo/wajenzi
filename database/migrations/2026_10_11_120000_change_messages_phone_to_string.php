<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * messages.phone was INT, which cannot hold 255XXXXXXXXX (12 digits) or international numbers:
 * MySQL (non-strict) silently clamped every value to 2147483647.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE messages MODIFY phone VARCHAR(32) NULL');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE messages MODIFY phone INT NULL');
    }
};
