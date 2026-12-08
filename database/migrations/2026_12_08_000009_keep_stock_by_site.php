<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The stock register is kept per site rather than per project. */
return new class extends Migration
{
    private array $tables = ['project_material_inventory', 'project_material_movements'];

    public function up(): void
    {
        foreach ($this->tables as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->unsignedBigInteger('site_id')->nullable()->after('project_id')->index();
            });
        }

        // The site the goods were requested for, else the project's only site
        foreach (DB::table('project_material_inventory')->get() as $stock) {
            $siteId = DB::table('project_material_movements as m')
                ->join('material_inspections as i', 'i.id', '=', 'm.reference_id')
                ->join('supplier_receivings as r', 'r.id', '=', 'i.supplier_receiving_id')
                ->join('purchases as p', 'p.id', '=', 'r.purchase_id')
                ->join('project_material_requests as q', 'q.id', '=', 'p.material_request_id')
                ->where('m.inventory_id', $stock->id)
                ->where('m.reference_type', 'App\\Models\\MaterialInspection')
                ->value('q.site_id');

            if (!$siteId) {
                $sites = DB::table('sites')->where('project_id', $stock->project_id)->pluck('id');
                $siteId = $sites->count() === 1 ? $sites->first() : null;
            }

            if ($siteId) {
                DB::table('project_material_inventory')->where('id', $stock->id)->update(['site_id' => $siteId]);
                DB::table('project_material_movements')->where('inventory_id', $stock->id)->update(['site_id' => $siteId]);
            }
        }
    }

    public function down(): void
    {
        foreach ($this->tables as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('site_id'));
        }
    }
};
