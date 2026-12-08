{{-- project_boq_standard_prices.blade.php - Bulk price entry for the standard BOQ templates' material/labour catalog --}}
@extends('layouts.backend')

@section('content')
    <div class="container-fluid">
        <div class="content">
            <div class="content-heading">Standard BOQ Item Prices
                <small class="text-muted">({{ $items->count() }} items used by the 5 standard BOQ templates)</small>
                <div class="float-right">
                    <a href="{{ route('project_boq_templates_standard') }}" class="btn btn-rounded min-width-125 mb-10 btn-alt-secondary">
                        <i class="si si-arrow-left">&nbsp;</i>Back to Calculator
                    </a>
                </div>
            </div>

            @if(session('success'))
                <div class="alert alert-success">{{ session('success') }}</div>
            @endif
            @if(session('error'))
                <div class="alert alert-danger">{{ session('error') }}</div>
            @endif

            <div class="block">
                <div class="block-content block-content-full">
                    <p class="text-muted" style="font-size: 13px;">
                        These are the exact material/labour names used by the Residential House, Servant Quarter &amp;
                        Gym, Swimming Pool, Demolition and External Works templates. Enter the current standard price
                        once here — the Standard BOQ Templates calculator will then auto-fill the Rate for any item
                        with a price set below (green cells), leaving the rest for manual entry per project. You can
                        also rename an item, fix its unit, delete one, or add a brand new one below.
                    </p>
                    <div class="row m-b-10">
                        <div class="col-md-4">
                            <input type="text" id="filterInput" class="form-control" placeholder="Search item name...">
                        </div>
                        <div class="col-md-8 text-right">
                            <span class="text-muted" id="countLabel">{{ $items->where('base_price', '>', 0)->count() }} of {{ $items->count() }} priced</span>
                        </div>
                    </div>

                    <form method="POST" action="{{ route('project_boq_templates_standard.prices.save') }}">
                        @csrf
                        <div class="table-responsive">
                            <table class="table table-bordered table-striped table-vcenter table-sm" id="pricesTable">
                                <thead>
                                    <tr>
                                        <th style="width: 50px;">#</th>
                                        <th>Item Name</th>
                                        <th style="width: 110px;">Unit</th>
                                        <th style="width: 160px;" class="text-right">Base Price (TZS)</th>
                                        <th style="width: 50px;"></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($items as $item)
                                        <tr>
                                            <td>{{ $loop->index + 1 }}</td>
                                            <td>
                                                <input type="text" class="form-control item-name"
                                                       name="name[{{ $item->id }}]" value="{{ $item->name }}">
                                            </td>
                                            <td>
                                                <input type="text" class="form-control"
                                                       name="unit[{{ $item->id }}]" value="{{ $item->unit }}">
                                            </td>
                                            <td>
                                                <input type="text" inputmode="decimal" class="form-control text-right"
                                                       name="price[{{ $item->id }}]"
                                                       value="{{ $item->base_price ? number_format($item->base_price, 2, '.', '') : '' }}"
                                                       placeholder="0.00">
                                            </td>
                                            <td class="text-center">
                                                <button type="button" class="btn btn-xs btn-danger del-row" title="Delete this item">
                                                    <i class="fa fa-times"></i>
                                                </button>
                                                <input type="hidden" name="delete[]" value="" class="del-flag">
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                                <tfoot id="newRows"></tfoot>
                            </table>
                        </div>
                        <button type="button" id="addRow" class="btn btn-rounded min-width-150 btn-alt-info mb-10">
                            <i class="si si-plus">&nbsp;</i>Add New Item
                        </button>
                        <br>
                        <button type="submit" class="btn btn-rounded min-width-150 btn-alt-success">
                            <i class="si si-check">&nbsp;</i>Save All Changes
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script>
        document.getElementById('filterInput').addEventListener('input', function (e) {
            var q = e.target.value.toLowerCase();
            document.querySelectorAll('#pricesTable tbody tr').forEach(function (tr) {
                var nameInput = tr.querySelector('.item-name');
                if (!nameInput) return;
                tr.style.display = nameInput.value.toLowerCase().includes(q) ? '' : 'none';
            });
        });

        document.getElementById('pricesTable').addEventListener('click', function (e) {
            var btn = e.target.closest('.del-row');
            if (!btn) return;
            var tr = btn.closest('tr');
            var flag = tr.querySelector('.del-flag');
            if (flag) {
                // Existing row: mark for deletion instead of removing the inputs
                // (so the item's id is still submitted and the server knows to delete it).
                var nameInput = tr.querySelector('.item-name');
                var idMatch = nameInput && nameInput.name.match(/\[(\d+)\]/);
                if (idMatch) { flag.value = idMatch[1]; }
                tr.style.opacity = '0.4';
                tr.querySelectorAll('input:not(.del-flag)').forEach(function (i) { i.disabled = true; });
                btn.disabled = true;
            } else {
                // New, unsaved row: just remove it.
                tr.remove();
            }
        });

        var newRowCount = 0;
        document.getElementById('addRow').addEventListener('click', function () {
            var i = newRowCount++;
            var tr = document.createElement('tr');
            tr.innerHTML =
                '<td>new</td>' +
                '<td><input type="text" class="form-control item-name" name="new[' + i + '][name]" placeholder="Item name"></td>' +
                '<td><input type="text" class="form-control" name="new[' + i + '][unit]" placeholder="Unit"></td>' +
                '<td><input type="text" inputmode="decimal" class="form-control text-right" name="new[' + i + '][price]" placeholder="0.00"></td>' +
                '<td class="text-center"><button type="button" class="btn btn-xs btn-danger del-row" title="Remove"><i class="fa fa-times"></i></button></td>';
            document.getElementById('newRows').appendChild(tr);
        });
    </script>
@endsection
