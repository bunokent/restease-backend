@php
    $fmt = fn ($value) => number_format((float) $value, 2);
    $fullName = function ($employee) {
        if (! $employee) {
            return '—';
        }

        return collect([$employee->f_name, $employee->m_name, $employee->l_name])->filter()->implode(' ');
    };
    $statusLabel = match ($fulfillment->status) {
        'in_progress' => 'In Progress',
        'pending_verification' => 'Awaiting Verification',
        'completed' => 'Completed',
        'cancelled' => 'Cancelled',
        default => ucfirst((string) $fulfillment->status),
    };
    $requestStatusLabel = match ($jobRequest->status) {
        'pending' => 'Pending',
        'approved' => 'Approved',
        'disapproved' => 'Disapproved',
        'in_progress' => 'In Progress',
        'pending_verification' => 'Awaiting Verification',
        'completed' => 'Completed',
        'cancelled' => 'Cancelled',
        default => ucfirst((string) $jobRequest->status),
    };

    // The service provider is either an in-house employee or a third-party
    // company / individual. Both resolve to a single printed name.
    $isInHouseProvider = $fulfillment->provider_type === 'in-house';
    $providerTypeLabel = $isInHouseProvider ? 'In-House' : 'Third-Party';
    $providerName = $isInHouseProvider
        ? $fullName($fulfillment->providerEmployee)
        : ($fulfillment->service_provider ?: '—');

    // The admin who reviewed and approved the job request, and the admin who
    // approved the finished fulfillment (falls back to the record's creator
    // while the fulfillment is still awaiting verification).
    $reviewedBy = $jobRequest->reviewedBy ?? null;
    $approvedBy = $jobRequest->verifiedBy ?? $fulfillment->createdBy ?? null;
@endphp
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Fulfillment Record — {{ $fulfillment->fulfillment_number }}</title>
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
        .v { font-weight: 600; }
        .section { margin-top: 16px; }
        .items { width: 100%; border-collapse: collapse; margin-top: 8px; }
        .items th { background: #1a1a2e; color: #ffffff; font-size: 9px; text-transform: uppercase; text-align: left; padding: 6px 8px; }
        .items td { border-bottom: 1px solid #e5e7eb; padding: 6px 8px; }
        .num { text-align: right; }
        .signatures { width: 100%; border-collapse: collapse; margin-top: 54px; }
        .signatures td { width: 33.33%; padding: 0 14px; vertical-align: bottom; text-align: center; }
        .sig-line { border-top: 1px solid #1f2937; margin-top: 42px; padding-top: 6px; font-weight: 600; }
        .sig-role { font-size: 9px; color: #6b7280; text-transform: uppercase; letter-spacing: 1px; }
        .sig-date { font-size: 9px; color: #6b7280; margin-top: 3px; }
        .footer { margin-top: 34px; text-align: center; font-size: 8.5px; color: #9ca3af; }
    </style>
</head>
<body>
    <table class="header">
        <tr>
            <td>
                <div class="name">ST. WILLIAM FUNERAL HOMES</div>
                <div style="font-size: 9px; color: #6b7280;">Fulfillment Record</div>
            </td>
            <td class="doc">
                <div class="label">Fulfillment No.</div>
                <div class="number">{{ $fulfillment->fulfillment_number }}</div>
            </td>
        </tr>
    </table>
    <div class="title">JOB FULFILLMENT RECORD</div>
    <table class="panels">
        <tr>
            <td style="width: 50%; padding-right: 6px; vertical-align: top;">
                <div class="card">
                    <div class="card-title">Job Request</div>
                    <table class="row"><tr><td class="k">Requestor</td><td class="v">{{ $fullName($jobRequest->employee) }}</td></tr></table>
                    <table class="row"><tr><td class="k">Job Type</td><td class="v">{{ $jobRequest->jobType?->name ?: '—' }}</td></tr></table>
                    <table class="row"><tr><td class="k">Status</td><td class="v">{{ strtoupper($requestStatusLabel) }}</td></tr></table>
                    <table class="row"><tr><td class="k">Needed At</td><td class="v">{{ optional($jobRequest->needed_at)->format('F j, Y') ?: '—' }}</td></tr></table>
                </div>
            </td>
            <td style="width: 50%; padding-left: 6px; vertical-align: top;">
                <div class="card">
                    <div class="card-title">Fulfillment</div>
                    <table class="row"><tr><td class="k">Fulfillment No.</td><td class="v">{{ $fulfillment->fulfillment_number }}</td></tr></table>
                    <table class="row"><tr><td class="k">Service Provider</td><td class="v">{{ $providerName }} ({{ $providerTypeLabel }})</td></tr></table>
                    <table class="row"><tr><td class="k">Service Date</td><td class="v">{{ optional($fulfillment->service_date)->format('F j, Y') ?: '—' }}</td></tr></table>
                    <table class="row"><tr><td class="k">Status</td><td class="v">{{ strtoupper($statusLabel) }}</td></tr></table>
                </div>
            </td>
        </tr>
    </table>
    <div class="section">
        <div class="card">
            <div class="card-title">Service Details</div>
            <div style="margin-bottom: 4px;"><span class="k">Service Description</span></div>
            <div style="font-weight: 600;">{{ $fulfillment->service_description ?: '—' }}</div>
            @if ($fulfillment->remarks)
                <div style="margin-top: 6px; font-size: 10px; color: #4b5563;">Remarks: {{ $fulfillment->remarks }}</div>
            @endif
        </div>
    </div>
    <div class="section">
        <div class="card-title" style="margin-bottom: 4px;">Cost Breakdown</div>
        @if ($fulfillment->unit_price !== null && (float) $fulfillment->unit_price > 0)
            <table class="items">
                <thead>
                    <tr>
                        <th>Qty</th>
                        <th>Unit Price</th>
                        <th class="num">Subtotal</th>
                        <th class="num">Total Cost</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>{{ (int) ($fulfillment->quantity ?? 1) }}</td>
                        <td>₱{{ $fmt($fulfillment->unit_price) }}</td>
                        <td class="num">₱{{ $fmt((float) ($fulfillment->quantity ?? 1) * (float) $fulfillment->unit_price) }}</td>
                        <td class="num">₱{{ $fmt($fulfillment->total_cost) }}</td>
                    </tr>
                </tbody>
            </table>
        @else
            <table class="items">
                <thead>
                    <tr>
                        <th class="num">Total Cost</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td class="num">₱{{ $fmt($fulfillment->total_cost) }}</td>
                    </tr>
                </tbody>
            </table>
        @endif
        @if ($fulfillment->estimated_cost !== null)
            <div style="text-align: right; margin-top: 6px; font-size: 10px; color: #6b7280;">Estimated Cost: ₱{{ $fmt($fulfillment->estimated_cost) }}</div>
        @endif
    </div>
    @if ($fulfillment->cost_adjustment_reason)
        <div class="section">
            <div class="card">
                <div class="card-title">Cost Adjustment Reason</div>
                <div style="font-size: 10px;">{{ $fulfillment->cost_adjustment_reason }}</div>
            </div>
        </div>
    @endif

    {{-- Signatures: service provider, reviewer and approver --}}
    <table class="signatures">
        <tr>
            <td>
                <div class="sig-line">{{ $providerName }}</div>
                <div class="sig-role">Service Provider ({{ $providerTypeLabel }})</div>
            </td>
            <td>
                <div class="sig-line">{{ $fullName($reviewedBy) }}</div>
                <div class="sig-role">Reviewed by (Admin)</div>
                @if ($jobRequest->reviewed_at)
                    <div class="sig-date">Reviewed {{ $jobRequest->reviewed_at->format('F j, Y') }}</div>
                @endif
            </td>
            <td>
                <div class="sig-line">{{ $fullName($approvedBy) }}</div>
                <div class="sig-role">Approved by (Admin)</div>
                @if ($jobRequest->verified_at)
                    <div class="sig-date">Approved {{ $jobRequest->verified_at->format('F j, Y') }}</div>
                @endif
            </td>
        </tr>
    </table>

    <div class="footer">
        Generated {{ now()->format('F j, Y · g:i A') }} · {{ $statusLabel }} · Restease
    </div>
</body>
</html>
