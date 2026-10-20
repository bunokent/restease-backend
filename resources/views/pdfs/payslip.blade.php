@php
    $fmt = fn ($value) => number_format((float) $value, 2);
    $fullName = function ($employee) {
        if (! $employee) {
            return '—';
        }

        return collect([$employee->f_name, $employee->m_name, $employee->l_name])->filter()->implode(' ');
    };

    $employeeName = strtoupper($fullName($payslip->employee));
    $payslipRole = $payslip->role;
    $roleName = \App\Enums\RoleName::tryFrom($payslipRole?->name ?? '')?->displayName() ?? $payslipRole?->name ?? $payslipRole?->display_name ?? '—';
    $period = $payslip->payrollPeriod;
    $periodRange = $period !== null
        ? $period->start_date->format('F j, Y').' — '.$period->end_date->format('F j, Y')
        : '—';
    $isPaid = $payslip->status === 'paid';
    // The date paid is captured when the payslip is marked as paid; older
    // records fall back to when they were last touched.
    $datePaid = $isPaid
        ? ($payslip->date_paid ?? $payslip->updated_at)->format('F j, Y')
        : '—';

    $items = $payslip->payslipItems;

    $taskType = function ($item) {
        return str_ends_with((string) $item->source_type, 'BodyRetrievalRecord')
            ? 'Body Retrieval'
            : 'Manufactured Casket';
    };

    $taskReference = function ($item) {
        $source = $item->source;

        if (! $source) {
            return '—';
        }

        return str_ends_with((string) $item->source_type, 'BodyRetrievalRecord')
            ? ($source->hospital_or_morgue ?: '—')
            : ($source->serial_num ?: '—');
    };

    $taskDate = function ($item) use ($payslipRole) {
        $source = $item->source;

        if (! $source) {
            return null;
        }

        return match ($payslipRole?->name) {
            'driver' => $source->arrived_at ?? null,
            'carpenter' => $source->carpented ?? null,
            'painter' => $source->painted ?? null,
            'designer' => $source->designed ?? null,
            default => null,
        };
    };

    // Hourly roles (drivers) carry the hours worked on the item; per-task
    // roles (manufacturing) are paid one flat rate per finished task.
    $isHourly = $payslipRole?->name === 'driver';
@endphp
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Payslip — {{ $payslip->payslip_number ?? 'Payslip' }}</title>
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
        .card .row .k { color: #6b7280; width: 130px; padding-right: 6px; }
        .card .row .v { font-weight: 700; color: #111827; }

        /* ── Items ── */
        .section-title {
            font-size: 9.5px;
            font-weight: bold;
            letter-spacing: 1.4px;
            text-transform: uppercase;
            color: #1a1a2e;
            border-bottom: 1px solid #d1d5db;
            padding-bottom: 4px;
            margin: 16px 0 6px 0;
        }
        .items { width: 100%; border-collapse: collapse; font-size: 9.5px; }
        .items thead th {
            background: #1a1a2e;
            color: #ffffff;
            font-size: 8.5px;
            letter-spacing: 0.5px;
            text-transform: uppercase;
            text-align: left;
            padding: 4px 6px;
        }
        .items tbody td {
            padding: 4px 6px;
            border-bottom: 1px solid #e5e7eb;
            vertical-align: top;
            line-height: 1.35;
            color: #1f2937;
        }
        .items tbody tr:nth-child(even) td { background: #f9fafb; }
        .items .num { text-align: right; white-space: nowrap; }
        .items .c { text-align: center; }

        /* ── Totals ── */
        .totals-wrap { width: 100%; margin-top: 10px; }
        .totals { width: 300px; margin-left: auto; border-collapse: collapse; }
        .totals td { padding: 3px 10px; }
        .totals .k { color: #6b7280; text-align: right; }
        .totals .v { text-align: right; font-weight: 700; color: #111827; white-space: nowrap; }
        .totals .grand td {
            border-top: 2px solid #1a1a2e;
            font-size: 12px;
            font-weight: bold;
            color: #1a1a2e;
            padding-top: 7px;
        }
        .totals .grand .k { color: #1a1a2e; }

        /* ── Acknowledgement statement ── */
        .statement {
            margin-top: 6px;
            padding: 14px 16px;
            background: #f9fafb;
            border-left: 3px solid #1a1a2e;
            border-radius: 3px;
            font-size: 11.5px;
            line-height: 1.7;
        }

        /* ── Signatures ── */
        .signatures { width: 100%; border-collapse: collapse; margin-top: 60px; }
        .signatures td { width: 100%; vertical-align: bottom; text-align: center; padding: 0 60px; }
        .sig-space { height: 46px; }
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

        .page-break { page-break-after: always; }
    </style>
</head>
<body>

{{-- ══════════ PAGE 1 — PAYSLIP ══════════ --}}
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
            <div class="label">Payslip No.</div>
            <div class="number">{{ $payslip->payslip_number ?? '—' }}</div>
        </td>
    </tr>
</table>

<div class="title">Payslip</div>

<table class="panels">
    <tr>
        <td class="panel panel-l" style="width: 50%;">
            <div class="card">
                <div class="card-title">Employee</div>
                <table class="row"><tr><td class="k">Employee Name</td><td class="v">{{ $employeeName }}</td></tr></table>
                <table class="row"><tr><td class="k">Role</td><td class="v">{{ $roleName }}</td></tr></table>
                <table class="row"><tr><td class="k">Pay Period</td><td class="v">{{ $periodRange }}</td></tr></table>
                <table class="row"><tr><td class="k">Status</td><td class="v">{{ strtoupper($payslip->status) }}</td></tr></table>
            </div>
        </td>
        <td class="panel panel-r" style="width: 50%;">
            <div class="card">
                <div class="card-title">Payslip Details</div>
                <table class="row"><tr><td class="k">Payslip No.</td><td class="v">{{ $payslip->payslip_number ?? '—' }}</td></tr></table>
                <table class="row"><tr><td class="k">Acknowledgement No.</td><td class="v">{{ $payslip->acknowledgement_number ?? '—' }}</td></tr></table>
                <table class="row"><tr><td class="k">Tasks Completed</td><td class="v">{{ $payslip->task_count }}</td></tr></table>
                <table class="row"><tr><td class="k">Date Paid</td><td class="v"><span style="border-bottom: 1px solid #000; display: inline-block; min-width: 180px;">{{ $datePaid }}</span></td></tr></table>
            </div>
        </td>
    </tr>
</table>

<div class="section-title">Task Breakdown</div>
<table class="items">
    <thead>
        <tr>
            <th style="width: 30px;">#</th>
            <th>Task</th>
            <th>Reference</th>
            <th>Date</th>
            <th class="c">Rate Type</th>
            @if ($isHourly)
                <th class="num">Hours</th>
            @endif
            <th class="num">Rate{{ $isHourly ? '/hr' : '' }}</th>
            <th class="num">Amount</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($items as $index => $item)
            <tr>
                <td>{{ $index + 1 }}</td>
                <td>{{ $taskType($item) }}</td>
                <td>{{ $taskReference($item) }}</td>
                <td>{{ $taskDate($item)?->format('M j, Y') ?? '—' }}</td>
                <td class="c">{{ strtoupper($item->rate_type) }}</td>
                @if ($isHourly)
                    <td class="num">{{ $item->hours_worked !== null ? number_format((float) $item->hours_worked, 2) : '—' }}</td>
                @endif
                <td class="num">₱{{ $fmt($item->rate) }}</td>
                <td class="num">₱{{ $fmt($item->amount) }}</td>
            </tr>
        @empty
            <tr>
                <td colspan="{{ $isHourly ? 8 : 7 }}" class="c" style="color: #9ca3af;">No tasks recorded for this period.</td>
            </tr>
        @endforelse
    </tbody>
</table>

@if ($payslip->deductions->isNotEmpty())
    <div class="section-title">Deductions</div>
    <table class="items">
        <thead>
            <tr>
                <th>Note</th>
                <th class="num">Amount</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($payslip->deductions as $deduction)
                <tr>
                    <td>{{ $deduction->note }}</td>
                    <td class="num">₱{{ $fmt($deduction->amount) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif

<div class="totals-wrap">
    <table class="totals">
        <tr>
            <td class="k">Gross Pay</td>
            <td class="v">₱{{ $fmt($payslip->gross_amount) }}</td>
        </tr>
        <tr>
            <td class="k">Total Deductions</td>
            <td class="v">−₱{{ $fmt($payslip->total_deductions) }}</td>
        </tr>
        <tr class="grand">
            <td class="k">Net Pay</td>
            <td class="v">₱{{ $fmt($payslip->net_amount) }}</td>
        </tr>
    </table>
</div>

<table class="signatures">
    <tr>
        <td>
            <div class="sig-space">&nbsp;</div>
            <div class="sig-name">{{ $employeeName }}</div>
            <div class="sig-line">&nbsp;</div>
            <div class="sig-role">Employee Name</div>
        </td>
    </tr>
</table>

<div class="footer">
    This is a system-generated document · Restease · Generated {{ now()->format('F j, Y · g:i A') }}
</div>

<div class="page-break"></div>

{{-- ══════════ PAGE 2 — ACKNOWLEDGEMENT ══════════ --}}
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
            <div class="label">Acknowledgement No.</div>
            <div class="number">{{ $payslip->acknowledgement_number ?? '—' }}</div>
        </td>
    </tr>
</table>

<div class="title">Acknowledgement of Payment</div>

<div class="statement">
    I hereby acknowledge receipt from <strong>ST. WILLIAM FUNERAL HOMES</strong> of the amount
    indicated below, representing my net pay for the pay period stated, issued under payslip
    number <strong>{{ $payslip->payslip_number ?? '—' }}</strong>.
</div>

<table class="panels" style="margin-top: 18px;">
    <tr>
        <td class="panel panel-l" style="width: 50%;">
            <div class="card">
                <div class="card-title">Employee</div>
                <table class="row"><tr><td class="k">Employee Name</td><td class="v">{{ $employeeName }}</td></tr></table>
                <table class="row"><tr><td class="k">Role</td><td class="v">{{ $roleName }}</td></tr></table>
                <table class="row"><tr><td class="k">Pay Period</td><td class="v">{{ $periodRange }}</td></tr></table>
            </div>
        </td>
        <td class="panel panel-r" style="width: 50%;">
            <div class="card">
                <div class="card-title">Payment Details</div>
                <table class="row"><tr><td class="k">Payslip No.</td><td class="v">{{ $payslip->payslip_number ?? '—' }}</td></tr></table>
                <table class="row"><tr><td class="k">Acknowledgement No.</td><td class="v">{{ $payslip->acknowledgement_number ?? '—' }}</td></tr></table>
                <table class="row"><tr><td class="k">Amount Received</td><td class="v">₱{{ $fmt($payslip->net_amount) }}</td></tr></table>
                <table class="row"><tr><td class="k">Date Paid</td><td class="v"><span style="border-bottom: 1px solid #000; display: inline-block; min-width: 180px;">{{ $datePaid }}</span></td></tr></table>
            </div>
        </td>
    </tr>
</table>

<table class="signatures">
    <tr>
        <td>
            <div class="sig-space">&nbsp;</div>
            <div class="sig-name">{{ $employeeName }}</div>
            <div class="sig-line">&nbsp;</div>
            <div class="sig-role">Employee Name</div>
        </td>
    </tr>
</table>

<div class="footer">
    This is a system-generated document · Restease · Generated {{ now()->format('F j, Y · g:i A') }}
</div>

</body>
</html>
