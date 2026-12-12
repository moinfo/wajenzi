@extends('layouts.backend')

@section('content')
<div class="container-fluid">
    <div class="content">
        <div class="content-heading"><i class="fa fa-money-check-alt"></i> Site Payment Summary</div>

        <div class="row">
            @foreach(['Committed' => ['total', 'primary'], 'Paid' => ['paid', 'success'], 'Pending Payment' => ['pending', 'warning'], 'Outstanding Balance' => ['outstanding', 'danger']] as $label => [$key, $colour])
                <div class="col-6 col-md-3">
                    <div class="block block-rounded">
                        <div class="block-content block-content-full">
                            <p class="text-muted mb-0">{{ $label }}</p>
                            <h4 class="mb-0 text-{{ $colour }}">{{ number_format($sites->sum($key), 0) }}</h4>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="block">
            <div class="block-header block-header-default">
                <h3 class="block-title">Sites</h3>
                <div class="block-options"><input type="text" id="site-search" class="form-control form-control-sm" placeholder="Search site"></div>
            </div>
            <div class="block-content">
                <div class="table-responsive">
                    <table class="table table-bordered table-hover" id="site-summary">
                        <thead>
                            <tr>
                                <th>Site</th>
                                <th class="text-right">Material</th>
                                <th class="text-right">Labour</th>
                                <th class="text-right">Paid</th>
                                <th class="text-right">Pending Payment</th>
                                <th class="text-right">Outstanding Balance</th>
                                <th class="text-center">Status</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($sites as $site)
                                <tr>
                                    <td>{{ $site['name'] }}</td>
                                    <td class="text-right">{{ number_format($site['material'], 0) }}</td>
                                    <td class="text-right">{{ number_format($site['labour'], 0) }}</td>
                                    <td class="text-right text-success">{{ number_format($site['paid'], 0) }}</td>
                                    <td class="text-right">{{ number_format($site['pending'], 0) }}</td>
                                    <td class="text-right"><strong>{{ number_format($site['outstanding'], 0) }}</strong></td>
                                    <td class="text-center">
                                        <span class="badge badge-{{ $site['outstanding'] > 0 ? 'warning' : 'success' }}">{{ $site['outstanding'] > 0 ? 'Outstanding' : 'Closed' }}</span>
                                    </td>
                                    <td class="text-center"><a href="{{ route('site_paylog.summary.site', $site['id']) }}" class="btn btn-sm btn-primary">View</a></td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="text-center text-muted">No processed payments yet</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <p class="text-muted small">Approved purchase orders, signed labour contracts and approved daily payment requests. Amounts in TZS.</p>
            </div>
        </div>
    </div>
</div>
@endsection

@section('js_after')
<script>
    $('#site-search').on('input', function () {
        var term = $(this).val().toLowerCase();
        $('#site-summary tbody tr').each(function () {
            $(this).toggle($(this).find('td:first').text().toLowerCase().indexOf(term) > -1);
        });
    });
</script>
@endsection
