@extends('layouts.backend')

@section('content')
    @inject('approvalService', 'App\Services\ApprovalService')

    @if($approval_data == null)
        @php
            header("Location: " . URL::to('/404'), true, 302);
            exit();
        @endphp
    @endif

    <!-- Main Container -->
    <div class="container-fluid">
        <div class="content">
            <!-- Header Section -->
            @include('approvals._header', ['page_name'=> $page_name,'approval_data_name'=> $approval_data_name ])

            <!-- Payment Details Card -->
            @include('approvals._payment_details', ['approval_data' => $approval_data])

            @if(isset($purchaseItems) && $purchaseItems->count())
            <div class="details-card" style="margin-bottom: 25px;">
                <div class="card-header" style="background-color: #f8f9fa; padding: 15px 25px; border-bottom: 1px solid #e9ecef;">
                    <h3 style="margin: 0; color: #0066cc; font-weight: 600; font-size: 18px;">
                        <i class="fas fa-boxes me-2"></i> Order Items
                    </h3>
                </div>
                <div class="card-body" style="padding: 25px;">
                    <div class="table-responsive">
                        <table class="table table-bordered table-striped table-vcenter">
                            <thead>
                                <tr>
                                    <th style="width: 40px;">#</th>
                                    <th>Description</th>
                                    <th>BOQ Item</th>
                                    <th class="text-center">Unit</th>
                                    <th class="text-right">Qty</th>
                                    <th class="text-right">Unit Price</th>
                                    <th class="text-right">Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                @php $itemsTotal = 0; @endphp
                                @foreach($purchaseItems as $pItem)
                                    @php $itemsTotal += $pItem->total_price; @endphp
                                    <tr>
                                        <td>{{ $loop->iteration }}</td>
                                        <td>{{ $pItem->description }}</td>
                                        <td>{{ $pItem->boqItem?->item_code ?? '-' }}</td>
                                        <td class="text-center">{{ $pItem->unit }}</td>
                                        <td class="text-right">{{ number_format($pItem->quantity, 2) }}</td>
                                        <td class="text-right">{{ number_format($pItem->unit_price, 2) }}</td>
                                        <td class="text-right">{{ number_format($pItem->total_price, 2) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot>
                                <tr>
                                    <td colspan="6" class="text-right"><strong>Subtotal</strong></td>
                                    <td class="text-right"><strong>{{ number_format($itemsTotal, 2) }}</strong></td>
                                </tr>
                                <tr>
                                    <td colspan="6" class="text-right">VAT (18%)</td>
                                    <td class="text-right">{{ number_format($itemsTotal * 0.18, 2) }}</td>
                                </tr>
                                <tr style="font-size: 1.1em;">
                                    <td colspan="6" class="text-right"><strong>Grand Total</strong></td>
                                    <td class="text-right"><strong>{{ number_format($itemsTotal * 1.18, 2) }}</strong></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </div>
            @endif

            @if(isset($inspectionItems) && $inspectionItems && $inspectionItems->count())
            <div class="details-card" style="margin-bottom: 25px;">
                <div class="card-header" style="background-color: #f8f9fa; padding: 15px 25px; border-bottom: 1px solid #e9ecef;">
                    <h3 style="margin: 0; color: #0066cc; font-weight: 600; font-size: 18px;">
                        <i class="fas fa-boxes me-2"></i> Delivered Items
                    </h3>
                </div>
                <div class="card-body" style="padding: 25px;">
                    <div class="table-responsive">
                        <table class="table table-bordered table-striped table-vcenter">
                            <thead>
                                <tr>
                                    <th style="width: 40px;">#</th>
                                    <th>Description</th>
                                    <th>BOQ Item</th>
                                    <th class="text-center">Unit</th>
                                    <th class="text-right">Qty Ordered</th>
                                    <th class="text-right">Qty Received</th>
                                    <th class="text-right">Accepted</th>
                                    <th class="text-center">Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($inspectionItems as $pItem)
                                    <tr>
                                        <td>{{ $loop->iteration }}</td>
                                        <td>{{ $pItem->description }}</td>
                                        <td><code>{{ $pItem->boqItem?->item_code ?? '-' }}</code></td>
                                        <td class="text-center">{{ $pItem->unit }}</td>
                                        <td class="text-right">{{ number_format($pItem->quantity, 2) }}</td>
                                        <td class="text-right">{{ number_format($pItem->quantity_received, 2) }}</td>
                                        @php $inspected = $approval_data->items->firstWhere('purchase_item_id', $pItem->id); @endphp
                                        <td class="text-right font-w600">{{ $inspected ? number_format($inspected->quantity_accepted, 2) : '-' }}</td>
                                        <td class="text-center">
                                            <span class="badge badge-{{ $pItem->status_badge_class ?? 'secondary' }}">
                                                {{ ucfirst($pItem->status ?? 'pending') }}
                                            </span>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    @if(isset($criteria_checklist) && is_array($criteria_checklist) && count($criteria_checklist))
                    <div style="margin-top: 20px; padding-top: 15px; border-top: 1px solid #e9ecef;">
                        <h5 style="color: #0066cc; font-weight: 600; margin-bottom: 12px;">
                            <i class="fas fa-clipboard-check me-1"></i> Inspection Checklist
                        </h5>
                        <div class="row">
                            @foreach($criteria_checklist as $key => $passed)
                                <div class="col-md-4 mb-2">
                                    <span style="color: {{ $passed ? '#16a34a' : '#dc2626' }};">
                                        <i class="fa {{ $passed ? 'fa-check-circle' : 'fa-times-circle' }} mr-1"></i>
                                    </span>
                                    {{ ucfirst(str_replace('_', ' ', $key)) }}
                                </div>
                            @endforeach
                        </div>
                    </div>
                    @endif

                    @if(isset($inspection_notes) && $inspection_notes)
                    <div style="margin-top: 15px; padding-top: 15px; border-top: 1px solid #e9ecef;">
                        <h5 style="color: #0066cc; font-weight: 600; margin-bottom: 8px;">
                            <i class="fas fa-sticky-note me-1"></i> Inspector Notes
                        </h5>
                        <p class="text-muted mb-0">{{ $inspection_notes }}</p>
                    </div>
                    @endif

                    @if(isset($rejection_reason) && $rejection_reason)
                    <div style="margin-top: 15px; padding: 12px 15px; background: #fef2f2; border-radius: 8px; border-left: 4px solid #dc2626;">
                        <h5 style="color: #dc2626; font-weight: 600; margin-bottom: 4px;">
                            <i class="fas fa-exclamation-triangle me-1"></i> Rejection Reason
                        </h5>
                        <p class="mb-0">{{ $rejection_reason }}</p>
                    </div>
                    @endif
                </div>
            </div>
            @endif

            @if(isset($model) && $model === 'Purchase' && strtoupper($approval_data->status ?? '') === 'APPROVED' && $approval_data->material_request_id && !$approval_data->awaitingSupplierReceipt() && isset($purchaseItems) && $purchaseItems->contains(fn($i) => !$i->isFullyReceived()))
            <div class="text-center mb-4">
                <a href="{{ route('purchase_order.record_delivery', $approval_data->id) }}"
                    class="btn btn-lg btn-info">
                    <i class="fa fa-truck mr-1"></i> Record Delivery
                </a>
            </div>
            @endif

            @if(isset($model) && $model === 'MaterialInspection')
                <x-signature_required />
                <div class="details-card" style="margin-bottom: 25px;">
                    <div class="card-body d-flex justify-content-between align-items-center flex-wrap" style="padding: 20px 25px;">
                        <div>
                            <strong>Inspector's signature</strong> · {{ $approval_data->inspector?->name }}<br>
                            @if($signature = $approval_data->inspector_signature ?: $approval_data->inspector?->file)
                                <img src="{{ asset($signature) }}" alt="Inspector signature" style="max-height: 60px; max-width: 220px;">
                            @else
                                <span class="text-muted">No signature on file</span>
                            @endif
                        </div>
                        <a href="{{ route('material_inspection.pdf', $approval_data->id) }}" class="btn btn-outline-primary">
                            <i class="fa fa-file-pdf-o"></i> Download Inspection Form (PDF)
                        </a>
                    </div>
                </div>
            @endif

            @if(isset($model) && $model === 'Purchase' && $approval_data->material_request_id)
                @if(strtoupper($approval_data->status ?? '') === 'APPROVED')
                    @include('pages.procurement._po_handover', ['purchase' => $approval_data])
                @endif
                @if($approval_data->canBeDeletedBy(auth()->user()))
                    <form method="post" action="{{ route('purchase_order.delete', $approval_data->id) }}" class="text-right mb-4"
                          onsubmit="return confirm('Delete this purchase order? This cannot be undone.')">
                        @csrf
                        <button type="submit" class="btn btn-outline-danger"><i class="fa fa-trash"></i> Delete Purchase Order</button>
                    </form>
                @endif
            @endif

            {{-- Payment Section (Finance uploads / Procurement closes) --}}
            @if(isset($model) && $model === 'Purchase' && strtoupper($approval_data->status ?? '') === 'APPROVED')
            @php $payStatus = $approval_data->payment_status; @endphp
            <div class="details-card" style="margin-bottom: 25px;">
                <div class="card-header" style="background-color: {{ $payStatus === 'closed' ? '#e8f5e9' : ($payStatus === 'paid' ? '#fff8e1' : '#f8f9fa') }}; padding: 15px 25px; border-bottom: 1px solid #e9ecef;">
                    <h3 style="margin: 0; color: #0066cc; font-weight: 600; font-size: 18px;">
                        <i class="fa fa-money"></i> Payment Status
                        @if($payStatus === 'closed')
                            <span class="badge badge-dark ml-2">CLOSED</span>
                        @elseif($payStatus === 'paid')
                            <span class="badge badge-success ml-2">PAID</span>
                        @else
                            <span class="badge badge-warning ml-2">PENDING PAYMENT</span>
                        @endif
                    </h3>
                </div>
                <div class="card-body" style="padding: 25px;">
                    @if($payStatus === 'paid' || $payStatus === 'closed')
                        <div class="row">
                            <div class="col-md-3">
                                <strong>Payment Date</strong><br>
                                {{ $approval_data->payment_date ?? '-' }}
                            </div>
                            <div class="col-md-3">
                                <strong>Reference</strong><br>
                                {{ $approval_data->payment_reference ?? '-' }}
                            </div>
                            <div class="col-md-3">
                                <strong>Uploaded By</strong><br>
                                {{ $approval_data->paymentUploadedBy?->name ?? '-' }}
                            </div>
                            <div class="col-md-3">
                                <strong>Payment Slip</strong><br>
                                @if($approval_data->payment_attachment_url)
                                    <a href="{{ $approval_data->payment_attachment_url }}" target="_blank"
                                       class="btn btn-sm btn-outline-success">
                                        <i class="fa fa-paperclip"></i> View Attachment
                                    </a>
                                @else
                                    <span class="text-muted">-</span>
                                @endif
                            </div>
                        </div>
                        @if($approval_data->payment_note)
                            <div class="mt-3 p-2" style="background:#f9f9f9; border-left:3px solid #4caf50; border-radius:4px;">
                                <strong>Note:</strong> {{ $approval_data->payment_note }}
                            </div>
                        @endif

                        {{-- Procurement: Close button --}}
                        @if($payStatus === 'paid')
                            @can('Close Purchase Order')
                            <div class="mt-4">
                                <form method="post" action="{{ route('purchase_order.close', $approval_data->id) }}"
                                      onsubmit="return confirm('Mark this Purchase Order as CLOSED?')">
                                    @csrf
                                    <button type="submit" class="btn btn-dark">
                                        <i class="fa fa-check-square-o"></i> Mark as Closed
                                    </button>
                                </form>
                            </div>
                            @endcan
                        @endif
                    @else
                        {{-- Finance: Upload payment button --}}
                        @can('Upload Payment Attachment')
                        <div class="text-center py-3">
                            <p class="text-muted mb-3">No payment proof has been uploaded yet.</p>
                            <a href="{{ route('purchase_order.record_payment', $approval_data->id) }}"
                               class="btn btn-warning">
                                <i class="fa fa-upload"></i> Upload Payment Attachment
                            </a>
                        </div>
                        @else
                        <p class="text-muted text-center py-3">Awaiting Finance to upload payment proof.</p>
                        @endcan
                    @endif
                </div>
            </div>
            @endif

            {{-- Site Payment Request: line items + supporting docs + payment --}}
            @if(isset($model) && $model === 'SitePaymentRequest')
            <div class="details-card" style="margin-bottom: 25px;">
                <div class="card-header" style="background-color: #f8f9fa; padding: 15px 25px; border-bottom: 1px solid #e9ecef;">
                    <h3 style="margin: 0; color: #0066cc; font-weight: 600; font-size: 18px;">
                        <i class="fa fa-money"></i> Payment Lines
                    </h3>
                </div>
                <div class="card-body" style="padding: 25px;">
                    <div class="table-responsive">
                        <table class="table table-bordered table-striped table-vcenter">
                            <thead>
                                <tr>
                                    <th style="width:40px;">#</th>
                                    <th>Payee</th>
                                    <th>Reason</th>
                                    <th>Category</th>
                                    <th>Bank/Mobile</th>
                                    <th>Account Name</th>
                                    <th class="text-right">Amount (TZS)</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($approval_data->lines as $line)
                                    <tr>
                                        <td>{{ $loop->iteration }}</td>
                                        <td>{{ $line->payee_name }}</td>
                                        <td>{{ $line->reason }}</td>
                                        <td><span class="badge badge-{{ $line->category === 'labour' ? 'info' : 'secondary' }}">{{ ucfirst($line->category) }}</span></td>
                                        <td>{{ $line->channel->name ?? '—' }}</td>
                                        <td>{{ $line->account_name ?? '—' }}</td>
                                        <td class="text-right">{{ number_format((float)$line->amount) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot>
                                <tr class="table-success">
                                    <th colspan="6" class="text-right">TOTAL</th>
                                    <th class="text-right">{{ number_format((float)$approval_data->total_amount) }}</th>
                                </tr>
                            </tfoot>
                        </table>
                    </div>

                    @if($approval_data->files->count())
                        <div style="margin-top: 15px; padding-top: 15px; border-top: 1px solid #e9ecef;">
                            <h5 style="color: #0066cc; font-weight: 600; margin-bottom: 8px;">
                                <i class="fas fa-paperclip me-1"></i> Supporting Documents
                            </h5>
                            @foreach($approval_data->files as $file)
                                <a href="{{ url($file->file_path) }}" target="_blank" class="btn btn-sm btn-outline-info mb-1">
                                    <i class="fa fa-file"></i> {{ $file->original_name ?? 'Document' }}
                                </a>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>

            {{-- Finance: record / view payment (only once fully approved) --}}
            @if($approval_data->isFullyApproved())
            <div class="details-card" style="margin-bottom: 25px;">
                <div class="card-header" style="background-color: {{ $approval_data->isPaid() ? '#e8f5e9' : '#f8f9fa' }}; padding: 15px 25px; border-bottom: 1px solid #e9ecef;">
                    <h3 style="margin: 0; color: #0066cc; font-weight: 600; font-size: 18px;">
                        <i class="fa fa-university"></i> Payment Status
                        @if($approval_data->isPaid())
                            <span class="badge badge-success ml-2">PAID</span>
                        @else
                            <span class="badge badge-warning ml-2">PENDING PAYMENT</span>
                        @endif
                    </h3>
                </div>
                <div class="card-body" style="padding: 25px;">
                    @if($approval_data->isPaid())
                        <div class="row">
                            <div class="col-md-3"><strong>Payment Date</strong><br>{{ optional($approval_data->paid_date)->format('d M Y') ?? '-' }}</div>
                            <div class="col-md-3"><strong>Reference</strong><br>{{ $approval_data->payment_reference ?? '-' }}</div>
                            <div class="col-md-3"><strong>Paid By</strong><br>{{ $approval_data->payer->name ?? '-' }}</div>
                            <div class="col-md-3">
                                <strong>Payment Slip</strong><br>
                                @if($approval_data->payment_slip)
                                    <a href="{{ url($approval_data->payment_slip) }}" target="_blank" class="btn btn-sm btn-outline-success"><i class="fa fa-paperclip"></i> View</a>
                                @else
                                    <span class="text-muted">-</span>
                                @endif
                            </div>
                        </div>
                        @if($approval_data->payment_note)
                            <div class="mt-3 p-2" style="background:#f9f9f9; border-left:3px solid #4caf50; border-radius:4px;">
                                <strong>Note:</strong> {{ $approval_data->payment_note }}
                            </div>
                        @endif
                    @else
                        @can('Process Site Payment')
                        <form method="post" action="{{ route('site_paylog.requests.pay', $approval_data->id) }}" enctype="multipart/form-data">
                            @csrf
                            <div class="row">
                                <div class="col-md-4 form-group">
                                    <label class="control-label required">Payment Reference</label>
                                    <input type="text" name="payment_reference" class="form-control" placeholder="Bank / mobile transaction ref" required>
                                </div>
                                <div class="col-md-3 form-group">
                                    <label class="control-label required">Payment Date</label>
                                    <input type="date" name="payment_date" class="form-control" value="{{ date('Y-m-d') }}" required>
                                </div>
                                <div class="col-md-5 form-group">
                                    <label class="control-label">Payment Slip <small class="text-muted">(optional)</small></label>
                                    <input type="file" name="payment_slip" class="form-control" accept=".png,.jpg,.jpeg,.pdf">
                                </div>
                            </div>
                            <div class="form-group">
                                <label class="control-label">Note <small class="text-muted">(optional)</small></label>
                                <textarea name="payment_note" rows="2" class="form-control" placeholder="Any payment remarks"></textarea>
                            </div>
                            <button type="submit" class="btn btn-success" onclick="return confirm('Confirm this payment has been issued?');">
                                <i class="fa fa-check"></i> Record Payment &amp; Close
                            </button>
                        </form>
                        @else
                        <p class="text-muted text-center py-3 mb-0">Approved — awaiting Finance to record the payment.</p>
                        @endcan
                    @endif
                </div>
            </div>
            @endif
            @endif

            {{-- Quotation Comparison Items --}}
            @if(isset($quotations) && $quotations->count())
            <div class="details-card" style="margin-bottom: 25px;">
                <div class="card-header" style="background-color: #f8f9fa; padding: 15px 25px; border-bottom: 1px solid #e9ecef;">
                    <h3 style="margin: 0; color: #0066cc; font-weight: 600; font-size: 18px;">
                        <i class="fas fa-balance-scale me-2"></i> Supplier Quotation Comparison
                    </h3>
                </div>
                <div class="card-body" style="padding: 25px;">
                    @if(isset($recommendation_reason) && $recommendation_reason)
                    <div style="background: #e8f5e9; border-left: 4px solid #4CAF50; padding: 12px 16px; border-radius: 4px; margin-bottom: 20px;">
                        <strong style="color: #2e7d32;"><i class="fas fa-thumbs-up me-1"></i> Recommendation:</strong>
                        <span style="color: #333;">{{ $recommendation_reason }}</span>
                    </div>
                    @endif

                    <div class="table-responsive">
                        <table class="table table-bordered table-striped table-vcenter" style="font-size: 14px;">
                            <thead style="background: #f1f3f5;">
                                <tr>
                                    <th style="width: 35px;">#</th>
                                    <th>Item Description</th>
                                    <th class="text-center">Unit</th>
                                    <th class="text-center">Qty</th>
                                    @foreach($quotations as $q)
                                        <th class="text-right" style="min-width: 120px; {{ $approval_data->selected_quotation_id == $q->id ? 'background: #e8f5e9;' : '' }}">
                                            {{ $q->supplier?->name ?? 'Supplier' }}
                                            @if($approval_data->selected_quotation_id == $q->id)
                                                <br><span class="badge bg-success" style="font-size: 10px;">Selected</span>
                                            @endif
                                        </th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @php
                                    // Build lookup: material_request_item_id => [quotation_id => item]
                                    $itemMatrix = [];
                                    $mrItems = $approval_data->materialRequest?->items ?? collect();

                                    foreach ($quotations as $q) {
                                        foreach ($q->items as $qi) {
                                            $key = $qi->material_request_item_id ?? $qi->boq_item_id ?? $qi->description;
                                            $itemMatrix[$key][$q->id] = $qi;
                                        }
                                    }
                                    $rowNum = 0;
                                @endphp

                                @if($mrItems->count())
                                    @foreach($mrItems as $mrItem)
                                        @php $rowNum++; $key = $mrItem->id; @endphp
                                        <tr>
                                            <td>{{ $rowNum }}</td>
                                            <td>{{ $mrItem->boqItem?->description ?? $mrItem->description ?? '-' }}</td>
                                            <td class="text-center">{{ $mrItem->unit ?? $mrItem->boqItem?->unit ?? '-' }}</td>
                                            <td class="text-center">{{ number_format($mrItem->quantity_requested, 2) }}</td>
                                            @foreach($quotations as $q)
                                                @php $qi = $itemMatrix[$key][$q->id] ?? null; @endphp
                                                <td class="text-right" style="{{ $approval_data->selected_quotation_id == $q->id ? 'background: #f1f8e9;' : '' }}">
                                                    @if($qi)
                                                        {{ number_format($qi->unit_price, 2) }}
                                                        <br><small class="text-muted">= {{ number_format($qi->total_price, 2) }}</small>
                                                    @else
                                                        <span class="text-muted">-</span>
                                                    @endif
                                                </td>
                                            @endforeach
                                        </tr>
                                    @endforeach
                                @else
                                    {{-- Fallback: use first quotation's items as rows --}}
                                    @foreach($quotations->first()?->items ?? [] as $qi)
                                        @php $rowNum++; @endphp
                                        <tr>
                                            <td>{{ $rowNum }}</td>
                                            <td>{{ $qi->description ?? $qi->boqItem?->description ?? '-' }}</td>
                                            <td class="text-center">{{ $qi->unit ?? '-' }}</td>
                                            <td class="text-center">{{ number_format($qi->quantity, 2) }}</td>
                                            @foreach($quotations as $q)
                                                @php
                                                    $matchItem = $q->items->first(function($i) use ($qi) {
                                                        return ($i->material_request_item_id && $i->material_request_item_id == $qi->material_request_item_id)
                                                            || ($i->boq_item_id && $i->boq_item_id == $qi->boq_item_id);
                                                    });
                                                @endphp
                                                <td class="text-right" style="{{ $approval_data->selected_quotation_id == $q->id ? 'background: #f1f8e9;' : '' }}">
                                                    @if($matchItem)
                                                        {{ number_format($matchItem->unit_price, 2) }}
                                                        <br><small class="text-muted">= {{ number_format($matchItem->total_price, 2) }}</small>
                                                    @else
                                                        <span class="text-muted">-</span>
                                                    @endif
                                                </td>
                                            @endforeach
                                        </tr>
                                    @endforeach
                                @endif
                            </tbody>
                            <tfoot style="font-weight: 600; background: #f8f9fa;">
                                <tr>
                                    <td colspan="4" class="text-right">Subtotal</td>
                                    @foreach($quotations as $q)
                                        <td class="text-right" style="{{ $approval_data->selected_quotation_id == $q->id ? 'background: #e8f5e9;' : '' }}">
                                            {{ number_format($q->total_amount ?? 0, 2) }}
                                        </td>
                                    @endforeach
                                </tr>
                                <tr>
                                    <td colspan="4" class="text-right">VAT</td>
                                    @foreach($quotations as $q)
                                        <td class="text-right" style="{{ $approval_data->selected_quotation_id == $q->id ? 'background: #e8f5e9;' : '' }}">
                                            {{ number_format($q->vat_amount ?? 0, 2) }}
                                        </td>
                                    @endforeach
                                </tr>
                                <tr style="font-size: 1.05em;">
                                    <td colspan="4" class="text-right"><strong>Grand Total</strong></td>
                                    @foreach($quotations as $q)
                                        <td class="text-right" style="{{ $approval_data->selected_quotation_id == $q->id ? 'background: #c8e6c9; font-weight: 700;' : '' }}">
                                            <strong>{{ number_format($q->grand_total ?? 0, 2) }}</strong>
                                        </td>
                                    @endforeach
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </div>
            @endif

            {{-- Project Schedule Section (only for Project model) --}}
            @if(isset($model) && $model === 'Project')
                @php
                    // Look for schedule linked directly to this project
                    $projectSchedule = \App\Models\ProjectSchedule::with(['assignedArchitect', 'activities'])
                        ->where('project_id', $approval_data->id)
                        ->first();

                    // If not found, check via linked leads
                    if (!$projectSchedule) {
                        $linkedLeadIds = \App\Models\Lead::where('project_id', $approval_data->id)->pluck('id');
                        if ($linkedLeadIds->isNotEmpty()) {
                            $projectSchedule = \App\Models\ProjectSchedule::with(['assignedArchitect', 'activities'])
                                ->whereIn('lead_id', $linkedLeadIds)
                                ->first();
                        }
                    }

                    $isApproved = strtoupper($approval_data->status ?? '') === 'APPROVED';
                @endphp

                @if($projectSchedule)
                    <div class="details-card" style="margin-bottom: 25px;">
                        <div class="card-header" style="background-color: #f8f9fa; padding: 15px 25px; border-bottom: 1px solid #e9ecef; display: flex; justify-content: space-between; align-items: center;">
                            <h3 style="margin: 0; color: #0066cc; font-weight: 600; font-size: 18px;">
                                <i class="fa fa-calendar-alt mr-2"></i> Project Schedule
                            </h3>
                            <a href="{{ route('project-schedules.show', $projectSchedule) }}" class="btn btn-sm btn-info">
                                <i class="fa fa-eye mr-1"></i> View Full Schedule
                            </a>
                        </div>
                        <div class="card-body" style="padding: 25px;">
                            <div class="row">
                                <div class="col-md-3">
                                    <strong>Status:</strong><br>
                                    @php
                                        $schedColors = ['draft' => 'secondary', 'pending_confirmation' => 'warning', 'confirmed' => 'info', 'in_progress' => 'primary', 'completed' => 'success', 'cancelled' => 'danger'];
                                    @endphp
                                    <span class="badge badge-{{ $schedColors[$projectSchedule->status] ?? 'secondary' }}">
                                        {{ ucwords(str_replace('_', ' ', $projectSchedule->status)) }}
                                    </span>
                                </div>
                                <div class="col-md-3">
                                    <strong>Architect:</strong><br>
                                    {{ $projectSchedule->assignedArchitect->name ?? 'Unassigned' }}
                                </div>
                                <div class="col-md-3">
                                    <strong>Start:</strong><br>
                                    {{ $projectSchedule->start_date->format('d/m/Y') }}
                                </div>
                                <div class="col-md-3">
                                    <strong>End:</strong><br>
                                    {{ $projectSchedule->end_date ? $projectSchedule->end_date->format('d/m/Y') : 'N/A' }}
                                </div>
                            </div>
                            <div class="row mt-3">
                                <div class="col-12">
                                    <strong>Progress:</strong>
                                    <div class="progress mt-1" style="height: 22px;">
                                        <div class="progress-bar bg-success" role="progressbar" style="width: {{ $projectSchedule->progress }}%">
                                            {{ $projectSchedule->progress }}%
                                        </div>
                                    </div>
                                </div>
                            </div>
                            @if(in_array($projectSchedule->status, ['draft', 'pending_confirmation']))
                                <div class="alert alert-warning mt-3 mb-0">
                                    <i class="fa fa-exclamation-triangle mr-2"></i>
                                    Schedule is not yet confirmed. <a href="{{ route('project-schedules.show', $projectSchedule) }}">Review and confirm</a> to activate activities.
                                </div>
                            @endif
                        </div>
                    </div>
                @elseif($isApproved)
                    <div class="details-card" style="margin-bottom: 25px;">
                        <div class="card-header" style="background-color: #f8f9fa; padding: 15px 25px; border-bottom: 1px solid #e9ecef;">
                            <h3 style="margin: 0; color: #0066cc; font-weight: 600; font-size: 18px;">
                                <i class="fa fa-calendar-alt mr-2"></i> Project Schedule
                            </h3>
                        </div>
                        <div class="card-body" style="padding: 25px; text-align: center;">
                            <p class="text-muted mb-3">No schedule has been created for this project yet.</p>
                            <button type="button" class="btn btn-success" data-toggle="modal" data-target="#createProjectScheduleModal">
                                <i class="fa fa-plus mr-1"></i> Create Project Schedule
                            </button>
                        </div>
                    </div>

                    {{-- Create Schedule Modal --}}
                    <div class="modal fade" id="createProjectScheduleModal" tabindex="-1">
                        <div class="modal-dialog">
                            <div class="modal-content">
                                <form action="{{ route('projects.schedule.create', $approval_data->id) }}" method="POST">
                                    @csrf
                                    <div class="modal-header" style="background: #0066cc; color: white;">
                                        <h5 class="modal-title"><i class="fa fa-calendar-alt mr-2"></i>Create Project Schedule</h5>
                                        <button type="button" class="close text-white" data-dismiss="modal">&times;</button>
                                    </div>
                                    <div class="modal-body">
                                        @if($errors->any())
                                            <div class="alert alert-danger">
                                                @foreach($errors->all() as $error)
                                                    <div>{{ $error }}</div>
                                                @endforeach
                                            </div>
                                        @endif
                                        <p>This will create a project schedule with all activities based on the standard template.</p>
                                        <div class="form-group">
                                            <label for="schedule_start_date"><strong>Project Start Date</strong> <span class="text-danger">*</span></label>
                                            <input type="text" name="start_date" id="schedule_start_date" class="form-control datepicker"
                                                   value="{{ date('Y-m-d') }}" required>
                                            <small class="text-muted">All activity dates will be calculated from this date (excluding weekends and holidays).</small>
                                        </div>
                                        <div class="form-group mt-3">
                                            <label for="assigned_architect_id"><strong>Assign Architect</strong> <small class="text-muted">(optional - auto-assigned if left empty)</small></label>
                                            <select name="assigned_architect_id" id="assigned_architect_id" class="form-control">
                                                <option value="">-- Auto-assign (least workload) --</option>
                                                @php
                                                    $architects = \App\Models\User::whereHas('roles', function($q) {
                                                        $q->whereIn('name', ['Architect', 'Admin', 'Super Admin', 'Project Manager']);
                                                    })->orWhere('designation', 'like', '%architect%')->orderBy('name')->get();
                                                @endphp
                                                @foreach($architects as $architect)
                                                    <option value="{{ $architect->id }}">
                                                        {{ $architect->name }} ({{ $architect->designation ?? $architect->roles->first()->name ?? 'Staff' }})
                                                    </option>
                                                @endforeach
                                            </select>
                                        </div>
                                    </div>
                                    <div class="modal-footer">
                                        <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button>
                                        <button type="submit" class="btn btn-success"><i class="fa fa-check mr-1"></i> Create Schedule</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                @endif
            @endif

            {{-- Imprest Retirement Section --}}
            @if(isset($model) && $model === 'ImprestRequest' && strtoupper($approval_data->status ?? '') === 'APPROVED')
                <div class="details-card" style="margin-bottom: 25px;">
                    <div class="card-header" style="background-color: #f8f9fa; padding: 15px 25px; border-bottom: 1px solid #e9ecef;">
                        <h3 style="margin: 0; color: #0066cc; font-weight: 600; font-size: 18px;">
                            <i class="fa fa-receipt mr-2"></i> Imprest Retirement
                        </h3>
                    </div>
                    <div class="card-body" style="padding: 25px;">
                        @if($approval_data->isRetired())
                            <div class="alert alert-success" style="margin-bottom: 0;">
                                <i class="fa fa-check-circle mr-1"></i>
                                <strong>Retirement closed</strong>
                                @if($approval_data->retired_at)
                                    on {{ $approval_data->retired_at->format('d M Y H:i') }}.
                                @endif
                                <a href="{{ url($approval_data->retirement_file) }}" target="_blank" class="btn btn-sm btn-outline-success ml-2">
                                    <i class="fa fa-file-text-o mr-1"></i> View document
                                </a>
                                @if($approval_data->retirement_notes)
                                    <hr>
                                    <strong>Notes:</strong> {{ $approval_data->retirement_notes }}
                                @endif
                            </div>
                        @else
                            <p class="text-muted">This imprest is approved but has not yet been retired. Upload a receipt or supporting document to close it.</p>
                            <form method="post" action="{{ route('imprest_request.retire', ['id' => $approval_data->id]) }}" enctype="multipart/form-data">
                                @csrf
                                <div class="form-group">
                                    <label for="retirement_file_inline" class="control-label required">Retirement Document</label>
                                    <input type="file" name="retirement_file" id="retirement_file_inline" class="form-control" required
                                           accept=".png,.jpg,.jpeg,.pdf,.doc,.docx,.xls,.xlsx">
                                </div>
                                <div class="form-group">
                                    <label for="retirement_notes_inline" class="control-label">Notes <small class="text-muted">(optional)</small></label>
                                    <textarea name="retirement_notes" id="retirement_notes_inline" class="form-control" rows="3"
                                              placeholder="Briefly describe how the imprest was used"></textarea>
                                </div>
                                <button type="submit" class="btn btn-success">
                                    <i class="fa fa-check mr-1"></i> Submit Retirement &amp; Close
                                </button>
                            </form>
                        @endif
                    </div>
                </div>
            @endif

            <!-- Approvals Section -->
            <div class="approvals-section">
                <style>
                    .approvals-section {
                        background-color: #fff;
                        border-radius: 10px;
                        box-shadow: 0 4px 16px rgba(0, 0, 0, 0.08);
                        margin-bottom: 30px;
                        overflow: hidden;
                        border: 1px solid rgba(0, 0, 0, 0.05);
                    }

                    .section-header {
                        background-color: #f8f9fa;
                        padding: 15px 25px;
                        border-bottom: 1px solid #e9ecef;
                        display: flex;
                        justify-content: space-between;
                        align-items: center;
                    }

                    .section-title {
                        margin: 0;
                        color: #0066cc;
                        font-weight: 600;
                        font-size: 18px;
                        display: flex;
                        align-items: center;
                    }

                    .section-title i {
                        margin-right: 10px;
                        color: #0066cc;
                    }

                    .section-body {
                        padding: 25px;
                    }

                    .approval-steps {
                        position: relative;
                        margin-bottom: 20px;
                    }

                    .approval-timeline {
                        position: absolute;
                        top: 0;
                        bottom: 0;
                        left: 20px;
                        width: 2px;
                        background-color: #dee2e6;
                        z-index: 1;
                    }

                    .approval-submit-container {
                        display: flex;
                        justify-content: space-between;
                        align-items: center;
                        background-color: #f8f9fa;
                        padding: 15px 25px;
                        border-radius: 8px;
                        margin-top: 20px;
                    }

                    .submit-message {
                        color: #6c757d;
                        font-size: 15px;
                    }

                    .btn-submit {
                        background-color: #4CAF50;
                        color: white;
                        border: none;
                        padding: 10px 20px;
                        border-radius: 6px;
                        font-weight: 600;
                        transition: all 0.3s ease;
                        box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1);
                    }

                    .btn-submit:hover {
                        background-color: #3e8e41;
                        transform: translateY(-2px);
                        box-shadow: 0 4px 8px rgba(0, 0, 0, 0.15);
                    }

                    /* Status indicators */
                    .status-indicator {
                        display: inline-block;
                        width: 12px;
                        height: 12px;
                        border-radius: 50%;
                        margin-right: 8px;
                    }

                    .status-pending {
                        background-color: #ffc107;
                    }

                    .status-approved {
                        background-color: #4CAF50;
                    }

                    .status-rejected {
                        background-color: #dc3545;
                    }

                    .status-waiting {
                        background-color: #6c757d;
                    }
                </style>

                @php
                    $approvalStatusValue = $approval_data->approvalStatus->status ?? null;
                    $flowMap = [
                        'Created'    => ['Not Started', 'secondary'],
                        'Submitted'  => ['Submitted',   'info'],
                        'Pending'    => ['In Progress', 'info'],
                        'Returned'   => ['Returned',    'warning'],
                        'Approved'   => ['Approved',    'success'],
                        'Rejected'   => ['Rejected',    'danger'],
                        'Discarded'  => ['Discarded',   'dark'],
                        'Overridden' => ['Overridden',  'success'],
                    ];
                    [$flowLabel, $flowColor] = $flowMap[$approvalStatusValue] ?? ['Not Started', 'secondary'];
                @endphp
                <div class="section-header">
                    <h2 class="section-title">
                        <i class="fas fa-tasks"></i> Approval Flow
                    </h2>
                    <div class="flow-status">
                        <span class="badge badge-{{ $flowColor }}">{{ $flowLabel }}</span>
                    </div>
                </div>

                <div class="section-body">
                    <!-- Approval Component -->
                    <x-ringlesoft-approval-actions :model="$approval_data" />
                </div>
            </div>
        </div>
    </div>
@endsection

@section('js_after')
<style>
    .datepicker { z-index: 1060 !important; }
</style>
<script>
    $(function(){
        // Re-init datepicker inside modal and fix z-index
        $('#createProjectScheduleModal').on('shown.bs.modal', function () {
            var $dp = $('#schedule_start_date');
            $dp.datepicker('destroy').datepicker({
                format: 'yyyy-mm-dd',
                autoclose: true,
                todayHighlight: true,
                container: '#createProjectScheduleModal'
            });
        });

        // Ensure form submits
        $('#createProjectScheduleModal form').on('submit', function(e) {
            var dateVal = $('#schedule_start_date').val();
            if (!dateVal) {
                e.preventDefault();
                alert('Please select a start date');
                return false;
            }
        });
    });
</script>
@endsection
