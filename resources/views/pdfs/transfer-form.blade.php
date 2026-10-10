<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Plan Transfer Form</title>
    <style>
        @page { margin: 40px 45px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 11px; color: #111; line-height: 1.5; }
        h1 { font-size: 18px; margin: 0 0 4px; }
        h2 { font-size: 12px; margin: 18px 0 6px; padding-bottom: 3px; border-bottom: 1px solid #333; text-transform: uppercase; letter-spacing: 1px; }
        .header { border-bottom: 2px solid #111; padding-bottom: 12px; margin-bottom: 16px; }
        .brand { font-size: 20px; font-weight: bold; }
        .muted { color: #666; }
        .meta { font-size: 10px; text-align: right; }
        table { width: 100%; border-collapse: collapse; margin-top: 4px; }
        td, th { padding: 5px 6px; vertical-align: top; }
        .kv td:first-child { width: 30%; color: #555; }
        .kv td:last-child { font-weight: 600; }
        .fields td { border: 1px solid #999; height: 22px; }
        .sig-row { display: table; width: 100%; margin-top: 40px; }
        .sig-cell { display: table-cell; width: 50%; padding-right: 20px; }
        .sig-line { border-top: 1px solid #333; padding-top: 4px; font-size: 10px; }
        .note { font-size: 10px; color: #555; margin-top: 8px; }
        .ref { font-family: 'DejaVu Sans Mono', monospace; font-size: 10px; }
    </style>
</head>
<body>
<div class="header">
    <table>
        <tr>
            <td>
                <div class="brand">Restease Funeral Plans</div>
                <div class="muted">Plan Transfer Request Form</div>
            </td>
            <td class="meta">
                <div>Ref: <span class="ref">{{ $reference_no }}</span></div>
                <div>Generated: {{ $generated_at->format('M d, Y H:i') }}</div>
            </td>
        </tr>
    </table>
</div>

<h2>Plan Information</h2>
<table class="kv">
    <tr><td>Service Package</td><td>{{ $package->servicePackage?->name ?? 'N/A' }}</td></tr>
    <tr><td>Quantity</td><td>{{ $package->quantity }}</td></tr>
    <tr><td>Total Amount</td><td>₱{{ number_format((float) $detail->total_amount, 2) }}</td></tr>
    <tr><td>Remaining Balance</td><td>₱{{ number_format($remaining_balance, 2) }}</td></tr>
</table>

<h2>Current Plan Holder</h2>
<table class="kv">
    <tr><td>Full Name</td><td>{{ $client->f_name }} {{ $client->m_name }} {{ $client->l_name }}</td></tr>
    <tr><td>Date of Birth</td><td>{{ \Carbon\Carbon::parse($client->dob)->format('M d, Y') }}</td></tr>
    <tr><td>Address</td><td>{{ $client->address }}</td></tr>
    <tr><td>Contact</td><td>{{ $client->contact_number }}</td></tr>
    <tr><td>Status</td><td>{{ strtoupper($client->status) }}</td></tr>
</table>

<h2>Beneficiary</h2>
@if($beneficiary)
    <table class="kv">
        <tr><td>Full Name</td><td>{{ $beneficiary->name }}</td></tr>
        <tr><td>Date of Birth</td><td>{{ \Carbon\Carbon::parse($beneficiary->beneficiary_birthdate)->format('M d, Y') }}</td></tr>
        <tr><td>Relationship</td><td>{{ $beneficiary->beneficiary_relationship }}</td></tr>
    </table>
@else
    <p class="muted">No beneficiary on file.</p>
@endif

<h2>New Plan Holder Details</h2>
<p class="muted">To be filled in if the beneficiary is not yet a registered client.</p>
<table class="fields">
    <tr><td style="width: 30%;">First Name</td><td colspan="3"></td></tr>
    <tr><td>Middle Name</td><td colspan="3"></td></tr>
    <tr><td>Last Name</td><td colspan="3"></td></tr>
    <tr><td>Sex</td><td style="width: 20%;"></td><td style="width: 20%;">Date of Birth</td><td></td></tr>
    <tr><td>Civil Status</td><td colspan="3"></td></tr>
    <tr><td>Address</td><td colspan="3"></td></tr>
    <tr><td>Contact Number</td><td colspan="3"></td></tr>
    <tr><td>Email</td><td colspan="3"></td></tr>
</table>

<h2>Declaration</h2>
<p>
    I hereby confirm that I am voluntarily transferring all rights and
    obligations under this service package to the beneficiary named above.
    I understand that the beneficiary will become the new plan holder and
    will be responsible for any remaining balance.
</p>

<div class="sig-row">
    @if(!$is_deceased)
        <div class="sig-cell">
            <div class="sig-line">Plan Holder Signature / Date</div>
            <div style="margin-top: 4px; font-size: 10px;">
                {{ $client->f_name }} {{ $client->l_name }}
            </div>
        </div>
    @endif
    <div class="sig-cell">
        <div class="sig-line">Beneficiary Signature / Date</div>
        <div style="margin-top: 4px; font-size: 10px;">
            {{ $beneficiary?->name ?? '—' }}
        </div>
    </div>
</div>

<div class="sig-row">
    <div class="sig-cell"><div class="sig-line">Witness Signature / Date</div></div>
    <div class="sig-cell"><div class="sig-line">Authorized Representative / Date</div></div>
</div>

<p class="note">
    Once signed, this form must be returned to the office for processing.
    Digital confirmation will be recorded by an authorized administrator.
</p>
</body>
</html>
