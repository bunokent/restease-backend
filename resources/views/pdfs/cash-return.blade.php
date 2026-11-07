@php
    $fullName = function ($employee) {
        if (! $employee) {
            return '—';
        }

        return collect([$employee->f_name, $employee->m_name, $employee->l_name])
            ->filter()
            ->implode(' ');
    };

    $disbursement = $cashReturn->cashDisbursement;
    $purchaseOrder = $disbursement?->purchaseOrder;

    $method = $disbursement?->actual_payment_method ?? $disbursement?->payment_method;
    $method = $method ? ucfirst(str_replace('_', ' ', $method)) : '—';
@endphp
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Cash Return — {{ $cashReturn->return_number }}</title>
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
        .header { width: 100%; border-collapse: collapse; border-bottom: 2px solid #1a1a2e; padding-bottom: 0; }
        .header td { vertical-align: middle; padding-bottom: 12px; }
        .header .logo { width: 74px; vertical-align: middle; }
        .header .logo table {
            width: 56px; height: 56px; background-color: #1a1a2e;
            border-radius: 28px; border-collapse: collapse; margin: auto;
        }
        .header .logo td {
            text-align: center; vertical-align: middle; color: #ffffff;
            font-size: 17px; font-weight: bold; letter-spacing: 0.5px; padding: 8px 0 0 0;
        }
        .header .company { padding-left: 4px; vertical-align: middle; }
        .header .company .name {
            font-size: 20px; font-weight: bold; color: #1a1a2e;
            letter-spacing: 0.3px; line-height: 1.15;
        }
        .header .company .tagline {
            font-size: 9px; color: #6b7280; letter-spacing: 2.4px;
            text-transform: uppercase; margin-top: 2px;
        }
        .header .company .contact { font-size: 9.5px; color: #6b7280; margin-top: 4px; }
        .header .doc { text-align: right; }
        .header .doc .label {
            font-size: 10px; letter-spacing: 3px; text-transform: uppercase; color: #6b7280;
        }
        .header .doc .number {
            font-family: 'DejaVu Sans Mono', monospace; font-size: 17px;
            font-weight: bold; color: #1a1a2e; margin-top: 1px;
        }

        .title {
            text-align: center; font-size: 15px; font-weight: bold;
            letter-spacing: 5px; text-transform: uppercase; color: #1a1a2e;
            margin: 24px 0 22px 0;
        }

        /* ── Info panels ── */
        .panels { width: 100%; border-collapse: collapse; }
        .panels .panel { vertical-align: top; }
        .panels .panel-l { padding-right: 7px; }
        .panels .panel-r { padding-left: 7px; }
        .card {
            border: 1px solid #e5e7eb; border-radius: 6px;
            padding: 12px 14px; background: #fafafa;
        }
        .card .card-title {
            font-size: 9px; font-weight: bold; letter-spacing: 1.4px;
            text-transform: uppercase; color: #1a1a2e;
            border-bottom: 1px solid #e5e7eb; padding-bottom: 5px; margin-bottom: 8px;
        }
        .card .row { width: 100%; border-collapse: collapse; margin-bottom: 4px; }
        .card .row td { vertical-align: top; padding: 1px 0; }
        .card .row .k { color: #6b7280; width: 104px; padding-right: 6px; }
        .card .row .v { font-weight: 700; color: #111827; }

        /* ── Amount band ── */
        .amount-wrap { width: 100%; margin-top: 20px; }
        .amount {
            border: 1px solid #d1d5db; border-radius: 8px;
            background: #f9fafb; padding: 16px 18px;
        }
        .amount .lbl {
            font-size: 9px; font-weight: bold; letter-spacing: 1.4px;
            text-transform: uppercase; color: #6b7280;
        }
        .amount .val {
            font-size: 24px; font-weight: bold; color: #1a1a2e; margin-top: 3px;
        }
        .amount .words { font-size: 10px; color: #6b7280; margin-top: 5px; }

        /* ── Remarks ── */
        .remarks {
            margin-top: 20px; padding: 11px 14px; background: #f9fafb;
            border-left: 3px solid #1a1a2e; border-radius: 3px;
        }
        .remarks .lbl {
            font-size: 9px; font-weight: bold; letter-spacing: 1.2px;
            text-transform: uppercase; color: #6b7280; margin-bottom: 3px;
        }

        /* ── Signatures ── */
        .signatures { width: 100%; border-collapse: collapse; margin-top: 54px; }
        .signatures td { width: 50%; vertical-align: bottom; text-align: center; padding: 0 32px; }
        .sig-space { height: 34px; }
        /* The uploaded signature image, sized big and overlapped onto the
           printed name exactly like the cash-disbursement form. */
        .sig-img { display: block; margin: 0 auto -56px; max-height: 150px; max-width: 340px; }
        .sig-name {
            font-weight: bold; color: #111827; font-size: 11px;
            text-transform: uppercase; letter-spacing: 0.5px; padding-bottom: 4px;
        }
        .sig-line { border-top: 1px solid #111827; margin: 0 8px 5px 8px; }
        .sig-role {
            font-size: 9px; letter-spacing: 1px; text-transform: uppercase;
            color: #6b7280; margin-top: 2px;
        }

        .footer {
            margin-top: 34px; padding-top: 9px; border-top: 1px solid #e5e7eb;
            text-align: center; font-size: 8.5px; color: #9ca3af;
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
            <div class="label">Cash Return</div>
            <div class="number">{{ $cashReturn->return_number }}</div>
        </td>
    </tr>
</table>

<div class="title">Cash Return</div>

{{-- ── Details ── --}}
<table class="panels">
    <tr>
        <td class="panel panel-l" style="width: 55%;">
            <div class="card">
                <div class="card-title">Return Details</div>
                <table class="row"><tr><td class="k">Return No.</td><td class="v">{{ $cashReturn->return_number }}</td></tr></table>
                <table class="row"><tr><td class="k">Status</td><td class="v" style="text-transform: capitalize;">{{ $cashReturn->status ?? 'returned' }}</td></tr></table>
                <table class="row"><tr><td class="k">Returned</td><td class="v">{{ optional($cashReturn->returned_at)->format('F j, Y') ?? '—' }}</td></tr></table>
                <table class="row"><tr><td class="k">Received</td><td class="v">{{ optional($cashReturn->received_at)->format('F j, Y') ?? 'Pending' }}</td></tr></table>
                <table class="row"><tr><td class="k">Payment Method</td><td class="v">{{ $method }}</td></tr></table>
                <table class="row"><tr><td class="k">Returned By</td><td class="v">{{ $fullName($cashReturn->returnedBy) }}</td></tr></table>
            </div>
        </td>
        <td class="panel panel-r" style="width: 45%;">
            <div class="card">
                <div class="card-title">Disbursement</div>
                <table class="row"><tr><td class="k">Disbursement No.</td><td class="v">{{ $disbursement?->request_number ?? '—' }}</td></tr></table>
                <table class="row"><tr><td class="k">Purchase Order</td><td class="v">{{ $purchaseOrder?->po_number ?? '—' }}</td></tr></table>
                <table class="row"><tr><td class="k">Purpose</td><td class="v">{{ $disbursement?->purpose ?? '—' }}</td></tr></table>
                <table class="row"><tr><td class="k">Requested By</td><td class="v">{{ $fullName($disbursement?->employee) }}</td></tr></table>
            </div>
        </td>
    </tr>
</table>

{{-- ── Amount ── --}}
<div class="amount-wrap">
    <div class="amount">
        <div class="lbl">Amount Returned</div>
        <div class="val">₱{{ number_format((float) $cashReturn->amount, 2) }}</div>
        <div class="words">Unused cash returned to St. William Funeral Homes.</div>
    </div>
</div>

{{-- ── Remarks ── --}}
@if ($cashReturn->remarks)
    <div class="remarks">
        <div class="lbl">Remarks</div>
        <div>{!! nl2br(e($cashReturn->remarks)) !!}</div>
    </div>
@endif

{{-- ── Signatures ── --}}
<table class="signatures">
    <tr>
        <td>
            <div class="sig-space">
                @if ($cashReturn->returnedBy?->signature)
                    <img class="sig-img" src="{{ $cashReturn->returnedBy->signature }}" alt="Returned by signature">
                @endif
            </div>
            <div class="sig-name">{{ $fullName($cashReturn->returnedBy) }}</div>
            <div class="sig-line"></div>
            <div class="sig-role">Returned By</div>
        </td>
        <td>
            <div class="sig-space">
                @if ($cashReturn->receivedBy?->signature)
                    <img class="sig-img" src="{{ $cashReturn->receivedBy->signature }}" alt="Received by signature">
                @endif
            </div>
            <div class="sig-name">{{ $fullName($cashReturn->receivedBy) }}</div>
            <div class="sig-line"></div>
            <div class="sig-role">Received By · Admin</div>
        </td>
    </tr>
</table>

<div class="footer">
    This is a system-generated document · Restease Purchasing &amp; Inventory System · Generated {{ now()->format('F j, Y · g:i A') }}
</div>

</body>
</html>
