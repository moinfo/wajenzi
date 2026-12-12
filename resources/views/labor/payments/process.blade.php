@extends('layouts.backend')

@section('content')
<div class="container-fluid">
    <div class="content">
        <div class="content-heading">
            <i class="fa fa-money-bill-wave"></i> Process Payment
            <div class="float-right">
                <a href="{{ route('labor.payments.index') }}" class="btn btn-rounded btn-outline-secondary min-width-100 mb-10">
                    <i class="fa fa-arrow-left"></i> Back
                </a>
            </div>
        </div>

        <div class="row">
            <div class="col-md-8">
                <div class="block">
                    <div class="block-header block-header-default bg-success">
                        <h3 class="block-title text-white">Payment Processing</h3>
                    </div>
                    <div class="block-content">
                        <form action="{{ route('labor.payments.process', $phase->id) }}" method="POST" enctype="multipart/form-data">
                            @csrf

                            @if($errors->any())
                                <div class="alert alert-danger">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>
                            @endif

                            <div class="alert alert-info">
                                <h5><i class="fa fa-info-circle"></i> Payment Details</h5>
                                <div class="row">
                                    <div class="col-md-6">
                                        <p><strong>Contract:</strong> {{ $phase->contract?->contract_number }}</p>
                                        <p><strong>Artisan:</strong> {{ $phase->contract?->artisan?->name }}</p>
                                        <p><strong>Phase:</strong> {{ $phase->phase_name }} ({{ $phase->percentage }}%)</p>
                                    </div>
                                    <div class="col-md-6">
                                        <p><strong>Milestone:</strong> {{ $phase->milestone_description }}</p>
                                        <p><strong>Amount:</strong>
                                            <span class="h4 text-success">
                                                {{ number_format($phase->amount, 2) }} {{ $phase->contract?->currency }}
                                            </span>
                                        </p>
                                    </div>
                                </div>
                            </div>

                            <div class="mb-3">
                                @include('labor.payments._progress', ['contract' => $phase->contract])
                                <br><small class="text-muted">After this payment: {{ round($phase->contract->payment_progress + $phase->percentage, 1) + 0 }}% paid</small>
                            </div>

                            <h5><i class="fa fa-clipboard-check"></i> 1. Work Logs</h5>
                            <div class="table-responsive">
                                <table class="table table-sm table-bordered">
                                    <thead><tr><th>Date</th><th>Work Done</th><th>Progress</th><th>Logged By</th><th></th></tr></thead>
                                    <tbody>
                                        @forelse($phase->contract->workLogs as $log)
                                            <tr>
                                                <td>{{ $log->log_date?->format('Y-m-d') }}</td>
                                                <td>{{ Str::limit($log->work_done, 60) }}</td>
                                                <td>{{ $log->progress_percentage + 0 }}%</td>
                                                <td>{{ $log->logger?->name }}</td>
                                                <td><a href="{{ route('labor.logs.show', $log->id) }}" target="_blank">View</a></td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="5" class="text-muted text-center">No work logs</td></tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>

                            <h5><i class="fa fa-search-plus"></i> 2. Inspections</h5>
                            <div class="table-responsive">
                                <table class="table table-sm table-bordered">
                                    <thead><tr><th>Inspection #</th><th>Date</th><th>Completion</th><th>Result</th><th>Status</th><th>Inspector</th></tr></thead>
                                    <tbody>
                                        @forelse($phase->contract->inspections as $inspection)
                                            <tr @class(['table-info' => $inspection->payment_phase_id == $phase->id])>
                                                <td><a href="{{ route('labor.inspections.show', $inspection->id) }}" target="_blank">{{ $inspection->inspection_number }}</a></td>
                                                <td>{{ $inspection->inspection_date?->format('Y-m-d') }}</td>
                                                <td>{{ $inspection->completion_percentage + 0 }}%</td>
                                                <td>{{ ucfirst($inspection->result) }}</td>
                                                <td>{{ ucfirst($inspection->status) }}</td>
                                                <td>{{ $inspection->inspector?->name }}</td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="6" class="text-muted text-center">No inspections</td></tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>

                            <div class="custom-control custom-checkbox mb-3">
                                <input type="checkbox" class="custom-control-input" id="checked" name="checked" value="1" required>
                                <label class="custom-control-label" for="checked">I have checked the signed contract, work logs and inspections</label>
                            </div>

                            <hr>
                            <div class="form-group">
                                <label for="payment_proof">Proof of Payment (POP) <span class="text-danger">*</span></label>
                                <input type="file" name="payment_proof" id="payment_proof" class="form-control-file" accept=".pdf,.jpg,.jpeg,.png" required>
                                <small class="text-muted">Bank slip or transfer receipt, PDF or picture, up to 4MB</small>
                            </div>

                            <div class="form-group">
                                <label for="payment_reference">Payment Reference <span class="text-danger">*</span></label>
                                <input type="text" name="payment_reference" id="payment_reference" class="form-control"
                                    required placeholder="e.g., Bank Transfer Ref: TRX123456789">
                                <small class="text-muted">Enter bank transfer reference, cheque number, or mobile money transaction ID</small>
                            </div>

                            <div class="form-group">
                                <label for="notes">Payment Notes</label>
                                <textarea name="notes" id="notes" class="form-control" rows="3"
                                    placeholder="Any additional notes about this payment..."></textarea>
                            </div>

                            <hr>
                            <div class="row">
                                <div class="col-md-6">
                                    <a href="{{ route('labor.payments.index') }}" class="btn btn-secondary btn-block">
                                        Cancel
                                    </a>
                                </div>
                                <div class="col-md-6">
                                    <button type="submit" class="btn btn-success btn-block"
                                        onclick="return confirm('Confirm payment of {{ number_format($phase->amount, 2) }} {{ $phase->contract?->currency }}?')">
                                        <i class="fa fa-check"></i> Confirm Payment
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-md-4">
                <div class="block">
                    <div class="block-header block-header-default">
                        <h3 class="block-title">Artisan Bank Details</h3>
                    </div>
                    <div class="block-content">
                        @if($phase->contract?->artisan)
                            <p><strong>Name:</strong> {{ $phase->contract->artisan->name }}</p>
                            <p><strong>Phone:</strong> {{ $phase->contract->artisan->phone ?? 'N/A' }}</p>
                            @if($phase->contract->artisan->nmb_account)
                                <p><strong>NMB Account:</strong> {{ $phase->contract->artisan->nmb_account }}</p>
                            @endif
                            @if($phase->contract->artisan->crdb_account)
                                <p><strong>CRDB Account:</strong> {{ $phase->contract->artisan->crdb_account }}</p>
                            @endif
                            @if($phase->contract->artisan->account_name)
                                <p><strong>Account Name:</strong> {{ $phase->contract->artisan->account_name }}</p>
                            @endif
                        @else
                            <p class="text-muted">No bank details available</p>
                        @endif
                    </div>
                </div>

                <div class="block">
                    <div class="block-header block-header-default">
                        <h3 class="block-title">Contract Summary</h3>
                    </div>
                    <div class="block-content">
                        <table class="table table-borderless table-sm">
                            <tr>
                                <td>Total Contract:</td>
                                <td class="text-right">{{ number_format($phase->contract?->total_amount, 0) }}</td>
                            </tr>
                            <tr>
                                <td>Already Paid:</td>
                                <td class="text-right text-success">{{ number_format($phase->contract?->amount_paid, 0) }}</td>
                            </tr>
                            <tr>
                                <td>This Payment:</td>
                                <td class="text-right text-primary">{{ number_format($phase->amount, 0) }}</td>
                            </tr>
                            <tr class="border-top">
                                <td><strong>Balance After:</strong></td>
                                <td class="text-right"><strong>{{ number_format($phase->contract?->balance_amount - $phase->amount, 0) }}</strong></td>
                            </tr>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
