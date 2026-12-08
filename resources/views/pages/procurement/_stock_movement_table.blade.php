{{-- Receipts or issues for the period, with Procurement's confirmation --}}
<div class="table-responsive">
    <table class="table table-bordered table-striped table-vcenter table-sm">
        <thead>
            <tr>
                <th>Movement #</th>
                <th>Date</th>
                <th>Material</th>
                <th class="text-center">Type</th>
                <th class="text-right">Qty</th>
                <th>Notes</th>
                <th>Recorded By</th>
                <th class="text-center">Confirmed by Procurement</th>
            </tr>
        </thead>
        <tbody>
            @forelse($movements as $mv)
                <tr>
                    <td>{{ $mv->movement_number }}</td>
                    <td>{{ $mv->movement_date?->format('Y-m-d') }}</td>
                    <td>{{ Str::limit($mv->inventory?->boqItem?->description ?? $mv->inventory?->material?->name ?? '-', 40) }}</td>
                    <td class="text-center"><span class="badge badge-{{ $mv->movement_type_badge_class }}">{{ $mv->movement_type_label }}</span></td>
                    <td class="text-right">{{ number_format($mv->quantity, 2) }} {{ $mv->unit }}</td>
                    <td>
                        @if($mv->toSite)<strong>To {{ $mv->toSite->name }}.</strong> @endif
                        {{ Str::limit($mv->notes ?? '', 60) }}
                    </td>
                    <td>{{ $mv->performedBy?->name ?? '-' }}</td>
                    <td class="text-center">
                        @if($mv->isVerified())
                            <span class="badge badge-success">{{ $mv->verifiedBy?->name }} · {{ $mv->verified_at?->format('d M Y') }}</span>
                        @elseif($mv->isInTransit())
                            <span class="badge badge-warning">In transit</span>
                        @elsecan('Confirm Stock Movements')
                            <form method="post" action="{{ route('stock_register.movement.verify', [$site->id, $mv->id]) }}" class="d-inline">
                                @csrf
                                <button type="submit" class="btn btn-sm btn-outline-success"><i class="fa fa-check"></i> Confirm</button>
                            </form>
                        @else
                            <span class="badge badge-secondary">Waiting</span>
                        @endcan
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" class="text-center text-muted">Nothing recorded in this period.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
