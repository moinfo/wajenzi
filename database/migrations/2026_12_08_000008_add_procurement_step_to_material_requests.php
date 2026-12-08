<?php

use App\Models\ProjectMaterialRequest;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Material requests go to Procurement, who set the quantities, before the Managing Director. */
return new class extends Migration
{
    public function up(): void
    {
        $flowId = DB::table('process_approval_flows')->where('approvable_type', ProjectMaterialRequest::class)->value('id');
        $procurementId = DB::table('roles')->where('name', 'Procurement Officer')->value('id');

        if (!$flowId || !$procurementId || DB::table('process_approval_flow_steps')
                ->where('process_approval_flow_id', $flowId)->where('role_id', $procurementId)->exists()) {
            return;
        }

        DB::table('process_approval_flow_steps')->where('process_approval_flow_id', $flowId)->increment('order');
        DB::table('process_approval_flow_steps')->insert([
            'process_approval_flow_id' => $flowId,
            'role_id' => $procurementId,
            'order' => 1,
            'action' => 'APPROVE',
            'active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Requests nobody has decided on yet follow the new route too
        foreach (ProjectMaterialRequest::with('approvalStatus')->whereRaw('LOWER(status) = ?', ['pending'])->get() as $request) {
            if (!$request->approvalStatus || collect($request->approvalStatus->steps)->whereNotNull('process_approval_action')->isNotEmpty()) {
                continue;
            }
            $request->approvalStatus->update([
                'steps' => $request->approvalFlowSteps()->map(fn ($step) => $step->toApprovalStatusArray()),
            ]);
        }
    }

    public function down(): void
    {
        $flowId = DB::table('process_approval_flows')->where('approvable_type', ProjectMaterialRequest::class)->value('id');
        $procurementId = DB::table('roles')->where('name', 'Procurement Officer')->value('id');
        DB::table('process_approval_flow_steps')->where('process_approval_flow_id', $flowId)->where('role_id', $procurementId)->delete();
    }
};
