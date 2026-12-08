<?php

use App\Models\MaterialInspection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Material inspections are approved by Procurement alone. The other steps are switched
 * off, not deleted: past approvals would be deleted with them.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->setOtherSteps(0);

        // Inspections still waiting follow the new route
        foreach (MaterialInspection::with('approvalStatus')->whereRaw('LOWER(status) = ?', ['pending'])->get() as $inspection) {
            if (!$inspection->approvalStatus || collect($inspection->approvalStatus->steps)->whereNotNull('process_approval_action')->isNotEmpty()) {
                continue;
            }
            $inspection->approvalStatus->update([
                'steps' => $inspection->approvalFlowSteps()->map(fn ($step) => $step->toApprovalStatusArray())->values(),
            ]);
        }
    }

    public function down(): void
    {
        $this->setOtherSteps(1);
    }

    private function setOtherSteps(int $active): void
    {
        $flowId = DB::table('process_approval_flows')->where('approvable_type', MaterialInspection::class)->value('id');
        $procurementId = DB::table('roles')->where('name', 'Procurement Officer')->value('id');

        if ($flowId && $procurementId) {
            DB::table('process_approval_flow_steps')
                ->where('process_approval_flow_id', $flowId)
                ->where('role_id', '!=', $procurementId)
                ->update(['active' => $active, 'updated_at' => now()]);
        }
    }
};
