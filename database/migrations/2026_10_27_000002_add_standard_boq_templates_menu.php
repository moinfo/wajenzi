<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Separates the 5 standard BOQ templates (Residential House, Servant Quarter &
 * Gym, Swimming Pool, Demolition, External Works) from the generic, ad-hoc
 * "Save as Template" list, so they have their own menu entry and page and the
 * existing BOQ Templates page/workflow is left untouched.
 */
return new class extends Migration
{
    private string $permission = 'Standard BOQ Templates';

    public function up(): void
    {
        if (!Schema::hasColumn('project_boq_templates', 'is_standard')) {
            Schema::table('project_boq_templates', function (Blueprint $table) {
                $table->boolean('is_standard')->default(false)->after('type');
            });
        }

        DB::table('project_boq_templates')
            ->where('name', 'like', '% - Standard BOQ Template')
            ->update(['is_standard' => true]);

        // Permission — same roles as the existing "BOQ Templates Design" menu item
        DB::table('permissions')->insertOrIgnore([
            'name' => $this->permission,
            'guard_name' => 'web',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $permId = DB::table('permissions')->where('name', $this->permission)->value('id');

        $roleIds = DB::table('role_has_permissions')
            ->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
            ->where('permissions.name', 'BOQ Templates Design')
            ->pluck('role_has_permissions.role_id');

        foreach ($roleIds as $roleId) {
            DB::table('role_has_permissions')->insertOrIgnore([
                'permission_id' => $permId,
                'role_id' => $roleId,
            ]);
        }

        // Menu entry — new submenu under the existing "BOQ Templates" parent (id 73),
        // alongside (not replacing) "BOQ Templates Design".
        if (!DB::table('menus')->where('route', 'project_boq_templates_standard')->exists()) {
            $maxOrder = DB::table('menus')->where('parent_id', 73)->max('list_order') ?? 0;
            DB::table('menus')->insert([
                'name' => $this->permission,
                'route' => 'project_boq_templates_standard',
                'icon' => 'fa fa-th-list',
                'parent_id' => 73,
                'list_order' => $maxOrder + 1,
                'status' => 'ACTIVE',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    }

    public function down(): void
    {
        DB::table('menus')->where('route', 'project_boq_templates_standard')->delete();

        $permId = DB::table('permissions')->where('name', $this->permission)->value('id');
        if ($permId) {
            DB::table('role_has_permissions')->where('permission_id', $permId)->delete();
            DB::table('permissions')->where('id', $permId)->delete();
        }

        if (Schema::hasColumn('project_boq_templates', 'is_standard')) {
            Schema::table('project_boq_templates', function (Blueprint $table) {
                $table->dropColumn('is_standard');
            });
        }

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
