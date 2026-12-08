@extends('layouts.backend')

@section('content')
<div class="container-fluid">
    <div class="content">
        <div class="content-heading">
            <i class="fa fa-cog"></i> Labor Settings
        </div>

        @if($errors->any())
            <div class="alert alert-danger">
                @foreach($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif

        <div class="row">
            <div class="col-lg-8">
                <div class="block">
                    <div class="block-header block-header-default">
                        <h3 class="block-title">Artisans</h3>
                    </div>
                    <div class="block-content">
                        <form method="post" action="{{ route('labor.settings.artisans.store') }}" class="row mb-3">
                            @csrf
                            <div class="col-md-4 mb-2">
                                <input type="text" name="name" class="form-control" placeholder="Artisan name" value="{{ old('name') }}" required>
                            </div>
                            <div class="col-md-3 mb-2">
                                <select name="trade_skill" class="form-control" required>
                                    <option value="">Artisan type</option>
                                    @foreach($types as $type)
                                        <option value="{{ $type->name }}" @selected(old('trade_skill') === $type->name)>{{ $type->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-3 mb-2">
                                <input type="text" name="phone" class="form-control" placeholder="Phone number" value="{{ old('phone') }}" required>
                            </div>
                            <div class="col-md-2 mb-2">
                                <button type="submit" class="btn btn-primary btn-block"><i class="fa fa-plus"></i> Add</button>
                            </div>
                        </form>

                        <table class="table table-bordered table-striped table-vcenter js-dataTable-full">
                            <thead>
                                <tr>
                                    <th>Name</th>
                                    <th>Type</th>
                                    <th>Phone</th>
                                    <th class="text-center" style="width: 80px;">Edit</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($artisans as $artisan)
                                    <tr>
                                        <td>{{ $artisan->name }}</td>
                                        <td>{{ $artisan->trade_skill ?? '-' }}</td>
                                        <td>{{ $artisan->phone ?? '-' }}</td>
                                        <td class="text-center">
                                            <button type="button" class="btn btn-sm btn-primary edit-artisan"
                                                data-action="{{ route('labor.settings.artisans.store', $artisan->id) }}"
                                                data-name="{{ $artisan->name }}" data-type="{{ $artisan->trade_skill }}" data-phone="{{ $artisan->phone }}">
                                                <i class="fa fa-pencil"></i>
                                            </button>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="block">
                    <div class="block-header block-header-default">
                        <h3 class="block-title">Artisan Types</h3>
                    </div>
                    <div class="block-content">
                        <form method="post" action="{{ route('labor.settings.types.store') }}" class="input-group mb-3">
                            @csrf
                            <input type="text" name="type_name" class="form-control" placeholder="e.g. Mason" required>
                            <div class="input-group-append">
                                <button type="submit" class="btn btn-primary"><i class="fa fa-plus"></i> Add</button>
                            </div>
                        </form>

                        <table class="table table-bordered table-sm">
                            <tbody>
                                @forelse($types as $type)
                                    <tr>
                                        <td>
                                            <form method="post" action="{{ route('labor.settings.types.store', $type->id) }}" class="input-group input-group-sm">
                                                @csrf
                                                <input type="text" name="type_name" class="form-control" value="{{ $type->name }}" required>
                                                <div class="input-group-append">
                                                    <button type="submit" class="btn btn-outline-primary" title="Save"><i class="fa fa-save"></i></button>
                                                </div>
                                            </form>
                                        </td>
                                        <td class="text-center" style="width: 50px;">
                                            <form method="post" action="{{ route('labor.settings.types.delete', $type->id) }}" onsubmit="return confirm('Delete this type?')">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-danger" title="Delete"><i class="fa fa-times"></i></button>
                                            </form>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td class="text-muted">No artisan types yet</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="artisan-modal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="post" class="modal-content">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title">Edit Artisan</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <label>Name</label>
                <input type="text" name="name" class="form-control mb-3" required>
                <label>Artisan Type</label>
                <select name="trade_skill" class="form-control mb-3" required>
                    <option value="">Artisan type</option>
                    @foreach($types as $type)
                        <option value="{{ $type->name }}">{{ $type->name }}</option>
                    @endforeach
                </select>
                <label>Phone Number</label>
                <input type="text" name="phone" class="form-control" required>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-primary">Save</button>
            </div>
        </form>
    </div>
</div>
@endsection

@section('js_after')
<script>
    // Delegated, so rows on other table pages work too
    $(document).on('click', '.edit-artisan', function () {
        var $button = $(this);
        var $form = $('#artisan-modal form');

        $form.attr('action', $button.data('action'));
        $form.find('[name="name"]').val($button.attr('data-name'));
        $form.find('[name="trade_skill"]').val($button.attr('data-type'));
        $form.find('[name="phone"]').val($button.attr('data-phone'));
        bootstrap.Modal.getOrCreateInstance(document.getElementById('artisan-modal')).show();
    });
</script>
@endsection
