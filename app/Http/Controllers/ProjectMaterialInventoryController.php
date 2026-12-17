<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\ProjectMaterial;
use App\Models\ProjectMaterialInventory;
use App\Models\ProjectMaterialMovement;
use App\Models\Site;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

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
     * Stock register for a single site: balances for a period, receipts and issues.
     */
    public function stockRegister(Request $request, $siteId)
    {
        $site = $this->site($siteId);
        $from = $request->date('start_date')?->toDateString() ?? now()->startOfMonth()->toDateString();
        $to   = $request->date('end_date')?->toDateString() ?? now()->toDateString();

        $inventories = ProjectMaterialInventory::forSite($siteId)
            ->with(['boqItem', 'material', 'movements'])
            ->get();

        $incoming = $siteId
            ? ProjectMaterialMovement::where('to_site_id', $siteId)->where('movement_type', 'transfer')
                ->whereNull('verified_by')->with(['inventory.material', 'inventory.boqItem', 'fromSite'])->get()
            : collect();

        $balances = $inventories->map(fn ($stock) => $this->balance($stock, $from, $to));

        $period = ProjectMaterialMovement::forSite($siteId)
            ->whereDate('movement_date', '>=', $from)->whereDate('movement_date', '<=', $to)
            ->with(['inventory.material', 'inventory.boqItem', 'performedBy', 'verifiedBy', 'toSite'])
            ->orderByDesc('id')
            ->get();

        $stats = [
            'total'   => $inventories->count(),
            'reorder' => $balances->where('reorder', true)->count(),
            'transit' => $incoming->count() + $balances->where('in_transit', '>', 0)->count(),
            'unconfirmed' => ProjectMaterialMovement::forSite($siteId)->whereNull('verified_by')->count(),
        ];

        return view('pages.procurement.stock_register', [
            'site' => $site,
            'balances' => $balances,
            'received' => $period->whereIn('movement_type', ['received', 'returned']),
            'issued' => $period->whereIn('movement_type', ProjectMaterialMovement::OUTGOING),
            'incoming' => $incoming,
            'stats' => $stats,
            'startDate' => $from,
            'endDate' => $to,
            'materials' => ProjectMaterial::orderBy('name')->get(['name', 'unit']),
            'projects' => $site->project_id ? collect() : Project::orderBy('project_name')->get(['id', 'project_name']),
        ]);
    }

    /**
     * Add an item to the site's stock by hand (goods that did not come
     * through a purchase order). It waits for Procurement to confirm it.
     */
    public function storeItem(Request $request, $siteId)
    {
        abort_unless(auth()->user()->can('Manage Stock'), 403);
        $site = $this->site($siteId);

        $data = $request->validate([
            'name'       => 'required|string|max:255',
            'unit'       => 'required|string|max:50',
            'quantity'   => 'required|numeric|min:0.01',
            'date'       => 'required|date|before_or_equal:today',
            'project_id' => [$site->project_id ? 'nullable' : 'required', 'exists:projects,id'],
            'minimum_stock_level' => 'nullable|numeric|min:0',
            'notes'      => 'nullable|string|max:500',
        ]);
        $projectId = $site->project_id ?: $data['project_id'];

        DB::transaction(function () use ($data, $siteId, $projectId) {
            $material = ProjectMaterial::firstOrCreate(
                ['name' => trim($data['name']), 'unit' => trim($data['unit'])],
                ['current_price' => 0]
            );

            // Same item already on this site's register: add to it
            $inventory = ProjectMaterialInventory::forSite($siteId)
                ->where('project_id', $projectId)->whereNull('boq_item_id')
                ->where('material_id', $material->id)->lockForUpdate()->first()
                ?? ProjectMaterialInventory::create([
                    'project_id' => $projectId,
                    'site_id' => $siteId ?: null,
                    'material_id' => $material->id,
                    'quantity' => 0,
                    'quantity_used' => 0,
                ]);

            $inventory->increment('quantity', $data['quantity']);
            $inventory->last_updated_at = now();
            if (filled($data['minimum_stock_level'] ?? null)) {
                $inventory->minimum_stock_level = $data['minimum_stock_level'];
            }
            $inventory->save();

            ProjectMaterialMovement::create([
                'project_id' => $projectId,
                'site_id' => $inventory->site_id,
                'inventory_id' => $inventory->id,
                'movement_type' => 'received',
                'quantity' => $data['quantity'],
                'unit' => $material->unit,
                'movement_date' => $data['date'],
                'notes' => trim('Added manually. ' . ($data['notes'] ?? '')),
                'balance_after' => $inventory->quantity - $inventory->quantity_used,
            ]);
        });

        return redirect()->route('stock_register', $siteId)
            ->with('success', "{$data['name']} added to stock. Procurement needs to confirm it.");
    }

    // Closing is worked back from today's balance, so it holds even where old history is missing
    private function balance(ProjectMaterialInventory $stock, string $from, string $to): array
    {
        $day = fn ($movement) => $movement->movement_date->toDateString();
        $period = $stock->movements->filter(fn ($m) => $day($m) >= $from && $day($m) <= $to);
        $later = $stock->movements->filter(fn ($m) => $day($m) > $to);

        $available = (float) $stock->quantity - (float) $stock->quantity_used;
        $closing = $available - $later->sum('signed_quantity');
        $of = fn (array $types) => (float) $period->whereIn('movement_type', $types)->sum('quantity');

        return [
            'stock' => $stock,
            'code' => $stock->boqItem?->item_code,
            'name' => $stock->boqItem?->description ?? $stock->material?->name ?? '-',
            'unit' => $stock->boqItem?->unit ?? $stock->material?->unit ?? '-',
            'opening' => $closing - $period->sum('signed_quantity'),
            'received' => $of(['received', 'returned']),
            'issued' => $of(['issued']),
            'transferred' => $of(['transfer']),
            'damaged' => $of(['damaged']),
            'adjusted' => $of(['adjustment']),
            'closing' => $closing,
            'in_transit' => (float) $stock->movements->filter->isInTransit()->sum('quantity'),
            'available' => $available,
            'reorder_level' => (float) $stock->minimum_stock_level,
            'reorder' => $stock->minimum_stock_level > 0 && $available <= $stock->minimum_stock_level,
        ];
    }

    /**
     * Record stock found damaged.
     */
    public function storeDamage(Request $request, $siteId, $inventoryId)
    {
        $inventory = $this->stockToChange($siteId, $inventoryId);
        $data = $request->validate([
            'quantity' => 'required|numeric|min:0.01|max:' . ($inventory->quantity - $inventory->quantity_used),
            'reason'   => 'required|string|max:500',
        ]);

        DB::transaction(fn () => $inventory->takeOut((float) $data['quantity'], 'damaged', $data['reason']));

        return redirect()->route('stock_register', $siteId)->with('success', 'Damaged stock recorded.');
    }

    /**
     * Send stock to another site. It stays in transit until Procurement confirms arrival.
     */
    public function storeTransfer(Request $request, $siteId, $inventoryId)
    {
        $inventory = $this->stockToChange($siteId, $inventoryId);
        $data = $request->validate([
            'quantity'   => 'required|numeric|min:0.01|max:' . ($inventory->quantity - $inventory->quantity_used),
            'to_site_id' => ['required', 'exists:sites,id', Rule::notIn([$siteId])],
            'notes'      => 'nullable|string|max:500',
        ]);

        DB::transaction(fn () => $inventory->takeOut((float) $data['quantity'], 'transfer', $data['notes'] ?? null, (int) $data['to_site_id']));

        return redirect()->route('stock_register', $siteId)->with('success', 'Stock sent. It is in transit until Procurement confirms arrival.');
    }

    /**
     * Procurement confirms transferred goods reached this site.
     */
    public function confirmArrival($siteId, $movementId)
    {
        abort_unless(auth()->user()->can('Confirm Stock Movements'), 403, 'Only Procurement can confirm materials.');

        DB::transaction(function () use ($siteId, $movementId) {
            ProjectMaterialMovement::where('to_site_id', $siteId)->where('movement_type', 'transfer')
                ->whereNull('verified_by')->lockForUpdate()->findOrFail($movementId)
                ->receiveAtDestination();
        });

        return back()->with('success', 'Arrival confirmed and added to this site\'s stock.');
    }

    /**
     * Remove a stock line registered by mistake, with its history (System Administrator only).
     */
    public function destroyItem($siteId, $inventoryId)
    {
        abort_unless(auth()->user()->roles->pluck('name')->contains('System Administrator'), 403, 'Only the System Administrator can delete stock.');
        $stock = ProjectMaterialInventory::forSite($siteId)->with(['boqItem', 'material'])->findOrFail($inventoryId);

        $inTransit = $stock->movements()->get()->contains(fn ($movement) => $movement->isInTransit());
        if ($inTransit) {
            return back()->with('error', 'A transfer from this item is still on its way to another site. Confirm or cancel it first.');
        }

        $name = $stock->boqItem?->description ?? $stock->material?->name ?? 'Item';
        DB::transaction(function () use ($stock) {
            $stock->movements()->delete();
            $stock->delete();
        });
        \Log::info('Stock item deleted', ['by' => auth()->id(), 'site_id' => $siteId, 'inventory_id' => $inventoryId, 'item' => $name]);

        return back()->with('success', "{$name} was removed from this site's stock register.");
    }

    private function stockToChange($siteId, $inventoryId): ProjectMaterialInventory
    {
        abort_unless(auth()->user()->can('Manage Stock'), 403);

        return ProjectMaterialInventory::forSite($siteId)->with(['boqItem', 'material'])->findOrFail($inventoryId);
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
        abort_unless(auth()->user()->can('Manage Stock'), 403);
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
        abort_unless(auth()->user()->can('Manage Stock'), 403);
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
        abort_unless(auth()->user()->can('Manage Stock'), 403);
        $site      = $this->site($siteId);
        $inventory = ProjectMaterialInventory::forSite($siteId)
            ->with(['boqItem', 'material'])
            ->findOrFail($inventoryId);

        $otherSites = Site::whereKeyNot($siteId)->orderBy('name')->get(['id', 'name']);

        return view('pages.procurement.adjust_stock', compact('site', 'inventory', 'otherSites'));
    }

    /**
     * Process a stock adjustment.
     */
    public function storeAdjustment(Request $request, $siteId, $inventoryId)
    {
        abort_unless(auth()->user()->can('Manage Stock'), 403);
        $inventory = ProjectMaterialInventory::forSite($siteId)->findOrFail($inventoryId);

        $request->validate([
            'new_quantity' => 'required|numeric|min:0',
            'reason'       => [Rule::requiredIf((float) $request->new_quantity !== (float) $inventory->quantity), 'nullable', 'string', 'max:500'],
            'minimum_stock_level' => 'nullable|numeric|min:0',
        ]);

        $inventory->update(['minimum_stock_level' => $request->input('minimum_stock_level') ?? 0]);
        if ((float) $request->new_quantity !== (float) $inventory->quantity) {
            $inventory->adjust((float) $request->new_quantity, $request->reason);
        }

        return redirect()
            ->route('stock_register', $siteId)
            ->with('success', 'Stock adjusted successfully.');
    }

    /**
     * Verify a material movement.
     */
    public function verifyMovement($siteId, $movementId)
    {
        abort_unless(auth()->user()->can('Confirm Stock Movements'), 403, 'Only Procurement can confirm materials.');
        $movement = ProjectMaterialMovement::forSite($siteId)->findOrFail($movementId);
        abort_if($movement->isInTransit(), 422, 'A transfer is confirmed at the receiving site.');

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
