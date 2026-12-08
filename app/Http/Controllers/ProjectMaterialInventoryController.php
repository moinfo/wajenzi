<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\ProjectMaterialInventory;
use App\Models\ProjectMaterialMovement;
use App\Models\Site;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProjectMaterialInventoryController extends Controller
{
    /**
     * Display all material inventory.
     */
    public function index(Request $request)
    {
        //handle crud operations
        if($this->handleCrud($request, 'ProjectMaterialInventory')) {
            return back();
        }

        $query = ProjectMaterialInventory::with(['project', 'material']);

        if ($request->project_id) {
            $query->where('project_id', $request->project_id);
        }

        if ($request->material_id) {
            $query->where('material_id', $request->material_id);
        }

        $inventories = $query->get();
        $projects = Project::orderBy('project_name')->get();
        
        $materials = [];
        try {
            $materials = \App\Models\ProjectMaterial::orderBy('name')->get();
        } catch (\Throwable $e) {
            // Ignore if table doesn't exist
        }

        $data = [
            'inventories' => $inventories,
            'projects' => $projects,
            'materials' => $materials,
        ];

        return view('pages.projects.project_material_inventory')->with($data);
    }

    /**
     * Site selector page — menu entry point.
     */
    public function selectSite()
    {
        $counts = ProjectMaterialInventory::selectRaw('COALESCE(site_id, 0) as site, COUNT(*) as items')
            ->groupByRaw('COALESCE(site_id, 0)')
            ->pluck('items', 'site');

        $sites = Site::orderBy('name')->get(['id', 'name', 'location']);
        if ($counts->has(0)) {
            $sites->push($this->site(0));
        }

        return view('pages.procurement.stock_register_select', compact('sites', 'counts'));
    }

    /**
     * Stock register for a single site.
     */
    public function stockRegister($siteId)
    {
        $site = $this->site($siteId);

        $inventories = ProjectMaterialInventory::forSite($siteId)
            ->with(['boqItem', 'material'])
            ->get();

        $stats = [
            'total'        => $inventories->count(),
            'in_stock'     => $inventories->filter(fn ($i) => $i->stock_status === 'in_stock')->count(),
            'low_stock'    => $inventories->filter(fn ($i) => $i->stock_status === 'low_stock')->count(),
            'out_of_stock' => $inventories->filter(fn ($i) => $i->stock_status === 'out_of_stock')->count(),
        ];

        return view('pages.procurement.stock_register', compact('site', 'inventories', 'stats'));
    }

    /**
     * Material movements history for a site.
     */
    public function movements(Request $request, $siteId)
    {
        $site = $this->site($siteId);

        $query = ProjectMaterialMovement::forSite($siteId)
            ->with(['boqItem', 'inventory.material', 'performedBy'])
            ->when($request->input('inventory_id'), fn ($q, $id) => $q->where('inventory_id', $id))
            ->orderBy('movement_date', 'desc')
            ->orderBy('id', 'desc');

        // Date range filter
        $startDate = $request->input('start_date', now()->startOfMonth()->toDateString());
        $endDate   = $request->input('end_date', now()->toDateString());
        $query->inDateRange($startDate, $endDate);

        // Movement type filter
        if ($request->filled('movement_type')) {
            $query->ofType($request->movement_type);
        }

        $movements     = $query->paginate(25)->appends($request->query());
        $movementType  = $request->input('movement_type', '');

        return view('pages.procurement.stock_movements', compact(
            'site', 'movements', 'startDate', 'endDate', 'movementType'
        ));
    }

    /**
     * Show the issue-materials form.
     */
    public function issueForm($siteId)
    {
        $site = $this->site($siteId);

        $inventories = ProjectMaterialInventory::forSite($siteId)
            ->inStock()
            ->with(['boqItem', 'material'])
            ->get();

        return view('pages.procurement.issue_materials', compact('site', 'inventories'));
    }

    /**
     * Process material issue.
     */
    public function storeIssue(Request $request, $siteId)
    {
        $this->site($siteId);

        $request->validate([
            'items'              => 'required|array|min:1',
            'items.*.inventory_id' => 'required|exists:project_material_inventory,id',
            'items.*.quantity'   => 'required|numeric|min:0.01',
            'items.*.location'   => 'nullable|string|max:255',
            'items.*.notes'      => 'nullable|string|max:500',
        ]);

        DB::transaction(function () use ($request, $siteId) {
            foreach ($request->items as $item) {
                $inventory = ProjectMaterialInventory::forSite($siteId)->findOrFail($item['inventory_id']);

                if ($item['quantity'] > $inventory->quantity_available) {
                    $name = $inventory->boqItem?->description ?? $inventory->material?->name;
                    abort(422, "Cannot issue {$item['quantity']} — only {$inventory->quantity_available} available for {$name}.");
                }

                ProjectMaterialMovement::createIssue(
                    $inventory->project_id,
                    $inventory->boq_item_id,
                    (float) $item['quantity'],
                    $inventory->boqItem?->unit ?? $inventory->material?->unit,
                    $item['notes'] ?? null,
                    $item['location'] ?? null,
                    $inventory->id,
                );
            }
        });

        return redirect()
            ->route('stock_register', $siteId)
            ->with('success', 'Materials issued successfully.');
    }

    /**
     * Show the stock adjustment form for one inventory item.
     */
    public function adjustForm($siteId, $inventoryId)
    {
        $site      = $this->site($siteId);
        $inventory = ProjectMaterialInventory::forSite($siteId)
            ->with(['boqItem', 'material'])
            ->findOrFail($inventoryId);

        return view('pages.procurement.adjust_stock', compact('site', 'inventory'));
    }

    /**
     * Process a stock adjustment.
     */
    public function storeAdjustment(Request $request, $siteId, $inventoryId)
    {
        $inventory = ProjectMaterialInventory::forSite($siteId)->findOrFail($inventoryId);

        $request->validate([
            'new_quantity' => 'required|numeric|min:0',
            'reason'       => 'required|string|max:500',
        ]);

        $inventory->adjust((float) $request->new_quantity, $request->reason);

        return redirect()
            ->route('stock_register', $siteId)
            ->with('success', 'Stock adjusted successfully.');
    }

    /**
     * Verify a material movement.
     */
    public function verifyMovement($siteId, $movementId)
    {
        $movement = ProjectMaterialMovement::forSite($siteId)->findOrFail($movementId);

        if ($movement->isVerified()) {
            return back()->with('info', 'Movement already verified.');
        }

        $movement->verify();

        return back()->with('success', "Movement {$movement->movement_number} verified.");
    }

    private function site($id): Site
    {
        return $id ? Site::findOrFail($id) : (new Site())->forceFill(['id' => 0, 'name' => 'No site assigned']);
    }
}
