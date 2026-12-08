<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\ProjectBoqItem;
use App\Models\ProjectMaterialRequest;
use App\Models\ProjectMaterialRequestItem;
use App\Models\Site;
use App\Services\ApprovalService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ProjectMaterialRequestController extends Controller
{
    protected $approvalService;

    public function __construct(ApprovalService $approvalService)
    {
        $this->approvalService = $approvalService;
    }

    public function index(Request $request) {
        //handle crud operations
        if($this->handleCrud($request, 'ProjectMaterialRequest')) {
            return back();
        }

        $requests = ProjectMaterialRequest::with(['project', 'site', 'items.boqItem', 'requester', 'approvalStatus'])
            ->when($request->input('project_id'), fn ($q, $projectId) => $q->where('project_id', $projectId))
            // Requests saved without a site still match through the site's project
            ->when($request->input('site_id'), fn ($q, $siteId) => $q->where(fn ($match) => $match
                ->where('site_id', $siteId)
                ->orWhere(fn ($noSite) => $noSite->whereNull('site_id')->whereIn('project_id',
                    Site::where('id', $siteId)->whereNotNull('project_id')->select('project_id')))))
            ->when($request->input('status'), fn ($q, $status) => $q->where('status', $status))
            ->get();
        $projects = Project::with('client')->get();

        $data = [
            'requests' => $requests,
            'projects' => $projects,
            'sites' => Site::whereNotNull('project_id')->orderBy('name')->get(['id', 'name', 'project_id']),
        ];
        return view('pages.projects.project_material_requests')->with($data);
    }

    public function request($id, $document_type_id){
        $this->approvalService->markNotificationAsRead($id, $document_type_id, 'project_material_request');

        $materialRequest = ProjectMaterialRequest::with(['project', 'site', 'items.boqItem', 'requester', 'approver', 'quotations'])->where('id', $id)->first();

        $details = [
            'Request Number' => $materialRequest->request_number,
            'Project' => $materialRequest->project->name ?? 'N/A',
            'Site' => $materialRequest->site->name ?? 'N/A',
            'Items' => $materialRequest->items->count() . ' item(s)',
            'Priority' => ucfirst($materialRequest->priority ?? 'medium'),
            'Required Date' => $materialRequest->required_date ? \Carbon\Carbon::parse($materialRequest->required_date)->format('d M Y') : 'N/A',
            'Requested By' => $materialRequest->requester->name ?? 'N/A',
        ];

        $data = [
            'approval_data' => $materialRequest,
            'request' => $materialRequest,
            'document_id' => $id,
            'approval_document_type_id' => $document_type_id,
            'page_name' => 'Material Purchase Request',
            'approval_data_name' => $materialRequest->request_number,
            'details' => $details,
            'model' => 'ProjectMaterialRequest',
            'route' => 'project_material_request',
        ];
        return view('pages.projects.material_request')->with($data);
    }

    public function storeBulk(Request $request) {
        $request->validate([
            'project_id' => 'required|exists:projects,id',
            'site_id' => ['nullable', Rule::exists('sites', 'id')->where('project_id', $request->project_id)],
            'items' => 'required|array|min:1',
            'items.*.boq_item_id' => 'nullable|exists:project_boq_items,id',
            'items.*.description' => 'nullable|string|max:255',
            'items.*.quantity_requested' => 'required|numeric|min:0.01',
            'items.*.unit' => 'required|string',
            'required_date' => 'required|date',
            'priority' => 'required|in:low,medium,high,urgent',
            'attachment' => 'nullable|file|mimes:pdf,jpg,jpeg,png,doc,docx,xls,xlsx|max:5120',
        ]);

        // Each item must have either a BOQ item or a custom description
        foreach ($request->items as $i => $itemData) {
            if (empty($itemData['boq_item_id']) && empty(trim($itemData['description'] ?? ''))) {
                return back()->withErrors([
                    "items.{$i}.description" => "Item #" . ($i + 1) . ": provide a BOQ item or enter a description."
                ])->withInput();
            }
        }

        // Collect BOQ item IDs that already have pending requests
        $pendingBoqItemIds = ProjectMaterialRequestItem::whereHas('materialRequest', function ($q) use ($request) {
            $q->where('project_id', $request->project_id)
              ->whereRaw('UPPER(status) NOT IN (?, ?, ?)', ['APPROVED', 'COMPLETED', 'REJECTED']);
        })->pluck('boq_item_id')->filter()->unique()->all();

        // Validate BOQ-linked items: no duplicates, quantity within available
        foreach ($request->items as $i => $itemData) {
            if (empty($itemData['boq_item_id'])) {
                continue; // custom items skip BOQ checks
            }

            if (in_array($itemData['boq_item_id'], $pendingBoqItemIds)) {
                $boqItem = ProjectBoqItem::find($itemData['boq_item_id']);
                return back()->withErrors([
                    "items.{$i}.boq_item_id" => ($boqItem->item_code ?? 'Item') . " already has a pending request."
                ])->withInput();
            }

            $boqItem = ProjectBoqItem::find($itemData['boq_item_id']);
            if ($boqItem) {
                $available = max(0, $boqItem->quantity - $boqItem->quantity_requested);
                if ($itemData['quantity_requested'] > $available) {
                    return back()->withErrors([
                        "items.{$i}.quantity_requested" => "Quantity for {$boqItem->item_code} exceeds available ({$available})."
                    ])->withInput();
                }
            }
        }

        $attachment = $request->file('attachment')?->store('material_requests', 'public');

        DB::transaction(function () use ($request, $attachment) {
            $materialRequest = ProjectMaterialRequest::create([
                'project_id' => $request->project_id,
                'site_id' => $request->site_id,
                'requester_id' => auth()->id(),
                'status' => 'pending',
                'required_date' => $request->required_date,
                'purpose' => $request->purpose,
                'attachment' => $attachment,
                'priority' => $request->priority,
            ]);

            foreach ($request->items as $i => $itemData) {
                $boqItem = !empty($itemData['boq_item_id'])
                    ? ProjectBoqItem::find($itemData['boq_item_id'])
                    : null;

                ProjectMaterialRequestItem::create([
                    'material_request_id' => $materialRequest->id,
                    'boq_item_id' => $boqItem?->id ?? null,
                    'quantity_requested' => $itemData['quantity_requested'],
                    'unit' => $itemData['unit'],
                    'description' => $boqItem ? ($boqItem->description ?? null) : ($itemData['description'] ?? null),
                    'specification' => $boqItem->specification ?? null,
                    'sort_order' => $i,
                ]);
            }

            // RingleSoft auto-creates approval status on model creation
        });

        return back()->with('success', 'Material request submitted with ' . count($request->items) . ' items.');
    }

    public function updateQuantities(Request $request, $id)
    {
        $materialRequest = ProjectMaterialRequest::findOrFail($id);

        if (strtoupper($materialRequest->status) === 'APPROVED') {
            return back()->with('error', 'Cannot edit quantities on an approved request.');
        }

        abort_unless($materialRequest->canBeApprovedBy(auth()->user()), 403, 'Only the current approver can change quantities.');

        $request->validate([
            'quantities' => 'required|array',
            'quantities.*' => 'required|numeric|min:0.01',
            'comment' => 'nullable|string|max:500',
        ]);

        foreach ($request->quantities as $itemId => $qty) {
            $item = ProjectMaterialRequestItem::where('id', $itemId)
                ->where('material_request_id', $materialRequest->id)
                ->first();

            if ($item) {
                $item->update(['quantity_approved' => $qty]);
            }
        }

        if ($request->boolean('submit_to_md') && $materialRequest->awaitingProcurement()) {
            $materialRequest->approve($request->comment ?: 'Submitted to Managing Director', auth()->user());
            $this->notify('Quantities saved and submitted to the Managing Director.', 'Submitted', 'success');
            return back();
        }

        $this->notify('Quantities updated successfully.', 'Success', 'success');
        return back();
    }
}
