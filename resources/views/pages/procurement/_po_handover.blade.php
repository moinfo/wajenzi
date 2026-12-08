{{-- Approved PO: Procurement -> Supplier -> Finance, before any delivery --}}
@php $canSend = auth()->user()->can('Send Purchase Order'); @endphp
<div class="details-card" style="margin-bottom: 25px;">
    <div class="card-header" style="padding: 15px 25px; border-bottom: 1px solid #e9ecef;">
        <h3 style="margin: 0; color: #0066cc; font-weight: 600; font-size: 18px;">
            <i class="fa fa-paper-plane"></i> Supplier &amp; Finance
        </h3>
    </div>
    <div class="card-body" style="padding: 25px;">
        @if($errors->any())
            <div class="alert alert-danger">
                @foreach($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif

        <div class="row">
            <div class="col-md-6 mb-3">
                <strong>1. Send the order to the supplier</strong>
                <div class="mt-2">
                    <a href="{{ route('purchase_order.pdf', $purchase->id) }}" class="btn btn-sm btn-outline-primary">
                        <i class="fa fa-file-pdf-o"></i> Download PO (PDF)
                    </a>
                    @if($canSend && !$purchase->sent_to_supplier_at)
                        <form method="post" action="{{ route('purchase_order.sent', $purchase->id) }}" class="d-inline"
                              onsubmit="return confirm('Confirm that the supplier has received this order?')">
                            @csrf
                            <button type="submit" class="btn btn-sm btn-primary"><i class="fa fa-check"></i> Mark as Sent to Supplier</button>
                        </form>
                    @endif
                </div>
                <small class="text-muted">
                    @if($purchase->sent_to_supplier_at)
                        Sent by {{ $purchase->sentToSupplierBy?->name }} on {{ $purchase->sent_to_supplier_at->format('Y-m-d H:i') }}
                    @else
                        Not sent yet
                    @endif
                </small>
            </div>

            <div class="col-md-6 mb-3">
                <strong>2. Give Finance the supplier's receipt</strong>
                @if($purchase->supplier_receipt)
                    <div class="mt-2">
                        <a href="{{ \App\Models\Purchase::resolveAttachmentUrl($purchase->supplier_receipt) }}" target="_blank" class="btn btn-sm btn-outline-success">
                            <i class="fa fa-paperclip"></i> View Receipt
                        </a>
                    </div>
                    <small class="text-muted">Uploaded by {{ $purchase->supplierReceiptUploadedBy?->name }} on {{ $purchase->supplier_receipt_uploaded_at?->format('Y-m-d H:i') }}</small>
                @elseif($canSend && $purchase->sent_to_supplier_at)
                    <form method="post" action="{{ route('purchase_order.receipt', $purchase->id) }}" enctype="multipart/form-data" class="mt-2">
                        @csrf
                        <input type="file" name="supplier_receipt" class="form-control mb-2" accept=".pdf,.jpg,.jpeg,.png" required>
                        <button type="submit" class="btn btn-sm btn-primary"><i class="fa fa-upload"></i> Send Receipt to Finance</button>
                    </form>
                @else
                    <div class="mt-2"><small class="text-muted">{{ $purchase->sent_to_supplier_at ? 'Waiting for Procurement' : 'Available after the order is sent' }}</small></div>
                @endif
            </div>
        </div>

        @if($purchase->awaitingSupplierReceipt())
            <div class="alert alert-warning mb-0 py-2"><i class="fa fa-lock"></i> Delivery cannot be recorded until the receipt is with Finance.</div>
        @endif
    </div>
</div>
