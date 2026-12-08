<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The site a material request is for. Nullable because not every project has
 * sites, and requests created earlier have none.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_material_requests', function (Blueprint $table) {
            $table->foreignId('site_id')
                ->nullable()
                ->after('project_id')
                ->constrained('sites')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('project_material_requests', function (Blueprint $table) {
            $table->dropForeign(['site_id']);
            $table->dropColumn('site_id');
        });
    }
};
