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
    $statusLabel = match ($reimbursement->status) {
        'completed', 'paid' => 'Completed',
        'awaiting_payment' => 'Awaiting Payment',
        'rejected' => 'Rejected',
        'returned' => 'Returned for Correction',
        'cancelled' => 'Cancelled',
        default => ucfirst($reimbursement->status),
    };
@endphp
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Cash Reimbursement Form — {{ $reimbursement->reimbursement_number }}</title>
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
        .signatures td { width: 50%; padding: 0 14px; vertical-align: bottom; text-align: center; }
        .sig-line { border-top: 1px solid #1f2937; margin-top: 42px; padding-top: 6px; font-weight: 600; }
        .sig-role { font-size: 9px; color: #6b7280; text-transform: uppercase; letter-spacing: 1px; }
        .footer { margin-top: 34px; text-align: center; font-size: 8.5px; color: #9ca3af; }
    </style>
</head>
<body>
    <table class="header">
        <tr>
            <td>
                <div class="name">ST. WILLIAM FUNERAL HOMES</div>
                <div style="font-size: 9px; color: #6b7280;">Cash Reimbursement Form</div>
            </td>
            <td class="doc">
                <div class="label">Request No.</div>
                <div class="number">{{ $reimbursement->reimbursement_number }}</div>
            </td>
        </tr>
    </table>
    <div class="title">CASH REIMBURSEMENT FORM</div>

    <table class="panels">
        <tr>
            <td style="width: 50%; padding-right: 6px; vertical-align: top;">
                <div class="card">
                    <div class="card-title">Payee</div>
                    <table class="row"><tr><td class="k">Employee</td><td class="v">{{ $fullName($reimbursement->employee) }}</td></tr></table>
                    <table class="row"><tr><td class="k">Status</td><td class="v">{{ strtoupper($statusLabel) }}</td></tr></table>
                    <table class="row"><tr><td class="k">Requested</td><td class="v">{{ optional($reimbursement->created_at)->format('F j, Y') }}</td></tr></table>
                    <table class="row"><tr><td class="k">Expense date</td><td class="v">{{ optional($reimbursement->expense_date)->format('F j, Y') }}</td></tr></table>
                </div>
            </td>
            <td style="width: 50%; padding-left: 6px; vertical-align: top;">
                <div class="card">
                    <div class="card-title">Payment Details</div>
                    <table class="row"><tr><td class="k">Actual amount</td><td class="v amount">₱{{ $fmt($reimbursement->actual_reimbursed_amount) }}</td></tr></table>
                    <table class="row"><tr><td class="k">Payment date</td><td class="v">{{ optional($reimbursement->paid_at)->format('F j, Y') }}</td></tr></table>
                    <table class="row"><tr><td class="k">Payment method</td><td class="v">{{ $methodLabel($reimbursement->actual_payment_method ?? $reimbursement->payment_method) }}</td></tr></table>
                    <table class="row"><tr><td class="k">Reference no.</td><td class="v">{{ $reimbursement->payment_reference_number ?: '—' }}</td></tr></table>
                </div>
            </td>
        </tr>
    </table>

    <div class="section">
        <div class="card">
            <div class="card-title">Expense Details</div>
            <table class="row"><tr><td class="k">Description</td><td class="v">{{ $reimbursement->expense_description }}</td></tr></table>
            <table class="row"><tr><td class="k">Category</td><td class="v">{{ $reimbursement->expense_category }}</td></tr></table>
            <table class="row"><tr><td class="k">Amount spent</td><td class="v">₱{{ $fmt($reimbursement->reimbursement_amount) }}</td></tr></table>
            <table class="row"><tr><td class="k">Justification</td><td class="v">{{ $reimbursement->business_justification }}</td></tr></table>
            @if ($reimbursement->remarks)
                <table class="row"><tr><td class="k">Remarks</td><td class="v">{{ $reimbursement->remarks }}</td></tr></table>
            @endif
        </div>
    </div>

    <table class="signatures">
        <tr>
            <td>
                @if ($reimbursement->employee?->signature)
                    <div style="height: 40px;">
                        <img src="{{ $reimbursement->employee->signature }}" alt="Employee signature" style="max-height: 40px; max-width: 190px;">
                    </div>
                    <div class="sig-line" style="margin-top: 4px;">{{ $fullName($reimbursement->employee) }}</div>
                @else
                    <div class="sig-line">{{ $fullName($reimbursement->employee) }}</div>
                @endif
                <div class="sig-role">Received by (Employee)</div>
            </td>
            <td>
                <div class="sig-line">{{ $fullName($reimbursement->formGeneratedBy ?? $reimbursement->reviewedBy) }}</div>
                <div class="sig-role">Paid by (Admin)</div>
            </td>
        </tr>
    </table>

    <div class="footer">
        Generated {{ now()->format('F j, Y · g:i A') }} · {{ $statusLabel }} · Restease
    </div>
</body>
</html>
