<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Certificate of Full Payment</title>
    <style>
        @page {
            margin: 40px 45px;
        }
        body {
            font-family: 'DejaVu Sans', sans-serif;
            color: #1a1a1a;
            line-height: 1.6;
            font-size: 11px;
        }
        .header {
            text-align: center;
            border-bottom: 3px double #1a1a1a;
            padding-bottom: 20px;
            margin-bottom: 30px;
        }
        .brand {
            font-size: 24px;
            font-weight: bold;
            letter-spacing: 2px;
            text-transform: uppercase;
            margin: 0;
        }
        .subtitle {
            font-size: 13px;
            color: #555;
            margin-top: 4px;
        }
        .certificate-title {
            font-size: 22px;
            font-weight: bold;
            text-align: center;
            margin: 30px 0 10px;
            text-transform: uppercase;
            letter-spacing: 1px;
        }
        .certificate-subtitle {
            font-size: 13px;
            text-align: center;
            color: #555;
            margin-bottom: 30px;
        }
        .certificate-body {
            border: 2px solid #1a1a1a;
            padding: 30px;
            min-height: 400px;
        }
        .statement {
            font-size: 12px;
            line-height: 1.7;
            text-align: justify;
            margin-bottom: 25px;
        }
        .statement b {
            font-weight: bold;
        }
        .details-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 25px;
        }
        .details-table td {
            padding: 7px 10px;
            border-bottom: 1px solid #ddd;
            vertical-align: top;
        }
        .details-table td:first-child {
            width: 40%;
            font-weight: bold;
            color: #555;
            background: #f7f7f7;
        }
        .certificate-no {
            font-family: 'DejaVu Sans Mono', monospace;
            font-size: 10px;
            color: #666;
            margin-bottom: 10px;
        }
        .footer {
            margin-top: 40px;
            border-top: 1px solid #999;
            padding-top: 15px;
            font-size: 9px;
            color: #777;
            text-align: center;
        }
        .signature-row {
            width: 100%;
            margin-top: 50px;
            display: flex;
            justify-content: space-between;
        }
        .signature-col {
            width: 48%;
            text-align: center;
        }
        .signature-line {
            border-top: 1px solid #333;
            padding-top: 6px;
            font-size: 10px;
            margin-bottom: 4px;
        }
        .signature-name {
            font-size: 10px;
            font-weight: bold;
            color: #333;
        }
        .stamp {
            border: 1px dashed #999;
            padding: 8px;
            font-size: 9px;
            color: #777;
            text-align: center;
            margin-top: 20px;
        }
    </style>
</head>
<body>
<div class="header">
    <div class="brand">Restease Funeral Plans</div>
    <div class="subtitle">Certification of Completed Package Payment</div>
</div>

<div class="certificate-no">Certificate No: {{ $certificate_no }}</div>

<div class="certificate-title">Certificate of Full Payment</div>
<div class="certificate-subtitle">
    This is to certify that the funeral service package below has been fully paid.
</div>

<div class="certificate-body">
    <div class="statement">
        <b>To Whom It May Concern:</b><br><br>
        This certifies that <b>{{ $client_full_name }}</b>, holder of package no. <b>{{ $package_no }}</b>,
        has fully paid the <b>{{ $package_name }}</b> in the total amount of <b>₱{{ number_format((float) $detail->total_amount, 2) }}</b>
        ({{ $amount_in_words }}).<br><br>
        All scheduled installments have been settled as of {{ $generated_at->format('F d, Y') }}.
        The package is now in <b>Ready for Use</b> status and the plan holder is entitled to avail
        of the services covered by this package.
    </div>

    <table class="details-table">
        <tr>
            <td>Certificate Number</td>
            <td>{{ $certificate_no }}</td>
        </tr>
        <tr>
            <td>Package Number</td>
            <td>{{ $package_no }}</td>
        </tr>
        <tr>
            <td>Plan Holder</td>
            <td>{{ $client_full_name }}</td>
        </tr>
        <tr>
            <td>Package</td>
            <td>{{ $package_name }}</td>
        </tr>
        <tr>
            <td>Total Amount</td>
            <td>₱{{ number_format((float) $detail->total_amount, 2) }}</td>
        </tr>
        <tr>
            <td>Total Paid</td>
            <td>₱{{ number_format($total_paid, 2) }}</td>
        </tr>
        <tr>
            <td>Payment Frequency</td>
            <td>{{ ucfirst(str_replace('_', ' ', $detail->payment_frequency)) }}</td>
        </tr>
        <tr>
            <td>Payment Status</td>
            <td><b>Fully Paid</b></td>
        </tr>
        <tr>
            <td>Package Status</td>
            <td><b>Ready for Use</b></td>
        </tr>
        <tr>
            <td>Date Certified</td>
            <td>{{ $generated_at->format('F d, Y') }}</td>
        </tr>
    </table>

    @if($beneficiary)
        <div class="statement">
            <b>Beneficiary:</b> {{ $beneficiary->name }} ({{ $beneficiary->beneficiary_relationship }})
        </div>
    @endif

    <div class="signature-row">
        <div class="signature-col">
            <div class="signature-line">Authorized Signature</div>
            <div class="signature-name">Restease Funeral Plans</div>
        </div>
        <div class="signature-col">
            <div class="signature-line">Plan Holder</div>
            <div class="signature-name">{{ $client_full_name }}</div>
        </div>
    </div>

    <div class="stamp">
        GENERATED ON {{ $generated_at->format('M d, Y H:i') }} | REMAIN VALID FOR SERVICE REDEMPTION
    </div>
</div>

<div class="footer">
    Restease Funeral Plans | This certificate is system-generated and valid without alteration.
</div>
</body>
</html>
