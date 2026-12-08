<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Finance pays labor contracts, so the Accountant role needs to see them.
 */
return new class extends Migration
{
    public function up(): void
    {
        $permId = DB::table('permissions')->where('name', 'Labor Contracts')->value('id');
        $roleId = DB::table('roles')->where('name', 'Accountant')->value('id');

        if ($permId && $roleId) {
            DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $permId, 'role_id' => $roleId]);
            app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
        }
    }

    public function down(): void
    {
        $permId = DB::table('permissions')->where('name', 'Labor Contracts')->value('id');
        $roleId = DB::table('roles')->where('name', 'Accountant')->value('id');

        DB::table('role_has_permissions')->where('permission_id', $permId)->where('role_id', $roleId)->delete();
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
