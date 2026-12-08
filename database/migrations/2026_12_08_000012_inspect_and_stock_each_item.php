<?php

use App\Models\MaterialInspection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Deliveries and inspections record each purchase order line, so stock is never lumped together. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supplier_receivings', fn (Blueprint $table) => $table->json('items')->nullable());

        Schema::create('material_inspection_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('material_inspection_id')->index();
            $table->unsignedBigInteger('purchase_item_id');
            $table->decimal('quantity_delivered', 12, 2);
            $table->decimal('quantity_accepted', 12, 2);
            $table->timestamps();
        });

        $this->splitLumpedStock();
    }

    public function down(): void
    {
        Schema::dropIfExists('material_inspection_items');
        Schema::table('supplier_receivings', fn (Blueprint $table) => $table->dropColumn('items'));
    }

    // Stock already booked as "General Material" is rebooked item by item, where nothing
    // has been issued from it and the order lines add up to what was accepted
    private function splitLumpedStock(): void
    {
        $lumped = DB::table('project_material_inventory as v')
            ->join('project_materials as m', 'm.id', '=', 'v.material_id')
            ->where('m.name', 'General Material')
            ->whereNull('v.boq_item_id')
            ->where('v.quantity_used', 0)
            ->pluck('v.id');

        foreach ($lumped as $inventoryId) {
            $movements = DB::table('project_material_movements')->where('inventory_id', $inventoryId)->get();

            if ($movements->isEmpty() || $movements->contains(fn ($m) => $m->movement_type !== 'received'
                    || $m->reference_type !== MaterialInspection::class)) {
                continue;
            }

            $inspections = MaterialInspection::whereIn('id', $movements->pluck('reference_id'))->get();
            if ($inspections->count() !== $movements->count() || $inspections->contains(fn ($i) => $i->stockLines() === null)) {
                continue;
            }

            DB::transaction(function () use ($inventoryId, $movements, $inspections) {
                DB::table('project_material_movements')->where('inventory_id', $inventoryId)->delete();
                DB::table('project_material_inventory')->where('id', $inventoryId)->delete();

                foreach ($movements as $movement) {
                    $inspections->firstWhere('id', $movement->reference_id)
                        ->bookStock($movement->movement_date, $movement->performed_by);
                }
            });
        }
    }
};
