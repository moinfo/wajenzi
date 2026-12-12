<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Menu and permission for the Site Payment Summary under Site Paylog. */
return new class extends Migration
{
    private const NAME = 'Site Payment Summary';

    private const ROLES = [
        'System Administrator', 'Managing Director', 'Accountant',
        'Procurement Officer', 'General Manager', 'Chief Executive Officer',
    ];

    public function up(): void
    {
        $parent = DB::table('menus')->where('name', 'Site Paylog')->first();
        if ($parent && !DB::table('menus')->where('name', self::NAME)->exists()) {
            DB::table('menus')->insert([
                'name' => self::NAME, 'route' => 'site_paylog.summary', 'icon' => 'fa fa-money-check-alt',
                'parent_id' => $parent->id, 'list_order' => 0, 'status' => 'ACTIVE',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        if (!DB::table('permissions')->where('name', self::NAME)->exists()) {
            DB::table('permissions')->insert([
                'id' => DB::table('permissions')->max('id') + 1, 'name' => self::NAME, 'guard_name' => 'web',
                'permission_type' => 'MENU', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        // The parent menu is needed too, or the new entry stays hidden
        $roles = DB::table('roles')->whereIn('name', self::ROLES)->pluck('id');
        foreach (DB::table('permissions')->whereIn('name', ['Site Paylog', self::NAME])->pluck('id') as $permissionId) {
            foreach ($roles as $roleId) {
                DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $permissionId, 'role_id' => $roleId]);
            }
        }

        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        DB::table('menus')->where('name', self::NAME)->delete();
        DB::table('permissions')->where('name', self::NAME)->delete();
    }
};
