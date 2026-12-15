@extends('layouts.backend')

@section('content')
<div class="container-fluid">
    <div class="content">
        <div class="content-heading">
            <i class="fa fa-money-bill-wave"></i> Labor Payments
            <div class="float-right">
                <a href="{{ route('labor.dashboard') }}" class="btn btn-rounded btn-outline-info min-width-100 mb-10">
                    <i class="fa fa-tachometer-alt"></i> Dashboard
                </a>
            </div>
        </div>

        <!-- Stats Cards -->
        <div class="row">
            <div class="col-md-3">
                <div class="block block-rounded">
                    <div class="block-content block-content-full d-flex justify-content-between align-items-center">
                        <div>
                            <p class="text-muted mb-0">Pending Verification</p>
                            <h3 class="mb-0">{{ $stats['pending_count'] }}</h3>
                        </div>
                        <div class="text-secondary">
                            <i class="fa fa-clock fa-2x"></i>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="block block-rounded bg-warning">
                    <div class="block-content block-content-full d-flex justify-content-between align-items-center text-white">
                        <div>
                            <p class="mb-0">Approved for Payment</p>
                            <h3 class="mb-0">{{ $stats['due_count'] }}</h3>
                            <small>{{ number_format($stats['due_amount'], 0) }} TZS</small>
                        </div>
                        <div>
                            <i class="fa fa-exclamation-circle fa-2x"></i>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="block block-rounded bg-info">
                    <div class="block-content block-content-full d-flex justify-content-between align-items-center text-white">
                        <div>
                            <p class="mb-0">Payment Pending</p>
                            <h3 class="mb-0">{{ $stats['approved_count'] }}</h3>
                            <small>{{ number_format($stats['approved_amount'], 0) }} TZS</small>
                        </div>
                        <div>
                            <i class="fa fa-check-circle fa-2x"></i>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="block block-rounded bg-success">
                    <div class="block-content block-content-full d-flex justify-content-between align-items-center text-white">
                        <div>
                            <p class="mb-0">Paid</p>
                            <h3 class="mb-0">{{ $stats['paid_count'] }}</h3>
                            <small>{{ number_format($stats['paid_amount'], 0) }} TZS</small>
                        </div>
                        <div>
                            <i class="fa fa-money-bill-wave fa-2x"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="block">
            <div class="block-header block-header-default">
                <h3 class="block-title">Payment Phases</h3>
            </div>
            <div class="block-content">
                <form method="get" id="filter-form" autocomplete="off">
                    <div class="row mb-3">
                        <div class="col-md-3">
                            <select name="project_id" class="form-control">
                                <option value="">All Projects</option>
                                @foreach($projects as $project)
                                    <option value="{{ $project->id }}" {{ $selected_project == $project->id ? 'selected' : '' }}>
                                        {{ $project->project_name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3">
                            <select name="contract_id" class="form-control">
                                <option value="">All Contracts</option>
                                @foreach($contracts as $contract)
                                    <option value="{{ $contract->id }}" {{ $selected_contract == $contract->id ? 'selected' : '' }}>
                                        {{ $contract->contract_number }} - {{ $contract->artisan?->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-2">
                            <select name="status" class="form-control">
                                <option value="">All Statuses</option>
                                <option value="pending" {{ $selected_status == 'pending' ? 'selected' : '' }}>Pending Verification</option>
                                <option value="due" {{ $selected_status == 'due' ? 'selected' : '' }}>Approved for Payment</option>
                                <option value="approved" {{ $selected_status == 'approved' ? 'selected' : '' }}>Payment Pending</option>
                                <option value="paid" {{ $selected_status == 'paid' ? 'selected' : '' }}>Paid</option>
                                <option value="held" {{ $selected_status == 'held' ? 'selected' : '' }}>Rejected</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <input type="date" name="date_from" class="form-control" value="{{ $date_from }}" title="Paid from">
                        </div>
                        <div class="col-md-2">
                            <input type="date" name="date_to" class="form-control" value="{{ $date_to }}" title="Paid to">
                        </div>
                        <div class="col-md-2">
                            <button type="submit" class="btn btn-primary">
                                <i class="fa fa-filter"></i> Filter
                            </button>
                        </div>
                    </div>
                </form>

                @if($dailyPayments->isNotEmpty())
                    <details class="mb-3" {{ $date_from || $date_to ? 'open' : '' }}>
                        <summary class="font-w600">Payments by day ({{ $dailyPayments->count() }} days)</summary>
                        <table class="table table-sm table-bordered mt-2" style="max-width:480px">
                            <thead><tr><th>Date paid</th><th class="text-center">Payments</th><th class="text-right">Amount</th></tr></thead>
                            <tbody>
                                @foreach($dailyPayments as $day => $d)
                                    <tr><td>{{ \Carbon\Carbon::parse($day)->format('d M Y') }}</td><td class="text-center">{{ $d['count'] }}</td><td class="text-right">{{ number_format($d['amount'], 0) }}</td></tr>
                                @endforeach
                            </tbody>
                            <tfoot><tr class="bg-light"><th>Total</th><th class="text-center">{{ $dailyPayments->sum('count') }}</th><th class="text-right">{{ number_format($dailyPayments->sum('amount'), 0) }}</th></tr></tfoot>
                        </table>
                    </details>
                @endif

                <div class="table-responsive">
                    <table class="table table-bordered table-striped table-vcenter js-dataTable-full">
                        <thead>
                            <tr>
                                <th class="text-center" style="width: 50px;">#</th>
                                <th>Contract</th>
                                <th>Project</th>
                                <th>Artisan</th>
                                <th>Phase</th>
                                <th class="text-right">Amount</th>
                                <th class="text-center">Status</th>
                                <th class="text-center">Requested</th>
                                <th class="text-center">Approved</th>
                                <th class="text-center">Paid On</th>
                                <th class="text-center" style="width: 150px;">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($phases as $phase)
                                <tr>
                                    <td class="text-center">{{ $loop->index + 1 }}</td>
                                    <td>
                                        <a href="{{ route('labor.contracts.show', $phase->labor_contract_id) }}">
                                            {{ $phase->contract?->contract_number }}
                                        </a>
                                        @if($phase->contract)
                                            @include('labor.payments._progress', ['contract' => $phase->contract])
                                        @endif
                                    </td>
                                    <td>{{ Str::limit($phase->contract?->project?->project_name, 20) }}</td>
                                    <td>{{ $phase->contract?->artisan?->name }}</td>
                                    <td>
                                        <strong>{{ $phase->phase_name }}</strong>
                                        <br>
                                        <small class="text-muted">{{ $phase->percentage }}% - {{ Str::limit($phase->milestone_description, 30) }}</small>
                                    </td>
                                    <td class="text-right">
                                        {{ number_format($phase->amount, 0) }}
                                        <br>
                                        <small class="text-muted">{{ $phase->contract?->currency }}</small>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge badge-{{ $phase->status_badge_class }}">
                                            {{ $phase->status_label }}
                                        </span>
                                    </td>
                                    <td class="text-center text-nowrap">{{ $phase->requested_at?->format('d M Y') ?? '-' }}</td>
                                    <td class="text-center text-nowrap">{{ $phase->approved_at?->format('d M Y') ?? '-' }}</td>
                                    <td class="text-center text-nowrap">{{ $phase->paid_at?->format('d M Y') ?? '-' }}</td>
                                    <td class="text-center">
                                        @if($phase->isDue() && \App\Models\LaborPaymentPhase::userCanApprove(auth()->user()))
                                            <form action="{{ route('labor.payments.approve', $phase->id) }}" method="POST" class="d-inline">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-success"
                                                    onclick="return confirm('Approve this payment for processing?')">
                                                    <i class="fa fa-check"></i> Approve
                                                </button>
                                            </form>
                                        @elseif($phase->isApproved() && \App\Models\LaborPaymentPhase::userCanPay(auth()->user()))
                                            <a href="{{ route('labor.payments.process.form', $phase->id) }}"
                                                class="btn btn-sm btn-primary">
                                                <i class="fa fa-money-bill"></i> Process
                                            </a>
                                        @elseif($phase->isHeld() && \App\Models\LaborPaymentPhase::userCanApprove(auth()->user()))
                                            <form action="{{ route('labor.payments.release', $phase->id) }}" method="POST" class="d-inline">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-warning">
                                                    <i class="fa fa-play"></i> Release
                                                </button>
                                            </form>
                                        @elseif($phase->isPaid())
                                            <span class="text-success">
                                                <i class="fa fa-check-circle"></i> Paid
                                            </span>
                                            @if($phase->payment_reference)
                                                <br><small>{{ $phase->payment_reference }}</small>
                                            @endif
                                        @else
                                            <span class="text-muted">Awaiting</span>
                                        @endif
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
