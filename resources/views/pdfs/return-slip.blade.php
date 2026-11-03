@php
    $fullName = function ($employee) {
        if (! $employee) {
            return '—';
        }

        return collect([$employee->f_name, $employee->m_name, $employee->l_name])
            ->filter()
            ->implode(' ');
    };

    $fmtQty = fn ($value) => rtrim(rtrim(number_format((float) $value, 2, '.', ','), '0'), '.') ?: '0';

    $fmtMoney = fn ($value) => '₱'.number_format((float) $value, 2);

    $delivery = $returnSlip->delivery;
    $purchaseOrder = $delivery?->purchaseOrder;
@endphp
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Return Slip — {{ $returnSlip->return_number }}</title>
    <style>
        @page { margin: 48px 50px 54px 50px; }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'DejaVu Sans', sans-serif;
            font-size: 11px;
            color: #1f2937;
            line-height: 1.45;
            padding: 36px 40px;
        }

        /* ── Header ── */
        .header { width: 100%; border-collapse: collapse; border-bottom: 2px solid #1a1a2e; }
        .header td { vertical-align: middle; padding-bottom: 12px; }
        .header .logo { width: 74px; vertical-align: middle; }
        .header .logo table {
            width: 56px;
            height: 56px;
            background-color: #1a1a2e;
            border-radius: 28px;
            border-collapse: collapse;
            margin: auto;
        }
        .header .logo td {
            text-align: center;
            vertical-align: middle;
            color: #ffffff;
            font-size: 17px;
            font-weight: bold;
            letter-spacing: 0.5px;
            padding: 8px 0 0 0;
        }
        .header .company { padding-left: 4px; vertical-align: middle; }
        .header .company .name {
            font-size: 20px;
            font-weight: bold;
            color: #1a1a2e;
            letter-spacing: 0.3px;
            line-height: 1.15;
        }
        .header .company .tagline {
            font-size: 9px;
            color: #6b7280;
            letter-spacing: 2.4px;
            text-transform: uppercase;
            margin-top: 2px;
        }
        .header .company .contact {
            font-size: 9.5px;
            color: #6b7280;
            margin-top: 4px;
        }
        .header .doc { text-align: right; }
        .header .doc .label {
            font-size: 10px;
            letter-spacing: 3px;
            text-transform: uppercase;
            color: #6b7280;
        }
        .header .doc .number {
            font-family: 'DejaVu Sans Mono', monospace;
            font-size: 17px;
            font-weight: bold;
            color: #1a1a2e;
            margin-top: 1px;
        }

        .title {
            text-align: center;
            font-size: 15px;
            font-weight: bold;
            letter-spacing: 5px;
            text-transform: uppercase;
            color: #1a1a2e;
            margin: 24px 0 22px 0;
        }

        /* ── Info panels ── */
        .panels { width: 100%; border-collapse: collapse; }
        .panels .panel { vertical-align: top; }
        .panels .panel-l { padding-right: 7px; }
        .panels .panel-r { padding-left: 7px; }
        .card {
            border: 1px solid #e5e7eb;
            border-radius: 6px;
            padding: 12px 14px;
            background: #fafafa;
        }
        .card .card-title {
            font-size: 9px;
            font-weight: bold;
            letter-spacing: 1.4px;
            text-transform: uppercase;
            color: #1a1a2e;
            border-bottom: 1px solid #e5e7eb;
            padding-bottom: 5px;
            margin-bottom: 8px;
        }
        .card .row { width: 100%; border-collapse: collapse; margin-bottom: 4px; }
        .card .row td { vertical-align: top; padding: 1px 0; }
        .card .row .k { color: #6b7280; width: 104px; padding-right: 6px; }
        .card .row .v { font-weight: 700; color: #111827; }
        .card .supplier-name { font-size: 12px; font-weight: bold; color: #1a1a2e; margin-bottom: 5px; }

        /* ── Items ── */
        .section-title {
            font-size: 10px;
            font-weight: bold;
            letter-spacing: 1.4px;
            text-transform: uppercase;
            color: #1a1a2e;
            border-bottom: 1px solid #d1d5db;
            padding-bottom: 5px;
            margin: 26px 0 10px 0;
        }
        .items { width: 100%; border-collapse: collapse; }
        .items thead th {
            background: #1a1a2e;
            color: #ffffff;
            font-size: 9px;
            letter-spacing: 0.6px;
            text-transform: uppercase;
            text-align: left;
            padding: 8px 9px;
        }
        .items tbody td {
            padding: 8px 9px;
            border-bottom: 1px solid #e5e7eb;
            vertical-align: top;
            color: #1f2937;
        }
        .items tbody tr:nth-child(even) td { background: #f9fafb; }
        .items .item-name { font-weight: 700; color: #111827; }
        .items .item-desc { font-size: 9.5px; color: #6b7280; margin-top: 2px; }
        .items .num { text-align: right; white-space: nowrap; }
        .items .c { text-align: center; }
        .items .idx { width: 34px; color: #9ca3af; }
        .resolution {
            font-size: 9px;
            font-weight: bold;
            letter-spacing: 0.6px;
            text-transform: uppercase;
            color: #1f2937;
            white-space: nowrap;
        }

        /* ── Summary ── */
        .totals-wrap { width: 100%; margin-top: 16px; }
        .totals { width: 320px; margin-left: auto; border-collapse: collapse; }
        .totals td { padding: 5px 10px; }
        .totals .k { color: #6b7280; text-align: right; }
        .totals .v { text-align: right; font-weight: 700; color: #111827; white-space: nowrap; }
        .totals .grand td {
            border-top: 2px solid #1a1a2e;
            font-size: 13px;
            font-weight: bold;
            color: #1a1a2e;
            padding-top: 9px;
        }
        .totals .grand .k { color: #1a1a2e; }

        /* ── Note ── */
        .remarks {
            margin-top: 22px;
            padding: 11px 14px;
            background: #f9fafb;
            border-left: 3px solid #1a1a2e;
            border-radius: 3px;
        }
        .remarks .lbl {
            font-size: 9px;
            font-weight: bold;
            letter-spacing: 1.2px;
            text-transform: uppercase;
            color: #6b7280;
            margin-bottom: 3px;
        }

        /* ── Signatures ── */
        .signatures { width: 100%; border-collapse: collapse; margin-top: 54px; }
        .signatures td { width: 100%; vertical-align: bottom; text-align: center; padding: 0 90px; }
        .sig-space { min-height: 46px; }
        /* A block image with a negative bottom margin overflows the reserved
           space and lands on top of the printed name, like a real signature. */
        .sig-img { display: block; margin: 0 auto -56px; max-height: 150px; max-width: 340px; }
        .sig-name {
            font-weight: bold;
            color: #111827;
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            padding-bottom: 4px;
        }
        .sig-line {
            border-top: 1px solid #111827;
            margin: 0 8px 5px 8px;
        }
        .sig-role {
            font-size: 8.5px;
            letter-spacing: 0.5px;
            text-transform: uppercase;
            color: #6b7280;
            margin-top: 2px;
            white-space: nowrap;
        }

        .footer {
            margin-top: 34px;
            padding-top: 9px;
            border-top: 1px solid #e5e7eb;
            text-align: center;
            font-size: 8.5px;
            color: #9ca3af;
        }
    </style>
</head>
<body>

{{-- ── Header ── --}}
<table class="header">
    <tr>
        <td class="logo">
            <table>
                <tr>
                    <td>SW</td>
                </tr>
            </table>
        </td>
        <td class="company">
            <div class="name">ST. WILLIAM FUNERAL HOMES</div>
            <div class="tagline">Restease ERP Management System</div>
            <div class="contact">
                Osmeña Avenue, Poblacion Dalaguete, Cebu &nbsp;·&nbsp; (032) 420-8689
            </div>
        </td>
        <td class="doc">
            <div class="label">Return Slip</div>
            <div class="number">{{ $returnSlip->return_number }}</div>
        </td>
    </tr>
</table>

<div class="title">Return Slip</div>

{{-- ── Reference + supplier ── --}}
<table class="panels">
    <tr>
        <td class="panel panel-l" style="width: 45%;">
            <div class="card">
                <div class="card-title">Reference</div>
                <table class="row"><tr><td class="k">Return No.</td><td class="v">{{ $returnSlip->return_number }}</td></tr></table>
                <table class="row"><tr><td class="k">Returned At</td><td class="v">{{ $returnSlip->returned_at?->format('F j, Y · g:i A') ?? '—' }}</td></tr></table>
                <table class="row"><tr><td class="k">Delivery No.</td><td class="v">{{ $delivery?->delivery_number ?? '—' }}</td></tr></table>
                @if ($purchaseOrder)
                    <table class="row"><tr><td class="k">PO Number</td><td class="v">{{ $purchaseOrder->po_number }}</td></tr></table>
                @endif
            </div>
        </td>
        <td class="panel panel-r" style="width: 55%;">
            <div class="card">
                <div class="card-title">Supplier</div>
                <div class="supplier-name">{{ $purchaseOrder?->supplier?->name ?? '—' }}</div>
                <table class="row"><tr><td class="k">Contact Person</td><td class="v">{{ $purchaseOrder?->supplier?->contact_person ?? '—' }}</td></tr></table>
                <table class="row"><tr><td class="k">Contact No.</td><td class="v">{{ $purchaseOrder?->supplier?->contact_number ?? '—' }}</td></tr></table>
                <table class="row"><tr><td class="k">Address</td><td class="v">{{ $purchaseOrder?->supplier?->address ?? '—' }}</td></tr></table>
            </div>
        </td>
    </tr>
</table>

{{-- ── Items ── --}}
<div class="section-title">Returned Items</div>
<table class="items">
    <thead>
        <tr>
            <th class="idx">#</th>
            <th>Item</th>
            <th class="num" style="width: 70px;">Qty</th>
            <th style="width: 180px;">Reason</th>
            <th class="c" style="width: 110px;">Resolution</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($returnSlip->returnItems as $index => $returnItem)
            @php
                $purchaseItem = $returnItem->deliveryItem?->purchaseItem;
                $resolution = strtolower((string) $returnItem->resolution);
            @endphp
            <tr>
                <td class="idx">{{ $index + 1 }}</td>
                <td>
                    <div class="item-name">{{ $purchaseItem?->itemDetail?->item?->name ?? 'Unknown item' }}</div>
                    @if ($purchaseItem?->itemDetail?->description)
                        <div class="item-desc">{{ $purchaseItem->itemDetail->description }}</div>
                    @endif
                </td>
                <td class="num">
                    {{ $fmtQty($returnItem->quantity) }}
                    @if ($purchaseItem?->itemDetail?->item?->unit)
                        <span style="color:#9ca3af; font-size:9px;">{{ $purchaseItem->itemDetail->item->unit }}</span>
                    @endif
                </td>
                <td>{{ $returnItem->reason ?: '—' }}</td>
                <td class="c">
                    <span class="resolution">
                        {{ $resolution === 'refund' ? 'Refund' : 'Replace' }}
                    </span>
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="5" class="c" style="color: #9ca3af; padding: 18px;">No items on this return slip.</td>
            </tr>
        @endforelse
    </tbody>
</table>

{{-- ── Summary ── --}}
@php
    $totalQuantity = $returnSlip->returnItems->sum(fn ($item) => (float) $item->quantity);
    $totalRefund = $returnSlip->returnItems->sum(fn ($item) => (float) $item->refunded_amount);
@endphp
<div class="totals-wrap">
    <table class="totals">
        <tr>
            <td class="k">Items Returned</td>
            <td class="v">{{ $returnSlip->returnItems->count() }}</td>
        </tr>
        <tr>
            <td class="k">Total Quantity</td>
            <td class="v">{{ $fmtQty($totalQuantity) }}</td>
        </tr>
        @if ($totalRefund > 0)
            <tr class="grand">
                <td class="k">Total Refunded</td>
                <td class="v">{{ $fmtMoney($totalRefund) }}</td>
            </tr>
        @endif
    </table>
</div>

{{-- ── Note ── --}}
@if ($returnSlip->note)
    <div class="remarks">
        <div class="lbl">Note</div>
        <div>{!! nl2br(e($returnSlip->note)) !!}</div>
    </div>
@endif

{{-- ── Signature ── --}}
<table class="signatures">
    <tr>
        <td>
            <div class="sig-space">
                @if ($returnSlip->preparedBy?->signature)
                    <img class="sig-img" src="{{ $returnSlip->preparedBy->signature }}" alt="Prepared by signature">
                @endif
            </div>
            <div class="sig-name">{{ $fullName($returnSlip->preparedBy) }}</div>
            <div class="sig-line"></div>
            <div class="sig-role">Prepared By (Property Custodian)</div>
        </td>
    </tr>
</table>

<div class="footer">
    This is a system-generated document · Restease Purchasing &amp; Inventory System · Generated {{ now()->format('F j, Y · g:i A') }}
</div>

</body>
</html>
