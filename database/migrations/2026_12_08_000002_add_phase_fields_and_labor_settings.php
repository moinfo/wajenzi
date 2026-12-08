<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase area / specification on labor requests, plus the Labor Settings page
 * for managing artisans and artisan types.
 */
return new class extends Migration
{
    private string $permission = 'Labor Settings';

    public function up(): void
    {
        Schema::table('labor_requests', function (Blueprint $table) {
            $table->string('phase_area')->nullable()->after('construction_phase_id');
            $table->string('phase_specification')->nullable()->after('phase_area');
        });

        Schema::create('artisan_types', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->timestamps();
        });

        $types = DB::table('suppliers')->where('is_artisan', 1)->whereNotNull('trade_skill')->pluck('trade_skill')
            ->push('Mason')->map(fn ($name) => trim($name))->filter()->unique(fn ($name) => strtolower($name));

        foreach ($types as $name) {
            DB::table('artisan_types')->insert(['name' => $name, 'created_at' => now(), 'updated_at' => now()]);
        }

        DB::table('permissions')->insertOrIgnore([
            'name' => $this->permission,
            'guard_name' => 'web',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $permId = DB::table('permissions')->where('name', $this->permission)->value('id');

        // Whoever can add suppliers (artisans are suppliers) can manage artisans
        $roleIds = DB::table('role_has_permissions')
            ->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
            ->where('permissions.name', 'Add Supplier')
            ->pluck('role_has_permissions.role_id');

        foreach ($roleIds as $roleId) {
            DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $permId, 'role_id' => $roleId]);
        }

        $parentId = DB::table('menus')->where('name', 'Labor Procurement')->value('id');
        if ($parentId && !DB::table('menus')->where('route', 'labor.settings')->exists()) {
            DB::table('menus')->insert([
                'name' => $this->permission,
                'route' => 'labor.settings',
                'icon' => 'fa fa-cog',
                'parent_id' => $parentId,
                'list_order' => (DB::table('menus')->where('parent_id', $parentId)->max('list_order') ?? 0) + 1,
                'status' => 'ACTIVE',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    }

    public function down(): void
    {
        DB::table('menus')->where('route', 'labor.settings')->delete();

        $permId = DB::table('permissions')->where('name', $this->permission)->value('id');
        if ($permId) {
            DB::table('role_has_permissions')->where('permission_id', $permId)->delete();
            DB::table('permissions')->where('id', $permId)->delete();
        }

        Schema::dropIfExists('artisan_types');

        Schema::table('labor_requests', function (Blueprint $table) {
            $table->dropColumn(['phase_area', 'phase_specification']);
        });

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
