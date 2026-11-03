@php
    $fmt = fn ($value) => number_format((float) $value, 2);
    $fullName = function ($employee) {
        if (! $employee) {
            return '—';
        }

        return collect([$employee->f_name, $employee->m_name, $employee->l_name])->filter()->implode(' ');
    };
    $methodLabel = function ($value) {
        return match ($value) {
            'cash' => 'Cash',
            'cheque' => 'Cheque',
            'bank_transfer' => 'Bank Transfer',
            'online' => 'Online Payment',
            default => $value ?: '—',
        };
    };
    $statusLabel = match ($disbursement->status) {
        'completed', 'disbursed' => 'Completed',
        'form_generated', 'awaiting_signed_form' => 'Approved',
        'awaiting_disbursement' => 'Awaiting Disbursement',
        'rejected' => 'Rejected',
        'returned' => 'Returned for Correction',
        'cancelled' => 'Cancelled',
        default => ucfirst($disbursement->status),
    };
@endphp
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Cash Disbursement Form — {{ $disbursement->request_number }}</title>
    <style>
        @page { margin: 48px 50px 54px 50px; }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'DejaVu Sans', sans-serif;
            font-size: 11px;
            color: #1f2937;
            line-height: 1.45;
            padding: 24px 30px;
        }
        .header { width: 100%; border-collapse: collapse; border-bottom: 2px solid #1a1a2e; padding-bottom: 12px; }
        .header .name { font-size: 18px; font-weight: bold; }
        .doc { text-align: right; }
        .doc .label { font-size: 10px; letter-spacing: 3px; text-transform: uppercase; color: #6b7280; }
        .doc .number { font-family: 'DejaVu Sans Mono', monospace; font-size: 16px; font-weight: bold; margin-top: 1px; }
        .title { text-align: center; font-size: 14px; font-weight: bold; letter-spacing: 4px; text-transform: uppercase; margin: 24px 0 22px 0; }
        .panels { width: 100%; border-collapse: collapse; margin-bottom: 18px; }
        .card { border: 1px solid #e5e7eb; border-radius: 6px; padding: 10px 14px; background: #fafafa; }
        .card-title { font-size: 9px; font-weight: bold; letter-spacing: 1.4px; text-transform: uppercase; margin-bottom: 6px; border-bottom: 1px solid #e5e7eb; padding-bottom: 4px; }
        .row { width: 100%; margin-bottom: 3px; }
        .k { color: #6b7280; width: 130px; }
        .v { font-weight: 700; }
        .section { margin-top: 16px; }
        .amount { font-size: 16px; font-weight: bold; }
        .signatures { width: 100%; border-collapse: collapse; margin-top: 54px; }
        .signatures td { width: 50%; padding: 0 32px; vertical-align: bottom; text-align: center; }
        .sig-space { min-height: 46px; }
        /* A block image with a negative bottom margin overflows the reserved
           space and lands on top of the printed name, like a real signature. */
        .sig-img { display: block; margin: 0 auto -56px; max-height: 150px; max-width: 340px; }
        .sig-name {
            font-weight: 700;
            color: #111827;
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            padding-bottom: 4px;
        }
        .sig-line { border-top: 1px solid #111827; margin: 0 8px 5px 8px; }
        .sig-role { font-size: 8.5px; color: #6b7280; text-transform: uppercase; letter-spacing: 0.5px; margin-top: 2px; white-space: nowrap; }
        .sig-meta { font-size: 9px; color: #6b7280; margin-top: 3px; }
        .footer { margin-top: 34px; text-align: center; font-size: 8.5px; color: #9ca3af; }
    </style>
</head>
<body>
    <table class="header">
        <tr>
            <td>
                <div class="name">ST. WILLIAM FUNERAL HOMES</div>
                <div style="font-size: 9px; color: #6b7280;">Cash Disbursement Form</div>
            </td>
            <td class="doc">
                <div class="label">Request No.</div>
                <div class="number">{{ $disbursement->request_number }}</div>
            </td>
        </tr>
    </table>
    <div class="title">CASH DISBURSEMENT FORM</div>

    <table class="panels">
        <tr>
            <td style="width: 50%; padding-right: 6px; vertical-align: top;">
                <div class="card">
                    <div class="card-title">Payee</div>
                    <table class="row"><tr><td class="k">Employee</td><td class="v">{{ $fullName($disbursement->employee) }}</td></tr></table>
                    <table class="row"><tr><td class="k">Status</td><td class="v">{{ strtoupper($statusLabel) }}</td></tr></table>
                    <table class="row"><tr><td class="k">Requested</td><td class="v">{{ optional($disbursement->created_at)->format('F j, Y') }}</td></tr></table>
                    <table class="row"><tr><td class="k">Needed by</td><td class="v">{{ optional($disbursement->required_disbursement_date)->format('F j, Y') }}</td></tr></table>
                </div>
            </td>
            <td style="width: 50%; padding-left: 6px; vertical-align: top;">
                <div class="card">
                    <div class="card-title">Disbursement Details</div>
                    <table class="row"><tr><td class="k">Actual amount</td><td class="v amount">₱{{ $fmt($disbursement->actual_disbursed_amount) }}</td></tr></table>
                    <table class="row"><tr><td class="k">Transaction date</td><td class="v">{{ optional($disbursement->disbursed_at)->format('F j, Y') }}</td></tr></table>
                    <table class="row"><tr><td class="k">Payment method</td><td class="v">{{ $methodLabel($disbursement->actual_payment_method) }}</td></tr></table>
                    <table class="row"><tr><td class="k">Reference no.</td><td class="v">{{ $disbursement->reference_number ?: '—' }}</td></tr></table>
                </div>
            </td>
        </tr>
    </table>

    <div class="section">
        <div class="card">
            <div class="card-title">Request Details</div>
            <table class="row"><tr><td class="k">Purpose</td><td class="v">{{ $disbursement->purpose }}</td></tr></table>
            <table class="row"><tr><td class="k">Expense category</td><td class="v">{{ $disbursement->expense_category }}</td></tr></table>
            <table class="row"><tr><td class="k">Requested amount</td><td class="v">₱{{ $fmt($disbursement->requested_amount) }}</td></tr></table>
            <table class="row"><tr><td class="k">Preferred method</td><td class="v">{{ $methodLabel($disbursement->payment_method) }}</td></tr></table>
            @if ($disbursement->remarks)
                <table class="row"><tr><td class="k">Remarks</td><td class="v">{{ $disbursement->remarks }}</td></tr></table>
            @endif
        </div>
    </div>

    <table class="signatures">
        <tr>
            <td>
                <div class="sig-space">
                    @if ($disbursement->employee?->signature)
                        <img class="sig-img" src="{{ $disbursement->employee->signature }}" alt="Employee signature">
                    @endif
                </div>
                <div class="sig-name">{{ $fullName($disbursement->employee) }}</div>
                <div class="sig-line"></div>
                <div class="sig-role">Received by (Employee)</div>
                @if ($disbursement->signed_at)
                    <div class="sig-meta">Signed {{ $disbursement->signed_at->format('F j, Y') }}</div>
                @endif
            </td>
            <td>
                @php $releasedBy = $disbursement->formGeneratedBy ?? $disbursement->reviewedBy; @endphp
                <div class="sig-space">
                    @if ($releasedBy?->signature)
                        <img class="sig-img" src="{{ $releasedBy->signature }}" alt="Released by signature">
                    @endif
                </div>
                <div class="sig-name">{{ $fullName($releasedBy) }}</div>
                <div class="sig-line"></div>
                <div class="sig-role">Released by (Admin)</div>
            </td>
        </tr>
    </table>

    <div class="footer">
        Generated {{ now()->format('F j, Y · g:i A') }} · {{ $statusLabel }} · Restease
    </div>
</body>
</html>
