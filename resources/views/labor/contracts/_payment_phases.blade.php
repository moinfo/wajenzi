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
                    <td>{{ Str::limit($phase->milestone_description, 50) }}
                        @php $insp = $phase->inspections->whereIn('status',['pending','verified','approved'])->where('result','pass')->sortByDesc('id')->first(); @endphp
                        @if($insp)<br><small class="text-success"><i class="fa fa-check"></i> Inspected: {{ $insp->completion_percentage + 0 }}% complete</small>@endif
                    </td>
                    <td class="text-right">{{ number_format($phase->amount, 0) }}</td>
                    <td class="text-center">
                        <span class="badge badge-{{ $phase->status_badge_class }}">{{ $phase->status_label }}</span>
                        <br><small class="text-muted">{{ $phase->stage_hint }}</small>
                        @if($phase->requested_at)<br><small>Requested: {{ $phase->requested_at->format('d M Y') }}</small>@endif
                        @if($phase->approved_at)<br><small>Approved: {{ $phase->approved_at->format('d M Y') }}</small>@endif
                    </td>
                    <td class="text-center">
                        @if($phase->awaitingProcurement() && \App\Models\LaborPaymentPhase::userCanRequest(auth()->user()))
                            <form action="{{ route('labor.payments.request', $phase->id) }}" method="POST" class="d-inline">
                                @csrf
                                <button type="submit" class="btn btn-sm btn-info" onclick="return confirm('Work reviewed? Request this payment?')">Review & Request Payment</button>
                            </form>
                        @endif
                        @if($phase->isDue() && \App\Models\LaborPaymentPhase::userCanApprove(auth()->user()))
                            <details class="mb-1">
                                <summary class="btn btn-sm btn-outline-danger">Reject</summary>
                                <form action="{{ route('labor.payments.hold', $phase->id) }}" method="POST" class="mt-1">
                                    @csrf
                                    <textarea name="hold_reason" class="form-control form-control-sm mb-1" rows="2" minlength="10" required placeholder="Why is this work not accepted?"></textarea>
                                    <button type="submit" class="btn btn-sm btn-danger">Confirm Reject</button>
                                </form>
                            </details>
                        @endif
                        @if($phase->isHeld() && \App\Models\LaborPaymentPhase::userCanApprove(auth()->user()))
                            <form action="{{ route('labor.payments.release', $phase->id) }}" method="POST" class="d-inline">
                                @csrf
                                <button type="submit" class="btn btn-sm btn-warning" onclick="return confirm('Put this payment back in process?')">Release</button>
                            </form>
                        @endif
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
                            <br><small>{{ $phase->paid_at?->format('d M Y') }} &middot; {{ $phase->payment_reference }}</small>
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
