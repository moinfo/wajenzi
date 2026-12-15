@extends('layouts.backend')

@section('content')
<div class="container-fluid">
    <div class="content">
        <div class="content-heading">Purchase Orders
            <div class="float-right">
                @can('Site Cost Report')
                <a href="{{ route('purchase_orders.site_report') }}" class="btn btn-rounded btn-outline-success min-width-100 mb-10">
                    <i class="si si-doc"></i> Site Cost Report
                </a>
                @endcan
                <a href="{{ route('procurement_dashboard') }}" class="btn btn-rounded btn-outline-info min-width-100 mb-10">
                    <i class="si si-graph"></i> Dashboard
                </a>
            </div>
        </div>

        <div class="block">
            <div class="block-header block-header-default">
                <h3 class="block-title">All Purchase Orders</h3>
            </div>
            <div class="block-content">
                <form method="post" id="filter-form" autocomplete="off">
                    @csrf
                    <div class="row mb-3">
                        <div class="col-md-3">
                            <div class="input-group">
                                <span class="input-group-text">Start Date</span>
                                <input type="text" name="start_date" class="form-control datepicker"
                                    value="{{ $start_date ?? date('Y-m-01') }}">
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="input-group">
                                <span class="input-group-text">End Date</span>
                                <input type="text" name="end_date" class="form-control datepicker"
                                    value="{{ $end_date ?? date('Y-m-d') }}">
                            </div>
                        </div>
                        <div class="col-md-2">
                            <button type="submit" class="btn btn-primary">Filter</button>
                        </div>
                    </div>
                </form>

                <div class="table-responsive">
                    <table class="table table-bordered table-striped table-vcenter js-dataTable-full">
                        <thead>
                            <tr>
                                <th class="text-center" style="width: 50px;">#</th>
                                <th>PO Number</th>
                                <th class="text-center">PO Date</th>
                                <th class="text-center">Expected Delivery</th>
                                <th>Project</th>
                                <th>Supplier</th>
                                <th class="text-center">Items</th>
                                <th class="text-right">Total</th>
                                <th class="text-center">Approvals</th>
                                <th class="text-center">Status</th>
                                <th class="text-center">Payment</th>
                                <th class="text-center" style="width: 120px;">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($purchaseOrders as $po)
                                <tr id="purchase-tr-{{ $po->id }}">
                                    @php
                                        $status = strtoupper($po->approvalStatus?->status ?? $po->status ?? 'pending');
                                        $statusClass = match($status) {
                                            'APPROVED' => 'success',
                                            'PENDING', 'SUBMITTED' => 'warning',
                                            'REJECTED' => 'danger',
                                            default => 'secondary'
                                        };
                                        $payStatus = $po->payment_status;
                                    @endphp
                                    <td class="text-center">{{ $loop->index + 1 }}</td>
                                    <td>
                                        <a href="{{ route('purchase_order', ['id' => $po->id, 'document_type_id' => 0]) }}">
                                            <strong>{{ $po->document_number ?? 'PO-' . $po->id }}</strong>
                                        </a>
                                    </td>
                                    <td class="text-center text-nowrap">{{ $po->date ? \Carbon\Carbon::parse($po->date)->format('d M Y') : '-' }}</td>
                                    <td class="text-center text-nowrap">{{ $po->expected_delivery_date ? \Carbon\Carbon::parse($po->expected_delivery_date)->format('d M Y') : '-' }}</td>
                                    <td>{{ $po->project?->name ?? 'N/A' }}</td>
                                    <td>{{ $po->supplier?->name ?? 'N/A' }}</td>
                                    <td class="text-center">
                                        <span class="badge badge-info">{{ $po->purchaseItems->count() }}</span>
                                    </td>
                                    <td class="text-right">
                                        <strong>{{ number_format($po->total_amount, 2) }}</strong>
                                    </td>
                                    <td class="text-center">
                                        <x-ringlesoft-approval-status-summary :model="$po" />
                                    </td>
                                    <td class="text-center">
                                        <span class="badge badge-{{ $statusClass }}">{{ $status }}</span>
                                    </td>
                                    <td class="text-center">
                                        @if($payStatus === 'closed')
                                            <span class="badge badge-dark" title="Closed by procurement">CLOSED</span>
                                        @elseif($payStatus === 'paid')
                                            <span class="badge badge-success" title="Payment proof uploaded by finance">PAID</span>
                                        @elseif($status === 'APPROVED')
                                            <span class="badge badge-warning">PENDING PAYMENT</span>
                                        @else
                                            <span class="badge badge-secondary">-</span>
                                        @endif
                                    </td>
                                    <td class="text-center">
                                        <div class="btn-group">
                                            <a href="{{ route('purchase_order', ['id' => $po->id, 'document_type_id' => 0]) }}"
                                                class="btn btn-sm btn-success" title="View">
                                                <i class="fa fa-eye"></i>
                                            </a>
                                            @if($status === 'APPROVED' && $po->material_request_id && !$po->awaitingSupplierReceipt() && $po->purchaseItems->contains(fn($i) => !$i->isFullyReceived()))
                                                <a href="{{ route('purchase_order.record_delivery', $po->id) }}"
                                                    class="btn btn-sm btn-info" title="Record Delivery">
                                                    <i class="fa fa-truck"></i>
                                                </a>
                                            @endif
                                            @can('Upload Payment Attachment')
                                                @if($status === 'APPROVED' && !$payStatus)
                                                    <a href="{{ route('purchase_order.record_payment', $po->id) }}"
                                                        class="btn btn-sm btn-warning" title="Upload Payment Proof">
                                                        <i class="fa fa-upload"></i>
                                                    </a>
                                                @endif
                                            @endcan
                                            @if($po->canBeDeletedBy(auth()->user()))
                                                <form method="post" action="{{ route('purchase_order.delete', $po->id) }}" class="d-inline"
                                                    onsubmit="return confirm('Delete this purchase order? This cannot be undone.')">
                                                    @csrf
                                                    <button type="submit" class="btn btn-sm btn-danger" title="Delete">
                                                        <i class="fa fa-times"></i>
                                                    </button>
                                                </form>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@section('js')
<script>
    $(document).ready(function() {
        $('.datepicker').datepicker({
            format: 'yyyy-mm-dd',
            autoclose: true,
            todayHighlight: true
        });
    });
</script>
@endsection
