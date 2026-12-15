<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('labor_payment_phases', function (Blueprint $table) {
            $table->timestamp('requested_at')->nullable()->after('payment_proof');
            $table->timestamp('approved_at')->nullable()->after('requested_at');
        });
    }

    public function down(): void
    {
        Schema::table('labor_payment_phases', function (Blueprint $table) {
            $table->dropColumn(['requested_at', 'approved_at']);
        });
    }
};
