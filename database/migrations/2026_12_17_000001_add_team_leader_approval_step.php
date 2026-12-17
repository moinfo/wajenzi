<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const FLOWS = ['App\Models\ProjectMaterialRequest', 'App\Models\LaborRequest'];

    public function up(): void
    {
        $roleId = DB::table('roles')->where('name', 'Team Leader')->value('id');
        if (!$roleId) {
            $roleId = (DB::table('roles')->max('id') ?? 0) + 1;
            DB::table('roles')->insert(['id' => $roleId, 'name' => 'Team Leader', 'guard_name' => '', 'created_at' => now(), 'updated_at' => now()]);
        }

        // Joshua Mongi leads the site supervisors and engineers
        $leader = DB::table('users')->where('name', 'JOSHUA GODLIVING MONGI')->value('id');
        if ($leader && !DB::table('model_has_roles')->where(['role_id' => $roleId, 'model_id' => $leader, 'model_type' => 'App\Models\User'])->exists()) {
            DB::table('model_has_roles')->insert(['role_id' => $roleId, 'model_type' => 'App\Models\User', 'model_id' => $leader]);
        }

        foreach (self::FLOWS as $type) {
            $flow = DB::table('process_approval_flows')->where('approvable_type', $type)->value('id');
            if (!$flow || DB::table('process_approval_flow_steps')->where('process_approval_flow_id', $flow)->where('role_id', $roleId)->exists()) {
                continue;
            }
            DB::table('process_approval_flow_steps')->where('process_approval_flow_id', $flow)->increment('order');
            DB::table('process_approval_flow_steps')->insert([
                'process_approval_flow_id' => $flow, 'role_id' => $roleId, 'order' => 1,
                'action' => 'APPROVE', 'active' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        $roleId = DB::table('roles')->where('name', 'Team Leader')->value('id');
        if ($roleId) {
            DB::table('process_approval_flow_steps')->where('role_id', $roleId)->delete();
            DB::table('model_has_roles')->where('role_id', $roleId)->delete();
            DB::table('roles')->where('id', $roleId)->delete();
        }
        foreach (self::FLOWS as $type) {
            $flow = DB::table('process_approval_flows')->where('approvable_type', $type)->value('id');
            if ($flow) {
                DB::table('process_approval_flow_steps')->where('process_approval_flow_id', $flow)->decrement('order');
            }
        }
    }
};
