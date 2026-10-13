@php
    $logoPath = public_path('st-william-logo.png');
    $logo = extension_loaded('gd') && file_exists($logoPath)
        ? base64_encode(file_get_contents($logoPath))
        : null;

    $fullName = function ($employee) {
        if (! $employee) {
            return '—';
        }

        return collect([$employee->f_name, $employee->m_name, $employee->l_name])
            ->filter()
            ->implode(' ');
    };

    $terms = match (strtolower((string) $purchaseOrder->payment_terms)) {
        'credit' => 'Credit',
        'cod' => 'COD',
        default => $purchaseOrder->payment_terms ? ucfirst($purchaseOrder->payment_terms) : '—',
    };

    $method = $purchaseOrder->payment_method
        ? ucfirst($purchaseOrder->payment_method)
        : '—';

    $fmtQty = fn ($value) => rtrim(rtrim(number_format((float) $value, 2, '.', ','), '0'), '.') ?: '0';
@endphp
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Purchase Order — {{ $purchaseOrder->po_number }}</title>
    <style>
        @page { margin: 32px 40px 46px 40px; }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'DejaVu Sans', sans-serif;
            font-size: 11px;
            color: #1f2937;
            line-height: 1.45;
        }

        /* ── Header ── */
        .header { width: 100%; border-collapse: collapse; border-bottom: 2px solid #1a1a2e; padding-bottom: 0; }
        .header td { vertical-align: middle; padding-bottom: 12px; }
        .header .logo { width: 74px; }
        .header .logo img { width: 62px; height: auto; }
        .header .logo .logo-fallback {
            width: 58px;
            height: 58px;
            line-height: 58px;
            text-align: center;
            border-radius: 50%;
            background: #1a1a2e;
            color: #ffffff;
            font-size: 20px;
            font-weight: bold;
            letter-spacing: 1px;
        }
        .header .company { padding-left: 4px; }
        .header .company .name {
            font-size: 20px;
            font-weight: bold;
            color: #1a1a2e;
            letter-spacing: 1.2px;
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
        .card .row .v { font-weight: 600; color: #111827; }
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
        .items .item-name { font-weight: 600; color: #111827; }
        .items .item-desc { font-size: 9.5px; color: #6b7280; margin-top: 2px; }
        .items .num { text-align: right; white-space: nowrap; }
        .items .c { text-align: center; }
        .items .idx { width: 34px; color: #9ca3af; }

        /* ── Totals ── */
        .totals-wrap { width: 100%; margin-top: 16px; }
        .totals { width: 300px; margin-left: auto; border-collapse: collapse; }
        .totals td { padding: 5px 10px; }
        .totals .k { color: #6b7280; text-align: right; }
        .totals .v { text-align: right; font-weight: 600; color: #111827; white-space: nowrap; }
        .totals .grand td {
            border-top: 2px solid #1a1a2e;
            font-size: 13px;
            font-weight: bold;
            color: #1a1a2e;
            padding-top: 9px;
        }
        .totals .grand .k { color: #1a1a2e; }

        /* ── Remarks ── */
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
        .signatures td { width: 50%; vertical-align: bottom; text-align: center; padding: 0 32px; }
        .sig-space { height: 34px; }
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
            font-size: 9px;
            letter-spacing: 1px;
            text-transform: uppercase;
            color: #6b7280;
            margin-top: 2px;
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
            @if ($logo)
                <img src="data:image/png;base64,{{ $logo }}" alt="St. William Funeral Homes">
            @else
                <div class="logo-fallback">SW</div>
            @endif
        </td>
        <td class="company">
            <div class="name">ST. WILLIAM FUNERAL HOMES</div>
            <div class="tagline">Restease Management System</div>
            <div class="contact">
                Osmeña Avenue, Poblacion Dalaguete, Cebu &nbsp;·&nbsp; (032) 420-8689
            </div>
        </td>
        <td class="doc">
            <div class="label">Purchase Order</div>
            <div class="number">{{ $purchaseOrder->po_number }}</div>
        </td>
    </tr>
</table>

<div class="title">Purchase Order</div>

{{-- ── Supplier + meta ── --}}
<table class="panels">
    <tr>
        <td class="panel panel-l" style="width: 55%;">
            <div class="card">
                <div class="card-title">Supplier</div>
                <div class="supplier-name">{{ $purchaseOrder->supplier?->name ?? '—' }}</div>
                <table class="row"><tr><td class="k">Contact Person</td><td class="v">{{ $purchaseOrder->supplier?->contact_person ?? '—' }}</td></tr></table>
                <table class="row"><tr><td class="k">Contact No.</td><td class="v">{{ $purchaseOrder->supplier?->contact_number ?? '—' }}</td></tr></table>
                <table class="row"><tr><td class="k">Email</td><td class="v">{{ $purchaseOrder->supplier?->email ?? '—' }}</td></tr></table>
                <table class="row"><tr><td class="k">Address</td><td class="v">{{ $purchaseOrder->supplier?->address ?? '—' }}</td></tr></table>
            </div>
        </td>
        <td class="panel panel-r" style="width: 45%;">
            <div class="card">
                <div class="card-title">Order Details</div>
                <table class="row"><tr><td class="k">PO Date</td><td class="v">{{ $purchaseOrder->created_at?->format('F j, Y') ?? '—' }}</td></tr></table>
                <table class="row"><tr><td class="k">Needed At</td><td class="v">{{ $purchaseOrder->needed_at?->format('F j, Y') ?? '—' }}</td></tr></table>
                <table class="row"><tr><td class="k">Payment Method</td><td class="v">{{ $method }}</td></tr></table>
                <table class="row"><tr><td class="k">Payment Terms</td><td class="v">{{ $terms }}</td></tr></table>
                @if ($purchaseOrder->completed_at)
                    <table class="row"><tr><td class="k">Completed</td><td class="v">{{ $purchaseOrder->completed_at->format('F j, Y') }}</td></tr></table>
                @endif
            </div>
        </td>
    </tr>
</table>

{{-- ── Items ── --}}
<div class="section-title">Items Ordered</div>
<table class="items">
    <thead>
        <tr>
            <th class="idx">#</th>
            <th>Item</th>
            <th class="num" style="width: 78px;">Qty</th>
            <th class="num" style="width: 110px;">Unit Price</th>
            <th class="num" style="width: 120px;">Amount</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($purchaseOrder->purchaseItems as $index => $item)
            <tr>
                <td class="idx">{{ $index + 1 }}</td>
                <td>
                    <div class="item-name">{{ $item->itemDetail?->item?->name ?? 'Unknown item' }}</div>
                    @if ($item->itemDetail?->description)
                        <div class="item-desc">{{ $item->itemDetail->description }}</div>
                    @endif
                </td>
                <td class="num">
                    {{ $fmtQty($item->quantity) }}
                    @if ($item->itemDetail?->item?->unit)
                        <span style="color:#9ca3af; font-size:9px;">{{ $item->itemDetail->item->unit }}</span>
                    @endif
                </td>
                <td class="num">₱{{ number_format((float) $item->unit_price, 2) }}</td>
                <td class="num">₱{{ number_format((float) $item->total, 2) }}</td>
            </tr>
        @empty
            <tr>
                <td colspan="5" class="c" style="color: #9ca3af; padding: 18px;">No items on this purchase order.</td>
            </tr>
        @endforelse
    </tbody>
</table>

{{-- ── Totals ── --}}
<div class="totals-wrap">
    <table class="totals">
        <tr>
            <td class="k">Subtotal</td>
            <td class="v">₱{{ number_format((float) $purchaseOrder->sub_total, 2) }}</td>
        </tr>
        <tr>
            <td class="k">Tax ({{ rtrim(rtrim(number_format((float) $purchaseOrder->tax_percentage, 2), '0'), '.') }}%)</td>
            <td class="v">₱{{ number_format((float) $purchaseOrder->tax_amount, 2) }}</td>
        </tr>
        <tr>
            <td class="k">Shipping Charge</td>
            <td class="v">₱{{ number_format((float) $purchaseOrder->shipping_charge, 2) }}</td>
        </tr>
        <tr class="grand">
            <td class="k">Total</td>
            <td class="v">₱{{ number_format((float) $purchaseOrder->total, 2) }}</td>
        </tr>
    </table>
</div>

{{-- ── Remarks ── --}}
@if ($purchaseOrder->remarks)
    <div class="remarks">
        <div class="lbl">Remarks</div>
        <div>{!! nl2br(e($purchaseOrder->remarks)) !!}</div>
    </div>
@endif

{{-- ── Signatures ── --}}
<table class="signatures">
    <tr>
        <td>
            <div class="sig-space"></div>
            <div class="sig-name">{{ $fullName($purchaseOrder->preparedBy) }}</div>
            <div class="sig-line"></div>
            <div class="sig-role">Prepared By</div>
        </td>
        <td>
            <div class="sig-space"></div>
            <div class="sig-name">{{ $fullName($purchaseOrder->approvedBy) }}</div>
            <div class="sig-line"></div>
            <div class="sig-role">Approved By</div>
        </td>
    </tr>
</table>

<div class="footer">
    This is a system-generated document · Restease Purchasing &amp; Inventory System · Generated {{ now()->format('F j, Y · g:i A') }}
</div>

</body>
</html>
