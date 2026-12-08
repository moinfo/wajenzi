<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Deliveries are written as "received" / "inspected", which the status enum did
 * not allow (they were saved blank). Also marks documents that were rejected
 * earlier but still read as pending.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE supplier_receivings MODIFY status ENUM('CREATED','PENDING','APPROVED','REJECTED','PAID','COMPLETED','RECEIVED','INSPECTED') NOT NULL DEFAULT 'CREATED'");

        foreach (DB::table('supplier_receivings')->where('status', '')->pluck('id') as $id) {
            $inspections = DB::table('material_inspections')->where('supplier_receiving_id', $id)->pluck('status')
                ->map(fn ($status) => strtolower($status));

            DB::table('supplier_receivings')->where('id', $id)->update([
                'status' => $inspections->contains('approved') ? 'INSPECTED' : ($inspections->isEmpty() ? 'PENDING' : 'RECEIVED'),
            ]);
        }

        $documents = [
            'App\\Models\\ProjectMaterialRequest' => 'project_material_requests',
            'App\\Models\\QuotationComparison' => 'quotation_comparisons',
            'App\\Models\\Purchase' => 'purchases',
            'App\\Models\\MaterialInspection' => 'material_inspections',
        ];

        foreach ($documents as $model => $table) {
            $rejected = DB::table('process_approval_statuses')
                ->where('approvable_type', $model)->where('status', 'Rejected')->pluck('approvable_id');

            DB::table($table)->whereIn('id', $rejected)->where('status', 'pending')->update(['status' => 'rejected']);
        }
    }

    public function down(): void
    {
        // The extra enum values stay: rows may already use them
    }
};
