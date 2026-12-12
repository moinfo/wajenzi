@extends('layouts.backend')

@section('content')
<div class="container-fluid">
    <div class="content">
        <div class="content-heading">
            <i class="fa fa-money-bill-wave"></i> Payments — {{ $contract->contract_number }}
            <div class="float-right">
                <a href="{{ route('labor.contracts.show', $contract->id) }}" class="btn btn-rounded btn-outline-secondary min-width-100 mb-10">
                    <i class="fa fa-arrow-left"></i> Back
                </a>
            </div>
        </div>

        <div class="block">
            <div class="block-content">
                <div class="row">
                    <div class="col-md-4"><p><strong>Project:</strong> {{ $contract->project?->project_name }}</p></div>
                    <div class="col-md-4"><p><strong>Artisan:</strong> {{ $contract->artisan?->name }}</p></div>
                    <div class="col-md-4"><p><strong>Status:</strong> {{ ucfirst($contract->status) }}</p></div>
                    <div class="col-md-4"><p><strong>Contract:</strong> {{ number_format($contract->total_amount, 0) }} {{ $contract->currency }}</p></div>
                    <div class="col-md-4"><p><strong>Paid:</strong> {{ number_format($contract->amount_paid, 0) }} {{ $contract->currency }}</p></div>
                    <div class="col-md-4"><p><strong>Balance:</strong> {{ number_format($contract->balance_amount, 0) }} {{ $contract->currency }}</p></div>
                </div>
                <div class="mb-3">@include('labor.payments._progress')</div>

                <div class="table-responsive">
                    <table class="table table-bordered">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Phase</th>
                                <th class="text-center">%</th>
                                <th class="text-right">Amount</th>
                                <th class="text-center">Status</th>
                                <th>Paid On</th>
                                <th>Paid By</th>
                                <th>Reference</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($contract->paymentPhases as $phase)
                                <tr>
                                    <td>{{ $phase->phase_number }}</td>
                                    <td>{{ $phase->phase_name }}<br><small class="text-muted">{{ $phase->milestone_description }}</small></td>
                                    <td class="text-center">{{ $phase->percentage + 0 }}%</td>
                                    <td class="text-right">{{ number_format($phase->amount, 0) }}</td>
                                    <td class="text-center"><span class="badge badge-{{ $phase->status_badge_class }}">{{ ucfirst($phase->status) }}</span></td>
                                    <td>{{ $phase->paid_at?->format('Y-m-d') ?? '-' }}</td>
                                    <td>{{ $phase->paidByUser?->name ?? '-' }}</td>
                                    <td>
                                        {{ $phase->payment_reference ?? '-' }}
                                        @if($phase->payment_proof)
                                            <br><a href="{{ asset($phase->payment_proof) }}" target="_blank"><i class="fa fa-paperclip"></i> POP</a>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="text-center text-muted">No payment phases</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
