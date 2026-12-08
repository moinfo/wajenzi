{{-- How much of a labor contract has been paid, as a percentage --}}
@php $paid = round($contract->payment_progress, 1); @endphp
<div class="progress" style="height: 8px;">
    <div class="progress-bar bg-success" role="progressbar" style="width: {{ min(100, $paid) }}%;" aria-valuenow="{{ $paid }}" aria-valuemin="0" aria-valuemax="100"></div>
</div>
<small class="text-muted">Paid {{ $paid + 0 }}% · Remaining {{ max(0, round(100 - $paid, 1)) + 0 }}%</small>
