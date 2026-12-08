<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Labor request flow: Procurement forwards the request to the MD, then (after
 * approval) collects 3+ artisan quotes and sends them back to the MD.
 */
return new class extends Migration
{
    private array $permissions = [
        'Prepare Artisan Quotes' => ['Procurement Officer', 'System Administrator'],
        'Approve Artisan Selection' => ['Managing Director', 'System Administrator'],
    ];

    public function up(): void
    {
        Schema::create('labor_request_quotes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('labor_request_id')->index();
            $table->unsignedBigInteger('artisan_id');
            $table->decimal('amount', 15, 2);
            $table->string('attachment');
            $table->string('notes', 500)->nullable();
            $table->boolean('is_recommended')->default(false);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->unique(['labor_request_id', 'artisan_id']);
        });

        Schema::table('labor_requests', function (Blueprint $table) {
            // null = quotes being collected; pending, returned, approved, not_required
            $table->string('selection_status', 20)->nullable()->after('status');
            $table->unsignedBigInteger('selection_sent_by')->nullable()->after('selection_status');
            $table->timestamp('selection_sent_at')->nullable()->after('selection_sent_by');
            $table->unsignedBigInteger('selection_decided_by')->nullable()->after('selection_sent_at');
            $table->timestamp('selection_decided_at')->nullable()->after('selection_decided_by');
            $table->text('selection_comment')->nullable()->after('selection_decided_at');
        });

        // Requests already on their way under the old flow keep their artisan
        DB::table('labor_requests')
            ->whereIn('status', ['pending', 'approved', 'contracted'])
            ->whereNotNull('artisan_id')
            ->update(['selection_status' => 'not_required']);

        $flowId = DB::table('process_approval_flows')->where('approvable_type', 'App\\Models\\LaborRequest')->value('id');
        $procurementId = DB::table('roles')->where('name', 'Procurement Officer')->value('id');

        if ($flowId && $procurementId && !DB::table('process_approval_flow_steps')
                ->where('process_approval_flow_id', $flowId)->where('role_id', $procurementId)->exists()) {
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
        }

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
        $ids = DB::table('permissions')->whereIn('name', array_keys($this->permissions))->pluck('id');
        DB::table('role_has_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();

        // The Procurement approval step is left in place: requests may already refer to it

        Schema::table('labor_requests', function (Blueprint $table) {
            $table->dropColumn(['selection_status', 'selection_sent_by', 'selection_sent_at',
                'selection_decided_by', 'selection_decided_at', 'selection_comment']);
        });
        Schema::dropIfExists('labor_request_quotes');

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
