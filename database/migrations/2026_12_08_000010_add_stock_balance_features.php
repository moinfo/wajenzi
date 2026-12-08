<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Damaged stock, site-to-site transfers and Procurement confirmation for the stock register. */
return new class extends Migration
{
    private array $permissions = [
        'Manage Stock' => ['Site Supervisor', 'Procurement Officer', 'Managing Director', 'General Manager', 'System Administrator'],
        'Confirm Stock Movements' => ['Procurement Officer', 'System Administrator'],
    ];

    public function up(): void
    {
        DB::statement("ALTER TABLE project_material_movements MODIFY movement_type ENUM('received','issued','adjustment','returned','transfer','damaged') NOT NULL");

        Schema::table('project_material_movements', function (Blueprint $table) {
            $table->unsignedBigInteger('to_site_id')->nullable()->after('site_id')->index();
        });

        foreach ($this->permissions as $name => $roles) {
            DB::table('permissions')->insertOrIgnore([
                'name' => $name, 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now(),
            ]);
            $permId = DB::table('permissions')->where('name', $name)->value('id');

            foreach (DB::table('roles')->whereIn('name', $roles)->pluck('id') as $roleId) {
                DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $permId, 'role_id' => $roleId]);
            }
        }

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    }

    public function down(): void
    {
        foreach (array_keys($this->permissions) as $name) {
            $permId = DB::table('permissions')->where('name', $name)->value('id');
            DB::table('role_has_permissions')->where('permission_id', $permId)->delete();
            DB::table('permissions')->where('id', $permId)->delete();
        }

        Schema::table('project_material_movements', fn (Blueprint $table) => $table->dropColumn('to_site_id'));

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
