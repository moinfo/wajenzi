@extends('layouts.backend')

@section('content')
<div class="container-fluid">
    <div class="content">
        <div class="content-heading">Supplier Receiving: {{ $receiving->receiving_number }}
            <div class="float-right">
                <a href="{{ route('supplier_receivings_procurement') }}" class="btn btn-rounded btn-outline-info min-width-100 mb-10">
                    <i class="fa fa-arrow-left"></i> Back
                </a>
            </div>
        </div>

        {{-- Status Banner --}}
        @php
            $statusLabel = match(strtolower((string) $receiving->status)) {
                'pending' => 'Awaiting Inspection',
                'inspected' => 'Inspected',
                'received' => 'Received',
                'rejected' => 'Rejected',
                default => ucfirst(strtolower((string) $receiving->status))
            };
            $statusClass = match(strtolower((string) $receiving->status)) {
                'pending' => 'warning',
                'inspected' => 'success',
                'received' => 'info',
                'rejected' => 'danger',
                default => 'secondary'
            };
        @endphp

        {{-- Receiving Details --}}
        <div class="block">
            <div class="block-header block-header-default">
                <h3 class="block-title">Delivery Details</h3>
                <div class="block-options">
                    <span class="badge badge-{{ $statusClass }}" style="font-size: 14px; padding: 8px 16px;">
                        {{ $statusLabel }}
                    </span>
                </div>
            </div>
            <div class="block-content">
                <div class="row mb-3">
                    <div class="col-md-3">
                        <strong>Receiving #:</strong><br>{{ $receiving->receiving_number }}
                    </div>
                    <div class="col-md-3">
                        <strong>Delivery Note:</strong><br>{{ $receiving->delivery_note_number ?? 'N/A' }}
                    </div>
                    <div class="col-md-3">
                        <strong>Delivery Date:</strong><br>{{ $receiving->date?->format('Y-m-d') }}
                    </div>
                    <div class="col-md-3">
                        <strong>Condition:</strong><br>
                        <span class="badge badge-{{ $receiving->condition_badge_class }}">
                            {{ ucfirst(str_replace('_', ' ', $receiving->condition ?? 'N/A')) }}
                        </span>
                    </div>
                </div>
                <div class="row mb-3">
                    <div class="col-md-3">
                        <strong>Supplier:</strong><br>{{ $receiving->supplier?->name ?? 'N/A' }}
                    </div>
                    <div class="col-md-3">
                        <strong>Project:</strong><br>{{ $receiving->project?->name ?? 'N/A' }}
                    </div>
                    <div class="col-md-3">
                        <strong>Purchase Order:</strong><br>
                        @if($receiving->purchase)
                            <a href="{{ route('purchase_order', ['id' => $receiving->purchase_id, 'document_type_id' => 0]) }}">
                                {{ $receiving->purchase->document_number ?? 'PO-' . $receiving->purchase_id }}
                            </a>
                        @else
                            N/A
                        @endif
                    </div>
                    <div class="col-md-3">
                        <strong>Received By:</strong><br>{{ $receiving->receivedBy?->name ?? 'N/A' }}
                    </div>
                </div>
                @if($receiving->description)
                <div class="row mb-3">
                    <div class="col-md-12">
                        <strong>Notes:</strong><br>{{ $receiving->description }}
                    </div>
                </div>
                @endif
                @if($receiving->file)
                <div class="row mb-3">
                    <div class="col-md-12">
                        <a href="{{ asset('storage/' . $receiving->file) }}" class="btn btn-sm btn-info" target="_blank">
                            <i class="fa fa-file mr-1"></i> View Delivery Note
                        </a>
                    </div>
                </div>
                @endif
            </div>
        </div>

        {{-- PO Items --}}
        @if($receiving->purchase && $receiving->purchase->purchaseItems->count())
        <div class="block">
            <div class="block-header block-header-default">
                <h3 class="block-title">Purchase Order Items</h3>
            </div>
            <div class="block-content">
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
                                <th class="text-center">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($receiving->purchase->purchaseItems as $pItem)
                                <tr>
                                    <td>{{ $loop->iteration }}</td>
                                    <td>{{ $pItem->description }}</td>
                                    <td>{{ $pItem->boqItem?->item_code ?? '-' }}</td>
                                    <td class="text-center">{{ $pItem->unit }}</td>
                                    <td class="text-right">{{ number_format($pItem->quantity, 2) }}</td>
                                    <td class="text-right">{{ number_format($pItem->quantity_received, 2) }}</td>
                                    <td class="text-center">
                                        <span class="badge badge-{{ $pItem->status_badge_class }}">
                                            {{ ucfirst($pItem->status ?? 'pending') }}
                                        </span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr>
                                <td colspan="4" class="text-right"><strong>Totals</strong></td>
                                <td class="text-right"><strong>{{ number_format($receiving->quantity_ordered, 2) }}</strong></td>
                                <td class="text-right"><strong>{{ number_format($receiving->quantity_delivered, 2) }}</strong></td>
                                <td></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>
        @endif

        {{-- Delivery Overhead Expenses (loading / offloading / transportation) --}}
        <div class="block">
            <div class="block-header block-header-default">
                <h3 class="block-title">
                    <i class="fa fa-truck-loading mr-1" style="color:#b45309;"></i>
                    Delivery Overhead Expenses
                </h3>
                @php
                    $loading        = (float) ($overheads['loading']->amount        ?? 0);
                    $offloading     = (float) ($overheads['offloading']->amount     ?? 0);
                    $transportation = (float) ($overheads['transportation']->amount ?? 0);
                    $overheadTotal  = $loading + $offloading + $transportation;
                    $existingNotes  = $overheads['loading']->remarks
                                        ?? $overheads['offloading']->remarks
                                        ?? $overheads['transportation']->remarks
                                        ?? null;
                    $existingDate   = $overheads['loading']->expense_date
                                        ?? $overheads['offloading']->expense_date
                                        ?? $overheads['transportation']->expense_date
                                        ?? $receiving->date;
                @endphp
                <div class="block-options">
                    <span class="badge badge-warning" style="font-size: 13px; padding: 7px 14px;">
                        Total: TZS {{ number_format($overheadTotal, 2) }}
                    </span>
                </div>
            </div>
            <div class="block-content">
                @if(! $receiving->project_id)
                    <div class="alert alert-warning">
                        <i class="fa fa-exclamation-triangle mr-1"></i>
                        Cannot record overheads — this receiving has no linked project.
                    </div>
                @else
                    <form action="{{ route('supplier_receiving.overheads.store', $receiving->id) }}" method="POST">
                        @csrf
                        <div class="row">
                            <div class="col-md-3">
                                <label class="font-w600" style="font-size:12px;">Loading (TZS)</label>
                                <input type="number" name="loading_amount" class="form-control"
                                       min="0" step="0.01" placeholder="0.00"
                                       value="{{ old('loading_amount', $loading > 0 ? $loading : '') }}">
                            </div>
                            <div class="col-md-3">
                                <label class="font-w600" style="font-size:12px;">Offloading (TZS)</label>
                                <input type="number" name="offloading_amount" class="form-control"
                                       min="0" step="0.01" placeholder="0.00"
                                       value="{{ old('offloading_amount', $offloading > 0 ? $offloading : '') }}">
                            </div>
                            <div class="col-md-3">
                                <label class="font-w600" style="font-size:12px;">Transportation (TZS)</label>
                                <input type="number" name="transportation_amount" class="form-control"
                                       min="0" step="0.01" placeholder="0.00"
                                       value="{{ old('transportation_amount', $transportation > 0 ? $transportation : '') }}">
                            </div>
                            <div class="col-md-3">
                                <label class="font-w600" style="font-size:12px;">Expense Date</label>
                                <input type="date" name="expense_date" class="form-control"
                                       value="{{ old('expense_date', $existingDate instanceof \Carbon\Carbon ? $existingDate->toDateString() : $existingDate) }}">
                            </div>
                        </div>
                        <div class="row mt-3">
                            <div class="col-md-9">
                                <label class="font-w600" style="font-size:12px;">Notes (optional)</label>
                                <input type="text" name="overhead_notes" class="form-control"
                                       maxlength="500" placeholder="e.g. truck reg #, helpers count…"
                                       value="{{ old('overhead_notes', $existingNotes) }}">
                            </div>
                            <div class="col-md-3 d-flex align-items-end">
                                <button type="submit" class="btn btn-primary btn-block">
                                    <i class="fa fa-save mr-1"></i> Save Overheads
                                </button>
                            </div>
                        </div>
                        <p class="text-muted mt-2 mb-0" style="font-size:11.5px;">
                            <i class="fa fa-info-circle mr-1"></i>
                            Each amount becomes a Project Cost row under <strong>Overhead Expense</strong>
                            and shows in the Expenditure Dashboard. Set a value to 0 to clear it.
                        </p>
                    </form>
                @endif
            </div>
        </div>

        {{-- Inspections --}}
        <div class="block">
            <div class="block-header block-header-default">
                <h3 class="block-title">Inspections</h3>
            </div>
            <div class="block-content">
                @if($receiving->inspections->count())
                    <div class="table-responsive">
                        <table class="table table-bordered table-vcenter">
                            <thead>
                                <tr>
                                    <th>Inspection #</th>
                                    <th>Date</th>
                                    <th class="text-right">Qty Accepted</th>
                                    <th class="text-center">Result</th>
                                    <th class="text-center">Status</th>
                                    <th class="text-center">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($receiving->inspections as $inspection)
                                    <tr>
                                        <td>{{ $inspection->inspection_number }}</td>
                                        <td>{{ $inspection->inspection_date?->format('Y-m-d') ?? 'N/A' }}</td>
                                        <td class="text-right">{{ number_format($inspection->quantity_accepted, 2) }}</td>
                                        <td class="text-center">
                                            <span class="badge badge-{{ $inspection->result_badge_class ?? 'secondary' }}">
                                                {{ ucfirst($inspection->overall_result ?? 'N/A') }}
                                            </span>
                                        </td>
                                        <td class="text-center">
                                            <span class="badge badge-{{ $inspection->status_badge_class ?? 'secondary' }}">
                                                {{ ucfirst($inspection->status) }}
                                            </span>
                                        </td>
                                        <td class="text-center">
                                            <a href="{{ route('material_inspection', ['id' => $inspection->id, 'document_type_id' => 0]) }}"
                                                class="btn btn-sm btn-success">
                                                <i class="fa fa-eye"></i> View
                                            </a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <div class="alert alert-warning">
                        <i class="fa fa-exclamation-triangle mr-1"></i>
                        No inspection recorded yet.
                        @if($receiving->needsInspection())
                            <a href="{{ route('material_inspection.create', $receiving->id) }}" class="btn btn-sm btn-primary ml-2">
                                <i class="fa fa-clipboard-check mr-1"></i> Create Inspection
                            </a>
                        @endif
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
