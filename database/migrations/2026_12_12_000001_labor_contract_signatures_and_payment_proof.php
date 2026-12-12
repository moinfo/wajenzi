<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * A labor contract is signed by the company representative, the artisan and
 * the artisan's witness; each payment keeps its proof; Finance can read the
 * work logs and inspections it pays against.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('labor_contracts', function (Blueprint $table) {
            $table->unsignedBigInteger('company_signatory_id')->nullable()->after('supervisor_signature');
            $table->string('company_signature')->nullable()->after('company_signatory_id');
            $table->timestamp('company_signed_at')->nullable()->after('company_signature');
            $table->timestamp('artisan_signed_at')->nullable()->after('company_signed_at');
            $table->string('witness_name')->nullable()->after('artisan_signed_at');
            $table->string('witness_signature')->nullable()->after('witness_name');
            $table->timestamp('witness_signed_at')->nullable()->after('witness_signature');
        });

        Schema::table('labor_payment_phases', function (Blueprint $table) {
            $table->string('payment_proof')->nullable()->after('payment_reference');
        });

        $accountant = Role::where('name', 'Accountant')->first();
        if ($accountant) {
            foreach (Permission::whereIn('name', ['Work Logs', 'Labor Inspections'])->get() as $permission) {
                $accountant->permissions()->syncWithoutDetaching([$permission->id]);
            }
            app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    public function down(): void
    {
        Schema::table('labor_contracts', function (Blueprint $table) {
            $table->dropColumn([
                'company_signatory_id', 'company_signature', 'company_signed_at', 'artisan_signed_at',
                'witness_name', 'witness_signature', 'witness_signed_at',
            ]);
        });
        Schema::table('labor_payment_phases', fn (Blueprint $table) => $table->dropColumn('payment_proof'));
    }
};
