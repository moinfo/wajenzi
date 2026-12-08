<?php

namespace App\Http\Controllers;

use App\Models\Approval;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\SupplierReceiving;
use App\Services\ApprovalService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PurchaseController extends Controller
{
    protected $approvalService;

    public function __construct(ApprovalService $approvalService)
    {
        $this->approvalService = $approvalService;
    }
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request) {
        if($this->handleCrud($request, 'Purchase')) {
            return back();
        }
        $start_date = $request->input('start_date') ?: date('Y-m-d');
        $end_date = $request->input('end_date') ?: date('Y-m-d');

        if ($start_date && $end_date && $start_date > $end_date) {
            [$start_date, $end_date] = [$end_date, $start_date];
        }

        $suppliers = Supplier::all();

        $query = Purchase::with(['supplier', 'item']);

        $query->whereDate('date', '>=', $start_date)
            ->whereDate('date', '<=', $end_date);

        $purchases = $query->orderBy('date', 'desc')->get();
        $data = [
            'suppliers' => $suppliers,
            'purchases' => $purchases,
            'start_date' => $start_date,
            'end_date' => $end_date,
        ];
        return view('pages.purchases.purchases_index')->with($data);
    }

    public function purchaseOrders(Request $request)
    {
        if ($this->handleCrud($request, 'Purchase')) {
            return back();
        }

        $start_date = $request->input('start_date') ?? date('Y-m-01');
        $end_date = $request->input('end_date') ?? date('Y-m-d');

        $purchaseOrders = Purchase::with([
                'supplier', 'project', 'materialRequest', 'quotationComparison',
                'purchaseItems.boqItem', 'user'
            ])
            ->whereNotNull('material_request_id')
            ->whereBetween('date', [$start_date, $end_date])
            ->orderBy('created_at', 'desc')
            ->get();

        return view('pages.procurement.purchase_orders')->with([
            'purchaseOrders' => $purchaseOrders,
            'start_date' => $start_date,
            'end_date' => $end_date,
        ]);
    }

    public function purchaseOrderDetail($id, $document_type_id)
    {
        $this->approvalService->markNotificationAsRead($id, $document_type_id, 'purchase');

        $purchase = Purchase::with([
            'supplier', 'project', 'materialRequest.items.boqItem',
            'quotationComparison.selectedQuotation', 'purchaseItems.boqItem', 'user'
        ])->findOrFail($id);

        $details = [
            'Document Number' => $purchase->document_number ?? 'PO-' . $purchase->id,
            'Project' => $purchase->project?->name ?? 'N/A',
            'Supplier' => $purchase->supplier?->name ?? 'N/A',
            'Material Request' => $purchase->materialRequest?->request_number ?? 'N/A',
            'Comparison' => $purchase->quotationComparison?->comparison_number ?? 'N/A',
            'Date' => $purchase->date,
            'Items' => $purchase->purchaseItems->count() . ' item(s)',
            'Subtotal' => number_format($purchase->amount_vat_exc, 2),
            'VAT (18%)' => number_format($purchase->vat_amount, 2),
            'Total Amount' => number_format($purchase->total_amount, 2),
            'Payment Terms' => $purchase->payment_terms ?? 'N/A',
            'Expected Delivery' => $purchase->expected_delivery_date ?? 'N/A',
            'Created By' => $purchase->user?->name ?? 'N/A',
        ];

        return view('approvals._approve_page')->with([
            'approval_data' => $purchase,
            'document_id' => $id,
            'approval_document_type_id' => $document_type_id,
            'page_name' => 'Purchase Order',
            'approval_data_name' => $purchase->supplier?->name ?? ('PO-' . $purchase->id),
            'details' => $details,
            'model' => 'Purchase',
            'route' => 'purchase_order',
            'purchaseItems' => $purchase->purchaseItems,
        ]);
    }

    public function purchase($id,$document_type_id){
        // Mark notification as read
        $this->approvalService->markNotificationAsRead($id, $document_type_id,'purchase');

        $approval_data = \App\Models\Purchase::where('id',$id)->get()->first();
        $document_id = $id;

        $details = [
            'Supplier' => $approval_data->supplier?->name ?? '-',
            'Supplier VRN' => $approval_data->supplier?->vrn ?? '-',
            'Tax Invoice' => $approval_data->tax_invoice,
            'Invoice Date' => $approval_data->invoice_date,
            'Goods' => $approval_data->item?->name ?? ($approval_data->document_number ?? '-'),
            'Total Amount' => number_format($approval_data->total_amount),
            'Amount VAT EXC' => number_format($approval_data->amount_vat_exc),
            'Date' => $approval_data->date,
            'VAT Amount' => number_format($approval_data->vat_amount),
            'Uploaded File' => $approval_data->file,
            'Uploaded File Url' => $approval_data->live_attachment_url,
        ];

        // Load purchase items for procurement-linked purchases
        $purchaseItems = $approval_data->purchaseItems()->with('boqItem')->get();

        $data = [
            'approval_data' => $approval_data,
            'document_id' => $document_id,
            'approval_document_type_id' => $document_type_id,
            'page_name' => 'Purchases',
            'approval_data_name' => $approval_data->supplier?->name ?? $approval_data->document_number ?? 'Purchase #'.$id,
            'details' => $details,
            'model' => 'Purchase',
            'route' => 'purchase',
            'purchaseItems' => $purchaseItems,
        ];
        return view('approvals._approve_page')->with($data);
    }

//    public function purchase($id,$document_type_id){
//        $purchase = \App\Models\Purchase::where('id',$id)->get()->first();
//        $approvalStages = Approval::getApprovalStages($id,$document_type_id);
//        $nextApproval = Approval::getNextApproval($id,$document_type_id);
//        $approvalCompleted = Approval::isApprovalCompleted($id,$document_type_id);
//        $rejected = Approval::isRejected($id,$document_type_id);
//        $document_id = $id;
//        $data = [
//            'purchase' => $purchase,
//            'approvalStages' => $approvalStages,
//            'nextApproval' => $nextApproval,
//            'approvalCompleted' => $approvalCompleted,
//            'rejected' => $rejected,
//            'document_id' => $document_id,
//        ];
//        return view('pages.purchases.purchase')->with($data);
//    }
    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * Display the specified resource.
     *
     * @param  \App\Models\Purchase  $purchase
     * @return \Illuminate\Http\Response
     */
    public function show(Purchase $purchase)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  \App\Models\Purchase  $purchase
     * @return \Illuminate\Http\Response
     */
    public function edit(Purchase $purchase)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \App\Models\Purchase  $purchase
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, Purchase $purchase)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  \App\Models\Purchase  $purchase
     * @return \Illuminate\Http\Response
     */
    public function destroy(Purchase $purchase)
    {
        //
    }

    // Add approval-specific methods
    public function submit(Purchase $purchase)
    {
        $purchase->submit();
        $this->notify('Purchase submitted for approval', 'Success', 'success');
        return redirect()->back();
    }

    public function approve(Purchase $purchase)
    {
        abort_unless($purchase->canBeApprovedBy(auth()->user()), 403, 'You are not the approver of the current step.');

        $purchase->approve();
        $this->notify('Purchase approved', 'Success', 'success');
        return redirect()->back();
    }

    public function reject(Purchase $purchase, Request $request)
    {
        abort_unless($purchase->canBeApprovedBy(auth()->user()), 403, 'You are not the approver of the current step.');

        $purchase->reject($request->reason);
        $this->notify('Purchase rejected', 'Success', 'success');
        return redirect()->back();
    }

    public function pendingDeliveries(Request $request)
    {
        $purchaseOrders = Purchase::with(['supplier', 'project', 'materialRequest', 'purchaseItems'])
            ->whereNotNull('material_request_id')
            ->whereRaw('UPPER(status) = ?', ['APPROVED'])
            ->orderBy('created_at', 'desc')
            ->get()
            ->filter(fn($po) => $po->purchaseItems->contains(fn($i) => !$i->isFullyReceived()));

        return view('pages.procurement.record_deliveries')->with([
            'purchaseOrders' => $purchaseOrders,
        ]);
    }

    public function pdf($id)
    {
        $purchase = Purchase::with(['supplier', 'project', 'purchaseItems', 'materialRequest.site'])->findOrFail($id);
        abort_unless(auth()->user()->can('Purchase Orders') && strtoupper($purchase->status) === 'APPROVED', 403);

        $number = $purchase->document_number ?? 'PO-' . $purchase->id;

        return \Barryvdh\DomPDF\Facade\Pdf::loadView('pages.procurement.purchase_order_pdf', compact('purchase', 'number'))
            ->setPaper('A4')
            ->download('Purchase_Order_' . str_replace(['/', '\\'], '-', $number) . '.pdf');
    }

    public function markSent($id)
    {
        $purchase = $this->handoverOrder($id);
        $purchase->markSentToSupplier();
        $this->notify('Marked as sent to the supplier.', 'Success', 'success');

        return back();
    }

    public function storeSupplierReceipt(Request $request, $id)
    {
        $purchase = $this->handoverOrder($id);
        abort_unless($purchase->sent_to_supplier_at, 403, 'Send the order to the supplier first.');

        $request->validate(['supplier_receipt' => 'required|file|mimes:pdf,jpg,jpeg,png|max:5120']);

        $purchase->handReceiptToFinance($request->file('supplier_receipt')->store('supplier_receipts', 'public'));
        $this->notify('Receipt sent to Finance.', 'Success', 'success');

        return back();
    }

    public function destroyOrder($id)
    {
        $purchase = Purchase::findOrFail($id);

        if (!$purchase->canBeDeletedBy(auth()->user()) || !$purchase->deleteWithRollback()) {
            $this->notify('This purchase order cannot be deleted.', 'Error', 'error');
            return back();
        }

        $this->notify('Purchase order deleted.', 'Success', 'success');

        return redirect()->route('purchase_orders');
    }

    private function handoverOrder($id): Purchase
    {
        $purchase = Purchase::findOrFail($id);
        abort_unless(auth()->user()->can('Send Purchase Order'), 403);
        abort_unless($purchase->isProcurementLinked() && strtoupper($purchase->status) === 'APPROVED', 403, 'Only approved purchase orders can be sent.');

        return $purchase;
    }

    public function recordDelivery($id)
    {
        $purchase = Purchase::with(['supplier', 'project', 'purchaseItems.boqItem'])
            ->findOrFail($id);

        if (strtoupper($purchase->status) !== 'APPROVED') {
            $this->notify('Only approved purchase orders can receive deliveries.', 'Error', 'error');
            return redirect()->route('purchase_orders');
        }

        if ($purchase->awaitingSupplierReceipt()) {
            $this->notify('Send the supplier receipt to Finance before recording a delivery.', 'Error', 'error');
            return redirect()->route('purchase_order', ['id' => $purchase->id, 'document_type_id' => 0]);
        }

        $hasPendingItems = $purchase->purchaseItems->contains(fn($item) => !$item->isFullyReceived());
        if (!$hasPendingItems) {
            $this->notify('All items in this purchase order have been fully received.', 'Info', 'info');
            return redirect()->route('purchase_orders');
        }

        return view('pages.procurement.record_delivery')->with([
            'purchase' => $purchase,
        ]);
    }

    public function storeDelivery(Request $request, $id)
    {
        $purchase = Purchase::with(['supplier', 'project', 'purchaseItems'])
            ->findOrFail($id);

        if (strtoupper($purchase->status) !== 'APPROVED') {
            $this->notify('Only approved purchase orders can receive deliveries.', 'Error', 'error');
            return redirect()->route('purchase_orders');
        }

        if ($purchase->awaitingSupplierReceipt()) {
            $this->notify('Send the supplier receipt to Finance before recording a delivery.', 'Error', 'error');
            return redirect()->route('purchase_order', ['id' => $purchase->id, 'document_type_id' => 0]);
        }

        $request->validate([
            'date' => 'required|date',
            'condition' => 'required|in:good,damaged,partial_damage',
            'items' => 'required|array',
            'items.*.quantity' => 'required|numeric|min:0',
        ]);

        $items = $request->input('items', []);
        $totalDelivered = 0;
        $totalOrdered = 0;

        foreach ($purchase->purchaseItems as $pItem) {
            $qty = (float) ($items[$pItem->id]['quantity'] ?? 0);
            $totalDelivered += $qty;
            $totalOrdered += $pItem->quantity;
        }

        if ($totalDelivered <= 0) {
            $this->notify('At least one item must have a delivery quantity greater than zero.', 'Error', 'error');
            return back()->withInput();
        }

        DB::transaction(function () use ($purchase, $request, $items, $totalDelivered, $totalOrdered) {
            $receiving = SupplierReceiving::create([
                'purchase_id' => $purchase->id,
                'project_id' => $purchase->project_id,
                'supplier_id' => $purchase->supplier_id,
                'received_by' => auth()->id(),
                'date' => $request->date,
                'condition' => $request->condition,
                'description' => $request->description,
                'quantity_ordered' => $totalOrdered,
                'quantity_delivered' => $totalDelivered,
                'status' => 'pending',
                'items' => collect($items)->map(fn ($item) => (float) ($item['quantity'] ?? 0))->filter()->all(),
            ]);

            if ($request->hasFile('file')) {
                $path = $request->file('file')->store('delivery_notes', 'public');
                $receiving->file = $path;
                $receiving->save();
            }

            foreach ($purchase->purchaseItems as $pItem) {
                $qty = (float) ($items[$pItem->id]['quantity'] ?? 0);
                if ($qty > 0) {
                    $pItem->recordReceiving($qty);
                }
            }
        });

        $this->notify('Delivery recorded successfully. It will appear in Material Inspections for review.', 'Success', 'success');
        return redirect()->route('purchase_orders');
    }

    public function receivings(Request $request)
    {
        $start_date = $request->input('start_date') ?? date('Y-m-01');
        $end_date = $request->input('end_date') ?? date('Y-m-d');

        $receivings = SupplierReceiving::with(['purchase', 'supplier', 'project', 'receivedBy'])
            ->whereNotNull('purchase_id')
            ->whereHas('purchase', fn($q) => $q->whereNotNull('material_request_id'))
            ->whereBetween('date', [$start_date, $end_date])
            ->orderBy('created_at', 'desc')
            ->get();

        return view('pages.procurement.supplier_receivings')->with([
            'receivings' => $receivings,
            'start_date' => $start_date,
            'end_date' => $end_date,
        ]);
    }

    public function recordPayment($id)
    {
        abort_unless(auth()->user()->can('Upload Payment Attachment'), 403);

        $purchase = Purchase::with(['supplier', 'project', 'purchaseItems.boqItem'])
            ->findOrFail($id);

        if (strtoupper($purchase->status) !== 'APPROVED') {
            $this->notify('Only approved purchase orders can have payment recorded.', 'Error', 'error');
            return redirect()->route('purchase_orders');
        }

        if ($purchase->isClosed()) {
            $this->notify('This purchase order is already closed.', 'Info', 'info');
            return redirect()->route('purchase_orders');
        }

        if (strtolower($purchase->payment_status ?? '') === 'paid') {
            $this->notify('Payment for this PO has already been recorded.', 'Info', 'info');
            return redirect()->route('purchase_orders');
        }

        return view('pages.procurement.record_payment')->with(['purchase' => $purchase]);
    }

    public function storePayment(Request $request, $id)
    {
        abort_unless(auth()->user()->can('Upload Payment Attachment'), 403);

        $purchase = Purchase::findOrFail($id);

        if (strtoupper($purchase->status) !== 'APPROVED') {
            $this->notify('Only approved purchase orders can have payment recorded.', 'Error', 'error');
            return redirect()->route('purchase_orders');
        }

        if (strtolower($purchase->payment_status ?? '') === 'paid') {
            $this->notify('Payment for this PO has already been recorded.', 'Info', 'info');
            return redirect()->route('purchase_orders');
        }

        $request->validate([
            'payment_date'      => 'required|date',
            'payment_reference' => 'required|string|max:100',
            'payment_attachment' => 'required|file|mimes:pdf,jpg,jpeg,png|max:5120',
            'payment_note'      => 'nullable|string|max:500',
        ]);

        $path = $request->file('payment_attachment')->store('payment_attachments', 'public');

        $purchase->update([
            'payment_status'       => 'paid',
            'payment_date'         => $request->payment_date,
            'payment_reference'    => $request->payment_reference,
            'payment_attachment'   => $path,
            'payment_note'         => $request->payment_note,
            'payment_uploaded_by'  => auth()->id(),
        ]);

        $this->notify('Payment attachment uploaded successfully.', 'Success', 'success');
        return redirect()->route('purchase_orders');
    }

    public function closePurchaseOrder(Request $request, $id)
    {
        abort_unless(auth()->user()->can('Close Purchase Order'), 403);

        $purchase = Purchase::findOrFail($id);

        if (!$purchase->isPaymentUploaded()) {
            $this->notify('Cannot close a purchase order without payment proof.', 'Error', 'error');
            return back();
        }

        $purchase->update(['payment_status' => 'closed']);

        $this->notify('Purchase order marked as closed.', 'Success', 'success');
        return back();
    }

    public function receivingDetail($id)
    {
        $receiving = SupplierReceiving::with([
            'purchase.purchaseItems.boqItem', 'supplier', 'project', 'receivedBy', 'inspections'
        ])->findOrFail($id);

        // Existing delivery overheads (loading/offloading/transportation) recorded
        // for this receiving — stored as ProjectExpense rows under the
        // "Overhead Expense" cost category, tagged via expense_subtype.
        $overheads = \App\Models\ProjectExpense::where('supplier_receiving_id', $receiving->id)
            ->get()
            ->keyBy('expense_subtype');

        return view('pages.procurement.supplier_receiving_detail')->with([
            'receiving' => $receiving,
            'overheads' => $overheads,
        ]);
    }

    /**
     * Save delivery overheads for a supplier receiving — loading, offloading,
     * transportation. Each non-zero amount is upserted as a ProjectExpense row
     * under the "Overhead Expense" cost category so it flows into the finance
     * reports automatically.
     */
    public function storeReceivingOverheads(Request $request, $id)
    {
        $receiving = SupplierReceiving::with('project')->findOrFail($id);

        $request->validate([
            'loading_amount'        => 'nullable|numeric|min:0',
            'offloading_amount'     => 'nullable|numeric|min:0',
            'transportation_amount' => 'nullable|numeric|min:0',
            'overhead_notes'        => 'nullable|string|max:500',
            'expense_date'          => 'nullable|date',
        ]);

        $category = \App\Models\CostCategory::firstOrCreate(['name' => 'Overhead Expense']);
        $expenseDate = $request->input('expense_date') ?: ($receiving->date?->toDateString() ?? now()->toDateString());
        $notes = $request->input('overhead_notes');

        if (! $receiving->project_id) {
            $this->notify('Cannot save overheads — this receiving has no linked project.', 'Error', 'error');
            return back();
        }

        $types = [
            'loading'        => $request->input('loading_amount'),
            'offloading'     => $request->input('offloading_amount'),
            'transportation' => $request->input('transportation_amount'),
        ];

        foreach ($types as $subtype => $amount) {
            $amount = $amount === null || $amount === '' ? null : (float) $amount;

            $existing = \App\Models\ProjectExpense::where('supplier_receiving_id', $receiving->id)
                ->where('expense_subtype', $subtype)
                ->first();

            // Zero / blank → drop any existing row so the form reflects truth.
            if ($amount === null || $amount <= 0) {
                $existing?->delete();
                continue;
            }

            $payload = [
                'project_id'            => $receiving->project_id,
                'cost_category_id'      => $category->id,
                'supplier_receiving_id' => $receiving->id,
                'expense_subtype'       => $subtype,
                'amount'                => $amount,
                'description'           => ucfirst($subtype) . ' for receiving ' . ($receiving->receiving_number ?? '#' . $receiving->id),
                'remarks'               => $notes,
                'expense_date'          => $expenseDate,
                'created_by'            => auth()->id(),
                'status'                => 'draft',
            ];

            if ($existing) {
                $existing->update($payload);
            } else {
                \App\Models\ProjectExpense::create($payload);
            }
        }

        $this->notify('Delivery overheads saved.', 'Success', 'success');
        return back();
    }
}
