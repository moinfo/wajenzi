@extends('layouts.backend')

@section('content')
<div class="container-fluid">
    <div class="content">
        <div class="content-heading">Site Stock Register — {{ $site->name }}
            <div class="float-right">
                <a href="{{ route('stock_register_select') }}" class="btn btn-rounded btn-outline-secondary min-width-100 mb-10">
                    <i class="fa fa-arrow-left"></i> Sites
                </a>
                <a href="{{ route('procurement_dashboard') }}" class="btn btn-rounded btn-outline-info min-width-100 mb-10">
                    <i class="si si-graph"></i> Dashboard
                </a>
            </div>
        </div>

        <div class="row">
            <div class="col-6 col-md-3">
                <div class="block block-rounded text-center">
                    <div class="block-content block-content-full ">
                        <div class="font-size-h2 font-w700">{{ $stats['total'] }}</div>
                        <div class="font-size-sm text-muted">Materials</div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="block block-rounded text-center">
                    <div class="block-content block-content-full bg-warning-light">
                        <div class="font-size-h2 font-w700">{{ $stats['reorder'] }}</div>
                        <div class="font-size-sm text-muted">Need Reorder</div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="block block-rounded text-center">
                    <div class="block-content block-content-full bg-info-light">
                        <div class="font-size-h2 font-w700">{{ $stats['transit'] }}</div>
                        <div class="font-size-sm text-muted">In Transit</div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="block block-rounded text-center">
                    <div class="block-content block-content-full bg-danger-light">
                        <div class="font-size-h2 font-w700">{{ $stats['unconfirmed'] }}</div>
                        <div class="font-size-sm text-muted">Waiting Procurement</div>
                    </div>
                </div>
            </div>
        </div>

        @if(session('success'))
            <div class="alert alert-success alert-dismissible" role="alert">
                <button type="button" class="close" data-dismiss="alert">&times;</button>
                {{ session('success') }}
            </div>
        @endif

        @foreach($incoming as $transfer)
            <div class="alert alert-info d-flex justify-content-between align-items-center flex-wrap">
                <span>
                    <i class="fa fa-truck"></i>
                    <strong>{{ number_format($transfer->quantity, 2) }} {{ $transfer->unit }}</strong>
                    of {{ $transfer->inventory?->boqItem?->description ?? $transfer->inventory?->material?->name }}
                    on the way from {{ $transfer->fromSite?->name ?? 'unassigned stock' }}
                </span>
                @can('Confirm Stock Movements')
                    <form method="post" action="{{ route('stock_register.arrive', [$site->id, $transfer->id]) }}"
                        onsubmit="return confirm('Confirm these materials have arrived?')">
                        @csrf
                        <button type="submit" class="btn btn-sm btn-success"><i class="fa fa-check"></i> Confirm Arrival</button>
                    </form>
                @endcan
            </div>
        @endforeach

        <div class="block">
            <div class="block-content block-content-full">
                <form method="get" action="{{ route('stock_register', $site->id) }}" class="form-inline">
                    <label class="mr-2">From</label>
                    <input type="date" name="start_date" value="{{ $startDate }}" class="form-control form-control-sm mr-3">
                    <label class="mr-2">To</label>
                    <input type="date" name="end_date" value="{{ $endDate }}" class="form-control form-control-sm mr-3">
                    <button type="submit" class="btn btn-sm btn-primary">Show</button>
                </form>
            </div>
        </div>

        <div class="block">
            <ul class="nav nav-tabs nav-tabs-block" role="tablist">
                <li class="nav-item"><a class="nav-link active" data-toggle="tab" href="#tab-balance">Stock Balance</a></li>
                <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#tab-received">Material Received ({{ $received->count() }})</a></li>
                <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#tab-issued">Material Issued ({{ $issued->count() }})</a></li>
                <li class="nav-item ml-auto d-flex align-items-center pr-2">
                    @can('Manage Stock')
                        <button type="button" class="btn btn-sm btn-success mr-1" data-toggle="modal" data-target="#add-item-modal">
                            <i class="fa fa-plus"></i> Add Item
                        </button>
                        <a href="{{ route('stock_register.issue', $site->id) }}" class="btn btn-sm btn-primary">
                            <i class="fa fa-share"></i> Issue Materials
                        </a>
                    @endcan
                    <a href="{{ route('stock_register.movements', $site->id) }}" class="btn btn-sm btn-info ml-1">
                        <i class="fa fa-history"></i> Movements
                    </a>
                </li>
            </ul>
            <div class="block-content tab-content">
                <div class="tab-pane active" id="tab-balance" role="tabpanel">
                    <div class="table-responsive">
                        <table class="table table-bordered table-striped table-vcenter table-sm js-dataTable-full">
                            <thead>
                                <tr>
                                    <th>Material</th>
                                    <th>Unit</th>
                                    <th class="text-right">Opening Stock</th>
                                    <th class="text-right">Total Received</th>
                                    <th class="text-right">Total Issued</th>
                                    <th class="text-right">Transferred Out</th>
                                    <th class="text-right">Damaged Stock</th>
                                    <th class="text-right">Adjusted</th>
                                    <th class="text-right">Closing Stock</th>
                                    <th class="text-right">In Transit</th>
                                    <th class="text-right">Available Stock</th>
                                    <th class="text-right">Reorder Level</th>
                                    <th class="text-center">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($balances as $row)
                                    <tr class="{{ $row['available'] <= 0 ? 'table-danger' : ($row['reorder'] ? 'table-warning' : '') }}">
                                        <td>
                                            @if($row['code'])<strong>{{ $row['code'] }}</strong> @endif
                                            {{ Str::limit($row['name'], 50) }}
                                            @if($row['reorder'])<span class="badge badge-warning">Reorder</span>@endif
                                        </td>
                                        <td>{{ $row['unit'] }}</td>
                                        @foreach(['opening', 'received', 'issued', 'transferred', 'damaged', 'adjusted', 'closing', 'in_transit', 'available', 'reorder_level'] as $key)
                                            <td class="text-right {{ in_array($key, ['closing', 'available']) ? 'font-w700' : '' }}">{{ number_format($row[$key], 2) }}</td>
                                        @endforeach
                                        <td class="text-center">
                                            <div class="btn-group">
                                                @can('Manage Stock')
                                                    <a href="{{ route('stock_register.adjust', [$site->id, $row['stock']->id]) }}"
                                                        class="btn btn-sm btn-warning" title="Transfer, damaged, adjust, reorder level">
                                                        <i class="fa fa-sliders-h"></i>
                                                    </a>
                                                @endcan
                                                <a href="{{ route('stock_register.movements', $site->id) }}?inventory_id={{ $row['stock']->id }}"
                                                    class="btn btn-sm btn-info" title="View History">
                                                    <i class="fa fa-history"></i>
                                                </a>
                                                @if(auth()->user()->roles->pluck('name')->contains('System Administrator'))
                                                    <form action="{{ route('stock_register.item.delete', [$site->id, $row['stock']->id]) }}" method="POST" class="d-inline"
                                                        onsubmit="return confirm('Delete this item and all its movements? This cannot be undone.')">
                                                        @csrf
                                                        <button type="submit" class="btn btn-sm btn-danger" title="Delete (registered by mistake)"><i class="fa fa-trash"></i></button>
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
                <div class="tab-pane" id="tab-received" role="tabpanel">
                    @include('pages.procurement._stock_movement_table', ['movements' => $received])
                </div>
                <div class="tab-pane" id="tab-issued" role="tabpanel">
                    @include('pages.procurement._stock_movement_table', ['movements' => $issued])
                </div>
            </div>
        </div>
    </div>
</div>
@can('Manage Stock')
<div class="modal fade" id="add-item-modal" tabindex="-1" role="dialog">
    <div class="modal-dialog" role="document">
        <form method="post" action="{{ route('stock_register.item.store', $site->id) }}" class="modal-content">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title">Add Item to {{ $site->name }}</h5>
                <button type="button" class="close" data-dismiss="modal">&times;</button>
            </div>
            <div class="modal-body">
                @if($errors->any())
                    <div class="alert alert-danger">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>
                @endif
                @if($projects->isNotEmpty())
                    <div class="form-group">
                        <label>Project <span class="text-danger">*</span></label>
                        <select name="project_id" class="form-control" required>
                            <option value="">Select Project</option>
                            @foreach($projects as $project)
                                <option value="{{ $project->id }}" @selected(old('project_id') == $project->id)>{{ $project->project_name }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
                <div class="form-group">
                    <label>Item <span class="text-danger">*</span></label>
                    <input type="text" name="name" id="add-item-name" class="form-control" list="add-item-materials" maxlength="255"
                        value="{{ old('name') }}" placeholder="Type or pick an item, e.g. Cement" required>
                    <datalist id="add-item-materials">
                        @foreach($materials->unique('name') as $material)
                            <option value="{{ $material->name }}" data-unit="{{ $material->unit }}"></option>
                        @endforeach
                    </datalist>
                </div>
                <div class="row">
                    <div class="col-6 form-group">
                        <label>Quantity <span class="text-danger">*</span></label>
                        <input type="number" name="quantity" class="form-control" step="0.01" min="0.01" value="{{ old('quantity') }}" required>
                    </div>
                    <div class="col-6 form-group">
                        <label>Unit <span class="text-danger">*</span></label>
                        <input type="text" name="unit" id="add-item-unit" class="form-control" maxlength="50" value="{{ old('unit') }}" placeholder="bags, pcs, cbm" required>
                    </div>
                </div>
                <div class="row">
                    <div class="col-6 form-group">
                        <label>Date Received <span class="text-danger">*</span></label>
                        <input type="date" name="date" class="form-control" max="{{ now()->toDateString() }}" value="{{ old('date', now()->toDateString()) }}" required>
                    </div>
                    <div class="col-6 form-group">
                        <label>Reorder Level</label>
                        <input type="number" name="minimum_stock_level" class="form-control" step="0.01" min="0" value="{{ old('minimum_stock_level') }}">
                    </div>
                </div>
                <div class="form-group mb-0">
                    <label>Notes</label>
                    <textarea name="notes" class="form-control" rows="2" maxlength="500" placeholder="Where the goods came from">{{ old('notes') }}</textarea>
                </div>
                <small class="text-muted">Procurement confirms manually added items.</small>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-success"><i class="fa fa-plus"></i> Add to Stock</button>
            </div>
        </form>
    </div>
</div>
@endcan
@endsection

@section('js_after')
<script>
    $(function () {
        // Picking a known item fills in its unit
        $('#add-item-name').on('change', function () {
            var name = $(this).val();
            var $option = $('#add-item-materials option').filter(function () { return this.value === name; });
            if ($option.length && !$('#add-item-unit').val()) {
                $('#add-item-unit').val($option.data('unit'));
            }
        });
        @if($errors->any() && old('name') !== null)
            $('#add-item-modal').modal('show');
        @endif
    });
</script>
@endsection
