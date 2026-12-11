<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('labor_requests', function (Blueprint $table) {
            $table->foreignId('site_id')->nullable()->after('project_id')->constrained('sites')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('labor_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('site_id');
        });
    }
};
