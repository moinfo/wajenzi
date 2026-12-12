<div class="table-responsive">
    <table class="table table-bordered">
        <thead>
            <tr>
                <th>#</th>
                <th>Phase</th>
                <th>Milestone</th>
                <th class="text-right">Amount</th>
                <th class="text-center">Status</th>
                <th class="text-center">Action</th>
                <th class="text-center">Payment</th>
            </tr>
        </thead>
        <tbody>
            @foreach($contract->paymentPhases as $phase)
                @php
                    $phase->setRelation('contract', $contract);
                    $blocker = $phase->isDue() || $phase->isApproved() ? ($phase->isDue() ? $phase->approvalBlocker() : ($contract->isSigned() ? null : 'Contract signatures are incomplete.')) : null;
                @endphp
                <tr>
                    <td>{{ $phase->phase_number }}</td>
                    <td>{{ $phase->phase_name }} ({{ $phase->percentage + 0 }}%)</td>
                    <td>{{ Str::limit($phase->milestone_description, 50) }}</td>
                    <td class="text-right">{{ number_format($phase->amount, 0) }}</td>
                    <td class="text-center">
                        <span class="badge badge-{{ $phase->status_badge_class }}">{{ ucfirst($phase->status) }}</span>
                        <br><small class="text-muted">{{ $phase->stage_hint }}</small>
                    </td>
                    <td class="text-center">
                        @if($blocker)
                            <small class="text-danger">{{ $blocker }}</small>
                        @elseif($phase->isDue() && \App\Models\LaborPaymentPhase::userCanApprove(auth()->user()))
                            <form action="{{ route('labor.payments.approve', $phase->id) }}" method="POST" class="d-inline">
                                @csrf
                                <button type="submit" class="btn btn-sm btn-success" onclick="return confirm('Approve this payment?')">Approve</button>
                            </form>
                        @elseif($phase->isApproved() && \App\Models\LaborPaymentPhase::userCanPay(auth()->user()))
                            <a href="{{ route('labor.payments.process.form', $phase->id) }}" class="btn btn-sm btn-primary">Verify & Pay</a>
                        @endif
                    </td>
                    <td class="text-center">
                        @if($phase->isPaid())
                            <span class="badge badge-success">Paid</span>
                            <br><small>{{ $phase->paid_at?->format('Y-m-d') }} &middot; {{ $phase->payment_reference }}</small>
                            @if($phase->payment_proof)
                                <br><a href="{{ asset($phase->payment_proof) }}" target="_blank"><i class="fa fa-paperclip"></i> POP</a>
                            @endif
                        @else
                            <span class="text-muted">-</span>
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr class="bg-light">
                <th colspan="3">Total</th>
                <th class="text-right">{{ number_format($contract->total_amount, 0) }}</th>
                <th colspan="3"></th>
            </tr>
        </tfoot>
    </table>
</div>
