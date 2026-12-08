<!DOCTYPE html>
<html>
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Inspection {{ $inspection->inspection_number }}</title>
    <style>
        body { font-family: Arial, sans-serif; font-size: 11px; color: #222; }
        .center { text-align: center; }
        .right { text-align: right; }
        h1 { font-size: 18px; margin: 12px 0 2px; }
        h3 { font-size: 12px; margin: 16px 0 0; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th, td { padding: 5px 7px; border: 1px solid #ccc; vertical-align: middle; text-align: left; }
        th { background: #eef1f4; }
        td.right, th.right { text-align: right; }
        .signatures { page-break-inside: avoid; }
        .signatures td { height: 48px; }
        .signatures img { max-height: 44px; max-width: 150px; }
    </style>
</head>
<body>
    <div class="center">
        <img src="{{ public_path('media/logo/wajenzilogo.png') }}" alt="Logo" style="height: 50px;">
        <div style="font-size: 16px; font-weight: bold;">{{ settings('ORGANIZATION_NAME') }}</div>
        <h1>MATERIAL INSPECTION FORM</h1>
        <div>{{ $inspection->inspection_number }} · {{ $inspection->inspection_date?->format('d M Y') }} · {{ ucfirst(strtolower($inspection->status)) }}</div>
    </div>

    <table>
        <tr><th>Project</th><td>{{ $inspection->project?->project_name }}</td><th>Supplier</th><td>{{ $inspection->supplierReceiving?->supplier?->name }}</td></tr>
        <tr><th>Delivery note</th><td>{{ $inspection->supplierReceiving?->delivery_note_number ?: '-' }}</td><th>BOQ item</th><td>{{ $inspection->boqItem?->description ?: '-' }}</td></tr>
        <tr><th>Delivered</th><td>{{ number_format($inspection->quantity_delivered, 2) }}</td><th>Accepted</th><td>{{ number_format($inspection->quantity_accepted, 2) }}</td></tr>
        <tr><th>Rejected</th><td>{{ number_format($inspection->quantity_rejected, 2) }}</td><th>Condition / Result</th><td>{{ ucfirst($inspection->overall_condition) }} / {{ ucfirst($inspection->overall_result) }}</td></tr>
    </table>

    @if($lines = $inspection->stockLines())
        <h3>Items</h3>
        <table>
            <tr><th>Material</th><th>Unit</th><th class="right">Accepted</th></tr>
            @foreach($lines as $row)
                <tr><td>{{ $row['line']->description }}</td><td>{{ $row['line']->unit }}</td><td class="right">{{ number_format($row['quantity'], 2) }}</td></tr>
            @endforeach
        </table>
    @endif

    @if($inspection->criteria_checklist)
        <h3>Checklist</h3>
        <table>
            @foreach($inspection->criteria_checklist as $key => $passed)
                <tr><td>{{ ucfirst(str_replace('_', ' ', $key)) }}</td><td style="width: 70px;">{{ $passed ? 'Yes' : 'No' }}</td></tr>
            @endforeach
        </table>
    @endif

    @if($inspection->inspection_notes)
        <h3>Notes</h3>
        <p>{{ $inspection->inspection_notes }}</p>
    @endif
    @if($inspection->rejection_reason)
        <h3>Rejection reason</h3>
        <p>{{ $inspection->rejection_reason }}</p>
    @endif

    <div class="signatures">
        <h3>Inspected by</h3>
        <table>
            <tr><th style="width: 32%;">Name</th><th style="width: 26%;">Title</th><th style="width: 16%;">Date</th><th>Signature</th></tr>
            <tr>
                <td>{{ $inspector['name'] }}</td>
                <td>{{ $inspector['title'] }}</td>
                <td>{{ $inspector['date'] }}</td>
                <td>@if($inspector['signature'])<img src="{{ $inspector['signature'] }}" alt="signature">@endif</td>
            </tr>
        </table>
    </div>
</body>
</html>
