<!DOCTYPE html>
<html>
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Purchase Order {{ $number }}</title>
    <style>
        body { font-family: Arial, sans-serif; font-size: 12px; color: #222; }
        .center { text-align: center; }
        .right { text-align: right; }
        h1 { font-size: 20px; margin: 16px 0 4px; }
        table { width: 100%; border-collapse: collapse; margin-top: 14px; }
        th, td { padding: 6px 8px; border: 1px solid #ccc; vertical-align: top; }
        th { background: #2d3436; color: #fff; text-align: left; }
        .plain td { border: none; padding: 2px 0; }
    </style>
</head>
<body>
    <div class="center">
        <img src="{{ public_path('media/logo/wajenzilogo.png') }}" alt="Logo" style="height: 60px;">
        <div style="font-size: 18px; font-weight: bold;">{{ settings('ORGANIZATION_NAME') }}</div>
        <div style="font-size: 10px;">{{ settings('COMPANY_ADDRESS_LINE_1') }} {{ settings('COMPANY_ADDRESS_LINE_2') }} · {{ settings('COMPANY_PHONE_NUMBER') }}</div>
        <h1>PURCHASE ORDER</h1>
        <div>{{ $number }} · {{ \Carbon\Carbon::parse($purchase->date)->format('d M Y') }}</div>
    </div>

    <table class="plain">
        <tr>
            <td style="width: 50%;">
                <strong>Supplier</strong><br>
                {{ $purchase->supplier?->name }}<br>
                {{ $purchase->supplier?->phone }}<br>
                {{ $purchase->supplier?->address }}
            </td>
            <td>
                <strong>Project:</strong> {{ $purchase->project?->project_name }}<br>
                @if($purchase->materialRequest?->site)
                    <strong>Site:</strong> {{ $purchase->materialRequest->site->name }}<br>
                @endif
                <strong>Expected delivery:</strong> {{ $purchase->expected_delivery_date ? \Carbon\Carbon::parse($purchase->expected_delivery_date)->format('d M Y') : '-' }}<br>
                @if($purchase->delivery_address)<strong>Deliver to:</strong> {{ $purchase->delivery_address }}<br>@endif
                <strong>Payment terms:</strong> {{ $purchase->payment_terms ?: '-' }}
            </td>
        </tr>
    </table>

    <table>
        <thead>
            <tr><th>#</th><th>Description</th><th>Unit</th><th class="right">Qty</th><th class="right">Unit Price</th><th class="right">Total</th></tr>
        </thead>
        <tbody>
            @foreach($purchase->purchaseItems as $item)
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td>{{ $item->description }}</td>
                    <td>{{ $item->unit }}</td>
                    <td class="right">{{ number_format($item->quantity, 2) }}</td>
                    <td class="right">{{ number_format($item->unit_price, 2) }}</td>
                    <td class="right">{{ number_format($item->total_price, 2) }}</td>
                </tr>
            @endforeach
            <tr><td colspan="5" class="right">Subtotal</td><td class="right">{{ number_format($purchase->amount_vat_exc, 2) }}</td></tr>
            <tr><td colspan="5" class="right">VAT</td><td class="right">{{ number_format($purchase->vat_amount, 2) }}</td></tr>
            <tr><td colspan="5" class="right"><strong>Total</strong></td><td class="right"><strong>{{ number_format($purchase->total_amount, 2) }}</strong></td></tr>
        </tbody>
    </table>

    <p style="margin-top: 40px;">Authorised by: ______________________ &nbsp;&nbsp; Signature: ______________________</p>
</body>
</html>
