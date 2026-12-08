<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * After approval a PO goes Procurement -> Supplier -> Finance: Procurement marks
 * it sent and hands Finance the supplier's receipt before goods are delivered.
 */
return new class extends Migration
{
    private string $permission = 'Send Purchase Order';

    public function up(): void
    {
        Schema::table('purchases', function (Blueprint $table) {
            $table->timestamp('sent_to_supplier_at')->nullable();
            $table->unsignedBigInteger('sent_to_supplier_by')->nullable();
            $table->string('supplier_receipt')->nullable();
            $table->timestamp('supplier_receipt_uploaded_at')->nullable();
            $table->unsignedBigInteger('supplier_receipt_uploaded_by')->nullable();
            $table->boolean('supplier_receipt_required')->default(true);
        });

        // Orders already approved carry on as before
        DB::table('purchases')->where('status', 'APPROVED')->update(['supplier_receipt_required' => false]);

        DB::table('permissions')->insertOrIgnore([
            'name' => $this->permission, 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $permId = DB::table('permissions')->where('name', $this->permission)->value('id');

        $roles = ['Procurement Officer', 'Managing Director', 'System Administrator'];
        foreach (DB::table('roles')->whereIn('name', $roles)->pluck('id') as $roleId) {
            DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $permId, 'role_id' => $roleId]);
        }

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    }

    public function down(): void
    {
        $permId = DB::table('permissions')->where('name', $this->permission)->value('id');
        DB::table('role_has_permissions')->where('permission_id', $permId)->delete();
        DB::table('permissions')->where('id', $permId)->delete();

        Schema::table('purchases', function (Blueprint $table) {
            $table->dropColumn(['sent_to_supplier_at', 'sent_to_supplier_by', 'supplier_receipt',
                'supplier_receipt_uploaded_at', 'supplier_receipt_uploaded_by', 'supplier_receipt_required']);
        });

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
