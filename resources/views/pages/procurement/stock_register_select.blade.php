@extends('layouts.backend')

@section('content')
<div class="container-fluid">
    <div class="content">
        <div class="content-heading">Site Stock Register
            <div class="float-right">
                <a href="{{ route('procurement_dashboard') }}" class="btn btn-rounded btn-outline-info min-width-100 mb-10">
                    <i class="si si-graph"></i> Dashboard
                </a>
            </div>
        </div>

        <div class="block">
            <div class="block-header block-header-default">
                <h3 class="block-title">Select a Site</h3>
            </div>
            <div class="block-content">
                @if($sites->isEmpty())
                    <p class="text-muted text-center py-4">No sites found.</p>
                @else
                    <div class="row">
                        <div class="col-md-5 mb-3">
                            <input type="search" id="site-search" class="form-control" placeholder="Search site..." autocomplete="off">
                        </div>
                    </div>
                    <p class="text-muted text-center py-4" id="site-none" style="display: none;">No site matches your search.</p>
                    <div class="row">
                        @foreach($sites as $site)
                            <div class="col-md-4 col-lg-3 site-card" data-search="{{ mb_strtolower($site->name . ' ' . $site->location) }}">
                                <a href="{{ route('stock_register', $site->id) }}" class="block block-rounded block-link-shadow text-center">
                                    <div class="block-content block-content-full">
                                        <i class="fa fa-warehouse fa-2x {{ $counts->get($site->id) ? 'text-primary' : 'text-muted' }} mb-2"></i>
                                        <div class="font-w600">{{ $site->name }}</div>
                                        <div class="font-size-sm text-muted">{{ $counts->get($site->id, 0) }} item(s) in stock register</div>
                                    </div>
                                </a>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection

@section('js_after')
<script>
    // Every word typed must appear in the site's name or location
    $('#site-search').on('input', function () {
        var words = this.value.toLowerCase().split(/\s+/).filter(Boolean);
        var shown = 0;
        $('.site-card').each(function () {
            var text = String($(this).data('search'));
            var match = words.every(function (word) { return text.indexOf(word) !== -1; });
            $(this).toggle(match);
            if (match) shown++;
        });
        $('#site-none').toggle(shown === 0);
    });
</script>
@endsection
