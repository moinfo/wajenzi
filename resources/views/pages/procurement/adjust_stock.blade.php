@extends('layouts.backend')

@section('content')
<div class="container-fluid">
    <div class="content">
        <div class="content-heading">Manage Stock — {{ $site->name }}
            <div class="float-right">
                <a href="{{ route('stock_register', $site->id) }}" class="btn btn-rounded btn-outline-secondary min-width-100 mb-10">
                    <i class="fa fa-arrow-left"></i> Stock Register
                </a>
            </div>
        </div>

        @if($errors->any())
            <div class="alert alert-danger">
                <ul class="mb-0">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="block">
            <div class="block-header block-header-default">
                <h3 class="block-title">Stock Adjustment</h3>
            </div>
            <div class="block-content">
                {{-- Current item info --}}
                <div class="row mb-4">
                    <div class="col-md-6">
                        <table class="table table-bordered table-sm">
                            <tr>
                                <th style="width: 40%;">Item Code</th>
                                <td>{{ $inventory->boqItem?->item_code ?? '-' }}</td>
                            </tr>
                            <tr>
                                <th>Description</th>
                                <td>{{ $inventory->boqItem?->description ?? $inventory->material?->name ?? '-' }}</td>
                            </tr>
                            <tr>
                                <th>Unit</th>
                                <td>{{ $inventory->boqItem?->unit ?? $inventory->material?->unit ?? '-' }}</td>
                            </tr>
                            <tr>
                                <th>Qty Received (Total)</th>
                                <td>{{ number_format($inventory->quantity, 2) }}</td>
                            </tr>
                            <tr>
                                <th>Qty Used</th>
                                <td>{{ number_format($inventory->quantity_used, 2) }}</td>
                            </tr>
                            <tr>
                                <th>Qty Available</th>
                                <td>
                                    <strong>{{ number_format($inventory->quantity_available, 2) }}</strong>
                                    <span class="badge badge-{{ $inventory->stock_status_badge_class }} ml-1">
                                        {{ $inventory->stock_status_label }}
                                    </span>
                                </td>
                            </tr>
                        </table>
                    </div>
                </div>

                @if($errors->any())
                    <div class="alert alert-danger">
                        @foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach
                    </div>
                @endif

                @if($inventory->quantity - $inventory->quantity_used > 0)
                    <h5 class="mt-4">Transfer to another site</h5>
                    <form method="post" action="{{ route('stock_register.transfer', [$site->id, $inventory->id]) }}" class="form-row mb-4">
                        @csrf
                        <div class="col-md-3 mb-2">
                            <input type="number" name="quantity" step="0.01" min="0.01" max="{{ $inventory->quantity - $inventory->quantity_used }}" class="form-control" placeholder="Quantity" required>
                        </div>
                        <div class="col-md-4 mb-2">
                            <select name="to_site_id" class="form-control" required>
                                <option value="">Destination site</option>
                                @foreach($otherSites as $other)<option value="{{ $other->id }}">{{ $other->name }}</option>@endforeach
                            </select>
                        </div>
                        <div class="col-md-3 mb-2"><input type="text" name="notes" maxlength="500" class="form-control" placeholder="Vehicle / notes"></div>
                        <div class="col-md-2 mb-2"><button type="submit" class="btn btn-info btn-block">Send</button></div>
                    </form>

                    <h5>Record damaged stock</h5>
                    <form method="post" action="{{ route('stock_register.damage', [$site->id, $inventory->id]) }}" class="form-row mb-4">
                        @csrf
                        <div class="col-md-3 mb-2">
                            <input type="number" name="quantity" step="0.01" min="0.01" max="{{ $inventory->quantity - $inventory->quantity_used }}" class="form-control" placeholder="Quantity" required>
                        </div>
                        <div class="col-md-7 mb-2"><input type="text" name="reason" maxlength="500" class="form-control" placeholder="What happened" required></div>
                        <div class="col-md-2 mb-2"><button type="submit" class="btn btn-danger btn-block">Record</button></div>
                    </form>
                @endif

                <h5>Adjust quantity / reorder level</h5>
                <form method="post" action="{{ route('stock_register.adjust.store', [$site->id, $inventory->id]) }}">
                    @csrf
                    <div class="row">
                        <div class="col-md-4">
                            <div class="form-group">
                                <label for="new_quantity"><strong>New Total Quantity (Received)</strong></label>
                                <input type="number" name="new_quantity" id="new_quantity" class="form-control"
                                    step="0.01" min="0" value="{{ old('new_quantity', $inventory->quantity) }}" required>
                                <small class="form-text text-muted">
                                    Current: {{ number_format($inventory->quantity, 2) }}. Change this to adjust the total received quantity.
                                </small>
                            </div>
                        </div>
                        <div class="col-md-8">
                            <div class="form-group">
                                <label for="reason"><strong>Reason for Adjustment</strong></label>
                                <textarea name="reason" id="reason" class="form-control" rows="3"
                                    placeholder="Needed when the quantity changes, e.g. physical count correction">{{ old('reason') }}</textarea>
                            </div>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="minimum_stock_level">Reorder level</label>
                        <input type="number" id="minimum_stock_level" name="minimum_stock_level" step="0.01" min="0" class="form-control" style="max-width: 220px;"
                            value="{{ old('minimum_stock_level', $inventory->minimum_stock_level) }}">
                        <small class="text-muted">The item is flagged "Reorder" when available stock falls to this level.</small>
                    </div>
                    <div class="mb-4">
                        <button type="submit" class="btn btn-warning">
                            <i class="fa fa-sliders-h"></i> Submit Adjustment
                        </button>
                        <a href="{{ route('stock_register', $site->id) }}" class="btn btn-secondary ml-2">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
