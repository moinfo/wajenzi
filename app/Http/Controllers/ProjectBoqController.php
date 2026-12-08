<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\ProjectBoq;
use App\Models\ProjectBoqItem;
use App\Models\ProjectBoqSection;
use App\Models\ProjectBoqTemplate;
use App\Models\ProjectStructuralDesign;
use App\Models\Approval;
use App\Services\ApprovalService;
use Illuminate\Http\Request;
use PDF;

class ProjectBoqController extends Controller
{
    protected $approvalService;

    public function __construct(ApprovalService $approvalService)
    {
        $this->approvalService = $approvalService;
    }
    public function index(Request $request) {
        // Gate: BOQ creation requires an approved structural design
        if ($request->isMethod('POST') && $request->has('addItem') && $request->addItem === 'ProjectBoq') {
            $projectId = $request->input('project_id');
            if ($projectId && !ProjectStructuralDesign::isApprovedForProject((int) $projectId)) {
                return back()->with('error', 'A BOQ can only be created after the structural design is approved by management.');
            }
        }

        if($this->handleCrud($request, 'ProjectBoq')) {
            return back();
        }

        $boqs = ProjectBoq::with(['project', 'approvalStatus'])->get();
        $projects = Project::all();

        $data = [
            'boqs' => $boqs,
            'projects' => $projects
        ];
        return view('pages.projects.project_boqs')->with($data);
    }

    public function show(Request $request, $id){
        // Handle CRUD: button value contains the model class name
        if ($request->isMethod('POST')) {
            $crudClass = $request->input('addItem') ?: ($request->input('updateItem') ?: 'ProjectBoqItem');
            if ($this->handleCrud($request, $crudClass)) {
                return back();
            }
        }

        $boq = ProjectBoq::findOrFail($id);

        // Recalculate totals from all items
        $boq->recalculateTotals();

        // Eager-load hierarchical data for the view
        $boq->load([
            'project',
            'rootSections.items',
            'rootSections.childrenRecursive.items',
            'unsectionedItems',
            'approvalStatus',
        ]);

        $pendingRequests = \App\Models\ProjectMaterialRequest::with(['items.boqItem', 'requester', 'approvalStatus'])
            ->where('project_id', $boq->project_id)
            ->whereRaw('UPPER(status) NOT IN (?, ?)', ['APPROVED', 'COMPLETED'])
            ->orderBy('created_at', 'desc')
            ->get();

        // Collect BOQ item IDs that already have pending requests
        $pendingBoqItemIds = $pendingRequests->flatMap(fn($r) => $r->items->pluck('boq_item_id'))->filter()->unique()->values()->all();

        return view('pages.projects.project_boq_items')->with([
            'boq' => $boq,
            'pendingRequests' => $pendingRequests,
            'pendingBoqItemIds' => $pendingBoqItemIds,
        ]);
    }

    public function boq($id, $document_type_id){
        $this->approvalService->markNotificationAsRead($id, $document_type_id, 'project_boq');

        $boq = ProjectBoq::with(['project', 'items', 'approvalStatus'])->findOrFail($id);

        $details = [
            'Project' => $boq->project->project_name ?? 'N/A',
            'Version' => $boq->version,
            'Type' => ucfirst($boq->type ?? 'N/A'),
            'Items' => $boq->items->count() . ' item(s)',
            'Total Amount' => number_format($boq->total_amount, 2),
        ];

        $data = [
            'approval_data' => $boq,
            'boq' => $boq,
            'document_id' => $id,
            'approval_document_type_id' => $document_type_id,
            'page_name' => 'Bill of Quantities',
            'approval_data_name' => $boq->document_number,
            'details' => $details,
            'model' => 'ProjectBoq',
            'route' => 'project_boq',
        ];
        return view('pages.projects.project_boq')->with($data);
    }

    // Get next version number for a project
    public function getNextVersion(Request $request) {
        $projectId = $request->project_id;
        $latestVersion = ProjectBoq::where('project_id', $projectId)
            ->max('version');
        return response()->json(['version' => ($latestVersion + 1)]);
    }

    // Calculate BOQ totals
    public function calculateTotals($id) {
        $boq = ProjectBoq::findOrFail($id);
        $boq->recalculateTotals();
        return response()->json(['total_amount' => $boq->fresh()->total_amount]);
    }

    /**
     * Export BOQ as PDF.
     */
    public function exportPdf($id)
    {
        $boq = ProjectBoq::with([
            'project',
            'rootSections.items',
            'rootSections.childrenRecursive.items',
            'unsectionedItems',
        ])->findOrFail($id);

        $pdf = PDF::loadView('pages.projects.boq_pdf', compact('boq'));
        $pdf->setPaper('A4', 'portrait');

        $filename = 'BOQ-' . ($boq->project->project_name ?? 'Project') . '-v' . $boq->version . '.pdf';

        return $pdf->download($filename);
    }

    /**
     * Export BOQ as CSV.
     */
    public function exportCsv($id)
    {
        $boq = ProjectBoq::with([
            'project',
            'rootSections.items',
            'rootSections.childrenRecursive.items',
            'unsectionedItems',
        ])->findOrFail($id);

        $filename = 'BOQ-' . ($boq->project->project_name ?? 'Project') . '-v' . $boq->version . '.csv';

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ];

        $callback = function() use ($boq) {
            $file = fopen('php://output', 'w');

            // UTF-8 BOM for Excel compatibility
            fprintf($file, chr(0xEF).chr(0xBB).chr(0xBF));

            // Column headers — flat editable format
            fputcsv($file, ['Section', 'Description', 'Type', 'Specification', 'Unit', 'Qty', 'Unit Price']);

            // Write sections recursively
            $this->writeCsvSectionFlat($file, $boq->rootSections, '');

            // Unsectioned items
            foreach ($boq->unsectionedItems as $item) {
                fputcsv($file, [
                    '',
                    $item->description,
                    $item->item_type,
                    $item->specification ?? '',
                    $item->unit,
                    $item->quantity,
                    $item->unit_price,
                ]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Recursively write sections to CSV in flat format.
     * Section path uses / for nesting: "PARENT/CHILD"
     */
    private function writeCsvSectionFlat($file, $sections, string $parentPath)
    {
        foreach ($sections as $section) {
            $sectionPath = $parentPath ? ($parentPath . '/' . $section->name) : $section->name;

            // Items in this section
            foreach ($section->items as $item) {
                fputcsv($file, [
                    $sectionPath,
                    $item->description,
                    $item->item_type,
                    $item->specification ?? '',
                    $item->unit,
                    $item->quantity,
                    $item->unit_price,
                ]);
            }

            // Recurse into children
            if ($section->childrenRecursive->count() > 0) {
                $this->writeCsvSectionFlat($file, $section->childrenRecursive, $sectionPath);
            }
        }
    }

    /**
     * Import BOQ items from CSV — replaces all existing sections & items.
     */
    public function importCsv(Request $request, $id)
    {
        $request->validate([
            'csv_file' => 'required|file|mimes:csv,txt|max:2048',
        ]);

        $boq = ProjectBoq::findOrFail($id);
        $items = $this->parseCsvItems($request->file('csv_file')->getRealPath());

        if (is_string($items)) {
            return back()->with('error', $items);
        }

        // Delete existing sections & items
        $boq->items()->delete();
        $boq->sections()->delete();

        // Create sections
        $sectionMap = $this->createSectionsFromPaths(
            $items,
            fn($data) => $boq->sections()->create($data)
        );

        // Create items
        foreach ($items as $item) {
            $sectionId = $item['section_path'] !== '' ? ($sectionMap[$item['section_path']] ?? null) : null;
            $quantity = $item['quantity'];
            $unitPrice = $item['unit_price'];

            $boq->items()->create([
                'section_id' => $sectionId,
                'description' => $item['description'],
                'item_type' => in_array($item['item_type'], ['material', 'labour']) ? $item['item_type'] : 'material',
                'specification' => $item['specification'],
                'unit' => $item['unit'],
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'total_price' => $quantity * $unitPrice,
                'sort_order' => 0,
            ]);
        }

        $boq->recalculateTotals();

        return back()->with('success', count($items) . ' items imported successfully from CSV.');
    }

    /**
     * Section CRUD - uses handleCrud pattern.
     */
    public function sections(Request $request)
    {
        if ($this->handleCrud($request, 'ProjectBoqSection')) {
            return back();
        }

        return back();
    }

    /**
     * List and manage BOQ templates.
     */
    public function templates(Request $request)
    {
        if ($this->handleCrud($request, 'ProjectBoqTemplate')) {
            return back();
        }

        $templates = ProjectBoqTemplate::with(['sourceBoq.project', 'creator'])
            ->orderBy('created_at', 'desc')
            ->get();

        return view('pages.projects.project_boq_templates')->with(['templates' => $templates]);
    }

    /**
     * Standard BOQ Templates — a live fill-in calculator (Qty/Rate per item,
     * totals, PDF export), same as the QS team's own worksheet, for the 5
     * standard building types (Residential House, Servant Quarter & Gym,
     * Swimming Pool, Demolition, External Works). Kept on its own page so the
     * generic "Save as Template" list and workflow above are never touched.
     */
    public function standardTemplates(Request $request)
    {
        $templates = \App\Models\ProjectBoqTemplate::where('is_standard', true)
            ->with(['rootSections.childrenRecursive.items', 'rootSections.items', 'unsectionedItems'])
            ->orderBy('name')
            ->get();

        // Editing an existing, previously-saved BOQ: load its real quantities/rates
        // and overlay them onto the matching standard-template items (by bill name
        // and item description) so the calculator picks up exactly where it left off.
        $editingBoq = null;
        $overlayByBill = [];
        if ($request->filled('boq_id')) {
            $editingBoq = \App\Models\ProjectBoq::with('project')->find($request->integer('boq_id'));
            if ($editingBoq) {
                $overlayByBill = $this->boqToOverlayMap($editingBoq);
            }
        }

        $bills = $templates->map(function ($template) use ($overlayByBill) {
            $billName = str_replace(' - Standard BOQ Template', '', $template->name);
            $billKey = strtoupper(trim(preg_replace('/\s+/', ' ', $billName)));
            $overlay = $overlayByBill[$billKey] ?? [];

            $rootNodes = collect();

            foreach ($template->rootSections as $section) {
                $rootNodes->push(['sort_order' => $section->sort_order, 'node' => $this->boqSectionToNode($section, $overlay)]);
            }
            foreach ($template->unsectionedItems as $item) {
                $rootNodes->push(['sort_order' => $item->sort_order, 'node' => $this->boqItemToNode($item, $overlay)]);
            }

            return [
                'id' => 'tpl' . $template->id,
                'name' => $billName,
                'c' => $rootNodes->sortBy('sort_order')->pluck('node')->values()->all(),
            ];
        })->values()->all();

        // Price catalog — lets the Rate column auto-fill for items the
        // QS/Procurement team has already priced in Settings > BOQ Items.
        // Items with no price there are simply left blank, same as before.
        $priceMap = \App\Models\BoqTemplateItem::whereNotNull('base_price')
            ->where('base_price', '>', 0)
            ->get(['name', 'base_price'])
            ->mapWithKeys(fn($i) => [strtolower(trim(preg_replace('/\s+/', ' ', $i->name))) => (float) $i->base_price]);

        $projects = \App\Models\Project::orderBy('project_name')->get(['id', 'project_name']);

        return view('pages.projects.project_boq_templates_standard')->with([
            'templates' => $templates,
            'bills' => $bills,
            'priceMap' => $priceMap,
            'projects' => $projects,
            'editingBoq' => $editingBoq,
        ]);
    }

    /**
     * Flatten an existing ProjectBoq's real sections/items into
     * [BILL NAME => [normalized description => ['q'=>qty, 'r'=>rate]]].
     * Root section names are expected to be the bill names (how
     * saveStandardAsProjectBoq creates them).
     */
    private function boqToOverlayMap(\App\Models\ProjectBoq $boq): array
    {
        $boq->load(['rootSections.childrenRecursive.items', 'rootSections.items', 'unsectionedItems']);

        $overlay = [];
        foreach ($boq->rootSections as $billSection) {
            $billKey = strtoupper(trim(preg_replace('/\s+/', ' ', $billSection->name)));
            $overlay[$billKey] = $overlay[$billKey] ?? [];
            $this->collectOverlayItems($billSection, $overlay[$billKey]);
        }

        return $overlay;
    }

    private function collectOverlayItems(\App\Models\ProjectBoqSection $section, array &$map): void
    {
        foreach ($section->items as $item) {
            $key = strtolower(trim(preg_replace('/\s+/', ' ', $item->description)));
            $map[$key] = ['q' => (float) $item->quantity, 'r' => (float) $item->unit_price];
        }
        foreach ($section->childrenRecursive as $child) {
            $this->collectOverlayItems($child, $map);
        }
    }

    /**
     * Save the filled-in Standard BOQ Templates calculator into a real,
     * draft ProjectBoq for the chosen project — only items the QS actually
     * entered a quantity for; untouched template rows are never persisted.
     *
     * Note: deliberately skips the structural-design-approval gate that the
     * normal "Add BOQ" flow enforces (per explicit request) — this is an
     * early/draft estimation entry point, not a formal BOQ creation.
     */
    public function saveStandardAsProjectBoq(Request $request)
    {
        $data = $request->validate([
            'project_id' => 'required|exists:projects,id',
            'bills' => 'required|string',
        ]);

        $projectId = (int) $data['project_id'];

        $bills = json_decode($data['bills'], true);
        if (!is_array($bills)) {
            return back()->with('error', 'Could not read the filled-in BOQ data. Please try again.');
        }

        $version = (\App\Models\ProjectBoq::where('project_id', $projectId)->max('version') ?? 0) + 1;

        $boq = \App\Models\ProjectBoq::create([
            'project_id' => $projectId,
            'version' => $version,
            'type' => 'internal',
            'total_amount' => 0,
            'status' => 'draft',
        ]);

        $sortOrder = 0;
        $totalItems = 0;

        foreach ($bills as $bill) {
            $filtered = $this->filterFilledBoqNodes($bill['c'] ?? []);
            if (empty($filtered)) {
                continue;
            }

            $billSection = $boq->sections()->create([
                'name' => $bill['name'] ?? 'Bill',
                'sort_order' => $sortOrder++,
            ]);

            $totalItems += $this->saveBoqNodes($filtered, $boq, $billSection->id, $sortOrder);
        }

        if ($totalItems === 0) {
            $boq->delete();
            return back()->with('error', 'No quantities were filled in — nothing to save.');
        }

        $boq->recalculateTotals();

        return redirect()->route('project_boq.show', $boq->id)
            ->with('success', "Saved as BOQ v{$version} for this project ({$totalItems} item(s)) — draft, not yet submitted for approval.");
    }

    /**
     * Keep only sections that (after filtering) still contain at least one
     * item with a quantity > 0; drop every untouched item/section.
     */
    private function filterFilledBoqNodes(array $nodes): array
    {
        $result = [];
        foreach ($nodes as $node) {
            if (($node['t'] ?? null) === 'n') {
                $children = $this->filterFilledBoqNodes($node['c'] ?? []);
                if (!empty($children)) {
                    $result[] = ['t' => 'n', 'd' => $node['d'], 'c' => $children];
                }
            } elseif (($node['t'] ?? null) === 'i') {
                $q = $node['q'] ?? null;
                if (is_numeric($q) && (float) $q > 0) {
                    $result[] = $node;
                }
            }
        }
        return $result;
    }

    private function saveBoqNodes(array $nodes, \App\Models\ProjectBoq $boq, ?int $sectionId, int &$sortOrder): int
    {
        $count = 0;
        foreach ($nodes as $node) {
            if ($node['t'] === 'n') {
                $section = $boq->sections()->create([
                    'parent_id' => $sectionId,
                    'name' => $node['d'],
                    'sort_order' => $sortOrder++,
                ]);
                $count += $this->saveBoqNodes($node['c'], $boq, $section->id, $sortOrder);
            } else {
                $qty = (float) $node['q'];
                $rate = isset($node['r']) && is_numeric($node['r']) ? (float) $node['r'] : 0;
                $boq->items()->create([
                    'section_id' => $sectionId,
                    'description' => $node['d'],
                    'item_type' => stripos($node['d'], 'labour') !== false ? 'labour' : 'material',
                    'unit' => $node['u'] ?? null,
                    'quantity' => $qty,
                    'unit_price' => $rate,
                    'total_price' => $qty * $rate,
                    'sort_order' => $sortOrder++,
                ]);
                $count++;
            }
        }
        return $count;
    }

    /**
     * Bulk price entry for the ~267 distinct material/labour items used by the
     * 5 standard BOQ templates — the generic BOQ Items catalog only had 8 priced
     * items under different names (e.g. "Portland Cement" vs "CEMENT"), so
     * editing one-by-one through the catalog's modal form is impractical for
     * this many rows. Nothing is guessed here — prices stay blank until the
     * QS/Procurement team enters the real ones.
     */
    public function standardPricesForm()
    {
        $templateIds = \App\Models\ProjectBoqTemplate::where('is_standard', true)->pluck('id');

        $descriptions = \App\Models\ProjectBoqTemplateItem::whereIn('template_id', $templateIds)
            ->get(['description'])
            ->map(fn($i) => trim(preg_replace('/\s+/', ' ', $i->description)))
            ->unique();

        $items = \App\Models\BoqTemplateItem::whereIn('name', $descriptions)
            ->orderBy('name')
            ->get();

        return view('pages.projects.project_boq_standard_prices')->with(['items' => $items]);
    }

    public function standardPricesSave(Request $request)
    {
        $prices = $request->input('price', []);
        $names  = $request->input('name', []);
        $units  = $request->input('unit', []);
        $updated = 0;

        foreach ($prices as $id => $value) {
            $value = trim((string) $value);
            $price = $value === '' ? null : (float) str_replace(',', '', $value);

            $name = isset($names[$id]) ? trim((string) $names[$id]) : null;
            $unit = isset($units[$id]) ? trim((string) $units[$id]) : null;

            $attrs = ['base_price' => $price];
            if ($name !== null && $name !== '') {
                $attrs['name'] = $name;
            }
            $attrs['unit'] = $unit !== '' ? $unit : null;

            \App\Models\BoqTemplateItem::where('id', $id)->update($attrs);
            $updated++;
        }

        $deleted = 0;
        foreach ($request->input('delete', []) as $id) {
            if (!empty($id)) {
                \App\Models\BoqTemplateItem::where('id', $id)->delete();
                $deleted++;
            }
        }

        $created = 0;
        foreach ($request->input('new', []) as $row) {
            $name = trim((string) ($row['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $unit = trim((string) ($row['unit'] ?? ''));
            $priceVal = trim((string) ($row['price'] ?? ''));
            \App\Models\BoqTemplateItem::create([
                'name' => $name,
                'unit' => $unit !== '' ? $unit : null,
                'base_price' => $priceVal === '' ? null : (float) str_replace(',', '', $priceVal),
                'category_id' => null,
            ]);
            $created++;
        }

        $message = "Updated {$updated} item(s).";
        if ($deleted) $message .= " Deleted {$deleted}.";
        if ($created) $message .= " Added {$created} new item(s).";

        return back()->with('success', $message);
    }

    private function boqItemToNode(\App\Models\ProjectBoqTemplateItem $item, array $overlay = []): array
    {
        $key = strtolower(trim(preg_replace('/\s+/', ' ', $item->description)));
        if (isset($overlay[$key])) {
            return [
                't' => 'i',
                'd' => $item->description,
                'u' => $item->unit,
                'q' => $overlay[$key]['q'] > 0 ? $overlay[$key]['q'] : null,
                'r' => $overlay[$key]['r'] > 0 ? $overlay[$key]['r'] : null,
            ];
        }

        return [
            't' => 'i',
            'd' => $item->description,
            'u' => $item->unit,
            'q' => $item->quantity > 0 ? (float) $item->quantity : null,
        ];
    }

    private function boqSectionToNode(\App\Models\ProjectBoqTemplateSection $section, array $overlay = []): array
    {
        $children = collect();

        foreach ($section->childrenRecursive as $child) {
            $children->push(['sort_order' => $child->sort_order, 'node' => $this->boqSectionToNode($child, $overlay)]);
        }
        foreach ($section->items as $item) {
            $children->push(['sort_order' => $item->sort_order, 'node' => $this->boqItemToNode($item, $overlay)]);
        }

        return [
            't' => 'n',
            'd' => $section->name,
            'c' => $children->sortBy('sort_order')->pluck('node')->values()->all(),
        ];
    }

    /**
     * Show a single template with all sections and items.
     */
    public function showTemplate($id)
    {
        $template = ProjectBoqTemplate::with([
            'sourceBoq.project',
            'creator',
            'rootSections.items',
            'rootSections.childrenRecursive.items',
            'unsectionedItems',
        ])->findOrFail($id);

        return view('pages.projects.project_boq_template_show')->with(['template' => $template]);
    }

    /**
     * Save an existing BOQ as a reusable template.
     */
    public function saveAsTemplate(Request $request, $id)
    {
        $request->validate([
            'template_name' => 'required|string|max:255',
            'template_description' => 'nullable|string',
        ]);

        $boq = ProjectBoq::findOrFail($id);

        ProjectBoqTemplate::createFromBoq(
            $boq,
            $request->template_name,
            $request->template_description
        );

        return back()->with('success', 'BOQ saved as template successfully.');
    }

    /**
     * Apply a template to an existing BOQ (clones sections + items).
     */
    public function applyTemplate(Request $request, $id)
    {
        $request->validate([
            'template_id' => 'required|exists:project_boq_templates,id',
        ]);

        $boq = ProjectBoq::findOrFail($id);
        $template = ProjectBoqTemplate::findOrFail($request->template_id);

        $template->applyToBoq($boq);

        return back()->with('success', 'Template applied successfully.');
    }

    /**
     * Delete a BOQ template.
     */
    public function deleteTemplate($id)
    {
        ProjectBoqTemplate::findOrFail($id)->delete();
        return back()->with('success', 'Template deleted.');
    }

    /**
     * Export a template as CSV (same flat format as BOQ export).
     */
    public function exportTemplateCsv($id)
    {
        $template = ProjectBoqTemplate::with([
            'rootSections.items',
            'rootSections.childrenRecursive.items',
            'unsectionedItems',
        ])->findOrFail($id);

        $filename = 'Template-' . str_replace(' ', '_', $template->name) . '.csv';

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ];

        $callback = function() use ($template) {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF).chr(0xBB).chr(0xBF));

            fputcsv($file, ['Section', 'Description', 'Type', 'Specification', 'Unit', 'Qty', 'Unit Price']);

            $this->writeCsvSectionFlat($file, $template->rootSections, '');

            foreach ($template->unsectionedItems as $item) {
                fputcsv($file, [
                    '',
                    $item->description,
                    $item->item_type,
                    $item->specification ?? '',
                    $item->unit,
                    $item->quantity,
                    $item->unit_price,
                ]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Import CSV into a template — replaces all existing sections & items.
     */
    public function importTemplateCsv(Request $request, $id)
    {
        $request->validate([
            'csv_file' => 'required|file|mimes:csv,txt|max:2048',
        ]);

        $template = ProjectBoqTemplate::findOrFail($id);
        $items = $this->parseCsvItems($request->file('csv_file')->getRealPath());

        if (is_string($items)) {
            return back()->with('error', $items);
        }

        // Delete existing
        $template->items()->delete();
        $template->sections()->delete();

        // Create sections
        $sectionMap = $this->createSectionsFromPaths(
            $items,
            fn($data) => $template->sections()->create($data)
        );

        // Create items
        foreach ($items as $item) {
            $sectionId = $item['section_path'] !== '' ? ($sectionMap[$item['section_path']] ?? null) : null;
            $quantity = $item['quantity'];
            $unitPrice = $item['unit_price'];

            $template->items()->create([
                'section_id' => $sectionId,
                'description' => $item['description'],
                'item_type' => in_array($item['item_type'], ['material', 'labour']) ? $item['item_type'] : 'material',
                'specification' => $item['specification'],
                'unit' => $item['unit'],
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'total_price' => $quantity * $unitPrice,
                'sort_order' => 0,
            ]);
        }

        // Update template total
        $template->update([
            'total_amount' => $template->items()->sum('total_price'),
        ]);

        return back()->with('success', count($items) . ' items imported successfully from CSV.');
    }

    /**
     * Parse CSV file into an array of item data. Returns error string on failure.
     */
    private function parseCsvItems(string $filePath): array|string
    {
        $csv = array_map('str_getcsv', file($filePath));

        if (!empty($csv[0][0])) {
            $csv[0][0] = preg_replace('/^\x{FEFF}/u', '', $csv[0][0]);
        }

        $headerIndex = null;
        foreach ($csv as $i => $row) {
            if (isset($row[0]) && strtolower(trim($row[0])) === 'section') {
                $headerIndex = $i;
                break;
            }
        }

        if ($headerIndex === null) {
            return 'CSV must have a header row with "Section" column. Export a CSV first to see the format.';
        }

        $headers = array_map(fn($h) => strtolower(trim($h)), $csv[$headerIndex]);
        $dataRows = array_slice($csv, $headerIndex + 1);

        $col = [
            'section' => array_search('section', $headers),
            'description' => array_search('description', $headers),
            'type' => array_search('type', $headers),
            'specification' => array_search('specification', $headers),
            'unit' => array_search('unit', $headers),
            'qty' => array_search('qty', $headers),
            'unit_price' => array_search('unit price', $headers),
        ];

        if ($col['description'] === false || $col['qty'] === false || $col['unit_price'] === false) {
            return 'CSV must have at least: Description, Qty, Unit Price columns.';
        }

        $items = [];
        foreach ($dataRows as $row) {
            $description = trim($row[$col['description']] ?? '');
            if ($description === '') continue;

            $items[] = [
                'section_path' => trim($row[$col['section']] ?? ''),
                'description' => $description,
                'item_type' => strtolower(trim($row[$col['type']] ?? 'material')) ?: 'material',
                'specification' => trim($row[$col['specification']] ?? '') ?: null,
                'unit' => trim($row[$col['unit']] ?? '') ?: null,
                'quantity' => (float) str_replace(',', '', $row[$col['qty']] ?? 0),
                'unit_price' => (float) str_replace(',', '', $row[$col['unit_price']] ?? 0),
            ];
        }

        if (empty($items)) {
            return 'No items found in CSV.';
        }

        return $items;
    }

    /**
     * Create hierarchical sections from parsed CSV section paths.
     * Returns map of 'SECTION/PATH' => section_id.
     */
    private function createSectionsFromPaths(array $items, \Closure $createFn): array
    {
        $sectionMap = [];
        $sortOrder = 0;

        foreach ($items as $item) {
            if ($item['section_path'] === '') continue;

            $parts = array_map('trim', explode('/', $item['section_path']));
            $currentPath = '';

            foreach ($parts as $depth => $name) {
                $currentPath = $depth === 0 ? $name : ($currentPath . '/' . $name);

                if (!isset($sectionMap[$currentPath])) {
                    $parentPath = $depth > 0 ? implode('/', array_slice($parts, 0, $depth)) : null;
                    $parentId = $parentPath ? ($sectionMap[$parentPath] ?? null) : null;

                    $section = $createFn([
                        'name' => $name,
                        'parent_id' => $parentId,
                        'sort_order' => $sortOrder++,
                    ]);
                    $sectionMap[$currentPath] = $section->id;
                }
            }
        }

        return $sectionMap;
    }
}
