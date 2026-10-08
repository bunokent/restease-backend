<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Acknowledgement Receipt — {{ $transport->transport_number }}</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 11px;
            color: #111;
            padding: 32px 40px;
        }
        .header {
            text-align: center;
            border-bottom: 2px solid #1a1a2e;
            padding-bottom: 12px;
            margin-bottom: 20px;
        }
        .header .name {
            font-size: 22px;
            font-weight: bold;
            color: #1a1a2e;
            letter-spacing: 1px;
        }
        .header .sub {
            font-size: 10px;
            color: #555;
            margin-top: 4px;
        }
        .title {
            text-align: center;
            font-size: 16px;
            font-weight: bold;
            letter-spacing: 2px;
            margin: 20px 0 24px 0;
            text-transform: uppercase;
        }
        .section {
            margin-bottom: 18px;
        }
        .section-title {
            font-size: 10px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 1px;
            color: #555;
            border-bottom: 1px solid #ddd;
            padding-bottom: 4px;
            margin-bottom: 8px;
        }
        .row {
            display: flex;
            margin-bottom: 4px;
        }
        .row .label {
            width: 110px;
            color: #555;
        }
        .row .value {
            flex: 1;
            font-weight: 500;
        }
        .items-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 6px;
        }
        .items-table th {
            background: #f2f2f2;
            text-align: left;
            padding: 6px 8px;
            font-size: 10px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            border: 1px solid #ddd;
        }
        .items-table td {
            padding: 8px;
            border: 1px solid #ddd;
            vertical-align: top;
        }
        .items-table .num {
            text-align: right;
            width: 60px;
        }
        .items-table .check {
            width: 90px;
            text-align: center;
            color: #999;
        }
        .ack-box {
            border: 1px solid #ddd;
            padding: 12px;
            margin-top: 6px;
            font-size: 11px;
            line-height: 1.6;
        }
        .signatures {
            margin-top: 40px;
            display: flex;
            justify-content: space-between;
            gap: 40px;
        }
        .sig-block {
            flex: 1;
            text-align: center;
        }
        .sig-line {
            border-top: 1px solid #111;
            padding-top: 4px;
            margin-top: 40px;
            font-size: 10px;
            color: #555;
        }
        .notes {
            margin-top: 20px;
            padding: 10px;
            background: #f9f9f9;
            border-left: 3px solid #1a1a2e;
            font-size: 10px;
            color: #333;
        }
        .footer {
            margin-top: 30px;
            padding-top: 10px;
            border-top: 1px solid #ddd;
            text-align: center;
            font-size: 9px;
            color: #888;
        }
    </style>
</head>
<body>

{{-- Header --}}
<div class="header">
    <div class="name">ST. WILLIAM FUNERAL HOMES</div>
    <div class="sub">
        Osmeña Avenue, Poblacion Dalaguete, Cebu · (032) 420-8689
    </div>
</div>

{{-- Title --}}
<div class="title">Acknowledgement Receipt</div>

{{-- Transport Meta --}}
<div class="section">
    <div class="row">
        <div class="label">Transport No:</div>
        <div class="value">{{ $transport->transport_number }}</div>
    </div>
    <div class="row">
        <div class="label">Date Issued:</div>
        <div class="value">{{ $transport->created_at?->format('F j, Y · g:i A') }}</div>
    </div>
    <div class="row">
        <div class="label">Scheduled:</div>
        <div class="value">
            {{ $transport->scheduled_at?->format('F j, Y · g:i A') ?? '—' }}
        </div>
    </div>
</div>

{{-- Requestor --}}
<div class="section">
    <div class="section-title">Requestor</div>
    <div class="row">
        <div class="label">Name:</div>
        <div class="value">{{ $transport->recipient_name }}</div>
    </div>
    <div class="row">
        <div class="label">Phone:</div>
        <div class="value">{{ $transport->recipient_phone ?? '—' }}</div>
    </div>
    <div class="row">
        <div class="label">Deliver to:</div>
        <div class="value">{!! nl2br(e($transport->delivery_address)) !!}</div>
    </div>
</div>

{{-- Items --}}
<div class="section">
    <div class="section-title">Items</div>
    <table class="items-table">
        <thead>
        <tr>
            <th style="width: 30px;">#</th>
            <th>Item</th>
            <th style="width: 70px;">Unit</th>
            <th class="num">Qty</th>
            <th class="check">Received</th>
        </tr>
        </thead>
        <tbody>
        @forelse ($transport->items as $index => $line)
            <tr>
                <td>{{ $index + 1 }}</td>
                <td>{{ $line->item_name }}</td>
                <td>{{ $line->item_unit ?? '—' }}</td>
                <td class="num">{{ rtrim(rtrim(number_format((float) $line->quantity, 2), '0'), '.') }}</td>
                <td class="check">[&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;]</td>
            </tr>
        @empty
            <tr>
                <td colspan="5" style="text-align: center; color: #888;">
                    No items on this transport.
                </td>
            </tr>
        @endforelse
        </tbody>
    </table>
</div>

{{-- Rider --}}
<div class="section">
    <div class="section-title">Rider</div>
    <div class="row">
        <div class="label">Name:</div>
        <div class="value">{{ $transport->rider?->f_name }} {{ $transport->rider?->l_name }}</div>
    </div>
    <div class="row">
        <div class="label">Phone:</div>
        <div class="value">{{ $transport->rider?->contact_number ?? '—' }}</div>
    </div>
</div>

{{-- Acknowledgement --}}
<div class="section">
    <div class="section-title">Acknowledgement</div>
    <div class="ack-box">
        I acknowledge receipt of the items listed above in good condition
        and confirm that the quantities and descriptions are accurate.
    </div>

    <div class="signatures">
        <div class="sig-block">
            <div class="sig-line">Received By (Signature over printed name)</div>
        </div>
        <div class="sig-block">
            <div class="sig-line">Date &amp; Time</div>
        </div>
    </div>
</div>

{{-- Notes --}}
@if ($transport->notes)
    <div class="notes">
        <strong>Notes:</strong> {{ $transport->notes }}
    </div>
@endif

{{-- Footer --}}
<div class="footer">
    System-generated document · Generated {{ now()->format('F j, Y · g:i A') }}
</div>

</body>
</html>
