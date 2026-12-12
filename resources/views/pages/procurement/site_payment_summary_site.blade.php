@extends('layouts.backend')

@section('content')
<div class="container-fluid">
    <div class="content">
        <div class="content-heading">
            <i class="fa fa-money-check-alt"></i> {{ $siteName }}
            <span class="badge badge-{{ $totals['outstanding'] > 0 ? 'warning' : 'success' }}">{{ $totals['outstanding'] > 0 ? 'Outstanding' : 'Closed' }}</span>
            <div class="float-right">
                <a href="{{ route('site_paylog.summary') }}" class="btn btn-rounded btn-outline-secondary min-width-100 mb-10">
                    <i class="fa fa-arrow-left"></i> All Sites
                </a>
            </div>
        </div>

        <div class="row">
            @foreach(['Material' => ['material', 'primary'], 'Labour' => ['labour', 'primary'], 'Paid' => ['paid', 'success'], 'Pending Payment' => ['pending', 'warning'], 'Outstanding Balance' => ['outstanding', 'danger']] as $label => [$key, $colour])
                <div class="col-6 col-md">
                    <div class="block block-rounded">
                        <div class="block-content block-content-full">
                            <p class="text-muted mb-0">{{ $label }}</p>
                            <h4 class="mb-0 text-{{ $colour }}">{{ number_format($totals[$key], 0) }}</h4>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="block">
            <div class="block-content block-content-full">
                <form method="get" class="form-inline">
                    <select name="category" class="form-control mr-2 mb-1">
                        <option value="">Material & Labour</option>
                        <option value="material" @selected(($filters['category'] ?? '') === 'material')>Material</option>
                        <option value="labour" @selected(($filters['category'] ?? '') === 'labour')>Labour</option>
                    </select>
                    <select name="state" class="form-control mr-2 mb-1">
                        <option value="">All statuses</option>
                        @foreach(['paid' => 'Paid', 'pending' => 'Pending Payment', 'unverified' => 'Pending Verification', 'rejected' => 'Rejected'] as $value => $label)
                            <option value="{{ $value }}" @selected(($filters['state'] ?? '') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <select name="source" class="form-control mr-2 mb-1">
                        <option value="">All sources</option>
                        @foreach(\App\Services\SitePaymentLedger::SOURCES as $value => $label)
                            <option value="{{ $value }}" @selected(($filters['source'] ?? '') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <label class="mr-1 mb-1">Paid from</label>
                    <input type="date" name="from" class="form-control mr-2 mb-1" value="{{ $filters['from'] ?? '' }}">
                    <label class="mr-1 mb-1">to</label>
                    <input type="date" name="to" class="form-control mr-2 mb-1" value="{{ $filters['to'] ?? '' }}">
                    <button type="submit" class="btn btn-primary mb-1">Show</button>
                </form>
            </div>
        </div>

        <div class="block">
            <ul class="nav nav-tabs nav-tabs-block" role="tablist">
                <li class="nav-item"><a class="nav-link active" data-toggle="tab" href="#tab-details">Payment Details ({{ $rows->count() }})</a></li>
                <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#tab-daily">Daily Payments ({{ $daily->count() }})</a></li>
            </ul>
            <div class="block-content tab-content">
                <div class="tab-pane active" id="tab-details" role="tabpanel">
                    <div class="table-responsive">
                        <table class="table table-bordered table-sm">
                            <thead>
                                <tr>
                                    <th>Type</th>
                                    <th>Document</th>
                                    <th>Payee</th>
                                    <th>Description</th>
                                    <th class="text-right">Amount</th>
                                    <th class="text-center">Status</th>
                                    <th>Payment</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($rows as $row)
                                    <tr>
                                        <td>{{ ucfirst($row['category']) }}<br><small class="text-muted">{{ \App\Services\SitePaymentLedger::SOURCES[$row['source']] }}</small></td>
                                        <td><a href="{{ $row['link'] }}" target="_blank">{{ $row['number'] }}</a></td>
                                        <td>{{ $row['payee'] }}</td>
                                        <td>{{ $row['description'] }}</td>
                                        <td class="text-right">{{ number_format($row['amount'], 0) }}</td>
                                        <td class="text-center">
                                            <span class="badge badge-{{ ['paid' => 'success', 'pending' => 'warning', 'rejected' => 'danger', 'unverified' => 'secondary'][$row['state']] }}">{{ $row['status'] }}</span>
                                            @if($row['stage'])<br><small class="text-muted">{{ $row['stage'] }}</small>@endif
                                        </td>
                                        <td>
                                            @if($row['state'] === 'paid')
                                                {{ $row['paid_date'] ? \Carbon\Carbon::parse($row['paid_date'])->format('Y-m-d') : '' }}
                                                <br><small>{{ $row['reference'] }}</small>
                                                @if($row['proof'])<br><a href="{{ $row['proof'] }}" target="_blank"><i class="fa fa-paperclip"></i> POP</a>@endif
                                            @else
                                                -
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="7" class="text-center text-muted">No payments match</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="tab-pane" id="tab-daily" role="tabpanel">
                    <div class="table-responsive">
                        <table class="table table-bordered table-sm">
                            <thead>
                                <tr><th>Date Paid</th><th class="text-center">Payments</th><th class="text-right">Material</th><th class="text-right">Labour</th><th class="text-right">Total</th></tr>
                            </thead>
                            <tbody>
                                @forelse($daily as $date => $paid)
                                    <tr>
                                        <td>{{ $date }}</td>
                                        <td class="text-center">{{ $paid->count() }}</td>
                                        <td class="text-right">{{ number_format($paid->where('category', 'material')->sum('amount'), 0) }}</td>
                                        <td class="text-right">{{ number_format($paid->where('category', 'labour')->sum('amount'), 0) }}</td>
                                        <td class="text-right"><strong>{{ number_format($paid->sum('amount'), 0) }}</strong></td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="text-center text-muted">Nothing paid in this period</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
