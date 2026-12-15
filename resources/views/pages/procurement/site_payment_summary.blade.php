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
            <ul class="nav nav-tabs nav-tabs-block" role="tablist">
                <li class="nav-item"><a class="nav-link active" data-toggle="tab" href="#tab-sites">Sites</a></li>
                <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#tab-pending">Pending Payments ({{ $pending->count() }} &middot; {{ number_format($pending->sum('amount'), 0) }})</a></li>
                <li class="nav-item"><a class="nav-link {{ request()->hasAny(['from','to']) ? 'show' : '' }}" data-toggle="tab" href="#tab-days">Payments by Day</a></li>
            </ul>
            <div class="block-content tab-content">
                <div class="tab-pane active" id="tab-sites" role="tabpanel">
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
                <div class="tab-pane" id="tab-pending" role="tabpanel">
                    <div class="table-responsive">
                        <table class="table table-bordered table-sm">
                            <thead><tr><th>Site</th><th>Type</th><th>Document</th><th>Payee</th><th>Description</th><th class="text-right">Amount</th><th class="text-center">Action</th></tr></thead>
                            <tbody>
                                @forelse($pending as $row)
                                    <tr>
                                        <td>{{ $row['site'] }}</td>
                                        <td>{{ ucfirst($row['category']) }}<br><small class="text-muted">{{ \App\Services\SitePaymentLedger::SOURCES[$row['source']] }}</small></td>
                                        <td><a href="{{ $row['link'] }}" target="_blank">{{ $row['number'] }}</a></td>
                                        <td>{{ $row['payee'] }}</td>
                                        <td>{{ $row['description'] }}</td>
                                        <td class="text-right">{{ number_format($row['amount'], 0) }}</td>
                                        <td class="text-center">
                                            @if($row['pay_link'])
                                                <a href="{{ $row['pay_link'] }}" class="btn btn-sm btn-{{ $canPay ? 'success' : 'outline-secondary' }}">{{ $canPay ? 'Pay' : 'Open' }}</a>
                                            @else
                                                <small class="text-muted">{{ $row['stage'] }}</small>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="7" class="text-center text-muted">No payments waiting</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="tab-pane" id="tab-days" role="tabpanel">
                    <form method="get" class="form-inline mb-3">
                        <label class="mr-1">From</label>
                        <input type="date" name="from" class="form-control mr-2" value="{{ $from }}">
                        <label class="mr-1">to</label>
                        <input type="date" name="to" class="form-control mr-2" value="{{ $to }}">
                        <select name="category" class="form-control mr-2">
                            <option value="">Material & Labour</option>
                            <option value="material" @selected($category === 'material')>Material</option>
                            <option value="labour" @selected($category === 'labour')>Labour</option>
                        </select>
                        <button type="submit" class="btn btn-primary">Show</button>
                    </form>
                    @forelse($paidByDay as $date => $bySite)
                        <h5 class="mt-3">{{ \Carbon\Carbon::parse($date)->format('l, d M Y') }} &mdash; <span class="text-success">{{ number_format($bySite->flatten(1)->sum('amount'), 0) }}</span></h5>
                        @foreach($bySite as $siteName => $rows)
                            <div class="table-responsive mb-2">
                                <table class="table table-bordered table-sm mb-0">
                                    <thead class="thead-light"><tr><th colspan="6">{{ $siteName }} &mdash; Material {{ number_format($rows->where('category','material')->sum('amount'), 0) }} &middot; Labour {{ number_format($rows->where('category','labour')->sum('amount'), 0) }}</th></tr></thead>
                                    <tbody>
                                        @foreach($rows as $row)
                                            <tr>
                                                <td style="width:90px">{{ ucfirst($row['category']) }}</td>
                                                <td><a href="{{ $row['link'] }}" target="_blank">{{ $row['number'] }}</a></td>
                                                <td>{{ $row['payee'] }}<br><small class="text-muted">{{ $row['description'] }}</small></td>
                                                <td class="text-right">{{ number_format($row['amount'], 0) }}</td>
                                                <td>{{ $row['reference'] }}</td>
                                                <td>@if($row['proof'])<a href="{{ $row['proof'] }}" target="_blank"><i class="fa fa-paperclip"></i> POP</a>@endif</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endforeach
                    @empty
                        <p class="text-center text-muted">Nothing was paid in this period</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@section('js_after')
<script>
    @if(request()->hasAny(['from', 'to', 'category']))
    $('a[href="#tab-days"]').tab('show');
    @endif
    $('#site-search').on('input', function () {
        var term = $(this).val().toLowerCase();
        $('#site-summary tbody tr').each(function () {
            $(this).toggle($(this).find('td:first').text().toLowerCase().indexOf(term) > -1);
        });
    });
</script>
@endsection
